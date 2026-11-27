<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\HotspotTheme;
use App\Models\Plan;

class HotspotThemePlansSeeder extends Seeder
{
    public function run(): void
    {
        $tenantId = \DB::table('tenants')->value('id') ?? 1;

        $plans = Plan::where('tenant_id', $tenantId)->whereIn('access_type', ['hotspot', 'both'])->pluck('id')->all();
        if (empty($plans)) {
            $this->command->warn('No hotspot plans found to attach to themes.');
            return;
        }

        $themes = HotspotTheme::where('tenant_id', $tenantId)->get();
        if ($themes->isEmpty()) {
            $this->command->warn('No hotspot themes found.');
            return;
        }

        foreach ($themes as $theme) {
            // attach missing plans only
            $existing = $theme->packages()->pluck('plans.id')->all();
            $toAttach = array_values(array_diff($plans, $existing));
            if (!empty($toAttach)) {
                $theme->packages()->attach($toAttach);
                $this->command->info('Attached ' . count($toAttach) . ' plans to theme: ' . $theme->name);
            } else {
                $this->command->info('Theme already has all hotspot plans: ' . $theme->name);
            }
        }
    }
}
