<?php

namespace App\Mcp\Tools\GenUI;

use RuntimeException;

/** An expected, explainable tool failure (not found, forbidden, unavailable…). */
class ToolException extends RuntimeException
{
    public function __construct(public readonly string $codeName, string $message, public readonly array $details = [])
    {
        parent::__construct($message);
    }
}
