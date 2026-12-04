<?php

namespace Tests\Unit;

use App\Exceptions\JournalizedExpenseSyncInProgressException;
use App\Models\JournalizedExpenseSyncRun;
use App\Models\User;
use App\Services\DetachedJournalizedExpensePipelineLauncher;
use App\Services\ExpenseJournalSync;
use App\Services\JournalizedExpensePipelineLauncher;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class ExpenseJournalSyncTest extends TestCase
{
    private RecordingJournalizedExpensePipelineLauncher $launcher;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('journalized_expense_sync_runs');
        Schema::create('journalized_expense_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('pipeline');
            $table->string('status', 20);
            $table->unsignedSmallInteger('exit_code')->nullable();
            $table->text('output_excerpt')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Cache::lock('journalized-expense-sync')->forceRelease();

        $this->launcher = new RecordingJournalizedExpensePipelineLauncher;
        $this->app->instance(JournalizedExpensePipelineLauncher::class, $this->launcher);
    }

    public function test_start_records_a_running_sync_and_launches_the_pipeline(): void
    {
        $run = app(ExpenseJournalSync::class)->start($this->user(7));

        $this->assertSame(JournalizedExpenseSyncRun::STATUS_RUNNING, $run->status);
        $this->assertSame('kaldis_cnet_journalized_expense', $run->pipeline);
        $this->assertSame(7, $run->user_id);
        $this->assertSame([$run->id], $this->launcher->runIds);
    }

    public function test_a_second_start_is_rejected_while_one_is_running(): void
    {
        app(ExpenseJournalSync::class)->start($this->user(7));

        try {
            app(ExpenseJournalSync::class)->start($this->user(8));
            $this->fail('A second sync should be rejected while one is running.');
        } catch (JournalizedExpenseSyncInProgressException) {
            $this->assertCount(1, $this->launcher->runIds);
            $this->assertSame(1, JournalizedExpenseSyncRun::query()->count());
        }
    }

    public function test_a_failed_launch_marks_the_run_failed(): void
    {
        $this->launcher->exception = new RuntimeException('Set EXPENSE_JOURNAL_PIPELINE_DIR to the cPanel pipeline directory.');

        try {
            app(ExpenseJournalSync::class)->start($this->user(7));
            $this->fail('The launch failure should surface to the caller.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Set EXPENSE_JOURNAL_PIPELINE_DIR to the cPanel pipeline directory.', $exception->getMessage());
        }

        $run = JournalizedExpenseSyncRun::query()->first();
        $this->assertNotNull($run);
        $this->assertSame(JournalizedExpenseSyncRun::STATUS_FAILED, $run->status);
        $this->assertSame('Set EXPENSE_JOURNAL_PIPELINE_DIR to the cPanel pipeline directory.', $run->output_excerpt);
    }

    public function test_a_stale_running_sync_does_not_block_a_new_one(): void
    {
        JournalizedExpenseSyncRun::query()->create([
            'user_id' => 3,
            'pipeline' => 'kaldis_cnet_journalized_expense',
            'status' => JournalizedExpenseSyncRun::STATUS_RUNNING,
            'started_at' => now()->subHours(4),
        ]);

        $run = app(ExpenseJournalSync::class)->start($this->user(7));

        $this->assertSame(JournalizedExpenseSyncRun::STATUS_FAILED, JournalizedExpenseSyncRun::query()->find(1)?->status);
        $this->assertSame(JournalizedExpenseSyncRun::STATUS_RUNNING, $run->status);
        $this->assertSame([$run->id], $this->launcher->runIds);
    }

    public function test_finish_records_the_pipeline_exit_code(): void
    {
        $run = JournalizedExpenseSyncRun::query()->create([
            'user_id' => 7,
            'pipeline' => 'kaldis_cnet_journalized_expense',
            'status' => JournalizedExpenseSyncRun::STATUS_RUNNING,
            'started_at' => now(),
        ]);

        $finished = app(ExpenseJournalSync::class)->finish($run->id, 0, 'pipeline ok');

        $this->assertSame(JournalizedExpenseSyncRun::STATUS_SUCCEEDED, $finished->status);
        $this->assertSame(0, $finished->exit_code);
        $this->assertSame('pipeline ok', $finished->output_excerpt);
    }

    public function test_finish_command_marks_a_failed_pipeline(): void
    {
        $run = JournalizedExpenseSyncRun::query()->create([
            'user_id' => 7,
            'pipeline' => 'kaldis_cnet_journalized_expense',
            'status' => JournalizedExpenseSyncRun::STATUS_RUNNING,
            'started_at' => now(),
        ]);

        $logDirectory = storage_path('logs/pipelines');
        if (! is_dir($logDirectory)) {
            mkdir($logDirectory, 0755, true);
        }
        file_put_contents($logDirectory.'/journalized-expense-'.$run->id.'.log', 'pipeline failed');

        $this->artisan('expense-budget:finish-journalized-sync', [
            'runId' => $run->id,
            'exitCode' => 1,
        ])->assertSuccessful();

        $run->refresh();
        $this->assertSame(JournalizedExpenseSyncRun::STATUS_FAILED, $run->status);
        $this->assertSame(1, $run->exit_code);
        $this->assertStringContainsString('pipeline failed', (string) $run->output_excerpt);

        @unlink($logDirectory.'/journalized-expense-'.$run->id.'.log');
    }

    public function test_command_targets_the_journalized_expense_pipeline(): void
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'journal-pipeline-'.uniqid();
        mkdir($directory);
        file_put_contents($directory.DIRECTORY_SEPARATOR.'run_pipeline.sh', "#!/bin/sh\n");

        config([
            'expense_budget.journalized_sync.directory' => $directory,
            'expense_budget.journalized_sync.script' => 'run_pipeline.sh',
            'expense_budget.journalized_sync.pipeline' => 'kaldis_cnet_journalized_expense',
            'expense_budget.journalized_sync.php_binary' => '/usr/bin/php',
        ]);

        $command = app(DetachedJournalizedExpensePipelineLauncher::class)->commandFor(4);

        $this->assertStringContainsString('run_pipeline.sh', $command);
        $this->assertStringContainsString('kaldis_cnet_journalized_expense', $command);
        $this->assertStringContainsString('expense-budget:finish-journalized-sync 4', $command);
        $this->assertStringContainsString('setsid nohup', $command);

        @unlink($directory.DIRECTORY_SEPARATOR.'run_pipeline.sh');
        @rmdir($directory);
    }

    private function user(int $id): User
    {
        $user = new User;
        $user->id = $id;

        return $user;
    }
}

class RecordingJournalizedExpensePipelineLauncher implements JournalizedExpensePipelineLauncher
{
    /** @var array<int, int> */
    public array $runIds = [];

    public ?RuntimeException $exception = null;

    public function launch(int $runId): void
    {
        if ($this->exception) {
            throw $this->exception;
        }

        $this->runIds[] = $runId;
    }
}
