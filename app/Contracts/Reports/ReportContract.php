<?php

namespace App\Contracts\Reports;

interface ReportContract
{
    /**
     * @param  array{from: string, to: string, location_id: int|null, location_ids: list<int>, location_label: string}  $filters
     * @return array<string, mixed>
     */
    public function run(array $filters): array;
}
