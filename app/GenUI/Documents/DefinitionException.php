<?php

namespace App\GenUI\Documents;

use App\GenUI\Schema\Errors;
use RuntimeException;

/** A definition or patch failed validation; carries field-level errors for the caller. */
class DefinitionException extends RuntimeException
{
    public function __construct(public readonly Errors $errors, string $message = 'The definition is invalid.')
    {
        parent::__construct($message);
    }

    public function toArray(): array
    {
        return ['errors' => $this->errors->all(), 'warnings' => $this->errors->warnings()];
    }
}
