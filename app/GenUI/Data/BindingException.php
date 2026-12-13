<?php

namespace App\GenUI\Data;

use RuntimeException;

class BindingException extends RuntimeException
{
    public function __construct(public readonly string $codeName, string $message)
    {
        parent::__construct($message);
    }
}
