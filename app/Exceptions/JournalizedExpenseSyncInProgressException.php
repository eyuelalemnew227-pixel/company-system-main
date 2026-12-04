<?php

namespace App\Exceptions;

use RuntimeException;

class JournalizedExpenseSyncInProgressException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('A journalized expense sync is already running.');
    }
}
