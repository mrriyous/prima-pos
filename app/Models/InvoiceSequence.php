<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['sequence_date', 'current_value'])]
class InvoiceSequence extends Model
{
    protected function casts(): array
    {
        return ['sequence_date' => 'date', 'current_value' => 'integer'];
    }
}
