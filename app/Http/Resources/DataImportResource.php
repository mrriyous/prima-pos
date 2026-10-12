<?php

namespace App\Http\Resources;

use App\Models\DataImport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DataImport */
class DataImportResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'type_label' => $this->type_label,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'file_name' => $this->original_filename,
            'location_name' => $this->location?->name,
            'total_rows' => $this->total_rows,
            'processed_rows' => $this->processed_rows,
            'success_count' => $this->success_count,
            'failed_count' => $this->failed_count,
            'errors' => $this->errors ?? [],
            'result_reference' => $this->result_reference,
            'created_by' => $this->creator->name,
            'created_date_formatted' => $this->created_date_formatted,
            'created_time_formatted' => $this->created_time_formatted,
        ];
    }
}
