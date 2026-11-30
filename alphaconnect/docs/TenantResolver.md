Below is a practical Laravel 12 implementation of how **ALPHACONNECT resolves a subdomain to a specific ISP tenant using one shared MySQL database**.

We will implement the actual request lifecycle, not just Laravel subdomain routing.

Our example:

- `alphanet.alphaconnect.one` → AlphaNet → `tenant_id = 1`
- `betaisp.alphaconnect.one` → Beta ISP → `tenant_id = 2`

Both tenants use the same database, but their application data remains isolated.

# **1. Understand the architecture**

**Incoming HTTP request**

`https://alphanet.alphaconnect.one/dashboard`

**TenantResolver Middleware**

Extracts hostname: alphanet.alphaconnect.one

**MySQL: domains table**

Finds the matching domain record

**TenantContext**

# **tenant_id = 1**

AlphaNet identified

**Tenant-scoped Eloquent queries**

`WHERE tenant_id = 1`

The key idea is that the tenant is resolved once at the beginning of the request. Other application modules consume the established tenant context.

# **2. Database structure**

We need three foundational tables.

## **A. tenants**

Stores the ISP accounts registered on ALPHACONNECT.

```
CREATE TABLE tenants (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    slug VARCHAR(100) NOT NULL UNIQUE,
    status ENUM('active', 'suspended', 'pending')
        DEFAULT 'pending',
    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL
);
```

## **B. domains**

Maps each hostname to its tenant.

```
CREATE TABLE domains (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,

    tenant_id BIGINT UNSIGNED NOT NULL,

    domain VARCHAR(255) NOT NULL UNIQUE,

    is_primary BOOLEAN DEFAULT TRUE,

    created_at TIMESTAMP NULL,
    updated_at TIMESTAMP NULL,

    FOREIGN KEY (tenant_id)
        REFERENCES tenants(id)
        ON DELETE CASCADE,

    INDEX idx_tenant_id (tenant_id)
);
```

Why have a separate `domains` table?

Because later, an ISP might want to use its own domain instead of an ALPHACONNECT subdomain.

For example:

- `alphanet.alphaconnect.one`
- `billing.alphanet.co.ke`

Both can resolve to the same tenant.

## **C. Example records**

```
INSERT INTO tenants (name, slug, status)
VALUES
('AlphaNet', 'alphanet', 'active'),
('Beta ISP', 'betaisp', 'active');

INSERT INTO domains (tenant_id, domain)
VALUES
(1, 'alphanet.alphaconnect.one'),
(2, 'betaisp.alphaconnect.one');
```

Your database now knows which ISP owns each hostname.

# **3. Create the Tenant model**

`app/Models/Tenant.php`

```
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenant extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'status',
    ];

    public function domains(): HasMany
    {
        return $this->hasMany(Domain::class);
    }
}
```

Create the Domain model.

`app/Models/Domain.php`

```
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Domain extends Model
{
    protected $fillable = [
        'tenant_id',
        'domain',
        'is_primary',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
```

# **4. Create TenantContext**

This is one of the most important components.

It stores the currently resolved tenant so that other parts of Laravel can access it.

`app/Tenancy/TenantContext.php`

```
<?php

namespace App\Tenancy;

use App\Models\Tenant;

class TenantContext
{
    private ?Tenant $tenant = null;

    public function set(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function get(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): int
    {
        if (!$this->tenant) {
            throw new \LogicException(
                'Tenant context has not been initialized.'
            );
        }

        return $this->tenant->id;
    }

    public function clear(): void
    {
        $this->tenant = null;
    }

    public function hasTenant(): bool
    {
        return $this->tenant !== null;
    }
}
```

Register it as a scoped dependency.

`app/Providers/AppServiceProvider.php`

Inside `register()`:

```
use App\Tenancy\TenantContext;

public function register(): void
{
    $this->app->scoped(
        TenantContext::class,
        fn () => new TenantContext()
    );
}
```

**Why scoped instead of singleton?**

Laravel can run in long-lived application servers such as Octane. A singleton can retain one ISP's context between requests if not carefully managed.

A scoped instance is designed to be reset between application request lifecycles.

# **5. Create TenantResolver middleware**

This is where the actual subdomain resolution happens.

Run:

```
php artisan make:middleware ResolveTenant
```

`app/Http/Middleware/ResolveTenant.php`

