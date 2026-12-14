<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown whenever code tries to change or delete a declared record.
 * The protection lives in the model itself, so no screen, import or script
 * can bypass it (ISO 15489-1, characteristics of authoritative records).
 */
class RecordLockedException extends RuntimeException
{
    public function __construct(string $message = 'This item is a declared record and cannot be changed or deleted.')
    {
        parent::__construct($message);
    }
}
