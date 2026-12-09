<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Validation only: each future endpoint still requires its own policy and scoped query. */
class ListQueryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function allowedSorts(): array
    {
        return ['id'];
    }

    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.config('examination.api.max_per_page')],
            'sort' => ['sometimes', 'string', Rule::in($this->allowedSorts())],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'search' => ['sometimes', 'nullable', 'string', 'max:200'],
        ];
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? config('examination.api.default_per_page'));
    }
}
