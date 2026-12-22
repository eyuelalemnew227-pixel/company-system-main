<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\FiscalMonth;
use App\Models\FiscalYear;
use App\Models\FormSubmission;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ChecklistScoringService
{
    /**
     * Load emp_history grouped by normalized emp_code for fast in-memory SCD Type 2 lookups.
     * Rows are ordered newest-first by valid_from (then is_current) for clean boundary tie-breaking.
     */
    protected function loadEmployeeHistoryByCode(): array
    {
        if (!Schema::hasTable('emp_history')) {
            return [];
        }

        $useAdjustedDept = Schema::hasColumn('emp_history', 'adjusted_department_id');
        $columns = [
            'emp_code',
            'branch_id',
            'branch_name',
            'department_id',
            'department_name',
            'valid_from',
            'valid_to',
            'is_current',
        ];
        if ($useAdjustedDept) {
            $columns[] = 'adjusted_department_id';
        }

        $rows = DB::table('emp_history')
            ->select($columns)
            ->whereNotNull('emp_code')
            ->whereRaw("TRIM(emp_code) != ''")
            ->orderByDesc('valid_from')
            ->orderByDesc('is_current')
            ->get();

        $byCode = [];
        foreach ($rows as $row) {
            $code = mb_strtoupper(trim((string) $row->emp_code));
            if ($code === '') {
                continue;
            }
            $rawDeptId = !empty($row->department_id) ? (int) $row->department_id : null;
            $deptId = $useAdjustedDept
                ? (!empty($row->adjusted_department_id) ? (int) $row->adjusted_department_id : null)
                : $rawDeptId;
            // Only keep emp_history.department_name when it matches the chosen department ID.
            $deptName = ($deptId !== null && $deptId === $rawDeptId && $row->department_name !== null)
                ? trim((string) $row->department_name)
                : null;

            $byCode[$code][] = [
                'branch_id' => !empty($row->branch_id) ? (int) $row->branch_id : null,
                'branch_name' => $row->branch_name !== null ? trim((string) $row->branch_name) : null,
                'department_id' => $deptId,
                'department_name' => $deptName,
                'valid_from' => $row->valid_from ? substr((string) $row->valid_from, 0, 10) : null,
                'valid_to' => $row->valid_to ? substr((string) $row->valid_to, 0, 10) : null,
            ];
        }

        return $byCode;
    }

    /**
     * Resolve an employee's branch and department as of a given submission date (Y-m-d)
     * using half-open [valid_from, valid_to) intervals from emp_history, with fallback to employees.
     */
    protected function resolveEmployeeAssignmentAtDate($emp, ?string $submissionDate, array $historyByCode): array
    {
        $branchId = $emp && !empty($emp->branch_id) ? (int) $emp->branch_id : null;
        $branchName = null;
        $deptId = $emp && !empty($emp->department_id) ? (int) $emp->department_id : null;
        $deptName = null;

        if ($emp && $submissionDate && !empty($historyByCode) && $emp->employee_code !== null) {
            $code = mb_strtoupper(trim((string) $emp->employee_code));
            if ($code !== '' && isset($historyByCode[$code])) {
                foreach ($historyByCode[$code] as $hist) {
                    $from = $hist['valid_from'];
                    $to = $hist['valid_to'];
                    if ($from !== null && $from <= $submissionDate && ($to === null || $submissionDate < $to)) {
                        if ($hist['branch_id'] !== null) {
                            $branchId = $hist['branch_id'];
                            $branchName = $hist['branch_name'];
                        }
                        if ($hist['department_id'] !== null) {
                            $deptId = $hist['department_id'];
                            $deptName = $hist['department_name'];
                        }
                        break;
                    }
                }
            }
        }

        return [
            'branch_id' => $branchId,
            'branch_name' => $branchName,
            'department_id' => $deptId,
            'department_name' => $deptName,
        ];
    }

    /**
     * Calculate employee scores for a single submission.
     */
    public function calculateEmployeeScores(FormSubmission $submission, $employeesCollection, array $historyByCode = []): FormSubmission
    {
        $submissionDate = $submission->created_at ? Carbon::parse($submission->created_at)->toDateString() : null;
        $rosterAnswer = $submission->answers->first(function ($a) {
            return ($a->question?->inputType?->type_identifier ?? '') === 'employee_attendance_roster';
        });

        $employeeScoresMatrix = [];
        $presentEmployeeIds = [];

        if ($rosterAnswer && $rosterAnswer->value_text) {
            $decoded = json_decode($rosterAnswer->value_text, true);
            if (is_array($decoded)) {
                $presentEmployeeIds = $decoded;
            }
        }

        foreach ($presentEmployeeIds as $empId) {
            $emp = is_array($employeesCollection)
                ? ($employeesCollection[(int)$empId] ?? $employeesCollection[(string)$empId] ?? null)
                : ($employeesCollection->get((int)$empId) ?? $employeesCollection->get((string)$empId) ?? $employeesCollection->firstWhere('id', (int) $empId));
            if ($emp) {
                $assignment = $this->resolveEmployeeAssignmentAtDate($emp, $submissionDate, $historyByCode);
                $employeeScoresMatrix[(string) $empId] = [
                    'id' => $emp->id,
                    'name' => trim($emp->first_name . ' ' . $emp->last_name) ?: ($emp->employee_code ?? "Employee #{$emp->id}"),
                    'employee_code' => $emp->employee_code,
                    'department_id' => $assignment['department_id'],
                    'branch_id' => $assignment['branch_id'],
                    'total_points' => 0,
                    'earned_points' => 0,
                    'percentage' => null,
                ];
            }
        }

        $totalBoolQuestions = 0;
        $yesAnswers = 0;
        $sectionScores = [];
        $empSectionScores = [];
        $sectionsById = $submission->formVersion?->sections?->keyBy('id') ?? collect();

        foreach ($submission->answers as $ans) {
            $qType = $ans->question?->inputType?->type_identifier ?? 'text';
            $sec = $ans->question?->section ?? $sectionsById->get($ans->question?->form_section_id);
            $secId = $sec ? (int) $sec->id : 0;
            $secWeight = ($sec && $sec->weight !== null && $sec->weight > 0) ? (float) $sec->weight : null;

            if ($qType === 'select_one' || $qType === 'boolean') {
                $isScored = false;
                $isYes = false;

                if ($ans->value_boolean !== null) {
                    $isScored = true;
                    $isYes = (bool) $ans->value_boolean;
                } elseif ($ans->value_text === '0' || $ans->value_text === '1' || $ans->value_text === 'አዎ' || $ans->value_text === 'አይ') {
                    $isScored = true;
                    $isYes = ($ans->value_text === '1' || $ans->value_text === 'አዎ');
                } else {
                    $choice = $ans->question?->choices?->first(function ($c) use ($ans) {
                        return (string) $c->id === (string) $ans->value_text
                            || (string) $c->label === (string) $ans->value_text
                            || (string) $c->value === (string) $ans->value_text;
                    });
                    if ($choice && ($choice->value === '1' || $choice->value === '0' || $choice->label === 'አዎ' || $choice->label === 'አይ')) {
                        $isScored = true;
                        $isYes = ($choice->value === '1' || $choice->label === 'አዎ');
                    }
                }

                if ($isScored) {
                    $qWeight = ($ans->question && $ans->question->weight !== null && $ans->question->weight > 0)
                        ? (float) $ans->question->weight
                        : 1.0;

                    $totalBoolQuestions += $qWeight;
                    if ($isYes) {
                        $yesAnswers += $qWeight;
                    }

                    if (!isset($sectionScores[$secId])) {
                        $sectionScores[$secId] = ['weight' => $secWeight, 'earned' => 0, 'total' => 0];
                    }
                    $sectionScores[$secId]['total'] += $qWeight;
                    if ($isYes) {
                        $sectionScores[$secId]['earned'] += $qWeight;
                    }

                    // Decode answer targets
                    $ansTargets = $ans->targeted_employees;
                    if (is_string($ansTargets)) {
                        $ansTargets = json_decode($ansTargets, true);
                    }
                    $ansTargetEmpIds = is_array($ansTargets) ? array_map('strval', $ansTargets) : [];

                    // Decode question department targets
                    $targetDepts = $ans->question?->department_targets ?? [];
                    if (is_string($targetDepts)) {
                        $targetDepts = json_decode($targetDepts, true);
                    }
                    $targetDeptIds = is_array($targetDepts) ? array_map('strval', $targetDepts) : [];
                    $expandedTargetDeptIds = [];
                    foreach ($targetDeptIds as $tId) {
                        $expandedTargetDeptIds = array_merge($expandedTargetDeptIds, Department::getAliasedDepartmentIds($tId));
                    }
                    $expandedTargetDeptIds = array_unique(array_map('strval', $expandedTargetDeptIds));

                    foreach ($employeeScoresMatrix as $empKey => &$empScore) {
                        $isTargeted = false;
                        $empIdStr = (string) $empScore['id'];

                        if (!empty($ansTargetEmpIds)) {
                            $isTargeted = in_array($empIdStr, $ansTargetEmpIds, true);
                        } elseif (!empty($expandedTargetDeptIds)) {
                            $isTargeted = in_array((string) $empScore['department_id'], $expandedTargetDeptIds, true);
                        } else {
                            $isTargeted = true;
                        }

                        if ($isTargeted) {
                            $empScore['total_points'] += $qWeight;
                            if ($isYes) {
                                $empScore['earned_points'] += $qWeight;
                            }

                            if (!isset($empSectionScores[$empKey][$secId])) {
                                $empSectionScores[$empKey][$secId] = ['weight' => $secWeight, 'earned' => 0, 'total' => 0];
                            }
                            $empSectionScores[$empKey][$secId]['total'] += $qWeight;
                            if ($isYes) {
                                $empSectionScores[$empKey][$secId]['earned'] += $qWeight;
                            }
                        }
                    }
                    unset($empScore);
                }
            }

            // Employee Evaluation Grid Scoring Map Integration
            if ($qType === 'employee_evaluation_grid') {
                $targets = $ans->targeted_employees;
                if (is_string($targets)) {
                    $targets = json_decode($targets, true);
                }
                if (!is_array($targets)) {
                    $targets = [];
                }

                $numVal = is_numeric($ans->value_text) ? (float) $ans->value_text : 0;

                foreach ($targets as $empIdStr) {
                    $empIdKey = (string) $empIdStr;
                    if (isset($employeeScoresMatrix[$empIdKey])) {
                        if ($numVal > 0) {
                            $employeeScoresMatrix[$empIdKey]['earned_points'] += $numVal;
                        }
                        $employeeScoresMatrix[$empIdKey]['total_points'] += max(1, $numVal);

                        if (!isset($empSectionScores[$empIdKey][$secId])) {
                            $empSectionScores[$empIdKey][$secId] = ['weight' => $secWeight, 'earned' => 0, 'total' => 0];
                        }
                        if ($numVal > 0) {
                            $empSectionScores[$empIdKey][$secId]['earned'] += $numVal;
                        }
                        $empSectionScores[$empIdKey][$secId]['total'] += max(1, $numVal);
                    }
                }
            }
        }

        $hasCustomSectionWeights = false;
        foreach ($sectionScores as $sData) {
            if ($sData['weight'] !== null && $sData['weight'] > 0) {
                $hasCustomSectionWeights = true;
                break;
            }
        }
        if (!$hasCustomSectionWeights) {
            foreach ($empSectionScores as $eSecs) {
                foreach ($eSecs as $sData) {
                    if ($sData['weight'] !== null && $sData['weight'] > 0) {
                        $hasCustomSectionWeights = true;
                        break 2;
                    }
                }
            }
        }

        $scoresList = [];
        foreach ($employeeScoresMatrix as $empKey => &$empScore) {
            if ($hasCustomSectionWeights && !empty($empSectionScores[$empKey])) {
                $empWeightedSum = 0;
                $empWeightTotal = 0;
                foreach ($empSectionScores[$empKey] as $sData) {
                    if ($sData['total'] > 0 && $sData['weight'] !== null && (float) $sData['weight'] > 0) {
                        $w = (float) $sData['weight'];
                        $pct = ($sData['earned'] / $sData['total']) * 100;
                        $empWeightedSum += $pct * $w;
                        $empWeightTotal += $w;
                    }
                }
                if ($empWeightTotal > 0) {
                    $empScore['percentage'] = round($empWeightedSum / $empWeightTotal, 1);
                    $empScore['total_points'] = round($empWeightTotal, 2);
                    $empScore['earned_points'] = round(($empScore['percentage'] / 100) * $empWeightTotal, 2);
                } elseif ($empScore['total_points'] > 0) {
                    $empScore['percentage'] = round(($empScore['earned_points'] / $empScore['total_points']) * 100, 1);
                }
            } else {
                if ($empScore['total_points'] > 0) {
                    $empScore['percentage'] = round(($empScore['earned_points'] / $empScore['total_points']) * 100, 1);
                }
            }
            $scoresList[] = $empScore;
        }
        unset($empScore);

        $submission->employee_scores = $scoresList;

        if (!empty($scoresList)) {
            $validPercentages = array_filter(array_column($scoresList, 'percentage'), fn ($p) => $p !== null);
            $submission->calculated_score = !empty($validPercentages)
                ? round(array_sum($validPercentages) / count($validPercentages), 1)
                : null;
        } else {
            if ($hasCustomSectionWeights && !empty($sectionScores)) {
                $subWeightedSum = 0;
                $subWeightTotal = 0;
                foreach ($sectionScores as $sData) {
                    if ($sData['total'] > 0 && $sData['weight'] !== null && (float) $sData['weight'] > 0) {
                        $w = (float) $sData['weight'];
                        $pct = ($sData['earned'] / $sData['total']) * 100;
                        $subWeightedSum += $pct * $w;
                        $subWeightTotal += $w;
                    }
                }
                $submission->calculated_score = $subWeightTotal > 0 ? round($subWeightedSum / $subWeightTotal, 1) : null;
            } else {
                $submission->calculated_score = $totalBoolQuestions > 0 ? round(($yesAnswers / $totalBoolQuestions) * 100, 1) : null;
            }
        }

        return $submission;
    }

    /**
     * Attach single subject score if employee_lookup was used without roster.
     */
    public function attachLookupSubjectScore(FormSubmission $submission, $employeesCollection, array $historyByCode = []): void
    {
        if (!empty($submission->employee_scores)) {
            return;
        }

        $lookup = null;
        foreach ($submission->answers as $a) {
            if (($a->question?->inputType?->type_identifier ?? '') === 'employee_lookup' && is_numeric($a->value_text)) {
                $lookup = $a;
                break;
            }
        }

        if (!$lookup) {
            return;
        }

        $empIdNum = (int) $lookup->value_text;
        $employee = is_array($employeesCollection)
            ? ($employeesCollection[$empIdNum] ?? $employeesCollection[(string)$empIdNum] ?? null)
            : ($employeesCollection->get($empIdNum) ?? $employeesCollection->get((string)$empIdNum) ?? $employeesCollection->firstWhere('id', $empIdNum));
        if (!$employee) {
            return;
        }

        $submissionDate = $submission->created_at ? Carbon::parse($submission->created_at)->toDateString() : null;
        $assignment = $this->resolveEmployeeAssignmentAtDate($employee, $submissionDate, $historyByCode);

        $totalPoints = 0;
        $earnedPoints = 0;
        $empIdStr = (string) $employee->id;
        $empDeptIdStr = (string) ($assignment['department_id'] ?? '');
        $empSectionScores = [];
        $sectionsById = $submission->formVersion?->sections?->keyBy('id') ?? collect();

        foreach ($submission->answers as $ans) {
            $qType = $ans->question?->inputType?->type_identifier ?? 'text';
            $sec = $ans->question?->section ?? $sectionsById->get($ans->question?->form_section_id);
            $secId = $sec ? (int) $sec->id : 0;
            $secWeight = ($sec && $sec->weight !== null && $sec->weight > 0) ? (float) $sec->weight : null;

            if ($qType === 'select_one' || $qType === 'boolean') {
                $isScored = false;
                $isYes = false;

                if ($ans->value_boolean !== null) {
                    $isScored = true;
                    $isYes = (bool) $ans->value_boolean;
                } elseif ($ans->value_text === '0' || $ans->value_text === '1' || $ans->value_text === 'አዎ' || $ans->value_text === 'አይ') {
                    $isScored = true;
                    $isYes = ($ans->value_text === '1' || $ans->value_text === 'አዎ');
                } else {
                    $choice = $ans->question?->choices?->first(function ($c) use ($ans) {
                        return (string) $c->id === (string) $ans->value_text
                            || (string) $c->label === (string) $ans->value_text
                            || (string) $c->value === (string) $ans->value_text;
                    });
                    if ($choice && ($choice->value === '1' || $choice->value === '0' || $choice->label === 'አዎ' || $choice->label === 'አይ')) {
                        $isScored = true;
                        $isYes = ($choice->value === '1' || $choice->label === 'አዎ');
                    }
                }

                if ($isScored) {
                    $ansTargets = $ans->targeted_employees;
                    if (is_string($ansTargets)) {
                        $ansTargets = json_decode($ansTargets, true);
                    }
                    $ansTargetEmpIds = is_array($ansTargets) ? array_map('strval', $ansTargets) : [];

                    $targetDepts = $ans->question?->department_targets ?? [];
                    if (is_string($targetDepts)) {
                        $targetDepts = json_decode($targetDepts, true);
                    }
                    $targetDeptIds = is_array($targetDepts) ? array_map('strval', $targetDepts) : [];
                    $expandedTargetDeptIds = [];
                    foreach ($targetDeptIds as $tId) {
                        $expandedTargetDeptIds = array_merge($expandedTargetDeptIds, Department::getAliasedDepartmentIds($tId));
                    }
                    $expandedTargetDeptIds = array_unique(array_map('strval', $expandedTargetDeptIds));

                    $isTargeted = false;
                    if (!empty($ansTargetEmpIds)) {
                        $isTargeted = in_array($empIdStr, $ansTargetEmpIds, true);
                    } elseif (!empty($expandedTargetDeptIds)) {
                        $isTargeted = in_array($empDeptIdStr, $expandedTargetDeptIds, true);
                    } else {
                        $isTargeted = true;
                    }

                    if ($isTargeted) {
                        $qWeight = ($ans->question && $ans->question->weight !== null && $ans->question->weight > 0)
                            ? (float) $ans->question->weight
                            : 1.0;

                        $totalPoints += $qWeight;
                        if ($isYes) {
                            $earnedPoints += $qWeight;
                        }

                        if (!isset($empSectionScores[$secId])) {
                            $empSectionScores[$secId] = ['weight' => $secWeight, 'earned' => 0, 'total' => 0];
                        }
                        $empSectionScores[$secId]['total'] += $qWeight;
                        if ($isYes) {
                            $empSectionScores[$secId]['earned'] += $qWeight;
                        }
                    }
                }
            }

            if ($qType === 'employee_evaluation_grid') {
                $targets = $ans->targeted_employees;
                if (is_string($targets)) {
                    $targets = json_decode($targets, true);
                }
                if (!is_array($targets)) {
                    $targets = [];
                }
                $numVal = is_numeric($ans->value_text) ? (float) $ans->value_text : 0;
                if (in_array($empIdStr, array_map('strval', $targets), true)) {
                    if ($numVal > 0) {
                        $earnedPoints += $numVal;
                    }
                    $totalPoints += max(1, $numVal);

                    if (!isset($empSectionScores[$secId])) {
                        $empSectionScores[$secId] = ['weight' => $secWeight, 'earned' => 0, 'total' => 0];
                    }
                    if ($numVal > 0) {
                        $empSectionScores[$secId]['earned'] += $numVal;
                    }
                    $empSectionScores[$secId]['total'] += max(1, $numVal);
                }
            }
        }

        $hasCustomSectionWeights = false;
        foreach ($empSectionScores as $sData) {
            if ($sData['weight'] !== null && $sData['weight'] > 0) {
                $hasCustomSectionWeights = true;
                break;
            }
        }

        if ($hasCustomSectionWeights && !empty($empSectionScores)) {
            $empWeightedSum = 0;
            $empWeightTotal = 0;
            foreach ($empSectionScores as $sData) {
                if ($sData['total'] > 0 && $sData['weight'] !== null && (float) $sData['weight'] > 0) {
                    $w = (float) $sData['weight'];
                    $pct = ($sData['earned'] / $sData['total']) * 100;
                    $empWeightedSum += $pct * $w;
                    $empWeightTotal += $w;
                }
            }
            $pct = $empWeightTotal > 0 ? round($empWeightedSum / $empWeightTotal, 1) : null;
            if ($empWeightTotal > 0 && $pct !== null) {
                $totalPoints = round($empWeightTotal, 2);
                $earnedPoints = round(($pct / 100) * $empWeightTotal, 2);
            }
        } else {
            $pct = $totalPoints > 0 ? round(($earnedPoints / $totalPoints) * 100, 1) : null;
        }
        $submission->calculated_score = $pct;

        $submission->employee_scores = [[
            'id' => $employee->id,
            'name' => trim($employee->first_name . ' ' . $employee->last_name) ?: ($employee->employee_code ?? "Employee #{$employee->id}"),
            'employee_code' => $employee->employee_code,
            'department_id' => $assignment['department_id'],
            'branch_id' => $assignment['branch_id'],
            'total_points' => $totalPoints,
            'earned_points' => $earnedPoints,
            'percentage' => $pct,
        ]];
    }

    /**
     * Build the base FormSubmission query for checklist summary & submission detail reports.
     */
    protected function buildChecklistSubmissionsQuery(array $filters = [])
    {
        $fiscalYearId = $filters['fiscal_year_id'] ?? null;
        $fiscalMonthId = $filters['fiscal_month_id'] ?? null;
        $startDate = !empty($filters['start_date']) ? $filters['start_date'] : null;
        $endDate = !empty($filters['end_date']) ? $filters['end_date'] : null;

        $validVersionIds = \Illuminate\Support\Facades\DB::table('form_versions')
            ->join('forms', 'form_versions.form_id', '=', 'forms.id')
            ->whereIn('forms.form_type', ['1', '2'])
            ->pluck('form_versions.id')
            ->toArray();

        $query = FormSubmission::query()->whereIn('form_version_id', $validVersionIds);

        // Date range / Fiscal period filtering: custom date range takes priority if provided
        if ($startDate && $endDate) {
            try {
                $query->whereBetween('created_at', [
                    Carbon::parse($startDate)->startOfDay(),
                    Carbon::parse($endDate)->endOfDay(),
                ]);
            } catch (\Exception $e) {
                // Ignore date parse errors
            }
        } elseif ($startDate) {
            try {
                $query->where('created_at', '>=', Carbon::parse($startDate)->startOfDay());
            } catch (\Exception $e) {
                // Ignore date parse errors
            }
        } elseif ($endDate) {
            try {
                $query->where('created_at', '<=', Carbon::parse($endDate)->endOfDay());
            } catch (\Exception $e) {
                // Ignore date parse errors
            }
        } elseif ($fiscalMonthId && $fiscalMonthId !== 'all') {
            $month = FiscalMonth::find($fiscalMonthId);
            if ($month && $month->gregorian_start_date && $month->gregorian_end_date) {
                $query->whereBetween('created_at', [
                    Carbon::parse($month->gregorian_start_date)->startOfDay(),
                    Carbon::parse($month->gregorian_end_date)->endOfDay(),
                ]);
            }
        } elseif ($fiscalYearId && $fiscalYearId !== 'all') {
            $year = FiscalYear::find($fiscalYearId);
            if ($year && $year->gregorian_start_date && $year->gregorian_end_date) {
                $query->whereBetween('created_at', [
                    Carbon::parse($year->gregorian_start_date)->startOfDay(),
                    Carbon::parse($year->gregorian_end_date)->endOfDay(),
                ]);
            }
        }

        return $query->with([
            'user:id,name',
            'qaManager:id,name',
            'formVersion.form:id,title,form_type',
            'answers.question.inputType:id,type_identifier',
            'answers.question.section:id,form_version_id,weight',
            'answers.question.choices:id,form_question_id,value,label',
        ]);
    }

    /**
     * Extract normalized per-employee score entries for a single submission.
     */
    protected function extractSubmissionEmployeeEntries(
        FormSubmission $sub,
        Collection $employees,
        array $branches,
        array $departments,
        array $historyByCode = []
    ): array {
        $formType = (string) ($sub->formVersion?->form?->form_type ?? '');
        if ($formType !== '1' && $formType !== '2') {
            return [];
        }

        $submissionDate = $sub->created_at ? Carbon::parse($sub->created_at)->toDateString() : null;
        $isQa = (bool) ($sub->is_qa_manager ?? false);
        $branchLookup = $sub->answers->first(function ($a) {
            return ($a->question?->inputType?->type_identifier ?? '') === 'branch_lookup' && is_numeric($a->value_text);
        });
        $subBranchId = $branchLookup ? (int) $branchLookup->value_text : null;
        $entries = [];

        if ($formType === '1') {
            $empStats = [];
            $rosterAnswer = $sub->answers->first(function ($a) {
                return ($a->question?->inputType?->type_identifier ?? '') === 'employee_attendance_roster';
            });
            $presentIds = [];
            if ($rosterAnswer && $rosterAnswer->value_text) {
                $decodedRoster = json_decode($rosterAnswer->value_text, true);
                if (is_array($decodedRoster)) {
                    $presentIds = $decodedRoster;
                }
            }
            if (empty($presentIds)) {
                $lookupAnswer = $sub->answers->first(function ($a) {
                    return ($a->question?->inputType?->type_identifier ?? '') === 'employee_lookup' && is_numeric($a->value_text);
                });
                if ($lookupAnswer) {
                    $presentIds = [(string) $lookupAnswer->value_text];
                }
            }

            foreach ($sub->answers as $ans) {
                $targets = $ans->targeted_employees;
                if (is_string($targets)) {
                    $targets = json_decode($targets, true);
                }
                if (!is_array($targets)) {
                    $targets = [];
                }

                // Fallback to department_targets + roster if targeted_employees was empty
                if (empty($targets) && !empty($presentIds)) {
                    $deptTargets = $ans->question?->department_targets ?? [];
                    if (is_string($deptTargets)) {
                        $deptTargets = json_decode($deptTargets, true);
                    }
                    if (is_array($deptTargets) && !empty($deptTargets)) {
                        $expandedDeptTargets = [];
                        foreach ($deptTargets as $dT) {
                            $expandedDeptTargets = array_merge($expandedDeptTargets, Department::getAliasedDepartmentIds($dT));
                        }
                        $dSet = array_flip(array_map('strval', $expandedDeptTargets));
                        foreach ($presentIds as $pId) {
                            $pEmp = $employees->get((int) $pId) ?? $employees->get((string) $pId);
                            if ($pEmp) {
                                $pAssignment = $this->resolveEmployeeAssignmentAtDate($pEmp, $submissionDate, $historyByCode);
                                if ($pAssignment['department_id'] !== null && isset($dSet[(string) $pAssignment['department_id']])) {
                                    $targets[] = (string) $pId;
                                }
                            }
                        }
                    }
                }

                if (empty($targets)) {
                    continue;
                }

                $val = trim((string) $ans->value_text);
                $isYes = null;
                if ($val === '1' || $val === 'አዎ') {
                    $isYes = true;
                } elseif ($val === '0' || $val === 'አይ') {
                    $isYes = false;
                }

                // Only use value_text = 1 and value_text = 0. Exclude all other remarks/values.
                if ($isYes === null) {
                    continue;
                }

                $sec = $ans->question?->section;
                $secId = $sec ? (int) $sec->id : 0;
                $secWeight = ($sec && $sec->weight !== null && $sec->weight > 0) ? (float) $sec->weight : null;

                foreach ($targets as $empIdStr) {
                    $empIdNum = (int) $empIdStr;
                    if (!$empIdNum) {
                        continue;
                    }
                    if (!isset($empStats[$empIdNum])) {
                        $empStats[$empIdNum] = ['total' => 0, 'passed' => 0, 'sections' => []];
                    }
                    $empStats[$empIdNum]['total']++;
                    if ($isYes) {
                        $empStats[$empIdNum]['passed']++;
                    }

                    if (!isset($empStats[$empIdNum]['sections'][$secId])) {
                        $empStats[$empIdNum]['sections'][$secId] = ['weight' => $secWeight, 'total' => 0, 'passed' => 0];
                    }
                    $empStats[$empIdNum]['sections'][$secId]['total']++;
                    if ($isYes) {
                        $empStats[$empIdNum]['sections'][$secId]['passed']++;
                    }
                }
            }

            foreach ($empStats as $empIdNum => $st) {
                if ($st['total'] === 0) {
                    continue;
                }

                $hasCustomSectionWeights = false;
                foreach ($st['sections'] ?? [] as $sData) {
                    if ($sData['weight'] !== null && $sData['weight'] > 0) {
                        $hasCustomSectionWeights = true;
                        break;
                    }
                }

                if ($hasCustomSectionWeights) {
                    $empWeightedSum = 0;
                    $empWeightTotal = 0;
                    foreach ($st['sections'] as $sData) {
                        if ($sData['total'] > 0 && $sData['weight'] !== null && (float) $sData['weight'] > 0) {
                            $w = (float) $sData['weight'];
                            $pct = ($sData['passed'] / $sData['total']) * 100;
                            $empWeightedSum += $pct * $w;
                            $empWeightTotal += $w;
                        }
                    }
                    if ($empWeightTotal > 0) {
                        $pct = round($empWeightedSum / $empWeightTotal, 1);
                        $passedPoints = round(($pct / 100) * $empWeightTotal, 2);
                        $totalPoints = round($empWeightTotal, 2);
                    } else {
                        $pct = round(($st['passed'] / $st['total']) * 100, 1);
                        $passedPoints = $st['passed'];
                        $totalPoints = $st['total'];
                    }
                } else {
                    $pct = round(($st['passed'] / $st['total']) * 100, 1);
                    $passedPoints = $st['passed'];
                    $totalPoints = $st['total'];
                }

                $emp = $employees->get($empIdNum) ?? $employees->get((string) $empIdNum);
                $assignment = $this->resolveEmployeeAssignmentAtDate($emp, $submissionDate, $historyByCode);
                $branchId = $assignment['branch_id'] ?? $subBranchId;
                $deptId = $assignment['department_id'];
                $branchName = $branchId && isset($branches[$branchId])
                    ? $branches[$branchId]
                    : ($assignment['branch_name'] ?: '—');
                $deptName = $deptId && isset($departments[$deptId])
                    ? $departments[$deptId]
                    : ($assignment['department_name'] ?: '—');

                $entries[] = [
                    'employee_id' => $empIdNum,
                    'employee_name' => $emp ? trim($emp->first_name . ' ' . $emp->last_name) : "Employee #{$empIdNum}",
                    'employee_code' => $emp?->employee_code,
                    'branch_id' => $branchId,
                    'branch_name' => $branchName,
                    'department_id' => $deptId,
                    'department_name' => $deptName,
                    'form_type' => '1',
                    'is_qa' => $isQa,
                    'earned_points' => $passedPoints,
                    'total_points' => $totalPoints,
                    'score' => $pct,
                ];
            }
        } elseif ($formType === '2') {
            $this->calculateEmployeeScores($sub, $employees, $historyByCode);
            $this->attachLookupSubjectScore($sub, $employees, $historyByCode);

            foreach ($sub->employee_scores ?? [] as $scoreData) {
                $empId = $scoreData['id'] ?? null;
                if (!$empId || $scoreData['percentage'] === null) {
                    continue;
                }

                $emp = $employees->get($empId) ?? $employees->get((string) $empId);
                $assignment = $this->resolveEmployeeAssignmentAtDate($emp, $submissionDate, $historyByCode);
                $branchId = $assignment['branch_id'] ?? $scoreData['branch_id'] ?? $subBranchId;
                $deptId = $assignment['department_id'] ?? $scoreData['department_id'] ?? null;
                $branchName = $branchId && isset($branches[$branchId])
                    ? $branches[$branchId]
                    : ($assignment['branch_name'] ?: '—');
                $deptName = $deptId && isset($departments[$deptId])
                    ? $departments[$deptId]
                    : ($assignment['department_name'] ?: '—');

                $entries[] = [
                    'employee_id' => $empId,
                    'employee_name' => $scoreData['name'],
                    'employee_code' => $scoreData['employee_code'] ?? null,
                    'branch_id' => $branchId,
                    'branch_name' => $branchName,
                    'department_id' => $deptId,
                    'department_name' => $deptName,
                    'form_type' => '2',
                    'is_qa' => $isQa,
                    'earned_points' => $scoreData['earned_points'] ?? 0,
                    'total_points' => $scoreData['total_points'] ?? 0,
                    'score' => round((float) $scoreData['percentage'], 1),
                ];
            }
        }

        return $entries;
    }

    /**
     * Check whether an employee/submission entry matches branch, department, and search filters.
     */
    protected function matchesChecklistFilters(array $entry, array $filters): bool
    {
        $branchIdFilter = $filters['branch_id'] ?? null;
        if ($branchIdFilter && $branchIdFilter !== 'all' && (string) ($entry['branch_id'] ?? '') !== (string) $branchIdFilter) {
            return false;
        }

        $deptIdFilter = $filters['department_id'] ?? null;
        if ($deptIdFilter && $deptIdFilter !== 'all') {
            $allowedDeptIds = array_map('strval', Department::getAliasedDepartmentIds($deptIdFilter));
            if (!in_array((string) ($entry['department_id'] ?? ''), $allowedDeptIds, true)) {
                return false;
            }
        }

        $search = trim($filters['search'] ?? '');
        if ($search !== '') {
            $term = mb_strtolower($search);
            $matchesName = str_contains(mb_strtolower($entry['employee_name'] ?? ''), $term);
            $matchesBranch = str_contains(mb_strtolower($entry['branch_name'] ?? ''), $term);
            $matchesDept = !empty($entry['department_name']) ? str_contains(mb_strtolower($entry['department_name']), $term) : false;
            $matchesCode = !empty($entry['employee_code']) ? str_contains(mb_strtolower($entry['employee_code']), $term) : false;
            if (!$matchesName && !$matchesBranch && !$matchesDept && !$matchesCode) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get per-submission dated employee checklist rows (for Power BI date slicers & trend filtering).
     */
    public function getEmployeeChecklistSubmissionRows(array $filters = []): array
    {
        @ini_set('memory_limit', '512M');

        $employees = Employee::get(['id', 'first_name', 'last_name', 'employee_code', 'department_id', 'branch_id'])->keyBy('id');
        $branches = Branch::pluck('name', 'id')->toArray();
        $departments = Department::pluck('name', 'id')->toArray();
        $historyByCode = $this->loadEmployeeHistoryByCode();
        $fiscalYears = FiscalYear::select('id', 'name', 'gregorian_start_date', 'gregorian_end_date')->get();
        $fiscalMonths = FiscalMonth::select('id', 'fiscal_year_id', 'name', 'gregorian_start_date', 'gregorian_end_date')->get();

        $rows = [];

        $this->buildChecklistSubmissionsQuery($filters)->chunkById(50, function ($submissions) use (
            &$rows,
            $employees,
            $branches,
            $departments,
            $historyByCode,
            $fiscalYears,
            $fiscalMonths,
            $filters
        ) {
            foreach ($submissions as $sub) {
                $entries = $this->extractSubmissionEmployeeEntries($sub, $employees, $branches, $departments, $historyByCode);
                if (empty($entries)) {
                    continue;
                }

                $createdAt = $sub->created_at ? Carbon::parse($sub->created_at) : null;
                $matchedYear = $createdAt ? $fiscalYears->first(function ($y) use ($createdAt) {
                    return $y->gregorian_start_date && $y->gregorian_end_date
                        && $createdAt->between(Carbon::parse($y->gregorian_start_date)->startOfDay(), Carbon::parse($y->gregorian_end_date)->endOfDay());
                }) : null;
                $matchedMonth = $createdAt ? $fiscalMonths->first(function ($m) use ($createdAt) {
                    return $m->gregorian_start_date && $m->gregorian_end_date
                        && $createdAt->between(Carbon::parse($m->gregorian_start_date)->startOfDay(), Carbon::parse($m->gregorian_end_date)->endOfDay());
                }) : null;

                $formTitle = $sub->formVersion?->form?->title;
                $submittedBy = $sub->user?->name ?? 'Unknown User';
                $inspectorName = $sub->is_qa_manager
                    ? ($sub->qaManager?->name ?? $submittedBy)
                    : $submittedBy;

                foreach ($entries as $entry) {
                    if (!$this->matchesChecklistFilters($entry, $filters)) {
                        continue;
                    }

                    $rows[] = [
                        'submission_id' => $sub->id,
                        'submission_date' => $createdAt?->toDateString(),
                        'submitted_at' => $createdAt?->toDateTimeString(),
                        'fiscal_year_id' => $matchedYear?->id,
                        'fiscal_year' => $matchedYear?->name,
                        'fiscal_month_id' => $matchedMonth?->id,
                        'fiscal_month' => $matchedMonth?->name,
                        'form_type' => $entry['form_type'],
                        'form_title' => $formTitle,
                        'evaluator_role' => $entry['is_qa'] ? 'QA' : 'Inspector',
                        'is_qa' => $entry['is_qa'],
                        'inspector_name' => $inspectorName,
                        'employee_id' => $entry['employee_id'],
                        'employee_name' => $entry['employee_name'],
                        'employee_code' => $entry['employee_code'],
                        'branch_id' => $entry['branch_id'],
                        'branch' => $entry['branch_name'],
                        'department_id' => $entry['department_id'],
                        'department' => $entry['department_name'],
                        'earned_points' => $entry['earned_points'],
                        'total_points' => $entry['total_points'],
                        'score' => $entry['score'],
                    ];
                }
            }
        });

        usort($rows, function ($a, $b) {
            $cmpDate = strcmp((string) ($b['submission_date'] ?? ''), (string) ($a['submission_date'] ?? ''));
            if ($cmpDate !== 0) {
                return $cmpDate;
            }
            $cmpBranch = strcmp((string) $a['branch'], (string) $b['branch']);
            if ($cmpBranch !== 0) {
                return $cmpBranch;
            }
            return strcmp((string) $a['employee_name'], (string) $b['employee_name']);
        });

        return $rows;
    }

    /**
     * Get the aggregated employee checklist summary for dashboard.
     */
    public function getEmployeeChecklistSummary(array $filters = []): array
    {
        @ini_set('memory_limit', '512M');

        $completionFilter = $filters['completion_status'] ?? 'all';

        $employees = Employee::get(['id', 'first_name', 'last_name', 'employee_code', 'department_id', 'branch_id'])->keyBy('id');
        $branches = Branch::pluck('name', 'id')->toArray();
        $departments = Department::pluck('name', 'id')->toArray();
        $historyByCode = $this->loadEmployeeHistoryByCode();

        $employeeMap = [];

        $this->buildChecklistSubmissionsQuery($filters)->chunkById(50, function ($submissions) use (&$employeeMap, $employees, $branches, $departments, $historyByCode) {
            foreach ($submissions as $sub) {
                $subTimestamp = $sub->created_at ? Carbon::parse($sub->created_at)->getTimestamp() : 0;
                $entries = $this->extractSubmissionEmployeeEntries($sub, $employees, $branches, $departments, $historyByCode);

                foreach ($entries as $entry) {
                    $empId = $entry['employee_id'];
                    if (!isset($employeeMap[$empId])) {
                        $employeeMap[$empId] = [
                            'employee_id' => $empId,
                            'employee_name' => $entry['employee_name'],
                            'employee_code' => $entry['employee_code'],
                            'branch_id' => $entry['branch_id'],
                            'branch_name' => $entry['branch_name'],
                            'department_id' => $entry['department_id'],
                            'department_name' => $entry['department_name'],
                            'last_branch_at' => $entry['branch_id'] ? $subTimestamp : -1,
                            'last_dept_at' => $entry['department_id'] ? $subTimestamp : -1,
                            'type_1_total' => 0,
                            'type_1_passed' => 0,
                            'type_1_count' => 0,
                            'type_1_inspector_total' => 0,
                            'type_1_inspector_passed' => 0,
                            'type_1_inspector_count' => 0,
                            'type_1_qa_total' => 0,
                            'type_1_qa_passed' => 0,
                            'type_1_qa_count' => 0,
                            'type_2_total' => 0,
                            'type_2_passed' => 0,
                            'type_2_count' => 0,
                            'type_2_inspector_total' => 0,
                            'type_2_inspector_passed' => 0,
                            'type_2_inspector_count' => 0,
                            'type_2_qa_total' => 0,
                            'type_2_qa_passed' => 0,
                            'type_2_qa_count' => 0,
                        ];
                    }

                    if ($entry['branch_id'] && ($subTimestamp >= $employeeMap[$empId]['last_branch_at'] || !$employeeMap[$empId]['branch_id'] || $employeeMap[$empId]['branch_name'] === '—')) {
                        $employeeMap[$empId]['branch_id'] = $entry['branch_id'];
                        $employeeMap[$empId]['branch_name'] = $entry['branch_name'];
                        $employeeMap[$empId]['last_branch_at'] = $subTimestamp;
                    }

                    if ($entry['department_id'] && ($subTimestamp >= $employeeMap[$empId]['last_dept_at'] || !$employeeMap[$empId]['department_id'] || $employeeMap[$empId]['department_name'] === '—')) {
                        $employeeMap[$empId]['department_id'] = $entry['department_id'];
                        $employeeMap[$empId]['department_name'] = $entry['department_name'];
                        $employeeMap[$empId]['last_dept_at'] = $subTimestamp;
                    }

                    $prefix = $entry['form_type'] === '1' ? 'type_1' : 'type_2';
                    $role = $entry['is_qa'] ? 'qa' : 'inspector';
                    $totalPts = $entry['total_points'];
                    $earnedPts = $entry['earned_points'];

                    $employeeMap[$empId]["{$prefix}_total"] += $totalPts;
                    $employeeMap[$empId]["{$prefix}_passed"] += $earnedPts;
                    $employeeMap[$empId]["{$prefix}_count"]++;

                    $employeeMap[$empId]["{$prefix}_{$role}_total"] += $totalPts;
                    $employeeMap[$empId]["{$prefix}_{$role}_passed"] += $earnedPts;
                    $employeeMap[$empId]["{$prefix}_{$role}_count"]++;
                }
            }
        });

        $rows = [];
        $totalScore1Sum = 0;
        $totalScore1Count = 0;
        $totalScore2Sum = 0;
        $totalScore2Count = 0;
        $totalScore1InspectorSum = 0;
        $totalScore1InspectorCount = 0;
        $totalScore1QaSum = 0;
        $totalScore1QaCount = 0;
        $totalScore2InspectorSum = 0;
        $totalScore2InspectorCount = 0;
        $totalScore2QaSum = 0;
        $totalScore2QaCount = 0;
        $totalAvgInspectorSum = 0;
        $totalAvgInspectorCount = 0;
        $totalAvgQaSum = 0;
        $totalAvgQaCount = 0;
        $bothCompletedCount = 0;

        foreach ($employeeMap as $empId => $data) {
            $hasType1 = ($data['type_1_total'] > 0);
            $hasType2 = ($data['type_2_total'] > 0);

            $score1 = $hasType1 ? round(($data['type_1_passed'] / $data['type_1_total']) * 100, 1) : null;
            $score2 = $hasType2 ? round(($data['type_2_passed'] / $data['type_2_total']) * 100, 1) : null;

            $hasType1Inspector = ($data['type_1_inspector_total'] > 0);
            $score1Inspector = $hasType1Inspector ? round(($data['type_1_inspector_passed'] / $data['type_1_inspector_total']) * 100, 1) : null;

            $hasType1Qa = ($data['type_1_qa_total'] > 0);
            $score1Qa = $hasType1Qa ? round(($data['type_1_qa_passed'] / $data['type_1_qa_total']) * 100, 1) : null;

            $hasType2Inspector = ($data['type_2_inspector_total'] > 0);
            $score2Inspector = $hasType2Inspector ? round(($data['type_2_inspector_passed'] / $data['type_2_inspector_total']) * 100, 1) : null;

            $hasType2Qa = ($data['type_2_qa_total'] > 0);
            $score2Qa = $hasType2Qa ? round(($data['type_2_qa_passed'] / $data['type_2_qa_total']) * 100, 1) : null;

            // Inspector average across form types
            $avgInspector = null;
            if ($score1Inspector !== null && $score2Inspector !== null) {
                $avgInspector = round(($score1Inspector + $score2Inspector) / 2, 1);
            } elseif ($score1Inspector !== null) {
                $avgInspector = $score1Inspector;
            } elseif ($score2Inspector !== null) {
                $avgInspector = $score2Inspector;
            }

            // QA average across form types
            $avgQa = null;
            if ($score1Qa !== null && $score2Qa !== null) {
                $avgQa = round(($score1Qa + $score2Qa) / 2, 1);
            } elseif ($score1Qa !== null) {
                $avgQa = $score1Qa;
            } elseif ($score2Qa !== null) {
                $avgQa = $score2Qa;
            }

            // Overall average across form types
            $avg = null;
            if ($score1 !== null && $score2 !== null) {
                $avg = round(($score1 + $score2) / 2, 1);
            } elseif ($score1 !== null) {
                $avg = $score1;
            } elseif ($score2 !== null) {
                $avg = $score2;
            }

            // Apply completion status filter
            if (($completionFilter === 'complete' || $completionFilter === 'both') && (!$hasType1 || !$hasType2)) {
                continue;
            }
            if ($completionFilter === 'partial' && ($hasType1 && $hasType2)) {
                continue;
            }
            if ($completionFilter === 'type_1_only' && (!$hasType1 || $hasType2)) {
                continue;
            }
            if ($completionFilter === 'type_2_only' && ($hasType1 || !$hasType2)) {
                continue;
            }

            // Apply branch, department, and search filters
            if (!$this->matchesChecklistFilters($data, $filters)) {
                continue;
            }

            if ($score1 !== null && $score2 !== null) {
                $bothCompletedCount++;
            }

            if ($score1 !== null) {
                $totalScore1Sum += $score1;
                $totalScore1Count++;
            }

            if ($score2 !== null) {
                $totalScore2Sum += $score2;
                $totalScore2Count++;
            }

            if ($score1Inspector !== null) {
                $totalScore1InspectorSum += $score1Inspector;
                $totalScore1InspectorCount++;
            }

            if ($score1Qa !== null) {
                $totalScore1QaSum += $score1Qa;
                $totalScore1QaCount++;
            }

            if ($score2Inspector !== null) {
                $totalScore2InspectorSum += $score2Inspector;
                $totalScore2InspectorCount++;
            }

            if ($score2Qa !== null) {
                $totalScore2QaSum += $score2Qa;
                $totalScore2QaCount++;
            }

            if ($avgInspector !== null) {
                $totalAvgInspectorSum += $avgInspector;
                $totalAvgInspectorCount++;
            }

            if ($avgQa !== null) {
                $totalAvgQaSum += $avgQa;
                $totalAvgQaCount++;
            }

            $rows[] = [
                'employee_id' => $empId,
                'employee_name' => $data['employee_name'],
                'employee_code' => $data['employee_code'],
                'branch_id' => $data['branch_id'],
                'branch' => $data['branch_name'],
                'department_id' => $data['department_id'] ?? null,
                'department' => $data['department_name'] ?? '—',
                'score_type_1' => $score1,
                'score_type_2' => $score2,
                'avg_score' => $avg,
                'score_type_1_inspector' => $score1Inspector,
                'score_type_1_qa' => $score1Qa,
                'score_type_2_inspector' => $score2Inspector,
                'score_type_2_qa' => $score2Qa,
                'avg_inspector' => $avgInspector,
                'avg_qa' => $avgQa,
                'type_1_count' => $data['type_1_count'],
                'type_2_count' => $data['type_2_count'],
                'type_1_inspector_count' => $data['type_1_inspector_count'],
                'type_1_qa_count' => $data['type_1_qa_count'],
                'type_2_inspector_count' => $data['type_2_inspector_count'],
                'type_2_qa_count' => $data['type_2_qa_count'],
            ];
        }

        // Sort by Branch name, then Employee name by default
        usort($rows, function ($a, $b) {
            $cmpBranch = strcmp($a['branch'], $b['branch']);
            if ($cmpBranch !== 0) {
                return $cmpBranch;
            }
            return strcmp($a['employee_name'], $b['employee_name']);
        });

        $metrics = [
            'total_employees' => count($rows),
            'both_completed_count' => $bothCompletedCount,
            'avg_type_1' => $totalScore1Count > 0 ? round($totalScore1Sum / $totalScore1Count, 1) : null,
            'avg_type_2' => $totalScore2Count > 0 ? round($totalScore2Sum / $totalScore2Count, 1) : null,
            'overall_avg' => ($totalScore1Count + $totalScore2Count) > 0
                ? round(($totalScore1Sum + $totalScore2Sum) / ($totalScore1Count + $totalScore2Count), 1)
                : null,
            'avg_type_1_inspector' => $totalScore1InspectorCount > 0 ? round($totalScore1InspectorSum / $totalScore1InspectorCount, 1) : null,
            'avg_type_1_qa' => $totalScore1QaCount > 0 ? round($totalScore1QaSum / $totalScore1QaCount, 1) : null,
            'avg_type_2_inspector' => $totalScore2InspectorCount > 0 ? round($totalScore2InspectorSum / $totalScore2InspectorCount, 1) : null,
            'avg_type_2_qa' => $totalScore2QaCount > 0 ? round($totalScore2QaSum / $totalScore2QaCount, 1) : null,
            'avg_inspector' => $totalAvgInspectorCount > 0 ? round($totalAvgInspectorSum / $totalAvgInspectorCount, 1) : null,
            'avg_qa' => $totalAvgQaCount > 0 ? round($totalAvgQaSum / $totalAvgQaCount, 1) : null,
        ];

        return [
            'rows' => $rows,
            'metrics' => $metrics,
        ];
    }
}
