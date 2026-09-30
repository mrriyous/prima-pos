<?php

namespace App\Http\Requests;

class BulkProductStatusRequest extends BulkProductRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'is_active' => ['required', 'boolean'],
        ];
    }
}
