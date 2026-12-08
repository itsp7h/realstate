<?php

namespace App\GenUI\Definition;

use App\GenUI\Data\Column;
use App\GenUI\Schema\Errors;

final class ValidationResult
{
    /**
     * @param  array<string, list<Column>>  $bindingColumns  output columns per binding id
     */
    public function __construct(
        public readonly array $definition,
        public readonly Errors $errors,
        public readonly array $bindingColumns = [],
        public readonly array $stats = [],
    ) {}

    public function valid(): bool
    {
        return $this->errors->isEmpty();
    }

    public function toArray(): array
    {
        return [
            'valid' => $this->valid(),
            'errors' => $this->errors->all(),
            'warnings' => $this->errors->warnings(),
            'stats' => $this->stats,
        ];
    }
}
