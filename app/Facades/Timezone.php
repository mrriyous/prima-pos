<?php

namespace App\Facades;

use App\Services\TimezoneService;
use Illuminate\Support\Facades\Facade;

class Timezone extends Facade
{
    protected static function getFacadeAccessor()
    {
        return TimezoneService::class;
    }
}
