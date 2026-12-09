<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class AuthoringInput
{
    public static function request(Request $r, array $rules): array
    {
        return self::data($r->all(), $rules);
    }

    public static function data(array $data, array $rules): array
    {
        $fields = array_filter(array_keys($rules), fn ($k) => ! str_contains($k, '.'));
        if (array_diff(array_keys($data), $fields)) {
            self::fail('fields', 'An unsupported field was supplied.');
        }

        return Validator::make($data, $rules)->validate();
    }

    public static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => [$message]]);
    }

    public static function page(Request $r, array $filters = []): array
    {
        $rules = ['page' => 'sometimes|integer|min:1|max:100000', 'per_page' => 'sometimes|integer|min:1|max:100'];
        foreach ($filters as $field) {
            $rules[$field] = $field === 'status' ? 'sometimes|in:active,archived' : 'sometimes|integer|min:1';
        }

        return self::data($r->query(), $rules);
    }
}
