<?php

namespace App\Services\Inventory;

use Illuminate\Database\Eloquent\Builder;

class DocumentNumberService
{
    /**
     * The next daily sequential number, e.g. SO-20261010-0003. Must run inside
     * the transaction that saves the document so the lock holds until commit.
     *
     * @param  Builder<*>  $documents  every document that shares the numbering, including soft-deleted ones
     */
    public function next(Builder $documents, string $prefix): string
    {
        $prefix = $prefix.'-'.now()->format('Ymd').'-';
        $latest = $documents
            ->where('number', 'like', $prefix.'%')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->value('number');

        $sequence = 1;
        if (is_string($latest) && preg_match('/-(\d+)$/', $latest, $matches) === 1) {
            $sequence = ((int) $matches[1]) + 1;
        }

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
