<?php

namespace App\Services;

interface JournalizedExpensePipelineLauncher
{
    public function launch(int $runId): void;
}
