<?php

namespace Database\Seeders;

use App\Models\HotspotTheme;
use App\Models\Package;
use Illuminate\Database\Seeder;

class HotspotThemePlanSeeder extends Seeder
{
    public function run(): void
    {
        $themes = HotspotTheme::all()->keyBy('slug');
        $plans = Package::whereIn('access_type', ['hotspot','both'])->get();

        foreach ($plans as $plan) {
            $attach = [];
            if (stripos($plan->name, 'premium') !== false && isset($themes['premium'])) {
                $attach[] = $themes['premium']->id;
            }
            if (stripos($plan->name, 'student') !== false && isset($themes['student'])) {
                $attach[] = $themes['student']->id;
            }
            // fallback default
            if (empty($attach) && isset($themes['default'])) {
                $attach[] = $themes['default']->id;
            }

            if (!empty($attach)) {
                $plan->hotspotThemes()->syncWithoutDetaching($attach);
            }
        }
    }
}
