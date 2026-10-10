<?php

namespace App\Http\Resources;

use App\Models\DatabaseBackup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DatabaseBackup */
class DatabaseBackupResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'file_name' => $this->file_name,
            'size_label' => $this->size_label,
            'row_count_label' => $this->row_count_label,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'created_by' => $this->creator->name,
            'created_date_formatted' => $this->created_date_formatted,
            'created_time_formatted' => $this->created_time_formatted,
        ];
    }
}