```
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Models\Domain;
use App\Tenancy\TenantContext;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    public function handle(
        Request $request,
        Closure $next,
        TenantContext $context
    ): Response {

        // 1. Get the incoming hostname
        $host = strtolower($request->getHost());

        // 2. Find the registered domain
        $domain = Domain::query()
            ->with('tenant')
            ->where('domain', $host)
            ->first();

        // 3. Reject unknown domains
        abort_unless($domain, 404, 'Tenant not found');

        $tenant = $domain->tenant;

        // 4. Reject inactive tenants
        abort_unless(
            $tenant && $tenant->status === 'active',
            403,
            'Tenant is inactive'
        );

        // 5. Establish tenant context
        $context->set($tenant);

        // 6. Continue request processing
        try {
            return $next($request);
        } finally {
            // Prevent context leaking into another request
            $context->clear();
        }
    }
}
```

Let's understand what happens.

When someone visits:

```
alphanet.alphaconnect.one
```

Laravel executes:

```
$request->getHost();
```

It returns:

```
alphanet.alphaconnect.one
```

The middleware executes:

```
Domain::where(
    'domain',
    'alphanet.alphaconnect.one'
)->first();
```

The matching database record returns:

```
tenant_id = 1
```

Then:

```
$context->set($tenant);
```

Now the rest of the request can identify AlphaNet.

# **6. Register the middleware in Laravel 12**

Open:

`bootstrap/app.php`

Add the middleware alias.

```
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\ResolveTenant;

return Application::configure(
    basePath: dirname(__DIR__)
)
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {

        $middleware->alias([
            'tenant.resolve' => ResolveTenant::class,
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions) {

    })
    ->create();
```

# **7. Configure subdomain routing**

Open:

`routes/web.php`

```
<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;

// Tenant-specific application routes

Route::domain('{subdomain}.alphaconnect.one')
    ->middleware([
        'web',
        'tenant.resolve',
    ])
    ->group(function () {

        Route::get('/login', function () {
            return view('auth.login');
        })->name('tenant.login');

        Route::middleware(['auth'])
            ->group(function () {

                Route::get(
                    '/dashboard',
                    [DashboardController::class, 'index']
                )->name('tenant.dashboard');

            });

    });
```

This tells Laravel to recognize tenant subdomains.

For example:

```
alphanet.alphaconnect.one/dashboard
betaisp.alphaconnect.one/dashboard
molonet.alphaconnect.one/dashboard
```

All three resolve through the same route definition.

**Important:** `Route::domain()` handles routing; `ResolveTenant` performs the actual database lookup. You need both.

# **8. Access the resolved tenant anywhere in Laravel**

Now the interesting part.

Suppose you have a dashboard controller.

`app/Http/Controllers/DashboardController.php`

```
<?php

namespace App\Http\Controllers;

use App\Tenancy\TenantContext;

class DashboardController extends Controller
{
    public function index(TenantContext $context)
    {
        $tenant = $context->get();

        return inertia('Dashboard/Index', [
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
            ],
        ]);
    }
}
```

When AlphaNet logs in, the dashboard receives:

```
{
    "tenant": {
        "id": 1,
        "name": "AlphaNet",
        "slug": "alphanet"
    }
}
```

When Beta ISP logs in, it receives:

```
{
    "tenant": {
        "id": 2,
        "name": "Beta ISP",
        "slug": "betaisp"
    }
}
```

The application is the same. The tenant context changes.

# **9. Automatically isolate database queries**

This is where we make the architecture useful across all ALPHACONNECT modules.

Suppose both AlphaNet and Beta ISP have customers.

Your `customers` table looks like:

| id | tenant_id | customer_name |
| -- | --------- | ------------- |
| 1  | 1         | John          |
| 2  | 1         | Mary          |
| 3  | 2         | Peter         |
| 4  | 2         | James         |

We want this:

- AlphaNet sees John and Mary.
- Beta ISP sees Peter and James.

Instead of remembering to add `where('tenant_id', ...)` everywhere, create a reusable Eloquent trait.

`app/Models/Concerns/BelongsToTenant.php`

```
<?php

namespace App\Models\Concerns;

use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        // Automatically scope all queries
        static::addGlobalScope(
            'tenant',
            function (Builder $builder) {

                $tenantId = app(TenantContext::class)->id();

                $builder->where(
                    $builder->getModel()->qualifyColumn('tenant_id'),
                    $tenantId
                );
            }
        );

        // Automatically assign tenant when creating records
        static::creating(function (Model $model) {

            $tenantId = app(TenantContext::class)->id();

            if (
                $model->tenant_id !== null &&
                (int) $model->tenant_id !== $tenantId
            ) {
                throw new LogicException(
                    'Cannot create a record for another tenant.'
                );
            }

            $model->tenant_id = $tenantId;
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(
            \App\Models\Tenant::class
        );
    }
}
```

Add the trait to your Customer model.

`app/Models/Customer.php`

```
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class Customer extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'name',
        'phone',
        'email',
    ];
}
```

Now:

```
Customer::all();
```

