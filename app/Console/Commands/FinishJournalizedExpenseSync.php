<?php

namespace App\Console\Commands;

use App\Services\ExpenseJournalSync;
use Illuminate\Console\Command;

class FinishJournalizedExpenseSync extends Command
{
    protected $signature = 'expense-budget:finish-journalized-sync {runId} {exitCode}';

    protected $description = 'Record the result of a journalized expense pipeline run';

    public function handle(ExpenseJournalSync $sync): int
    {
        $runId = (int) $this->argument('runId');
        $exitCode = (int) $this->argument('exitCode');
        $logFile = storage_path('logs/pipelines/journalized-expense-'.$runId.'.log');
        $excerpt = is_file($logFile) ? $this->tail($logFile) : null;

        $run = $sync->finish($runId, $exitCode, $excerpt);
        $this->info('Journalized expense sync '.$run->id.' marked '.$run->status.'.');

        return self::SUCCESS;
    }

    private function tail(string $path): string
    {
        $contents = (string) file_get_contents($path);
        if (strlen($contents) <= 4000) {
            return $contents;
        }

        return substr($contents, -4000);
    }
}
