<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\TenantUser;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class SettingsPhase1Test extends TestCase
{
    use DatabaseTransactions;

    private Tenant $tenant;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'uuid' => (string) Str::uuid(),
            'name' => 'Phase One ISP',
            'slug' => 'phase-one-' . uniqid(),
            'account_number' => 'TEN-P1-' . uniqid(),
            'status' => 'active',
            'currency' => 'KES',
            'timezone' => 'Africa/Nairobi',
        ]);

        $this->user = User::create([
            'name' => 'Phase One Admin',
            'email' => 'phase-one-' . uniqid() . '@example.com',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
        ]);

        TenantUser::create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $this->user->id,
            'role' => 'admin',
            'status' => 'active',
        ]);

        session(['active_tenant_id' => $this->tenant->id]);
    }

    public function test_canonical_settings_sections_render(): void
    {
        $this->actingAs($this->user)
            ->get(route('settings.section', ['section' => 'workspace']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Settings/Index')
                ->where('filters.section', 'workspace')
                ->where('settingsCapabilities.role', 'admin')
                ->where('settingsCapabilities.canAdministrate', true));

        $this->actingAs($this->user)
            ->get(route('settings.section', ['section' => 'technicians']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Settings/Index')
                ->where('filters.section', 'technicians'));
    }

    public function test_legacy_general_tab_is_accepted(): void
    {
        $this->actingAs($this->user)
            ->get(route('settings.index', ['tab' => 'general']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Settings/Index')
                ->where('filters.section', 'workspace'));
    }

    public function test_legacy_account_tab_and_canonical_account_section_render(): void
    {
        $this->actingAs($this->user)
            ->get(route('settings.index', ['tab' => 'account']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Settings/Index')
                ->where('filters.section', 'account'));

        $this->actingAs($this->user)
            ->get(route('settings.section', ['section' => 'account']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Settings/Index')
                ->where('filters.section', 'account'));
    }

    public function test_canonical_appearance_section_renders(): void
    {
        $this->actingAs($this->user)
            ->get(route('settings.section', ['section' => 'appearance']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Settings/Index')
                ->where('filters.section', 'appearance'));
    }

    public function test_unknown_settings_section_is_not_found(): void
    {
        $this->actingAs($this->user)
            ->get('/settings/not-a-real-section')
            ->assertNotFound();
    }

    public function test_contextual_settings_sections_redirect_to_specialized_routes(): void
    {
        $this->actingAs($this->user)
            ->get(route('settings.section', ['section' => 'communications']))
            ->assertRedirect(route('outreach.settings'));

        $this->actingAs($this->user)
            ->get(route('settings.section', ['section' => 'billing']))
            ->assertRedirect(route('billing.index'));

        $this->actingAs($this->user)
            ->get(route('settings.section', ['section' => 'account-security']))
            ->assertRedirect(route('settings.section', ['section' => 'account']));
    }

    public function test_outreach_settings_route_renders_specialized_page_with_settings_access(): void
    {
        $this->actingAs($this->user)
            ->get(route('outreach.settings'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Outreach/Settings'));
    }

    public function test_settings_aliases_resolve_predictably(): void
    {
        $this->actingAs($this->user)
            ->get(route('settings.section', ['section' => 'organization']))
            ->assertRedirect(route('settings.section', ['section' => 'workspace']));

        $this->actingAs($this->user)
            ->get(route('settings.section', ['section' => 'people']))
            ->assertRedirect(route('settings.section', ['section' => 'technicians']));

        $this->actingAs($this->user)
            ->get(route('settings.section', ['section' => 'ai']))
            ->assertRedirect(route('settings.section', ['section' => 'workspace']));
    }

    public function test_role_without_settings_access_is_forbidden(): void
    {
        $viewer = User::create([
            'name' => 'Phase One Viewer',
            'email' => 'phase-one-viewer-' . uniqid() . '@example.com',
            'password' => bcrypt('password'),
            'email_verified_at' => now(),
        ]);

        TenantUser::create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $viewer->id,
            'role' => 'viewer',
            'status' => 'active',
        ]);

        session(['active_tenant_id' => $this->tenant->id]);

        $this->actingAs($viewer)
            ->get(route('settings.section', ['section' => 'workspace']))
            ->assertForbidden();
    }
}