Automatically becomes equivalent to:

```
SELECT *
FROM customers
WHERE tenant_id = 1;
```

For AlphaNet.

For Beta ISP, the same query becomes:

```
SELECT *
FROM customers
WHERE tenant_id = 2;
```

No need to manually add tenant filters to every ordinary Eloquent query.

**Security caveat:** Global scopes are defense in depth, not a complete authorization system. Raw SQL, unscoped queries, relationship mistakes and some bulk operations can bypass them. Use authorization policies and tenant ownership checks as well.

# **10. Add tenant isolation to the database schema**

Your customers table must contain a tenant identifier.

Example migration:

```
Schema::table('customers', function (Blueprint $table) {

    $table->foreignId('tenant_id')
        ->after('id')
        ->constrained('tenants')
        ->restrictOnDelete();

    $table->index(['tenant_id', 'id']);

    $table->unique(['tenant_id', 'phone']);

});
```

For a new table, put `tenant_id` directly into its original migration instead.

Apply the same ownership principle to:

- Routers
- PPPoE subscriptions
- Hotspot vouchers
- Transactions
- Technicians
- Support tickets
- SMS logs

Do not add `tenant_id` indiscriminately to central platform tables such as your global licensing plans.

# **11. Important correction to the middleware implementation**

There is one Laravel detail worth getting right: Laravel does not automatically inject arbitrary service dependencies into the third argument of `handle()`.

Use constructor injection instead.

Replace the middleware from section 5 with this corrected version:

```
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Models\Domain;
use App\Tenancy\TenantContext;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    public function __construct(
        private TenantContext $context
    ) {}

    public function handle(
        Request $request,
        Closure $next
    ): Response {

        $host = strtolower($request->getHost());

        $domain = Domain::query()
            ->with('tenant')
            ->where('domain', $host)
            ->first();

        abort_unless($domain, 404, 'Tenant not found');

        $tenant = $domain->tenant;

        abort_unless(
            $tenant && $tenant->status === 'active',
            403,
            'Tenant inactive'
        );

        $this->context->set($tenant);

        try {
            return $next($request);
        } finally {
            $this->context->clear();
        }
    }
}
```

# **12. Add an additional authentication security layer**

Resolving a tenant does not automatically mean the logged-in user belongs to that tenant.

For example, an AlphaNet administrator must not access Beta ISP simply by visiting its subdomain.

Create another middleware:

```
php artisan make:middleware EnsureTenantUser
```

`app/Http/Middleware/EnsureTenantUser.php`

```
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Tenancy\TenantContext;

class EnsureTenantUser
{
    public function __construct(
        private TenantContext $context
    ) {}

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        abort_unless($user, 401);

        abort_unless(
            (int) $user->tenant_id === $this->context->id(),
            403,
            'You cannot access another ISP account.'
        );

        return $next($request);
    }
}
```

Register it:

```
$middleware->alias([
    'tenant.resolve' => ResolveTenant::class,
    'tenant.user' => EnsureTenantUser::class,
]);
```

Then your authenticated routes become:

```
Route::domain('{subdomain}.alphaconnect.one')
    ->middleware('tenant.resolve')
    ->group(function () {

        Route::get('/login', [LoginController::class, 'show']);

        Route::middleware([
            'auth',
            'tenant.user',
        ])->group(function () {

            Route::get(
                '/dashboard',
                [DashboardController::class, 'index']
            );

        });

    });
```

The login process must also authenticate users against the resolved tenant, not just check their email and password globally.

# **13. How to test the architecture**

I would create automated tests for these scenarios before deploying.

| Test                                     | Expected result           |
| ---------------------------------------- | ------------------------- |
| Visit AlphaNet subdomain                 | Tenant ID 1               |
| Visit Beta ISP subdomain                 | Tenant ID 2               |
| Visit unregistered subdomain             | 404                       |
| Visit suspended ISP                      | 403                       |
| AlphaNet queries customers               | Only AlphaNet records     |
| Beta ISP queries customers               | Only Beta ISP records     |
| AlphaNet administrator accesses Beta ISP | 403                       |
| User submits another tenant's ID         | Rejected                  |
| Queue processes AlphaNet job             | AlphaNet context restored |

You should also test that context is cleared between requests, especially if you later deploy Laravel Octane.

# **14. What happens outside Laravel?**

Your application code is only one part of the implementation.

You must also configure DNS and your web server.

**Cloudflare DNS**

| Type | Name | Target         |
| ---- | ---- | -------------- |
| A    | `@`  | Your server IP |
| A    | `*`  | Your server IP |

**Nginx server configuration**

