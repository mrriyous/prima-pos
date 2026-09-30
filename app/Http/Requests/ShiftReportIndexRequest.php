<?php

namespace App\Http\Requests;

use App\Facades\Timezone;
use Illuminate\Foundation\Http\FormRequest;

class ShiftReportIndexRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'date' => ['nullable', 'date_format:Y-m-d'],
            'shift' => ['nullable', 'integer'],
        ];
    }

    /** The requested store-local day, defaulting to today at the store. */
    public function localDate(): string
    {
        return $this->validated('date')
            ?? Timezone::convertToLocalTime(now(), Timezone::getCurrentBusinessTimeoffset(), 'Y-m-d');
    }

    public function shiftId(): ?int
    {
        return $this->filled('shift') ? $this->integer('shift') : null;
    }
}
