<?php

namespace App\GenUI\Schema;

/**
 * An enum whose (long) value list is published once in capabilities instead of
 * being repeated inside every component schema — the icon list alone would
 * otherwise add ~1 KB to each of dozens of component specs an AI reads.
 */
class VocabularyNode extends EnumNode
{
    /** @param list<string> $values */
    public function __construct(private string $vocabulary, array $values)
    {
        parent::__construct($values);
    }

    protected function schema(): array
    {
        return ['type' => 'string', 'x-vocabulary' => $this->vocabulary];
    }
}
