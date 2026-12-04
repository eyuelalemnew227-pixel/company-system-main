<?php

namespace App\Services;

use App\Exceptions\JournalizedExpenseSyncInProgressException;
use App\Models\JournalizedExpenseSyncRun;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Throwable;

class ExpenseJournalSync
{
    public function __construct(private readonly JournalizedExpensePipelineLauncher $launcher) {}

    public function start(User $user): JournalizedExpenseSyncRun
    {
        $lock = Cache::lock('journalized-expense-sync', 15);
        if (! $lock->get()) {
            throw new JournalizedExpenseSyncInProgressException;
        }

        try {
            $this->failStaleRuns();

            $running = JournalizedExpenseSyncRun::query()
                ->where('status', JournalizedExpenseSyncRun::STATUS_RUNNING)
                ->exists();

            if ($running) {
                throw new JournalizedExpenseSyncInProgressException;
            }

            $run = JournalizedExpenseSyncRun::query()->create([
                'user_id' => $user->id,
                'pipeline' => (string) config('expense_budget.journalized_sync.pipeline', 'kaldis_cnet_journalized_expense'),
                'status' => JournalizedExpenseSyncRun::STATUS_RUNNING,
                'started_at' => now(),
            ]);

            try {
                $this->launcher->launch($run->id);
            } catch (Throwable $exception) {
                $run->update([
                    'status' => JournalizedExpenseSyncRun::STATUS_FAILED,
                    'finished_at' => now(),
                    'output_excerpt' => $this->excerpt($exception->getMessage()),
                ]);

                throw $exception;
            }

            return $run;
        } finally {
            $lock->release();
        }
    }

    public function finish(int $runId, int $exitCode, ?string $outputExcerpt = null): JournalizedExpenseSyncRun
    {
        $run = JournalizedExpenseSyncRun::query()->findOrFail($runId);
        $run->update([
            'status' => $exitCode === 0
                ? JournalizedExpenseSyncRun::STATUS_SUCCEEDED
                : JournalizedExpenseSyncRun::STATUS_FAILED,
            'exit_code' => $exitCode,
            'finished_at' => now(),
            'output_excerpt' => $this->excerpt($outputExcerpt),
        ]);

        return $run->refresh();
    }

    private function failStaleRuns(): void
    {
        $staleAfterHours = max(1, (int) config('expense_budget.journalized_sync.stale_after_hours', 3));

        JournalizedExpenseSyncRun::query()
            ->where('status', JournalizedExpenseSyncRun::STATUS_RUNNING)
            ->where('started_at', '<', now()->subHours($staleAfterHours))
            ->update([
                'status' => JournalizedExpenseSyncRun::STATUS_FAILED,
                'finished_at' => now(),
                'output_excerpt' => 'Marked failed because the sync did not finish before the time limit.',
                'updated_at' => now(),
            ]);
    }

    private function excerpt(?string $output): ?string
    {
        if ($output === null) {
            return null;
        }

        $output = trim($output);
        if ($output === '') {
            return null;
        }

        if (strlen($output) <= 4000) {
            return $output;
        }

        return substr($output, -4000);
    }
}
