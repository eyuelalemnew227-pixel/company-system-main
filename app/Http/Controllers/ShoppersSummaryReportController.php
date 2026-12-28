<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Employee;
use App\Models\FiscalMonth;
use App\Models\FiscalYear;
use App\Models\Form;
use App\Models\FormSubmission;
use App\Services\ChecklistScoringService;
use App\Services\SimpleXlsxWriter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;

class ShoppersSummaryReportController extends Controller
{
    protected ChecklistScoringService $scoringService;

    public function __construct(ChecklistScoringService $scoringService)
    {
        $this->scoringService = $scoringService;
    }

    protected function resolveFilters(Request $request): array
    {
        $hasDateParams = $request->exists('start_date') || $request->exists('end_date');
        $defaultStart = '';
        $defaultEnd = '';

        if (!$hasDateParams) {
            $fiscalMonths = Cache::remember('dashboard_fiscal_months', 3600, function () {
                return FiscalMonth::select('id', 'fiscal_year_id', 'name', 'gregorian_start_date', 'gregorian_end_date')
                    ->orderBy('gregorian_start_date', 'asc')
                    ->get();
            });

            $now = Carbon::now();
            $currentMonth = $fiscalMonths->first(function ($m) use ($now) {
                return $m->gregorian_start_date && $m->gregorian_end_date
                    && $now->between(Carbon::parse($m->gregorian_start_date)->startOfDay(), Carbon::parse($m->gregorian_end_date)->endOfDay());
            });

            if ($currentMonth) {
                $defaultStart = Carbon::parse($currentMonth->gregorian_start_date)->toDateString();
                $defaultEnd = Carbon::parse($currentMonth->gregorian_end_date)->toDateString();
            } else {
                $defaultStart = $now->copy()->startOfMonth()->toDateString();
                $defaultEnd = $now->copy()->endOfMonth()->toDateString();
            }
        }

        return [
            'branch_id' => $request->input('branch_id', 'all'),
            'search' => $request->input('search', ''),
            'start_date' => (string) ($request->input('start_date', $defaultStart) ?? ''),
            'end_date' => (string) ($request->input('end_date', $defaultEnd) ?? ''),
        ];
    }

    public function index(Request $request)
    {
        @ini_set('memory_limit', '512M');

        $branches = Cache::remember('dashboard_branches', 3600, function () {
            return Branch::where('is_sales_generating', 1)
                ->orWhereNull('is_sales_generating')
                ->select('id', 'name')
                ->orderBy('name')
                ->get();
        });

        $filters = $this->resolveFilters($request);
        $reportData = $this->buildShoppersSummaryData($filters);

        return Inertia::render('reports/shoppers-summary', [
            'rows' => $reportData['rows'],
            'metrics' => $reportData['metrics'],
            'topMissedQuestions' => $reportData['top_missed_questions'],
            'topAnsweredQuestions' => $reportData['top_answered_questions'],
            'allServiceQuestions' => $reportData['all_service_questions'],
            'branchVisits' => $reportData['branch_visits'],
            'topBranches' => $reportData['top_branches'],
            'bottomBranches' => $reportData['bottom_branches'],
            'dailyTrend' => $reportData['daily_trend'],
            'prevFiscalMonthName' => $reportData['prev_fiscal_month_name'] ?? null,
            'filters' => $filters,
            'branches' => $branches,
        ]);
    }

