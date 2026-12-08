<?php

namespace App\Services\Training;

use App\Models\Training\EvaluationResultOverride;
use App\Models\Training\TdKpiAssignment;

class EvaluationAssignmentSync
{
    /**
     * One assignment row per module chosen on Evaluation Results.
     * Shared schedule fields are copied so rows that arrived together stay aligned.
     * Assessment rows already generated for a module are left in place.
     *
     * @param  list<int>  $moduleIds
     */
    public function sync(EvaluationResultOverride $override, array $moduleIds): void
    {
        $moduleIds = array_values(array_unique(array_map('intval', $moduleIds)));

        $existing = TdKpiAssignment::query()
            ->where('evaluation_result_override_id', $override->id)
            ->orderBy('id')
            ->get();

        $shared = $this->sharedSchedule($existing);
        $employee = $override->employee()->first(['id', 'branch_id', 'department_id']);
        $keptIds = [];

        foreach ($moduleIds as $moduleId) {
            $matches = $existing->filter(
                fn (TdKpiAssignment $assignment) => (int) $assignment->assigned_training_content_id === $moduleId
            );

            if ($matches->isNotEmpty()) {
                foreach ($matches as $assignment) {
                    $assignment->update([
                        'content_from_evaluation' => true,
                        'training_type_id' => $override->training_type_id,
                    ]);
                    $keptIds[] = $assignment->id;
                }

                continue;
            }

            $created = TdKpiAssignment::create([
                'evaluation_result_override_id' => $override->id,
                'employee_id' => $override->employee_id,
                'fiscal_year_id' => $override->fiscal_year_id,
                'fiscal_month_id' => $override->fiscal_month_id,
                'branch_id' => $employee?->branch_id,
                'department_id' => $employee?->department_id,
                'training_type_id' => $override->training_type_id,
                'assigned_training_content_id' => $moduleId,
                'content_from_evaluation' => true,
                'proposed_training_start_at' => $shared['proposed_training_start_at'],
                'proposed_training_end_at' => $shared['proposed_training_end_at'],
                'actual_training_start_at' => $shared['actual_training_start_at'],
                'actual_training_end_at' => $shared['actual_training_end_at'],
                'is_training_held' => $shared['is_training_held'],
                'attendance' => $shared['attendance'],
                'assigned_by' => auth()->id(),
            ]);
            $keptIds[] = $created->id;
        }

        $existing
            ->filter(function (TdKpiAssignment $assignment) use ($keptIds) {
                return ! in_array($assignment->id, $keptIds, true)
                    && ! $assignment->isSubmitted()
                    && $assignment->assessment_id === null;
            })
            ->each(function (TdKpiAssignment $assignment) use ($moduleIds) {
                $contentId = (int) ($assignment->assigned_training_content_id ?? 0);
                $stillSelected = $contentId > 0 && in_array($contentId, $moduleIds, true);
                if (! $stillSelected) {
                    $assignment->delete();
                }
            });
    }

    /**
     * @param  \Illuminate\Support\Collection<int, TdKpiAssignment>  $existing
     * @return array{
     *     proposed_training_start_at: mixed,
     *     proposed_training_end_at: mixed,
     *     actual_training_start_at: mixed,
     *     actual_training_end_at: mixed,
     *     is_training_held: bool,
     *     attendance: bool
     * }
     */
    private function sharedSchedule($existing): array
    {
        $source = $existing->first(
            fn (TdKpiAssignment $assignment) => $assignment->proposed_training_start_at !== null
        ) ?? $existing->first();

        return [
            'proposed_training_start_at' => $source?->proposed_training_start_at,
            'proposed_training_end_at' => $source?->proposed_training_end_at,
            'actual_training_start_at' => $source?->actual_training_start_at,
            'actual_training_end_at' => $source?->actual_training_end_at,
            'is_training_held' => (bool) ($source?->is_training_held ?? false),
            'attendance' => (bool) ($source?->attendance ?? false),
        ];
    }
};
