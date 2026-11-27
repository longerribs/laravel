<?php

namespace Database\Seeders;

use App\Models\HotspotSite;
use App\Models\HotspotPortal;
use App\Models\HotspotTheme;
use App\Models\Router;
use App\Models\Tenant;
use Illuminate\Database\Seeder;

class HotspotSiteSeeder extends Seeder
{
    public function run(): void
    {
        $tenant = Tenant::first();
        if (!$tenant) {
            $this->command->info('No tenant found; skipping hotspot site seeding.');
            return;
        }

        $router = Router::where('tenant_id', $tenant->id)->first();
        $themes = HotspotTheme::where('tenant_id', $tenant->id)->get()->keyBy('slug');

        $sites = [
            [
                'site_code' => 'MOLO01',
                'name' => 'Molo MikroTik',
                'nas_identifier' => 'mikrotik-molo',
                'active_theme_slug' => 'default',
            ],
            [
                'site_code' => 'NAKURU01',
                'name' => 'Nakuru MikroTik',
                'nas_identifier' => 'mikrotik-nakuru',
                'active_theme_slug' => 'premium',
            ],
            [
                'site_code' => 'KISUMU01',
                'name' => 'Kisumu MikroTik',
                'nas_identifier' => 'mikrotik-kisumu',
                'active_theme_slug' => 'student',
            ],
        ];

        foreach ($sites as $s) {
            $theme = $themes->get($s['active_theme_slug']);
            $site = HotspotSite::firstOrCreate([
                'tenant_id' => $tenant->id,
                'site_code' => $s['site_code'],
            ], [
                'tenant_id' => $tenant->id,
                'router_id' => $router ? $router->id : null,
                'site_code' => $s['site_code'],
                'name' => $s['name'],
                'nas_identifier' => $s['nas_identifier'],
                'active_theme_id' => $theme ? $theme->id : null,
                'public_portal_url' => null,
                'status' => 'active',
            ]);

            if (! $site->portal_id) {
                $portal = HotspotPortal::firstOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'slug' => strtolower($site->site_code) . '-portal',
                    ],
                    [
                        'theme_id' => $site->active_theme_id,
                        'name' => $site->name . ' Portal',
                        'status' => 'active',
                    ]
                );

                $site->portal_id = $portal->id;
                $site->save();
            }
        }
    }
}
