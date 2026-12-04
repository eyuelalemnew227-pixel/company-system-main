<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Process;

class DetachedJournalizedExpensePipelineLauncher implements JournalizedExpensePipelineLauncher
{
    public function launch(int $runId): void
    {
        $this->assertReady();

        $logDirectory = storage_path('logs/pipelines');
        if (! is_dir($logDirectory) && ! mkdir($logDirectory, 0755, true) && ! is_dir($logDirectory)) {
            throw new RuntimeException('Could not create the pipeline log directory.');
        }

        $process = Process::fromShellCommandline($this->commandFor($runId));
        $process->setTimeout(15);
        $process->run();

        if (! $process->isSuccessful()) {
            $error = trim($process->getErrorOutput()."\n".$process->getOutput());

            throw new RuntimeException($error !== '' ? $error : 'Could not start the journalized expense pipeline.');
        }
    }

    public function commandFor(int $runId): string
    {
        $this->assertReady();

        $directory = $this->directory();
        $script = $this->scriptName();
        $pipeline = $this->pipelineName();
        $logFile = storage_path('logs/pipelines/journalized-expense-'.$runId.'.log');
        $php = (string) config('expense_budget.journalized_sync.php_binary', PHP_BINARY);
        $artisan = base_path('artisan');

        $inner = 'cd '.escapeshellarg($directory)
            .' && ./'.escapeshellarg($script)
            .' '.escapeshellarg($pipeline)
            .' > '.escapeshellarg($logFile)
            .' 2>&1; status=$?; '
            .escapeshellarg($php).' '.escapeshellarg($artisan)
            .' expense-budget:finish-journalized-sync '.(int) $runId.' "$status" >> '.escapeshellarg($logFile).' 2>&1';

        return 'setsid nohup sh -c '.escapeshellarg($inner).' >/dev/null 2>&1 &';
    }

    private function assertReady(): void
    {
        $directory = $this->directory();
        if ($directory === '' || ! is_dir($directory)) {
            throw new RuntimeException('Set EXPENSE_JOURNAL_PIPELINE_DIR to the cPanel pipeline directory.');
        }

        if (! is_file($directory.DIRECTORY_SEPARATOR.$this->scriptName())) {
            throw new RuntimeException('The journalized expense pipeline script was not found.');
        }
    }

    private function directory(): string
    {
        return rtrim((string) config('expense_budget.journalized_sync.directory', ''), '/\\');
    }

    private function scriptName(): string
    {
        $script = basename((string) config('expense_budget.journalized_sync.script', 'run_pipeline.sh'));
        if (! preg_match('/^[A-Za-z0-9._-]+$/', $script)) {
            throw new RuntimeException('The journalized expense pipeline script name is invalid.');
        }

        return $script;
    }

    private function pipelineName(): string
    {
        $pipeline = (string) config('expense_budget.journalized_sync.pipeline', 'kaldis_cnet_journalized_expense');
        if (! preg_match('/^[A-Za-z0-9._-]+$/', $pipeline)) {
            throw new RuntimeException('The journalized expense pipeline name is invalid.');
        }

        return $pipeline;
    }
}
