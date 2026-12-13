<?php

namespace App\GenUI\Data;

use App\GenUI\Schema\Errors;
use RuntimeException;

class TransformException extends RuntimeException
{
    public function __construct(public readonly Errors $errors)
    {
        parent::__construct('Invalid transform: '.json_encode($errors->all()));
    }
}
