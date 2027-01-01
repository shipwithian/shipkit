<?php

namespace App\Concerns;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validation rules for a list's search box, shared by the web Form Requests and the MCP tools.
 */
trait SearchValidationRules
{
    /**
     * Get the validation rules for a list's search text.
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function listSearchRules(): array
    {
        return ['nullable', 'string', 'max:100'];
    }
}
