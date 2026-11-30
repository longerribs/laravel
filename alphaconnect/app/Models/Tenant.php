<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Tenant extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'name',
        'slug',
        'account_number',
        'email',
        'phone',
        'status',
        'timezone',
        'currency',
        'ai_monthly_budget_ceiling_kes',
        'ai_pricing_multiplier',
        'ai_free_tier_credits',
        'ai_metered_billing_enabled',
    ];

    protected $casts = [
        'ai_monthly_budget_ceiling_kes' => 'decimal:2',
        'ai_pricing_multiplier' => 'decimal:4',
        'ai_free_tier_credits' => 'integer',
        'ai_metered_billing_enabled' => 'boolean',
    ];

    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }

    public function primaryDomain(): HasOne
    {
        return $this->hasOne(Domain::class)->where('is_primary', true);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function plans(): HasMany
    {
        return $this->hasMany(Plan::class);
    }

    public function routers(): HasMany
    {
        return $this->hasMany(Router::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(HotspotVoucher::class);
    }

    // ─── Outreach SMS & API Auth Relationships ──────────────────

    public function tenantApiKey(): HasOne
    {
        return $this->hasOne(TenantApiKey::class)->where('status', 'active')->latestOfMany();
    }

    public function tenantApiKeys(): HasMany
    {
        return $this->hasMany(TenantApiKey::class);
    }

    public function smsWallet(): HasOne
    {
        return $this->hasOne(SmsWallet::class);
    }

    public function smsWalletLedgers(): HasMany
    {
        return $this->hasMany(SmsWalletLedger::class);
    }

    public function smsRequests(): HasMany
    {
        return $this->hasMany(SmsRequest::class);
    }

    public function smsTopupTransactions(): HasMany
    {
        return $this->hasMany(SmsTopupTransaction::class);
    }

    public function smsSetting(): HasOne
    {
        return $this->hasOne(SmsSetting::class);
    }

    // ─── Platform Licensing Relationships ──────────────────────

    public function license(): HasOne
    {
        return $this->hasOne(TenantLicense::class);
    }

    public function onboarding(): HasOne
    {
        return $this->hasOne(TenantOnboarding::class);
    }

    public function platformInvoices(): HasMany
    {
        return $this->hasMany(PlatformInvoice::class);
    }

    public function platformLicensePayments(): HasMany
    {
        return $this->hasMany(PlatformLicensePayment::class);
    }

    public function aiTenantMonthlyUsage(): HasMany
    {
        return $this->hasMany(AiTenantMonthlyUsage::class);
    }
}
