<?php

namespace App\Support;

final class Countries
{
    /** @return list<array{value: string, label: string}> */
    public static function options(): array
    {
        $options = [];
        foreach (config('countries', []) as $country) {
            $options[] = ['value' => $country['name'], 'label' => $country['name']];
        }

        return $options;
    }
}
