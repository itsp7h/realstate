<?php

namespace App\GenUI\Documents;

use RuntimeException;

/** The caller edited an older version than the current one (§15 concurrent changes). */
class VersionConflictException extends RuntimeException
{
    public function __construct(public readonly int $current, public readonly int $given)
    {
        parent::__construct("Version conflict: the document is at version {$current}, but the change was based on version {$given}.");
    }
}
