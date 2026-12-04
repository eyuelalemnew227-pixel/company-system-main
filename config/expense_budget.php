<?php

return [
    'manage_window' => [
        'start_day' => 26,
        'end_day' => 2,
    ],

    'usage' => [
        'near_from_percent' => 80,
    ],

    'journalized_sync' => [
        'directory' => env('EXPENSE_JOURNAL_PIPELINE_DIR', ''),
        'script' => 'run_pipeline.sh',
        'pipeline' => 'kaldis_cnet_journalized_expense',
        'php_binary' => env('EXPENSE_JOURNAL_PIPELINE_PHP', PHP_BINARY),
        'stale_after_hours' => 3,
    ],

    'permissions' => [
        'manage_anytime' => 'manage expense budget anytime',
        'manage_windowed' => 'manage expense budget within time window',
        'view_own_department' => 'view only own department expense budgets',
        'view_own_branch' => 'view only own branch expense budgets',
        'view_all_except_ho' => 'view all branches except HO expense budgets',
        'sync_journalized' => 'sync journalized expense data',
    ],
];