    /**
     * Return Shoppers Summary report data as JSON (unpaginated) or CSV.
     * GET /api/reports/shoppers-summary
     */
    public function api(Request $request)
    {
        @ini_set('memory_limit', '512M');

        $level = strtolower((string) $request->input('level', 'submissions'));

        $startDate = (string) ($request->input('start_date', '') ?? '');
        $endDate = (string) ($request->input('end_date', '') ?? '');
        $period = strtolower((string) $request->input('period', ''));
        $fiscalYearId = (string) $request->input('fiscal_year_id', $period === 'current' ? 'current' : 'all');
        $fiscalMonthId = (string) $request->input('fiscal_month_id', $period === 'current' ? 'current' : 'all');

        if ($startDate === '' && $endDate === '') {
            $now = Carbon::now();
            if ($fiscalMonthId === 'current') {
                $month = FiscalMonth::all()->first(fn ($m) => $m->gregorian_start_date && $m->gregorian_end_date
                    && $now->between(Carbon::parse($m->gregorian_start_date)->startOfDay(), Carbon::parse($m->gregorian_end_date)->endOfDay()));
                if ($month) {
                    $fiscalMonthId = (string) $month->id;
                    $startDate = Carbon::parse($month->gregorian_start_date)->toDateString();
                    $endDate = Carbon::parse($month->gregorian_end_date)->toDateString();
                } else {
                    $startDate = $now->copy()->startOfMonth()->toDateString();
                    $endDate = $now->copy()->endOfMonth()->toDateString();
                }
            } elseif ($fiscalMonthId !== '' && $fiscalMonthId !== 'all') {
                $month = FiscalMonth::find($fiscalMonthId);
                if ($month && $month->gregorian_start_date && $month->gregorian_end_date) {
                    $startDate = Carbon::parse($month->gregorian_start_date)->toDateString();
                    $endDate = Carbon::parse($month->gregorian_end_date)->toDateString();
                }
            } elseif ($fiscalYearId === 'current') {
                $year = FiscalYear::all()->first(fn ($y) => $y->gregorian_start_date && $y->gregorian_end_date
                    && $now->between(Carbon::parse($y->gregorian_start_date)->startOfDay(), Carbon::parse($y->gregorian_end_date)->endOfDay()));
                if ($year) {
                    $fiscalYearId = (string) $year->id;
                    $startDate = Carbon::parse($year->gregorian_start_date)->toDateString();
                    $endDate = Carbon::parse($year->gregorian_end_date)->toDateString();
                }
            } elseif ($fiscalYearId !== '' && $fiscalYearId !== 'all') {
                $year = FiscalYear::find($fiscalYearId);
                if ($year && $year->gregorian_start_date && $year->gregorian_end_date) {
                    $startDate = Carbon::parse($year->gregorian_start_date)->toDateString();
                    $endDate = Carbon::parse($year->gregorian_end_date)->toDateString();
                }
            }
        }

        if (strtolower((string) $request->query('format', 'json')) === 'csv') {
            $request->merge([
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]);
            return in_array($level, ['branch', 'branches'], true)
                ? $this->exportBranches($request)
                : $this->export($request);
        }

        $filters = [
            'fiscal_year_id' => $fiscalYearId,
            'fiscal_month_id' => $fiscalMonthId,
            'branch_id' => (string) $request->input('branch_id', 'all'),
            'search' => (string) $request->input('search', ''),
            'start_date' => $startDate,
            'end_date' => $endDate,
        ];

        $ver = Cache::get('checklist_summary_ver', 3);
        $cacheKey = "shoppers_summary_api_v1_{$ver}_" . md5(json_encode($filters));

        $reportData = Cache::remember($cacheKey, 300, function () use ($filters) {
            return $this->buildShoppersSummaryData($filters);
        });

        if (in_array($level, ['full', 'summary', 'all'], true)) {
            if ($request->boolean('raw') || $request->boolean('flat')) {
                return response()->json($reportData);
            }

            return response()->json([
                'status' => 'success',
                'level' => 'summary',
                'filters' => $filters,
                'metrics' => $reportData['metrics'],
                'prev_fiscal_month_name' => $reportData['prev_fiscal_month_name'] ?? null,
                'data' => $reportData,
            ]);
        }

        $managers = [];
        if (in_array($level, ['manager', 'managers'], true)) {
            foreach ($reportData['branch_visits'] as $b) {
                foreach ($b['managers'] ?? [] as $m) {
                    $managers[] = [
                        'branch_id' => $b['branch_id'] ?? null,
                        'branch_name' => $b['branch_name'] ?? '—',
                        'manager_name' => $m['manager_name'] ?? '—',
                        'visits' => $m['visits'] ?? 0,
                        'avg_score' => $m['avg_score'] ?? null,
                        'prev_score' => $m['prev_score'] ?? null,
                        'change' => $m['change'] ?? null,
                        'last_visit' => $m['last_visit'] ?? '—',
                    ];
                }
            }
        }

        $normalizedLevel = match ($level) {
            'branch', 'branches' => 'branch',
            'manager', 'managers' => 'manager',
            'daily', 'trend' => 'daily',
            'questions', 'missed' => 'questions',
            default => 'submissions',
        };

        $data = match ($normalizedLevel) {
            'branch' => $reportData['branch_visits'],
            'manager' => $managers,
            'daily' => $reportData['daily_trend'],
            'questions' => $reportData['top_missed_questions'],
            default => $reportData['rows'],
        };

        if ($request->boolean('raw') || $request->boolean('flat')) {
            return response()->json($data);
        }

        $response = [
            'status' => 'success',
            'level' => $normalizedLevel,
            'count' => count($data),
            'filters' => $filters,
            'metrics' => $reportData['metrics'],
            'data' => $data,
        ];

        if ($normalizedLevel === 'questions') {
            $response['top_answered_questions'] = $reportData['top_answered_questions'];
        } elseif ($normalizedLevel === 'submissions') {
            $response['branch_summary'] = $reportData['branch_visits'];
        }

        return response()->json($response);
    }

