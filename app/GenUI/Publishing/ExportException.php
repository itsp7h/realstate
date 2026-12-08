<?php

namespace App\GenUI\Publishing;

use RuntimeException;

class ExportException extends RuntimeException
{
    public function __construct(public readonly string $codeName, string $message)
    {
        parent::__construct($message);
    }
}