```
server {
    listen 443 ssl;
    server_name alphaconnect.one
                *.alphaconnect.one;

    root /var/www/alphaconnect/public;

    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php-fpm.sock;
        fastcgi_param SCRIPT_FILENAME
            $document_root$fastcgi_script_name;
    }
}
```

Illustrative Nginx configuration. Adjust the PHP-FPM socket, SSL configuration and security headers to your actual server.

**Wildcard SSL**

You need a valid wildcard certificate covering:

`*.alphaconnect.one`

Remember that a wildcard certificate for `*.alphaconnect.one` does not automatically cover the apex domain `alphaconnect.one`. Include both names in the certificate.

Also configure Laravel's trusted hosts to accept only your registered domain patterns and explicitly supported custom domains. Do not trust arbitrary incoming Host headers.

# **15. Final ALPHACONNECT implementation structure**

This is how I would organize the code in your Laravel project:

```
app/
│
├── Models/
│   ├── Tenant.php
│   ├── Domain.php
│   ├── Customer.php
│   │
│   └── Concerns/
│       └── BelongsToTenant.php
│
├── Tenancy/
│   └── TenantContext.php
│
├── Http/
│   └── Middleware/
│       ├── ResolveTenant.php
│       └── EnsureTenantUser.php
│
├── Providers/
│   └── AppServiceProvider.php
│
└── Services/
    └── Tenant/
        ├── TenantResolver.php
        └── TenantProvisioner.php
```

I would eventually extract domain lookup from the middleware into `TenantResolver.php` so that tenant identification is independently testable.

## **My final architectural advice**

There are three different responsibilities here:

| Component         | Responsibility                                       |
| ----------------- | ---------------------------------------------------- |
| `ResolveTenant`   | Identify which ISP owns the incoming hostname        |
| `TenantContext`   | Maintain the current ISP context                     |
| `BelongsToTenant` | Automatically restrict tenant-owned database queries |

Keep these responsibilities separate.

**One additional consideration:** Your tenant context must also be explicitly established when processing background jobs, scheduled tasks and WebSocket events. Those processes do not necessarily originate from an ISP subdomain.

For ALPHACONNECT, I would make this the foundation before building the router management, PPPoE, hotspot billing and M-Pesa modules on top of it.

other;
Subdomain routing separates how a user reaches your application from how your database stores their data. Because both happen in different layers of your stack, your routing setup stays the exact same whether you use one shared database or hundreds of separate ones.
Here is how a single request flows from a user's browser to the right tenant's data on your VPS.

Step 1: Wildcard DNS (*.yourapp.com)

• Single DNS Entry: Instead of creating a new DNS A record every time a customer signs up, you create one wildcard record (*.yourapp.com) pointing to your VPS's IPv4 address.
• Instant Subdomains: Any subdomain—such as acme.yourapp.com or beta.yourapp.com—automatically resolves to your VPS without touching DNS settings again.

Step 2: Wildcard SSL & Web Server (Nginx / Apache)

• One Certificate for All Tenants: You issue a single Let's Encrypt wildcard SSL certificate covering *.yourapp.com (via DNS-01 verification). Every tenant immediately gets HTTPS encryption.
• Single Virtual Host: Your web server (or DirectAdmin virtual host) accepts traffic for *.yourapp.com and forwards every request to your single running application instance, passing along the original Host header (e.g., Host: acme.yourapp.com).

Step 3: Application Middleware (Tenant Resolution)

Before any controller or page logic runs, a small piece of middleware intercepts every incoming HTTP request:
1. Extract Subdomain: It reads the Host header (acme.yourapp.com) and strips out the root domain to get the slug (acme).
2. Look Up Tenant: It checks a fast cache (like Redis) or a central tenants lookup table to verify that acme is active and retrieve their configuration.
3. Reject Unknowns: If acme does not exist, the middleware immediately returns a 404 Not Found page.

Step 4: Branching to Your Database Strategy

Once the middleware identifies acme (say, tenant_id = 42), this is the only point where the two database architectures differ:
• In a Shared Database Setup: Your middleware stores tenant_id = 42 in the request context (or sets SET app.current_tenant = 42 in PostgreSQL). Every SQL query automatically appends WHERE tenant_id = 42, using the exact same database connection pool.
• In a Database-Per-Tenant Setup: Your middleware looks up acme's specific database credentials (e.g., db_acme), dynamically opens or grabs a connection to db_acme, and binds it to the current request.

Why This Architecture Is So Clean

• Zero Infrastructure Changes at Signup: Onboarding a new tenant is just inserting a row in your tenants table—no DNS updates, SSL generation, or Nginx reloads required.
• Easy Future Upgrades: If you start with a shared database today and later land an enterprise client who demands their own isolated database, you only update Step 4 in your middleware without changing your URLs, SSL, or frontend co setup.