    public function export(Request $request)
    {
        @ini_set('memory_limit', '512M');

        $filters = $this->resolveFilters($request);

        $reportData = $this->buildShoppersSummaryData($filters);
        $rows = $reportData['rows'];
        $timestamp = date('Y_m_d_His');
        $filename = "Shoppers_Checklist_Summary_{$timestamp}.csv";

        return response()->stream(function () use ($rows) {
            $file = fopen('php://output', 'w');
            fputs($file, "\xEF\xBB\xBF"); // UTF-8 BOM
            fputcsv($file, [
                'Branch Name',
                'Waiter Name (ያስተናጋጅ ስም ከነአባት)',
                'Branch Manager (በዕለቱ የነበረው ኃላፊ ስም)',
                'Inspector Name (Submitted By)',
                'Bad Response (Questions with incorrect answers)',
                'Score (Total Point)',
            ]);

            foreach ($rows as $row) {
                $waiterText = $row['waiter_name'];
                if (!empty($row['waiter_code'])) {
                    $waiterText .= "\n" . $row['waiter_code'];
                }

                $inspectorText = $row['inspector_name'];
                if (!empty($row['date'])) {
                    $inspectorText .= "\n" . $row['date'];
                }

                $badCount = count($row['bad_responses']);
                if ($badCount === 0) {
                    $badText = 'None (All Correct Responses)';
                } else {
                    $headerLine = $badCount . ' incorrect ' . ($badCount === 1 ? 'item' : 'items');
                    $bulletLines = array_map(fn ($b) => '• ' . $b['question'], $row['bad_responses']);
                    $badText = $headerLine . "\n" . implode("\n", $bulletLines);
                }

                $scoreText = $row['score'] !== null ? $row['score'] . '%' : '—';
                if ($row['earned_points'] !== null && $row['total_points'] !== null) {
                    $scoreText .= "\n" . $row['earned_points'] . ' / ' . $row['total_points'] . ' pts';
                }

                fputcsv($file, [
                    $row['branch_name'],
                    $waiterText,
                    $row['manager_name'],
                    $inspectorText,
                    $badText,
                    $scoreText,
                ]);
            }

            fclose($file);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ]);
    }

    public function exportBranches(Request $request)
    {
        @ini_set('memory_limit', '512M');

        $filters = $this->resolveFilters($request);
        $reportData = $this->buildShoppersSummaryData($filters);
        $branchesList = $reportData['branch_visits'];

        $tableSearch = mb_strtolower(trim((string) $request->input('table_search', '')));
        if ($tableSearch !== '') {
            $branchesList = array_values(array_filter($branchesList, function ($b) use ($tableSearch) {
                if (str_contains(mb_strtolower($b['branch_name'] ?? ''), $tableSearch)) {
                    return true;
                }
                foreach ($b['managers'] ?? [] as $m) {
                    if (str_contains(mb_strtolower($m['manager_name'] ?? ''), $tableSearch)) {
                        return true;
                    }
                }
                return false;
            }));
        }

        $sortField = $request->input('sort_field', 'visits');
        $sortDir = strtolower((string) $request->input('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        usort($branchesList, function ($a, $b) use ($sortField, $sortDir) {
            if ($sortField === 'branch_name') {
                $cmp = strcmp((string) ($a['branch_name'] ?? ''), (string) ($b['branch_name'] ?? ''));
                return $sortDir === 'asc' ? $cmp : -$cmp;
            }
            if ($sortField === 'manager_count') {
                $lenA = count($a['managers'] ?? []);
                $lenB = count($b['managers'] ?? []);
                return $sortDir === 'asc' ? ($lenA <=> $lenB) : ($lenB <=> $lenA);
            }

            $valA = $a[$sortField] ?? null;
            $valB = $b[$sortField] ?? null;

            if ($valA === null) {
                $valA = $sortDir === 'asc' ? 999999 : -999999;
            }
            if ($valB === null) {
                $valB = $sortDir === 'asc' ? 999999 : -999999;
            }

            if ($valA === $valB) {
                return 0;
            }
            $cmp = $valA < $valB ? -1 : 1;
            return $sortDir === 'asc' ? $cmp : -$cmp;
        });

        $expandMode = $request->input('expand_mode', 'none');
        $expandedBranches = (array) $request->input('expanded_branches', []);

        $formatChange = function ($change): string {
            if ($change === null) {
                return '—';
            }
            if ($change > 0) {
                return '▲ ' . abs($change) . '%';
            }
            if ($change < 0) {
                return '▼ ' . abs($change) . '%';
            }
            return '0%';
        };

        $prevMonthLabel = !empty($reportData['prev_fiscal_month_name']) ? ' (' . $reportData['prev_fiscal_month_name'] . ')' : '';

        $headers = [
            'Branch',
            'Branch Manager (በዕለቱ የነበረው ኃላፊ ስም)',
            '% Score',
            'Previous Month Score' . $prevMonthLabel,
            'Change from PM' . ($prevMonthLabel ? ' (vs ' . $reportData['prev_fiscal_month_name'] . ')' : ''),
            '# Visit',
            'Last Visit',
        ];

        $excelRows = [];
        foreach ($branchesList as $branch) {
            $managers = $branch['managers'] ?? [];
            $mCount = count($managers);

            $excelRows[] = [
                $branch['branch_name'],
                $mCount . ' ' . ($mCount === 1 ? 'manager / shift leader' : 'managers / shift leaders'),
                $branch['avg_score'] !== null ? $branch['avg_score'] . '%' : '—',
                $branch['prev_score'] !== null ? $branch['prev_score'] . '%' : '—',
                $formatChange($branch['change'] ?? null),
                $branch['visits'],
                $branch['last_visit'] ?? '—',
            ];

            $isExpanded = $expandMode === 'all'
                || ($expandMode === 'custom' && in_array($branch['branch_name'], $expandedBranches, true));

            if ($isExpanded) {
                foreach ($managers as $mgr) {
                    $excelRows[] = [
                        '  ↳ ' . $branch['branch_name'],
                        $mgr['manager_name'],
                        $mgr['avg_score'] !== null ? $mgr['avg_score'] . '%' : '—',
                        $mgr['prev_score'] !== null ? $mgr['prev_score'] . '%' : '—',
                        $formatChange($mgr['change'] ?? null),
                        $mgr['visits'],
                        $mgr['last_visit'] ?? '—',
                    ];
                }
            }
        }

        $timestamp = date('Y_m_d_His');
        $filename = "Visited_Branches_Performance_{$timestamp}.xlsx";

        return (new SimpleXlsxWriter())->download($filename, $headers, $excelRows, 'Visited Branches');
    }

