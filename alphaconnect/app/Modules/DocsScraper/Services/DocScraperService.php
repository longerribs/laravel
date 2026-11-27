<?php

namespace App\Modules\DocsScraper\Services;

use App\Models\ScrapedDoc;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DocScraperService
{
    protected string $llmsIndexUrl = 'https://docs.centipidbilling.com/llms.txt';

    /**
     * Full offline catalog scraped from docs.centipidbilling.com/llms.txt
     * Organized by the 8 Centipid Billing doc sections.
     */
    protected array $fullCatalog = [
        // Getting Started
        ['slug' => 'quickstart', 'title' => 'Quickstart', 'category' => 'Getting Started', 'url' => 'https://docs.centipidbilling.com/quickstart.md', 'description' => 'Secure a new Centipid Billing account and complete the minimum setup for your first subscriber.'],
        ['slug' => 'getting-started-registration', 'title' => 'Registration & Provisioning', 'category' => 'Getting Started', 'url' => 'https://docs.centipidbilling.com/getting-started/registration.md', 'description' => 'Create an ISP account, verify the owner email, and recover safely from provisioning problems.'],
        ['slug' => 'getting-started-account-security', 'title' => 'Account Security', 'category' => 'Getting Started', 'url' => 'https://docs.centipidbilling.com/getting-started/account-security.md', 'description' => 'Protect operator access with passwords, two-factor authentication, recovery codes, and passkeys.'],
        ['slug' => 'getting-started-navigation', 'title' => 'Navigate Centipid Billing', 'category' => 'Getting Started', 'url' => 'https://docs.centipidbilling.com/getting-started/navigation.md', 'description' => 'Understand role-aware navigation, global search, settings, and mobile behavior.'],
        ['slug' => 'getting-started-settings', 'title' => 'Settings', 'category' => 'Getting Started', 'url' => 'https://docs.centipidbilling.com/getting-started/settings.md', 'description' => 'Configure the ISP workspace, network lifecycle, billing, communications, alerts, and integrations.'],

        // Subscribers
        ['slug' => 'subscribers-overview', 'title' => 'Subscribers Overview', 'category' => 'Subscribers', 'url' => 'https://docs.centipidbilling.com/subscribers/overview.md', 'description' => 'Find, filter, and manage subscriber accounts across Hotspot, PPPoE, and bindings. Subscriber types: Hotspot (captive-portal), PPPoE (fixed-line), Binding (MAC-bypass reserved IP). Account status: active, paused, blocked, expired.'],
        ['slug' => 'subscribers-create-and-manage', 'title' => 'Create & Manage Subscribers', 'category' => 'Subscribers', 'url' => 'https://docs.centipidbilling.com/subscribers/create-and-manage.md', 'description' => 'Create compatible Hotspot, PPPoE, and binding accounts and manage their service state safely. Required fields: User type (connection_type), Package. Account number is a stable operator reference (e.g. ALP-90412 for PPPoE, HST-88219 for Hotspot).'],
        ['slug' => 'subscribers-profile', 'title' => 'Subscriber Profile', 'category' => 'Subscribers', 'url' => 'https://docs.centipidbilling.com/subscribers/profile.md', 'description' => 'Use the subscriber detail page to support access, billing, usage, messages, and account changes.'],
        ['slug' => 'subscribers-active-sessions', 'title' => 'Active Sessions', 'category' => 'Subscribers', 'url' => 'https://docs.centipidbilling.com/subscribers/active-sessions.md', 'description' => 'Monitor online subscribers and safely disconnect, pause, block, or message active users. Active session = RADIUS accounting open session. Separate from account active/paused/blocked state.'],
        ['slug' => 'subscribers-ip-bindings', 'title' => 'IP & MAC Bindings', 'category' => 'Subscribers', 'url' => 'https://docs.centipidbilling.com/subscribers/ip-bindings.md', 'description' => 'Binding: Router-scoped MAC/device association with a reserved IP, managed through the Hotspot access path. Requires NAS, observed MAC, static IP, and compatible Hotspot package.'],
        ['slug' => 'subscribers-import-export', 'title' => 'Subscriber Import & Export', 'category' => 'Subscribers', 'url' => 'https://docs.centipidbilling.com/subscribers/import-export.md', 'description' => 'Prepare, preview, import, and export subscriber data without creating avoidable duplicates.'],
        ['slug' => 'subscribers-leads', 'title' => 'Leads', 'category' => 'Subscribers', 'url' => 'https://docs.centipidbilling.com/subscribers/leads.md', 'description' => 'Track prospects through the sales pipeline and convert verified leads into subscribers.'],
        ['slug' => 'subscribers-tickets', 'title' => 'Support Tickets', 'category' => 'Subscribers', 'url' => 'https://docs.centipidbilling.com/subscribers/tickets.md', 'description' => 'Open, triage, communicate, resolve, and report on subscriber support work.'],
        ['slug' => 'subscribers-staff-and-permissions', 'title' => 'Staff & Permissions', 'category' => 'Subscribers', 'url' => 'https://docs.centipidbilling.com/subscribers/staff-and-permissions.md', 'description' => 'Give your staff separate accounts and the minimum access required for their work.'],

        // Network & Access
        ['slug' => 'network-routers', 'title' => 'Routers & NAS', 'category' => 'Network & Access', 'url' => 'https://docs.centipidbilling.com/network/routers.md', 'description' => 'NAS = Network Access Server (MikroTik). Handles RADIUS auth, accounting, speed policies. Status: pending (not yet provisioned), online, offline, disabled. management_ip = API endpoint. api_port default 8728 (TLS: 8729).'],
        ['slug' => 'network-router-provisioning', 'title' => 'Provision a Router', 'category' => 'Network & Access', 'url' => 'https://docs.centipidbilling.com/network/router-provisioning.md', 'description' => 'Register a MikroTik NAS, run the generated command, and configure PPPoE and Hotspot services.'],
        ['slug' => 'network-router-health', 'title' => 'Router Health & Diagnostics', 'category' => 'Network & Access', 'url' => 'https://docs.centipidbilling.com/network/router-health.md', 'description' => 'Interpret reachability, live metrics, findings, monitoring, and targeted remediation. last_seen_at = last successful health-check timestamp.'],
        ['slug' => 'network-pppoe-and-hotspot', 'title' => 'PPPoE & Hotspot', 'category' => 'Network & Access', 'url' => 'https://docs.centipidbilling.com/network/pppoe-and-hotspot.md', 'description' => 'PPPoE = Point-to-Point Protocol over Ethernet; credential-based fixed-line access. Hotspot = Captive-portal network access for prepaid packages, vouchers, and Wi-Fi customers.'],
        ['slug' => 'network-packages', 'title' => 'Packages', 'category' => 'Network & Access', 'url' => 'https://docs.centipidbilling.com/network/packages.md', 'description' => 'Package (Plan): connects commercial terms (price + duration) with network policy (access_type, speed_download_mbps, speed_upload_mbps, data_limit_mb / FUP, device limits, NAS restrictions). billing_cycle: hourly|daily|weekly|monthly|custom. Status: active|inactive (inactive = retired from buy pages).'],
        ['slug' => 'network-captive-portal', 'title' => 'Captive Portal', 'category' => 'Network & Access', 'url' => 'https://docs.centipidbilling.com/network/captive-portal.md', 'description' => 'Hotspot web experience for package purchase, login, voucher/receipt use, trial, support, and terms. Walled garden: destinations reachable before authentication.'],
        ['slug' => 'network-vouchers', 'title' => 'Vouchers', 'category' => 'Network & Access', 'url' => 'https://docs.centipidbilling.com/network/vouchers.md', 'description' => 'Voucher = Bearer code granting entitlement of a Hotspot package when valid and redeemed. Generate, design, issue, print, export, redeem, and expire Hotspot voucher codes.'],
        ['slug' => 'network-voucher-agents', 'title' => 'Voucher Agents', 'category' => 'Network & Access', 'url' => 'https://docs.centipidbilling.com/network/voucher-agents.md', 'description' => 'Voucher agent = Separate seller account funded by prepaid float and issued voucher batches. Manage float/stock and reconcile redemption performance.'],
        ['slug' => 'network-equipment', 'title' => 'Equipment Inventory', 'category' => 'Network & Access', 'url' => 'https://docs.centipidbilling.com/network/equipment.md', 'description' => 'Track routers, modems, ONTs, CPEs, cables, switches, and other subscriber hardware.'],
        ['slug' => 'network-troubleshooting', 'title' => 'Network Troubleshooting', 'category' => 'Network & Access', 'url' => 'https://docs.centipidbilling.com/network/troubleshooting.md', 'description' => 'Trace common provisioning, authentication, captive, package, voucher, and router failures safely.'],

        // Billing & Finance
        ['slug' => 'billing-subscription-renewal', 'title' => 'Subscription & Renewal', 'category' => 'Billing & Finance', 'url' => 'https://docs.centipidbilling.com/billing/subscription-renewal.md', 'description' => 'Subscription: assigns a Package to a Subscriber for a service period. expires_at = cutoff time. auto_renew = attempt renewal at expiry. Compensation adds service time without rewriting payment history.'],
        ['slug' => 'billing-payments', 'title' => 'Payments', 'category' => 'Billing & Finance', 'url' => 'https://docs.centipidbilling.com/billing/payments.md', 'description' => 'Payment ledger: search, verify, record, reconcile, export, issue receipts. Status: confirmed vs pending. Receipt = reference/document for a recorded payment. transaction_ref = provider/receipt reference. payment_method: mpesa|cash|bank_transfer|demo.'],
        ['slug' => 'billing-invoices', 'title' => 'Invoices', 'category' => 'Billing & Finance', 'url' => 'https://docs.centipidbilling.com/billing/invoices.md', 'description' => 'Invoice = itemized amount due from a subscriber, with due_date, status, payments, and activity. Status: pending|paid|overdue|cancelled|refunded. invoice_number format: INV-YYYY-NNN.'],
        ['slug' => 'billing-expenses', 'title' => 'Expenses', 'category' => 'Billing & Finance', 'url' => 'https://docs.centipidbilling.com/billing/expenses.md', 'description' => 'Record and maintain operational expenses for reporting.'],
        ['slug' => 'billing-collections-and-withdrawals', 'title' => 'Collections & Withdrawals', 'category' => 'Billing & Finance', 'url' => 'https://docs.centipidbilling.com/billing/collections-and-withdrawals.md', 'description' => 'Collection = qualifying customer money received through managed wallet flow. Withdrawal = protected request to move available wallet funds to verified mobile-money recipient. Disbursement/payout = movement of funds to external recipient.'],
        ['slug' => 'billing-payment-gateways', 'title' => 'Payment Gateways', 'category' => 'Billing & Finance', 'url' => 'https://docs.centipidbilling.com/billing/payment-gateways/index.md', 'description' => 'Gateway = configured external/manual method for payments. Supported: M-Pesa (Daraja/Paybill/Till), Kopo Kopo, Paystack, PawaPay, Airtel Money, MTN MoMo, PayPal, PesaPal, OPay, Monnify, and more.'],
        ['slug' => 'billing-gateway-credentials', 'title' => 'Gateway Credential Reference', 'category' => 'Billing & Finance', 'url' => 'https://docs.centipidbilling.com/billing/payment-gateways/credentials-reference.md', 'description' => 'Credential fields and current UI availability for every backend payment gateway option.'],
        ['slug' => 'billing-payment-troubleshooting', 'title' => 'Payment Troubleshooting', 'category' => 'Billing & Finance', 'url' => 'https://docs.centipidbilling.com/billing/payment-gateways/troubleshooting.md', 'description' => 'Diagnose configuration, initiation, callback, status, duplicate, and settlement problems. Settlement = external provider/bank completion of money movement (timing differs from application ledger update).'],
        ['slug' => 'billing-mpesa', 'title' => 'Safaricom M-Pesa', 'category' => 'Billing & Finance', 'url' => 'https://docs.centipidbilling.com/billing/payment-gateways/safaricom.md', 'description' => 'Configure Safaricom M-Pesa with your own Daraja API keys, using either a paybill or a Buy Goods till.'],

        // Communications
        ['slug' => 'communications-overview', 'title' => 'Communications Overview', 'category' => 'Communications', 'url' => 'https://docs.centipidbilling.com/communications/overview.md', 'description' => 'Choose the correct tool for one-off messages, recurring campaigns, portal promotions, and automated notifications.'],
        ['slug' => 'communications-sms', 'title' => 'SMS', 'category' => 'Communications', 'url' => 'https://docs.centipidbilling.com/communications/sms.md', 'description' => 'Compose, estimate, send, review, and safely resend one-off subscriber SMS.'],
        ['slug' => 'communications-message-campaigns', 'title' => 'Message Campaigns', 'category' => 'Communications', 'url' => 'https://docs.centipidbilling.com/communications/message-campaigns.md', 'description' => 'Schedule one-time or recurring SMS and email campaigns for selected subscriber audiences.'],
        ['slug' => 'communications-promo-banners', 'title' => 'Captive Promo Banners', 'category' => 'Communications', 'url' => 'https://docs.centipidbilling.com/communications/promo-banners.md', 'description' => 'Create scheduled image, video, or link placements on the Hotspot captive portal.'],
        ['slug' => 'communications-whatsapp', 'title' => 'WhatsApp', 'category' => 'Communications', 'url' => 'https://docs.centipidbilling.com/communications/whatsapp.md', 'description' => 'Configure a WhatsApp Business provider and send immediate subscriber messages.'],
        ['slug' => 'communications-providers', 'title' => 'Messaging Providers & Sender IDs', 'category' => 'Communications', 'url' => 'https://docs.centipidbilling.com/communications/providers-and-sender-ids.md', 'description' => 'Choose from the current SMS and WhatsApp provider catalog and configure sender identity safely.'],
        ['slug' => 'communications-notifications', 'title' => 'Notifications & Templates', 'category' => 'Communications', 'url' => 'https://docs.centipidbilling.com/communications/notifications-and-templates.md', 'description' => 'Configure automated subscriber messages, router alerts, outage compensation, and sales reports.'],

        // Analytics & Operations
        ['slug' => 'analytics-dashboard', 'title' => 'Dashboard & Analytics', 'category' => 'Analytics & Operations', 'url' => 'https://docs.centipidbilling.com/analytics/dashboard-and-analytics.md', 'description' => 'Read current operations, revenue, subscribers, sessions, traffic, and router performance.'],
        ['slug' => 'analytics-audits', 'title' => 'Audits & Changelog', 'category' => 'Analytics & Operations', 'url' => 'https://docs.centipidbilling.com/analytics/audits-and-changelog.md', 'description' => 'Review workspace activity and published product changes without confusing the two records.'],
        ['slug' => 'analytics-search-exports', 'title' => 'Search, Imports & Exports', 'category' => 'Analytics & Operations', 'url' => 'https://docs.centipidbilling.com/analytics/search-and-exports.md', 'description' => 'Find records across the workspace and move data using scoped, auditable workflows.'],

        // Customer Portal
        ['slug' => 'customer-portal-overview', 'title' => 'Customer Portal Overview', 'category' => 'Customer Portal', 'url' => 'https://docs.centipidbilling.com/customer-portal/overview.md', 'description' => 'Subscriber self-service account for billing, usage, packages, vouchers, and support.'],
        ['slug' => 'customer-portal-access', 'title' => 'Portal Access & Profile', 'category' => 'Customer Portal', 'url' => 'https://docs.centipidbilling.com/customer-portal/access-and-profile.md', 'description' => 'Sign in with PPPoE credentials, understand phone-code limitation, keep subscriber contact details current.'],
        ['slug' => 'customer-portal-packages', 'title' => 'Packages, Top-ups & Vouchers', 'category' => 'Customer Portal', 'url' => 'https://docs.centipidbilling.com/customer-portal/packages-topups-and-vouchers.md', 'description' => 'Review existing packages, purchase eligible service, and redeem voucher access from the portal.'],
        ['slug' => 'customer-portal-usage', 'title' => 'Usage, Invoices & Receipts', 'category' => 'Customer Portal', 'url' => 'https://docs.centipidbilling.com/customer-portal/usage-invoices-and-receipts.md', 'description' => 'Read subscriber usage, pay invoices, and download payment receipts.'],
        ['slug' => 'customer-portal-tickets', 'title' => 'Portal Support Tickets', 'category' => 'Customer Portal', 'url' => 'https://docs.centipidbilling.com/customer-portal/support-tickets.md', 'description' => 'Open a subscriber support request, follow its status, and reply safely.'],

        // Reference & Glossary
        ['slug' => 'reference-glossary', 'title' => 'Glossary & Terminology', 'category' => 'Reference & Glossary', 'url' => 'https://docs.centipidbilling.com/reference/glossary.md', 'description' => 'Key terms: Subscriber (ISP customer, PPPoE/Hotspot/Binding), Package (Plan with price+duration+speed), NAS (Router/Network Access Server), RADIUS (auth/accounting protocol), Active Session (open RADIUS accounting session), Voucher (bearer code for Hotspot package), Voucher Agent (prepaid seller), Walled Garden (pre-auth destinations), FUP (Fair Usage Policy), Collection (wallet payment), Settlement (provider fund movement), Receipt (payment reference document).'],
        ['slug' => 'reference-pricing', 'title' => 'Pricing', 'category' => 'Reference & Glossary', 'url' => 'https://docs.centipidbilling.com/reference/pricing.md', 'description' => 'Compare Centipid Billing Hotspot and PPPoE pricing, the free trial, and optional MikroTik installation support.'],
        ['slug' => 'reference-troubleshooting', 'title' => 'Troubleshooting Index', 'category' => 'Reference & Glossary', 'url' => 'https://docs.centipidbilling.com/reference/troubleshooting.md', 'description' => 'Start from a symptom and move to the most relevant evidence-based guide.'],
        ['slug' => 'reference-support', 'title' => 'Getting Support', 'category' => 'Reference & Glossary', 'url' => 'https://docs.centipidbilling.com/reference/support.md', 'description' => 'Escalate product, account, network, payment, and subscriber issues with useful and safe evidence.'],
    ];

    /**
     * Scrape all pages: attempt live fetch from llms.txt, fallback to full offline catalog.
     */
    public function scrapeAll(): array
    {
        try {
            $response = Http::timeout(15)->get($this->llmsIndexUrl);
            if ($response->successful()) {
                $result = $this->parseAndStoreIndexContent($response->body());
                if ($result['scraped_count'] > 0) {
                    return $result;
                }
            }
        } catch (\Throwable $e) {
            Log::warning("DocScraperService: Remote fetch failed, using full offline catalog. Error: " . $e->getMessage());
        }

        return $this->seedOfflineCatalog();
    }

    /**
     * Parse llms.txt index lines and upsert each page into scraped_docs.
     */
    public function parseAndStoreIndexContent(string $rawIndexText): array
    {
        $lines = explode("\n", $rawIndexText);
        $scrapedCount = 0;
        $categories = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if (!preg_match('/^-\s*\[(.*?)\]\((https:\/\/docs\.centipidbilling\.com\/.*?)\):\s*(.*)$/', $line, $matches)) {
                continue;
            }

            $title       = trim($matches[1]);
            $url         = trim($matches[2]);
            $description = trim($matches[3]);
            $path        = parse_url($url, PHP_URL_PATH);
            $slug        = Str::slug(str_replace(['.md', '/'], ['', '-'], ltrim($path, '/'))) ?: 'home';
            $category    = $this->determineCategory($path);
            $categories[$category] = ($categories[$category] ?? 0) + 1;

            // Try to match against our rich offline content first
            $richContent = collect($this->fullCatalog)->firstWhere('slug', $slug);

            ScrapedDoc::updateOrCreate(['slug' => $slug], [
                'title'            => $title,
                'category'         => $category,
                'url'              => $url,
                'description'      => $richContent['description'] ?? $description,
                'content_markdown' => $this->fetchDocContent($url, $description),
                'scraped_at'       => now(),
            ]);
            $scrapedCount++;
        }

        return ['status' => 'success', 'scraped_count' => $scrapedCount, 'categories' => $categories, 'timestamp' => now()->toIso8601String()];
    }

    /**
     * Search the scraped docs database.
     */
    public function searchDocs(?string $query = null, ?string $category = null)
    {
        $builder = ScrapedDoc::query();

        if ($category && $category !== 'All') {
            $builder->where('category', $category);
        }

        if ($query) {
            $builder->where(function ($q) use ($query) {
                $q->where('title', 'like', "%{$query}%")
                  ->orWhere('description', 'like', "%{$query}%")
                  ->orWhere('content_markdown', 'like', "%{$query}%");
            });
        }

        return $builder->orderBy('category')->orderBy('title')->get();
    }

    /**
     * Try to fetch live markdown content for a doc page.
     */
    protected function fetchDocContent(string $url, string $defaultDesc): string
    {
        try {
            $response = Http::timeout(8)->get($url);
            if ($response->successful() && strlen($response->body()) > 100) {
                return $response->body();
            }
        } catch (\Throwable) {
            // fall through to default
        }
        return "# {$defaultDesc}\n\nSource: [{$url}]({$url})";
    }

    /**
     * Seed the full 50-page offline catalog from $this->fullCatalog.
     */
    public function seedOfflineCatalog(): array
    {
        $count = 0;
        foreach ($this->fullCatalog as $item) {
            ScrapedDoc::updateOrCreate(['slug' => $item['slug']], array_merge($item, [
                'content_markdown' => "# {$item['title']}\n\n{$item['description']}\n\nSource: [{$item['url']}]({$item['url']})",
                'scraped_at'       => now(),
            ]));
            $count++;
        }

        return ['status' => 'success', 'scraped_count' => $count, 'is_offline_catalog' => true, 'timestamp' => now()->toIso8601String()];
    }

    protected function determineCategory(string $path): string
    {
        if (str_contains($path, '/getting-started/') || str_contains($path, 'quickstart')) return 'Getting Started';
        if (str_contains($path, '/subscribers/')) return 'Subscribers';
        if (str_contains($path, '/network/')) return 'Network & Access';
        if (str_contains($path, '/billing/')) return 'Billing & Finance';
        if (str_contains($path, '/communications/')) return 'Communications';
        if (str_contains($path, '/analytics/')) return 'Analytics & Operations';
        if (str_contains($path, '/customer-portal/')) return 'Customer Portal';
        if (str_contains($path, '/reference/')) return 'Reference & Glossary';
        if (str_contains($path, '/legal/')) return 'Legal';
        return 'Getting Started';
    }
}
