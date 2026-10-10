<?php

namespace App\Models;

use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['business_id', 'location_id', 'pos_machine_id', 'sequence_date', 'current_value'])]
class ReturnSequence extends Model
{
    use BelongsToBusiness;

    protected function casts(): array
    {
        return [
            'sequence_date' => 'date',
            'current_value' => 'integer',
        ];
    }
}