    protected function buildShoppersSummaryData(array $filters): array
    {
        // Identify Shopper form IDs (Form 7: ሾፕርስ ኢንስፔክተር ቼክሊስት, and any form with 'ሾፕርስ' / 'Shopper')
        $shopperFormIds = Form::where('id', 7)
            ->orWhere('title', 'like', '%ሾፕርስ%')
            ->orWhere('title', 'like', '%Shopper%')
            ->pluck('id')
            ->toArray();

        if (empty($shopperFormIds)) {
            $shopperFormIds = [7];
        }

        $query = FormSubmission::query()->whereHas('formVersion', fn($q) => $q->whereIn('form_id', $shopperFormIds));

        // Gregorian date range filtering
        $startDate = !empty($filters['start_date']) ? $filters['start_date'] : null;
        $endDate = !empty($filters['end_date']) ? $filters['end_date'] : null;

        if ($startDate && $endDate) {
            try {
                $query->whereBetween('created_at', [
                    Carbon::parse($startDate)->startOfDay(),
                    Carbon::parse($endDate)->endOfDay(),
                ]);
            } catch (\Exception $e) {
            }
        } elseif ($startDate) {
            try {
                $query->where('created_at', '>=', Carbon::parse($startDate)->startOfDay());
            } catch (\Exception $e) {
            }
        } elseif ($endDate) {
            try {
                $query->where('created_at', '<=', Carbon::parse($endDate)->endOfDay());
            } catch (\Exception $e) {
            }
        }

        $submissions = $query->with([
            'user:id,name',
            'formVersion.form:id,title,form_type',
            'formVersion.sections.questions.inputType',
            'formVersion.sections.questions.choices',
            'answers.question.inputType',
            'answers.question.choices',
            'answers.question.section',
        ])
            ->latest('created_at')
            ->get();

        $employees = Employee::all()->keyBy('id');
        $branches = Branch::pluck('name', 'id')->toArray();

        $branchFilter = ($filters['branch_id'] ?? 'all') !== 'all' ? (int) $filters['branch_id'] : null;
        $search = mb_strtolower(trim($filters['search'] ?? ''));

        $rows = [];
        $missedQuestionsCounter = [];
        $allServiceQuestionsCounter = [];
        $answeredQuestionsCounter = [];
        $totalScores = [];

        foreach ($submissions as $sub) {
            // 1. Branch Name
            $branchId = null;
            $branchName = '—';
            $branchAns = $sub->answers->first(fn($a) => ($a->question?->inputType?->type_identifier ?? '') === 'branch_lookup');
            if ($branchAns && is_numeric($branchAns->value_text)) {
                $branchId = (int) $branchAns->value_text;
                $branchName = $branches[$branchId] ?? "Branch #{$branchId}";
            }

            if ($branchFilter && $branchId !== $branchFilter) {
                continue;
            }

            // 2. Waiter Name (ያስተናጋጅ ስም ከነአባት)
            $waiterId = null;
            $waiterName = '—';
            $waiterCode = null;
            $waiterAns = $sub->answers->first(
                fn($a) =>
                    str_contains($a->question?->label ?? '', 'ያስተናጋጅ ስም')
            );
            if ($waiterAns && is_numeric($waiterAns->value_text) && isset($employees[(int) $waiterAns->value_text])) {
                $w = $employees[(int) $waiterAns->value_text];
                $waiterId = $w->id;
                $waiterName = trim($w->first_name . ' ' . $w->last_name);
                $waiterCode = $w->employee_code;
            }

            // 3. Branch Manager Name (በዕለቱ የነበረው ኃላፊ ስም)
            $managerName = $this->extractManagerName($sub, $employees);

            // 4. Inspector Name (Submitted by)
            $inspectorName = $sub->user ? $sub->user->name : "Inspector #{$sub->user_id}";

            // Search filter (evaluate before aggregating scores and question stats)
            if ($search !== '') {
                $haystack = mb_strtolower("{$branchName} {$waiterName} {$waiterCode} {$managerName} {$inspectorName}");
                if (!str_contains($haystack, $search)) {
                    continue;
                }
            }

            // Calculate Score
            $scoredSub = clone $sub;
            $this->scoringService->calculateEmployeeScores($scoredSub, $employees);
            $this->scoringService->attachLookupSubjectScore($scoredSub, $employees);

            $empScore = $scoredSub->employee_scores[0] ?? null;
            $score = $empScore ? $empScore['percentage'] : $scoredSub->calculated_score;
            $earnedPoints = $empScore['earned_points'] ?? null;
            $totalPoints = $empScore['total_points'] ?? null;

            if ($score !== null) {
                $totalScores[] = $score;
            }

            // 5. Bad Responses (Incorrectly answered questions)
            $badResponses = [];
            foreach ($sub->answers as $ans) {
                $q = $ans->question;
                if (!$q) {
                    continue;
                }
                $t = $q->inputType?->type_identifier;
                if (in_array($t, ['branch_lookup', 'employee_lookup', 'signature', 'geolocation', 'text'])) {
                    continue;
                }

                $qLabel = trim((string) $q->label);
                if ($qLabel !== '' && !isset($allServiceQuestionsCounter[$qLabel])) {
                    $allServiceQuestionsCounter[$qLabel] = 0;
                }

                $val = trim((string) ($ans->value_text ?? ''));
                $answerLabel = $val !== '' ? $val : ($ans->value_boolean !== null ? ($ans->value_boolean ? 'አዎ' : 'አይ') : '');
                $isBad = false;

                $choice = null;
                if ($q->choices && $q->choices->isNotEmpty()) {
                    if (is_numeric($val)) {
                        $choice = $q->choices->firstWhere('id', (int) $val);
                    }
                    if (!$choice) {
                        $choice = $q->choices->first(fn($c) => (string) $c->value === $val || (string) $c->label === $val);
                    }
                    if ($choice) {
                        $answerLabel = $choice->label;
                    }
                }

                if ($ans->value_boolean !== null && ((int) $ans->value_boolean === 0)) {
                    $isBad = true;
                } elseif ($choice && ($choice->value === '0' || $choice->label === 'አይ' || str_starts_with($choice->label, 'አይ '))) {
                    $isBad = true;
                } elseif (in_array($val, ['0', 'አይ', 'ያየ ዲፓርትመንት የለም', '2ደቂቃ በላይ', 'አይ በቃል', 'አይ አላነበበውም', 'አይ አላማከረኝም', 'አይ አላስተዋወቁም', 'አይ አልቀረበም', 'አላለም'], true)) {
                    $isBad = true;
                }

                $hasAnswer = ($val !== '' || $ans->value_boolean !== null);
                if ($isBad) {
                    $badResponses[] = [
                        'question_id' => $q->id,
                        'question' => $qLabel,
                        'answer' => $answerLabel,
                    ];

                    $missedQuestionsCounter[$qLabel] = ($missedQuestionsCounter[$qLabel] ?? 0) + 1;
                    if ($qLabel !== '') {
                        $allServiceQuestionsCounter[$qLabel] = ($allServiceQuestionsCounter[$qLabel] ?? 0) + 1;
                    }
                } elseif ($hasAnswer && $qLabel !== '') {
                    $answeredQuestionsCounter[$qLabel] = ($answeredQuestionsCounter[$qLabel] ?? 0) + 1;
                }
            }

            $rows[] = [
                'id' => $sub->id,
                'date' => $sub->created_at->format('Y-m-d H:i'),
                'raw_date' => $sub->created_at->toIso8601String(),
                'branch_id' => $branchId,
                'branch_name' => $branchName,
                'waiter_id' => $waiterId,
                'waiter_name' => $waiterName,
                'waiter_code' => $waiterCode,
                'manager_name' => $managerName,
                'inspector_name' => $inspectorName,
                'bad_responses' => $badResponses,
                'score' => $score,
                'earned_points' => $earnedPoints,
                'total_points' => $totalPoints,
            ];
        }

        // Top 5 missed questions & Top 5 answered questions
        $totalSubCount = count($rows);
        $topMissed = [];
        $topAnswered = [];

        if (!empty($allServiceQuestionsCounter)) {
            arsort($allServiceQuestionsCounter);
            foreach (array_slice($allServiceQuestionsCounter, 0, 5, true) as $qLabel => $cnt) {
                $topMissed[] = [
                    'question' => $qLabel,
                    'count' => $cnt,
                    'percentage' => $totalSubCount > 0 ? round(($cnt / $totalSubCount) * 100, 1) : 0,
                ];
            }
        }

        if (!empty($answeredQuestionsCounter)) {
            arsort($answeredQuestionsCounter);
            foreach (array_slice($answeredQuestionsCounter, 0, 5, true) as $qLabel => $cnt) {
                $topAnswered[] = [
                    'question' => $qLabel,
                    'count' => $cnt,
                    'percentage' => $totalSubCount > 0 ? round(($cnt / $totalSubCount) * 100, 1) : 0,
                ];
            }
        }

        // Unique evaluated branches and waiters
        $uniqueBranches = count(array_unique(array_filter(array_column($rows, 'branch_name'), fn($b) => $b !== '—')));
        $uniqueWaiters = count(array_unique(array_filter(array_column($rows, 'waiter_name'), fn($w) => $w !== '—')));
        $avgScore = !empty($totalScores) ? round(array_sum($totalScores) / count($totalScores), 1) : null;

        $metrics = [
            'total_submissions' => count($rows),
            'avg_score' => $avgScore,
            'unique_branches' => $uniqueBranches,
            'unique_waiters' => $uniqueWaiters,
        ];

        // Branch visits summary (grouped by branch and manager on duty)
        $branchVisitsMap = [];
        foreach ($rows as $row) {
            $b = $row['branch_name'];
            if ($b === '—') {
                continue;
            }
            if (!isset($branchVisitsMap[$b])) {
                $branchVisitsMap[$b] = [
                    'branch_name' => $b,
                    'branch_id' => $row['branch_id'],
                    'visits' => 0,
                    'scores' => [],
                    'last_visit' => null,
                    'managers' => [],
                ];
            }
            $branchVisitsMap[$b]['visits']++;
            if ($row['score'] !== null) {
                $branchVisitsMap[$b]['scores'][] = $row['score'];
            }

            $visitDate = $row['raw_date'] ?? $row['date'];
            if ($visitDate && (!$branchVisitsMap[$b]['last_visit'] || $visitDate > $branchVisitsMap[$b]['last_visit'])) {
                $branchVisitsMap[$b]['last_visit'] = $visitDate;
            }

            $mName = trim((string) ($row['manager_name'] ?? ''));
            if ($mName === '') {
                $mName = '—';
            }
            if (!isset($branchVisitsMap[$b]['managers'][$mName])) {
                $branchVisitsMap[$b]['managers'][$mName] = [
                    'manager_name' => $mName,
                    'visits' => 0,
                    'scores' => [],
                    'last_visit' => null,
                ];
            }
            $branchVisitsMap[$b]['managers'][$mName]['visits']++;
            if ($row['score'] !== null) {
                $branchVisitsMap[$b]['managers'][$mName]['scores'][] = $row['score'];
            }
            if ($visitDate && (!$branchVisitsMap[$b]['managers'][$mName]['last_visit'] || $visitDate > $branchVisitsMap[$b]['managers'][$mName]['last_visit'])) {
                $branchVisitsMap[$b]['managers'][$mName]['last_visit'] = $visitDate;
            }
        }

        // Previous period branch & manager scores for comparison
        $prevScores = $this->getPreviousPeriodBranchScores($filters, $shopperFormIds, $branches, $employees);
        $prevBranchScores = $prevScores['branch_scores'] ?? [];
        $prevManagerScores = $prevScores['manager_scores'] ?? [];

        $branchVisits = [];
        foreach ($branchVisitsMap as $b => $bData) {
            $currentAvg = !empty($bData['scores']) ? round(array_sum($bData['scores']) / count($bData['scores']), 1) : null;
            $prevScore = $prevBranchScores[$b] ?? null;
            $change = ($currentAvg !== null && $prevScore !== null) ? round($currentAvg - $prevScore, 1) : null;
            $lastVisitFormatted = $bData['last_visit'] ? Carbon::parse($bData['last_visit'])->format('M-d') : '—';

            $managersList = [];
            foreach ($bData['managers'] as $mName => $mData) {
                $mAvg = !empty($mData['scores']) ? round(array_sum($mData['scores']) / count($mData['scores']), 1) : null;
                $mPrev = $prevManagerScores[$b][$mName] ?? null;
                $mChange = ($mAvg !== null && $mPrev !== null) ? round($mAvg - $mPrev, 1) : null;
                $mLastVisit = $mData['last_visit'] ? Carbon::parse($mData['last_visit'])->format('M-d') : '—';

                $managersList[] = [
                    'manager_name' => $mName,
                    'visits' => $mData['visits'],
                    'avg_score' => $mAvg,
                    'prev_score' => $mPrev,
                    'change' => $mChange,
                    'last_visit' => $mLastVisit,
                ];
            }
            usort($managersList, fn($a, $b) => ($b['avg_score'] ?? -1) <=> ($a['avg_score'] ?? -1) ?: $b['visits'] <=> $a['visits'] ?: strcmp($a['manager_name'], $b['manager_name']));

            $branchVisits[] = [
                'branch_name' => $b,
                'branch_id' => $bData['branch_id'],
                'visits' => $bData['visits'],
                'avg_score' => $currentAvg,
                'prev_score' => $prevScore,
                'change' => $change,
                'last_visit' => $lastVisitFormatted,
                'managers' => $managersList,
            ];
        }

        usort($branchVisits, fn($a, $b) => $b['visits'] <=> $a['visits'] ?: ($b['avg_score'] ?? 0) <=> ($a['avg_score'] ?? 0) ?: strcmp($a['branch_name'], $b['branch_name']));

        // Top 10 branches by visits
        $topBranches = array_slice($branchVisits, 0, 10);

        // Least visited branches (Bottom 10)
        $bottomBranchesList = [...$branchVisits];
        usort($bottomBranchesList, fn($a, $b) => $a['visits'] <=> $b['visits'] ?: ($a['avg_score'] ?? 0) <=> ($b['avg_score'] ?? 0) ?: strcmp($a['branch_name'], $b['branch_name']));
        $bottomBranches = array_slice($bottomBranchesList, 0, 10);

        // Daily inspection trend (active days with at least 1 inspection)
        $dailyTrendMap = [];
        foreach ($rows as $row) {
            $rawDate = Carbon::parse($row['raw_date'] ?? $row['date']);
            $dateKey = $rawDate->format('Y-m-d');
            $displayDate = $rawDate->format('M d');
            if (!isset($dailyTrendMap[$dateKey])) {
                $dailyTrendMap[$dateKey] = [
                    'date' => $dateKey,
                    'label' => $displayDate,
                    'visits' => 0,
                    'scores' => [],
                    'branches' => [],
                ];
            }
            $dailyTrendMap[$dateKey]['visits']++;
            if ($row['score'] !== null) {
                $dailyTrendMap[$dateKey]['scores'][] = $row['score'];
            }
            $dailyTrendMap[$dateKey]['branches'][] = [
                'branch_name' => $row['branch_name'] !== '—' ? $row['branch_name'] : 'Unknown Branch',
                'waiter_name' => $row['waiter_name'] !== '—' ? $row['waiter_name'] : null,
                'score' => $row['score'],
            ];
        }
        ksort($dailyTrendMap);
        $dailyTrend = [];
        foreach ($dailyTrendMap as $dKey => $dData) {
            $dailyTrend[] = [
                'date' => $dKey,
                'label' => $dData['label'],
                'visits' => $dData['visits'],
                'avg_score' => !empty($dData['scores']) ? round(array_sum($dData['scores']) / count($dData['scores']), 1) : null,
                'branches' => $dData['branches'],
            ];
        }

        return [
            'rows' => $rows,
            'metrics' => $metrics,
            'top_missed_questions' => $topMissed,
            'top_answered_questions' => $topAnswered,
            'all_service_questions' => array_keys($allServiceQuestionsCounter),
            'branch_visits' => $branchVisits,
            'top_branches' => $topBranches,
            'bottom_branches' => $bottomBranches,
            'daily_trend' => $dailyTrend,
            'prev_fiscal_month_name' => $prevScores['prev_fiscal_month_name'] ?? null,
        ];
    }

