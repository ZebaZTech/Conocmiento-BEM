<?php

namespace App\Services;

use Illuminate\Support\Collection;

class DailyFocusAverage
{
    public function average(Collection $dailyFocus): float
    {
        return round((float) $dailyFocus->avg('minutes'), 1);
    }
}
