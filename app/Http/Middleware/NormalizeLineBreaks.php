<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\TransformsRequest;

/**
 * A browser may send a text area's line break as two characters, but counts it as one against
 * `maxlength`. Stored as one, a message the field accepts is never refused as too long.
 */
class NormalizeLineBreaks extends TransformsRequest
{
    protected function transform($key, $value): mixed
    {
        return is_string($value) ? str_replace("\r\n", "\n", $value) : $value;
    }
}
