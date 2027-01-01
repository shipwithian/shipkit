<?php

namespace App\Http\Requests;

use App\Concerns\SearchValidationRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The search box of a list page. A page with filters of its own extends it.
 */
class ListRequest extends FormRequest
{
    use SearchValidationRules;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'search' => $this->listSearchRules(),
        ];
    }

    /**
     * The search text, trimmed, or null when the box is empty.
     */
    public function search(): ?string
    {
        $search = trim((string) $this->string('search'));

        return $search === '' ? null : $search;
    }
}