    protected function getPreviousPeriodBranchScores(array $filters, array $shopperFormIds, array $branches, $employees): array
    {
        $startDate = !empty($filters['start_date']) ? $filters['start_date'] : null;
        $endDate = !empty($filters['end_date']) ? $filters['end_date'] : null;

        $prevStart = null;
        $prevEnd = null;
        $prevFiscalMonthName = null;

        if ($startDate || $endDate) {
            try {
                $s = $startDate ? Carbon::parse($startDate)->startOfDay() : Carbon::parse($endDate)->startOfDay();
                $e = $endDate ? Carbon::parse($endDate)->endOfDay() : Carbon::parse($startDate)->endOfDay();

                $fiscalMonths = Cache::remember('dashboard_fiscal_months', 3600, function () {
                    return FiscalMonth::select('id', 'fiscal_year_id', 'name', 'gregorian_start_date', 'gregorian_end_date')
                        ->orderBy('gregorian_start_date', 'asc')
                        ->get();
                });

                // Identify the FiscalMonth matching or having the largest day overlap with the selected date range
                $currentFiscalMonth = null;
                $bestOverlap = -1;
                foreach ($fiscalMonths as $fm) {
                    if (!$fm->gregorian_start_date || !$fm->gregorian_end_date) {
                        continue;
                    }
                    $fmStart = Carbon::parse($fm->gregorian_start_date)->startOfDay();
                    $fmEnd = Carbon::parse($fm->gregorian_end_date)->endOfDay();
                    if ($fmStart->gt($e) || $fmEnd->lt($s)) {
                        continue;
                    }
                    $overlapStart = $s->gt($fmStart) ? $s : $fmStart;
                    $overlapEnd = $e->lt($fmEnd) ? $e : $fmEnd;
                    $overlapDays = $overlapStart->diffInDays($overlapEnd) + 1;
                    if ($overlapDays > $bestOverlap) {
                        $bestOverlap = $overlapDays;
                        $currentFiscalMonth = $fm;
                    }
                }

                if ($currentFiscalMonth) {
                    $prevFiscalMonth = FiscalMonth::where('gregorian_end_date', '<', $currentFiscalMonth->gregorian_start_date)
                        ->orderBy('gregorian_end_date', 'desc')
                        ->first();
                    if ($prevFiscalMonth) {
                        $prevStart = Carbon::parse($prevFiscalMonth->gregorian_start_date)->startOfDay();
                        $prevEnd = Carbon::parse($prevFiscalMonth->gregorian_end_date)->endOfDay();
                        $prevFiscalMonthName = $prevFiscalMonth->name;
                    }
                }
            } catch (\Exception $e) {
                return ['branch_scores' => [], 'manager_scores' => [], 'prev_fiscal_month_name' => null];
            }
        }

        if (!$prevStart || !$prevEnd) {
            return ['branch_scores' => [], 'manager_scores' => [], 'prev_fiscal_month_name' => null];
        }

        $prevSubs = FormSubmission::whereHas('formVersion', fn($q) => $q->whereIn('form_id', $shopperFormIds))
            ->whereBetween('created_at', [$prevStart, $prevEnd])
            ->with([
                'answers.question.inputType',
                'answers.question.choices',
                'answers.question.section',
                'formVersion.sections.questions.inputType',
                'formVersion.sections.questions.choices',
            ])
            ->get();

        $scoresByBranch = [];
        $scoresByManager = [];
        foreach ($prevSubs as $sub) {
            $branchAns = $sub->answers->first(fn($a) => ($a->question?->inputType?->type_identifier ?? '') === 'branch_lookup');
            $bId = ($branchAns && is_numeric($branchAns->value_text)) ? (int) $branchAns->value_text : null;
            $bName = $bId ? ($branches[$bId] ?? null) : null;

            if (!$bName) {
                continue;
            }

            $mName = $this->extractManagerName($sub, $employees);

            $scoredSub = clone $sub;
            $this->scoringService->calculateEmployeeScores($scoredSub, $employees);
            $this->scoringService->attachLookupSubjectScore($scoredSub, $employees);
            $empScore = $scoredSub->employee_scores[0] ?? null;
            $score = $empScore ? $empScore['percentage'] : $scoredSub->calculated_score;

            if ($score !== null) {
                $scoresByBranch[$bName][] = $score;
                $scoresByManager[$bName][$mName][] = $score;
            }
        }

        $branchScores = [];
        foreach ($scoresByBranch as $bName => $scores) {
            $branchScores[$bName] = !empty($scores) ? round(array_sum($scores) / count($scores), 1) : null;
        }

        $managerScores = [];
        foreach ($scoresByManager as $bName => $mgrs) {
            foreach ($mgrs as $mName => $scores) {
                $managerScores[$bName][$mName] = !empty($scores) ? round(array_sum($scores) / count($scores), 1) : null;
            }
        }

        return [
            'branch_scores' => $branchScores,
            'manager_scores' => $managerScores,
            'prev_fiscal_month_name' => $prevFiscalMonthName,
        ];
    }

    protected function extractManagerName($sub, $employees): string
    {
        $managerAns = $sub->answers->first(
            fn($a) =>
                str_contains($a->question?->label ?? '', 'ኃላፊ ስም') ||
                str_contains($a->question?->label ?? '', 'የቅርንጫፍ ኃላፊ')
        );

        if ($managerAns && $managerAns->value_text) {
            if (is_numeric($managerAns->value_text) && isset($employees[(int) $managerAns->value_text])) {
                $m = $employees[(int) $managerAns->value_text];
                return trim($m->first_name . ' ' . $m->last_name);
            }

            return trim((string) $managerAns->value_text);
        }

        return '—';
    }
}