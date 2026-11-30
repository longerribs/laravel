import{_ as s,o as a,c as e,a3 as p}from"./chunks/framework.qENJAizb.js";const d=JSON.parse('{"title":"1. Understand the architecture","description":"","frontmatter":{},"headers":[],"relativePath":"TenantResolver.md","filePath":"TenantResolver.md"}'),l={name:"TenantResolver.md"};function i(t,n,r,c,o,b){return a(),e("div",null,[...n[0]||(n[0]=[p(`<p>Below is a practical Laravel 12 implementation of how <strong>ALPHACONNECT resolves a subdomain to a specific ISP tenant using one shared MySQL database</strong>.</p><p>We will implement the actual request lifecycle, not just Laravel subdomain routing.</p><p>Our example:</p><ul><li><code>alphanet.alphaconnect.one</code> → AlphaNet → <code>tenant_id = 1</code></li><li><code>betaisp.alphaconnect.one</code> → Beta ISP → <code>tenant_id = 2</code></li></ul><p>Both tenants use the same database, but their application data remains isolated.</p><h1 id="_1-understand-the-architecture" tabindex="-1"><strong>1. Understand the architecture</strong> <a class="header-anchor" href="#_1-understand-the-architecture" aria-label="Permalink to &quot;**1. Understand the architecture**&quot;">​</a></h1><p><strong>Incoming HTTP request</strong></p><p><code>https://alphanet.alphaconnect.one/dashboard</code></p><p><strong>TenantResolver Middleware</strong></p><p>Extracts hostname: alphanet.alphaconnect.one</p><p><strong>MySQL: domains table</strong></p><p>Finds the matching domain record</p><p><strong>TenantContext</strong></p><h1 id="tenant-id-1" tabindex="-1"><strong>tenant_id = 1</strong> <a class="header-anchor" href="#tenant-id-1" aria-label="Permalink to &quot;**tenant_id = 1**&quot;">​</a></h1><p>AlphaNet identified</p><p><strong>Tenant-scoped Eloquent queries</strong></p><p><code>WHERE tenant_id = 1</code></p><p>The key idea is that the tenant is resolved once at the beginning of the request. Other application modules consume the established tenant context.</p><h1 id="_2-database-structure" tabindex="-1"><strong>2. Database structure</strong> <a class="header-anchor" href="#_2-database-structure" aria-label="Permalink to &quot;**2. Database structure**&quot;">​</a></h1><p>We need three foundational tables.</p><h2 id="a-tenants" tabindex="-1"><strong>A. tenants</strong> <a class="header-anchor" href="#a-tenants" aria-label="Permalink to &quot;**A. tenants**&quot;">​</a></h2><p>Stores the ISP accounts registered on ALPHACONNECT.</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>CREATE TABLE tenants (</span></span>
<span class="line"><span>    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,</span></span>
<span class="line"><span>    name VARCHAR(255) NOT NULL,</span></span>
<span class="line"><span>    slug VARCHAR(100) NOT NULL UNIQUE,</span></span>
<span class="line"><span>    status ENUM(&#39;active&#39;, &#39;suspended&#39;, &#39;pending&#39;)</span></span>
<span class="line"><span>        DEFAULT &#39;pending&#39;,</span></span>
<span class="line"><span>    created_at TIMESTAMP NULL,</span></span>
<span class="line"><span>    updated_at TIMESTAMP NULL</span></span>
<span class="line"><span>);</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br></div></div><h2 id="b-domains" tabindex="-1"><strong>B. domains</strong> <a class="header-anchor" href="#b-domains" aria-label="Permalink to &quot;**B. domains**&quot;">​</a></h2><p>Maps each hostname to its tenant.</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>CREATE TABLE domains (</span></span>
<span class="line"><span>    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    tenant_id BIGINT UNSIGNED NOT NULL,</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    domain VARCHAR(255) NOT NULL UNIQUE,</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    is_primary BOOLEAN DEFAULT TRUE,</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    created_at TIMESTAMP NULL,</span></span>
<span class="line"><span>    updated_at TIMESTAMP NULL,</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    FOREIGN KEY (tenant_id)</span></span>
<span class="line"><span>        REFERENCES tenants(id)</span></span>
<span class="line"><span>        ON DELETE CASCADE,</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    INDEX idx_tenant_id (tenant_id)</span></span>
<span class="line"><span>);</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br><span class="line-number">10</span><br><span class="line-number">11</span><br><span class="line-number">12</span><br><span class="line-number">13</span><br><span class="line-number">14</span><br><span class="line-number">15</span><br><span class="line-number">16</span><br><span class="line-number">17</span><br><span class="line-number">18</span><br></div></div><p>Why have a separate <code>domains</code> table?</p><p>Because later, an ISP might want to use its own domain instead of an ALPHACONNECT subdomain.</p><p>For example:</p><ul><li><code>alphanet.alphaconnect.one</code></li><li><code>billing.alphanet.co.ke</code></li></ul><p>Both can resolve to the same tenant.</p><h2 id="c-example-records" tabindex="-1"><strong>C. Example records</strong> <a class="header-anchor" href="#c-example-records" aria-label="Permalink to &quot;**C. Example records**&quot;">​</a></h2><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>INSERT INTO tenants (name, slug, status)</span></span>
<span class="line"><span>VALUES</span></span>
<span class="line"><span>(&#39;AlphaNet&#39;, &#39;alphanet&#39;, &#39;active&#39;),</span></span>
<span class="line"><span>(&#39;Beta ISP&#39;, &#39;betaisp&#39;, &#39;active&#39;);</span></span>
<span class="line"><span></span></span>
<span class="line"><span>INSERT INTO domains (tenant_id, domain)</span></span>
<span class="line"><span>VALUES</span></span>
<span class="line"><span>(1, &#39;alphanet.alphaconnect.one&#39;),</span></span>
<span class="line"><span>(2, &#39;betaisp.alphaconnect.one&#39;);</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br></div></div><p>Your database now knows which ISP owns each hostname.</p><h1 id="_3-create-the-tenant-model" tabindex="-1"><strong>3. Create the Tenant model</strong> <a class="header-anchor" href="#_3-create-the-tenant-model" aria-label="Permalink to &quot;**3. Create the Tenant model**&quot;">​</a></h1><p><code>app/Models/Tenant.php</code></p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>&lt;?php</span></span>
<span class="line"><span></span></span>
<span class="line"><span>namespace App\\Models;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>use Illuminate\\Database\\Eloquent\\Model;</span></span>
<span class="line"><span>use Illuminate\\Database\\Eloquent\\Relations\\HasMany;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>class Tenant extends Model</span></span>
<span class="line"><span>{</span></span>
<span class="line"><span>    protected $fillable = [</span></span>
<span class="line"><span>        &#39;name&#39;,</span></span>
<span class="line"><span>        &#39;slug&#39;,</span></span>
<span class="line"><span>        &#39;status&#39;,</span></span>
<span class="line"><span>    ];</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    public function domains(): HasMany</span></span>
<span class="line"><span>    {</span></span>
<span class="line"><span>        return $this-&gt;hasMany(Domain::class);</span></span>
<span class="line"><span>    }</span></span>
<span class="line"><span>}</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br><span class="line-number">10</span><br><span class="line-number">11</span><br><span class="line-number">12</span><br><span class="line-number">13</span><br><span class="line-number">14</span><br><span class="line-number">15</span><br><span class="line-number">16</span><br><span class="line-number">17</span><br><span class="line-number">18</span><br><span class="line-number">19</span><br><span class="line-number">20</span><br></div></div><p>Create the Domain model.</p><p><code>app/Models/Domain.php</code></p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>&lt;?php</span></span>
<span class="line"><span></span></span>
<span class="line"><span>namespace App\\Models;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>use Illuminate\\Database\\Eloquent\\Model;</span></span>
<span class="line"><span>use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>class Domain extends Model</span></span>
<span class="line"><span>{</span></span>
<span class="line"><span>    protected $fillable = [</span></span>
<span class="line"><span>        &#39;tenant_id&#39;,</span></span>
<span class="line"><span>        &#39;domain&#39;,</span></span>
<span class="line"><span>        &#39;is_primary&#39;,</span></span>
<span class="line"><span>    ];</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    public function tenant(): BelongsTo</span></span>
<span class="line"><span>    {</span></span>
<span class="line"><span>        return $this-&gt;belongsTo(Tenant::class);</span></span>
<span class="line"><span>    }</span></span>
<span class="line"><span>}</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br><span class="line-number">10</span><br><span class="line-number">11</span><br><span class="line-number">12</span><br><span class="line-number">13</span><br><span class="line-number">14</span><br><span class="line-number">15</span><br><span class="line-number">16</span><br><span class="line-number">17</span><br><span class="line-number">18</span><br><span class="line-number">19</span><br><span class="line-number">20</span><br></div></div><h1 id="_4-create-tenantcontext" tabindex="-1"><strong>4. Create TenantContext</strong> <a class="header-anchor" href="#_4-create-tenantcontext" aria-label="Permalink to &quot;**4. Create TenantContext**&quot;">​</a></h1><p>This is one of the most important components.</p><p>It stores the currently resolved tenant so that other parts of Laravel can access it.</p><p><code>app/Tenancy/TenantContext.php</code></p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>&lt;?php</span></span>
<span class="line"><span></span></span>
<span class="line"><span>namespace App\\Tenancy;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>use App\\Models\\Tenant;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>class TenantContext</span></span>
<span class="line"><span>{</span></span>
<span class="line"><span>    private ?Tenant $tenant = null;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    public function set(Tenant $tenant): void</span></span>
<span class="line"><span>    {</span></span>
<span class="line"><span>        $this-&gt;tenant = $tenant;</span></span>
<span class="line"><span>    }</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    public function get(): ?Tenant</span></span>
<span class="line"><span>    {</span></span>
<span class="line"><span>        return $this-&gt;tenant;</span></span>
<span class="line"><span>    }</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    public function id(): int</span></span>
<span class="line"><span>    {</span></span>
<span class="line"><span>        if (!$this-&gt;tenant) {</span></span>
<span class="line"><span>            throw new \\LogicException(</span></span>
<span class="line"><span>                &#39;Tenant context has not been initialized.&#39;</span></span>
<span class="line"><span>            );</span></span>
<span class="line"><span>        }</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        return $this-&gt;tenant-&gt;id;</span></span>
<span class="line"><span>    }</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    public function clear(): void</span></span>
<span class="line"><span>    {</span></span>
<span class="line"><span>        $this-&gt;tenant = null;</span></span>
<span class="line"><span>    }</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    public function hasTenant(): bool</span></span>
<span class="line"><span>    {</span></span>
<span class="line"><span>        return $this-&gt;tenant !== null;</span></span>
<span class="line"><span>    }</span></span>
<span class="line"><span>}</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br><span class="line-number">10</span><br><span class="line-number">11</span><br><span class="line-number">12</span><br><span class="line-number">13</span><br><span class="line-number">14</span><br><span class="line-number">15</span><br><span class="line-number">16</span><br><span class="line-number">17</span><br><span class="line-number">18</span><br><span class="line-number">19</span><br><span class="line-number">20</span><br><span class="line-number">21</span><br><span class="line-number">22</span><br><span class="line-number">23</span><br><span class="line-number">24</span><br><span class="line-number">25</span><br><span class="line-number">26</span><br><span class="line-number">27</span><br><span class="line-number">28</span><br><span class="line-number">29</span><br><span class="line-number">30</span><br><span class="line-number">31</span><br><span class="line-number">32</span><br><span class="line-number">33</span><br><span class="line-number">34</span><br><span class="line-number">35</span><br><span class="line-number">36</span><br><span class="line-number">37</span><br><span class="line-number">38</span><br><span class="line-number">39</span><br><span class="line-number">40</span><br><span class="line-number">41</span><br></div></div><p>Register it as a scoped dependency.</p><p><code>app/Providers/AppServiceProvider.php</code></p><p>Inside <code>register()</code>:</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>use App\\Tenancy\\TenantContext;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>public function register(): void</span></span>
<span class="line"><span>{</span></span>
<span class="line"><span>    $this-&gt;app-&gt;scoped(</span></span>
<span class="line"><span>        TenantContext::class,</span></span>
<span class="line"><span>        fn () =&gt; new TenantContext()</span></span>
<span class="line"><span>    );</span></span>
<span class="line"><span>}</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br></div></div><p><strong>Why scoped instead of singleton?</strong></p><p>Laravel can run in long-lived application servers such as Octane. A singleton can retain one ISP&#39;s context between requests if not carefully managed.</p><p>A scoped instance is designed to be reset between application request lifecycles.</p><h1 id="_5-create-tenantresolver-middleware" tabindex="-1"><strong>5. Create TenantResolver middleware</strong> <a class="header-anchor" href="#_5-create-tenantresolver-middleware" aria-label="Permalink to &quot;**5. Create TenantResolver middleware**&quot;">​</a></h1><p>This is where the actual subdomain resolution happens.</p><p>Run:</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>php artisan make:middleware ResolveTenant</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br></div></div><p><code>app/Http/Middleware/ResolveTenant.php</code></p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>&lt;?php</span></span>
<span class="line"><span></span></span>
<span class="line"><span>namespace App\\Http\\Middleware;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>use Closure;</span></span>
<span class="line"><span>use Illuminate\\Http\\Request;</span></span>
<span class="line"><span>use App\\Models\\Domain;</span></span>
<span class="line"><span>use App\\Tenancy\\TenantContext;</span></span>
<span class="line"><span>use Symfony\\Component\\HttpFoundation\\Response;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>class ResolveTenant</span></span>
<span class="line"><span>{</span></span>
<span class="line"><span>    public function handle(</span></span>
<span class="line"><span>        Request $request,</span></span>
<span class="line"><span>        Closure $next,</span></span>
<span class="line"><span>        TenantContext $context</span></span>
<span class="line"><span>    ): Response {</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        // 1. Get the incoming hostname</span></span>
<span class="line"><span>        $host = strtolower($request-&gt;getHost());</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        // 2. Find the registered domain</span></span>
<span class="line"><span>        $domain = Domain::query()</span></span>
<span class="line"><span>            -&gt;with(&#39;tenant&#39;)</span></span>
<span class="line"><span>            -&gt;where(&#39;domain&#39;, $host)</span></span>
<span class="line"><span>            -&gt;first();</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        // 3. Reject unknown domains</span></span>
<span class="line"><span>        abort_unless($domain, 404, &#39;Tenant not found&#39;);</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        $tenant = $domain-&gt;tenant;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        // 4. Reject inactive tenants</span></span>
<span class="line"><span>        abort_unless(</span></span>
<span class="line"><span>            $tenant &amp;&amp; $tenant-&gt;status === &#39;active&#39;,</span></span>
<span class="line"><span>            403,</span></span>
<span class="line"><span>            &#39;Tenant is inactive&#39;</span></span>
<span class="line"><span>        );</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        // 5. Establish tenant context</span></span>
<span class="line"><span>        $context-&gt;set($tenant);</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        // 6. Continue request processing</span></span>
<span class="line"><span>        try {</span></span>
<span class="line"><span>            return $next($request);</span></span>
<span class="line"><span>        } finally {</span></span>
<span class="line"><span>            // Prevent context leaking into another request</span></span>
<span class="line"><span>            $context-&gt;clear();</span></span>
<span class="line"><span>        }</span></span>
<span class="line"><span>    }</span></span>
<span class="line"><span>}</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br><span class="line-number">10</span><br><span class="line-number">11</span><br><span class="line-number">12</span><br><span class="line-number">13</span><br><span class="line-number">14</span><br><span class="line-number">15</span><br><span class="line-number">16</span><br><span class="line-number">17</span><br><span class="line-number">18</span><br><span class="line-number">19</span><br><span class="line-number">20</span><br><span class="line-number">21</span><br><span class="line-number">22</span><br><span class="line-number">23</span><br><span class="line-number">24</span><br><span class="line-number">25</span><br><span class="line-number">26</span><br><span class="line-number">27</span><br><span class="line-number">28</span><br><span class="line-number">29</span><br><span class="line-number">30</span><br><span class="line-number">31</span><br><span class="line-number">32</span><br><span class="line-number">33</span><br><span class="line-number">34</span><br><span class="line-number">35</span><br><span class="line-number">36</span><br><span class="line-number">37</span><br><span class="line-number">38</span><br><span class="line-number">39</span><br><span class="line-number">40</span><br><span class="line-number">41</span><br><span class="line-number">42</span><br><span class="line-number">43</span><br><span class="line-number">44</span><br><span class="line-number">45</span><br><span class="line-number">46</span><br><span class="line-number">47</span><br><span class="line-number">48</span><br><span class="line-number">49</span><br><span class="line-number">50</span><br><span class="line-number">51</span><br></div></div><p>Let&#39;s understand what happens.</p><p>When someone visits:</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>alphanet.alphaconnect.one</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br></div></div><p>Laravel executes:</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>$request-&gt;getHost();</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br></div></div><p>It returns:</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>alphanet.alphaconnect.one</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br></div></div><p>The middleware executes:</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>Domain::where(</span></span>
<span class="line"><span>    &#39;domain&#39;,</span></span>
<span class="line"><span>    &#39;alphanet.alphaconnect.one&#39;</span></span>
<span class="line"><span>)-&gt;first();</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br></div></div><p>The matching database record returns:</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>tenant_id = 1</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br></div></div><p>Then:</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>$context-&gt;set($tenant);</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br></div></div><p>Now the rest of the request can identify AlphaNet.</p><h1 id="_6-register-the-middleware-in-laravel-12" tabindex="-1"><strong>6. Register the middleware in Laravel 12</strong> <a class="header-anchor" href="#_6-register-the-middleware-in-laravel-12" aria-label="Permalink to &quot;**6. Register the middleware in Laravel 12**&quot;">​</a></h1><p>Open:</p><p><code>bootstrap/app.php</code></p><p>Add the middleware alias.</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>use Illuminate\\Foundation\\Application;</span></span>
<span class="line"><span>use Illuminate\\Foundation\\Configuration\\Exceptions;</span></span>
<span class="line"><span>use Illuminate\\Foundation\\Configuration\\Middleware;</span></span>
<span class="line"><span>use App\\Http\\Middleware\\ResolveTenant;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>return Application::configure(</span></span>
<span class="line"><span>    basePath: dirname(__DIR__)</span></span>
<span class="line"><span>)</span></span>
<span class="line"><span>    -&gt;withRouting(</span></span>
<span class="line"><span>        web: __DIR__.&#39;/../routes/web.php&#39;,</span></span>
<span class="line"><span>        commands: __DIR__.&#39;/../routes/console.php&#39;,</span></span>
<span class="line"><span>        health: &#39;/up&#39;,</span></span>
<span class="line"><span>    )</span></span>
<span class="line"><span>    -&gt;withMiddleware(function (Middleware $middleware) {</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        $middleware-&gt;alias([</span></span>
<span class="line"><span>            &#39;tenant.resolve&#39; =&gt; ResolveTenant::class,</span></span>
<span class="line"><span>        ]);</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    })</span></span>
<span class="line"><span>    -&gt;withExceptions(function (Exceptions $exceptions) {</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    })</span></span>
<span class="line"><span>    -&gt;create();</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br><span class="line-number">10</span><br><span class="line-number">11</span><br><span class="line-number">12</span><br><span class="line-number">13</span><br><span class="line-number">14</span><br><span class="line-number">15</span><br><span class="line-number">16</span><br><span class="line-number">17</span><br><span class="line-number">18</span><br><span class="line-number">19</span><br><span class="line-number">20</span><br><span class="line-number">21</span><br><span class="line-number">22</span><br><span class="line-number">23</span><br><span class="line-number">24</span><br></div></div><h1 id="_7-configure-subdomain-routing" tabindex="-1"><strong>7. Configure subdomain routing</strong> <a class="header-anchor" href="#_7-configure-subdomain-routing" aria-label="Permalink to &quot;**7. Configure subdomain routing**&quot;">​</a></h1><p>Open:</p><p><code>routes/web.php</code></p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>&lt;?php</span></span>
<span class="line"><span></span></span>
<span class="line"><span>use Illuminate\\Support\\Facades\\Route;</span></span>
<span class="line"><span>use App\\Http\\Controllers\\DashboardController;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>// Tenant-specific application routes</span></span>
<span class="line"><span></span></span>
<span class="line"><span>Route::domain(&#39;{subdomain}.alphaconnect.one&#39;)</span></span>
<span class="line"><span>    -&gt;middleware([</span></span>
<span class="line"><span>        &#39;web&#39;,</span></span>
<span class="line"><span>        &#39;tenant.resolve&#39;,</span></span>
<span class="line"><span>    ])</span></span>
<span class="line"><span>    -&gt;group(function () {</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        Route::get(&#39;/login&#39;, function () {</span></span>
<span class="line"><span>            return view(&#39;auth.login&#39;);</span></span>
<span class="line"><span>        })-&gt;name(&#39;tenant.login&#39;);</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        Route::middleware([&#39;auth&#39;])</span></span>
<span class="line"><span>            -&gt;group(function () {</span></span>
<span class="line"><span></span></span>
<span class="line"><span>                Route::get(</span></span>
<span class="line"><span>                    &#39;/dashboard&#39;,</span></span>
<span class="line"><span>                    [DashboardController::class, &#39;index&#39;]</span></span>
<span class="line"><span>                )-&gt;name(&#39;tenant.dashboard&#39;);</span></span>
<span class="line"><span></span></span>
<span class="line"><span>            });</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    });</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br><span class="line-number">10</span><br><span class="line-number">11</span><br><span class="line-number">12</span><br><span class="line-number">13</span><br><span class="line-number">14</span><br><span class="line-number">15</span><br><span class="line-number">16</span><br><span class="line-number">17</span><br><span class="line-number">18</span><br><span class="line-number">19</span><br><span class="line-number">20</span><br><span class="line-number">21</span><br><span class="line-number">22</span><br><span class="line-number">23</span><br><span class="line-number">24</span><br><span class="line-number">25</span><br><span class="line-number">26</span><br><span class="line-number">27</span><br><span class="line-number">28</span><br><span class="line-number">29</span><br></div></div><p>This tells Laravel to recognize tenant subdomains.</p><p>For example:</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>alphanet.alphaconnect.one/dashboard</span></span>
<span class="line"><span>betaisp.alphaconnect.one/dashboard</span></span>
<span class="line"><span>molonet.alphaconnect.one/dashboard</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br></div></div><p>All three resolve through the same route definition.</p><p><strong>Important:</strong> <code>Route::domain()</code> handles routing; <code>ResolveTenant</code> performs the actual database lookup. You need both.</p><h1 id="_8-access-the-resolved-tenant-anywhere-in-laravel" tabindex="-1"><strong>8. Access the resolved tenant anywhere in Laravel</strong> <a class="header-anchor" href="#_8-access-the-resolved-tenant-anywhere-in-laravel" aria-label="Permalink to &quot;**8. Access the resolved tenant anywhere in Laravel**&quot;">​</a></h1><p>Now the interesting part.</p><p>Suppose you have a dashboard controller.</p><p><code>app/Http/Controllers/DashboardController.php</code></p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>&lt;?php</span></span>
<span class="line"><span></span></span>
<span class="line"><span>namespace App\\Http\\Controllers;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>use App\\Tenancy\\TenantContext;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>class DashboardController extends Controller</span></span>
<span class="line"><span>{</span></span>
<span class="line"><span>    public function index(TenantContext $context)</span></span>
<span class="line"><span>    {</span></span>
<span class="line"><span>        $tenant = $context-&gt;get();</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        return inertia(&#39;Dashboard/Index&#39;, [</span></span>
<span class="line"><span>            &#39;tenant&#39; =&gt; [</span></span>
<span class="line"><span>                &#39;id&#39; =&gt; $tenant-&gt;id,</span></span>
<span class="line"><span>                &#39;name&#39; =&gt; $tenant-&gt;name,</span></span>
<span class="line"><span>                &#39;slug&#39; =&gt; $tenant-&gt;slug,</span></span>
<span class="line"><span>            ],</span></span>
<span class="line"><span>        ]);</span></span>
<span class="line"><span>    }</span></span>
<span class="line"><span>}</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br><span class="line-number">10</span><br><span class="line-number">11</span><br><span class="line-number">12</span><br><span class="line-number">13</span><br><span class="line-number">14</span><br><span class="line-number">15</span><br><span class="line-number">16</span><br><span class="line-number">17</span><br><span class="line-number">18</span><br><span class="line-number">19</span><br><span class="line-number">20</span><br><span class="line-number">21</span><br></div></div><p>When AlphaNet logs in, the dashboard receives:</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>{</span></span>
<span class="line"><span>    &quot;tenant&quot;: {</span></span>
<span class="line"><span>        &quot;id&quot;: 1,</span></span>
<span class="line"><span>        &quot;name&quot;: &quot;AlphaNet&quot;,</span></span>
<span class="line"><span>        &quot;slug&quot;: &quot;alphanet&quot;</span></span>
<span class="line"><span>    }</span></span>
<span class="line"><span>}</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br></div></div><p>When Beta ISP logs in, it receives:</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>{</span></span>
<span class="line"><span>    &quot;tenant&quot;: {</span></span>
<span class="line"><span>        &quot;id&quot;: 2,</span></span>
<span class="line"><span>        &quot;name&quot;: &quot;Beta ISP&quot;,</span></span>
<span class="line"><span>        &quot;slug&quot;: &quot;betaisp&quot;</span></span>
<span class="line"><span>    }</span></span>
<span class="line"><span>}</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br></div></div><p>The application is the same. The tenant context changes.</p><h1 id="_9-automatically-isolate-database-queries" tabindex="-1"><strong>9. Automatically isolate database queries</strong> <a class="header-anchor" href="#_9-automatically-isolate-database-queries" aria-label="Permalink to &quot;**9. Automatically isolate database queries**&quot;">​</a></h1><p>This is where we make the architecture useful across all ALPHACONNECT modules.</p><p>Suppose both AlphaNet and Beta ISP have customers.</p><p>Your <code>customers</code> table looks like:</p><table tabindex="0"><thead><tr><th>id</th><th>tenant_id</th><th>customer_name</th></tr></thead><tbody><tr><td>1</td><td>1</td><td>John</td></tr><tr><td>2</td><td>1</td><td>Mary</td></tr><tr><td>3</td><td>2</td><td>Peter</td></tr><tr><td>4</td><td>2</td><td>James</td></tr></tbody></table><p>We want this:</p><ul><li>AlphaNet sees John and Mary.</li><li>Beta ISP sees Peter and James.</li></ul><p>Instead of remembering to add <code>where(&#39;tenant_id&#39;, ...)</code> everywhere, create a reusable Eloquent trait.</p><p><code>app/Models/Concerns/BelongsToTenant.php</code></p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>&lt;?php</span></span>
<span class="line"><span></span></span>
<span class="line"><span>namespace App\\Models\\Concerns;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>use App\\Tenancy\\TenantContext;</span></span>
<span class="line"><span>use Illuminate\\Database\\Eloquent\\Builder;</span></span>
<span class="line"><span>use Illuminate\\Database\\Eloquent\\Model;</span></span>
<span class="line"><span>use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;</span></span>
<span class="line"><span>use LogicException;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>trait BelongsToTenant</span></span>
<span class="line"><span>{</span></span>
<span class="line"><span>    protected static function bootBelongsToTenant(): void</span></span>
<span class="line"><span>    {</span></span>
<span class="line"><span>        // Automatically scope all queries</span></span>
<span class="line"><span>        static::addGlobalScope(</span></span>
<span class="line"><span>            &#39;tenant&#39;,</span></span>
<span class="line"><span>            function (Builder $builder) {</span></span>
<span class="line"><span></span></span>
<span class="line"><span>                $tenantId = app(TenantContext::class)-&gt;id();</span></span>
<span class="line"><span></span></span>
<span class="line"><span>                $builder-&gt;where(</span></span>
<span class="line"><span>                    $builder-&gt;getModel()-&gt;qualifyColumn(&#39;tenant_id&#39;),</span></span>
<span class="line"><span>                    $tenantId</span></span>
<span class="line"><span>                );</span></span>
<span class="line"><span>            }</span></span>
<span class="line"><span>        );</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        // Automatically assign tenant when creating records</span></span>
<span class="line"><span>        static::creating(function (Model $model) {</span></span>
<span class="line"><span></span></span>
<span class="line"><span>            $tenantId = app(TenantContext::class)-&gt;id();</span></span>
<span class="line"><span></span></span>
<span class="line"><span>            if (</span></span>
<span class="line"><span>                $model-&gt;tenant_id !== null &amp;&amp;</span></span>
<span class="line"><span>                (int) $model-&gt;tenant_id !== $tenantId</span></span>
<span class="line"><span>            ) {</span></span>
<span class="line"><span>                throw new LogicException(</span></span>
<span class="line"><span>                    &#39;Cannot create a record for another tenant.&#39;</span></span>
<span class="line"><span>                );</span></span>
<span class="line"><span>            }</span></span>
<span class="line"><span></span></span>
<span class="line"><span>            $model-&gt;tenant_id = $tenantId;</span></span>
<span class="line"><span>        });</span></span>
<span class="line"><span>    }</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    public function tenant(): BelongsTo</span></span>
<span class="line"><span>    {</span></span>
<span class="line"><span>        return $this-&gt;belongsTo(</span></span>
<span class="line"><span>            \\App\\Models\\Tenant::class</span></span>
<span class="line"><span>        );</span></span>
<span class="line"><span>    }</span></span>
<span class="line"><span>}</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br><span class="line-number">10</span><br><span class="line-number">11</span><br><span class="line-number">12</span><br><span class="line-number">13</span><br><span class="line-number">14</span><br><span class="line-number">15</span><br><span class="line-number">16</span><br><span class="line-number">17</span><br><span class="line-number">18</span><br><span class="line-number">19</span><br><span class="line-number">20</span><br><span class="line-number">21</span><br><span class="line-number">22</span><br><span class="line-number">23</span><br><span class="line-number">24</span><br><span class="line-number">25</span><br><span class="line-number">26</span><br><span class="line-number">27</span><br><span class="line-number">28</span><br><span class="line-number">29</span><br><span class="line-number">30</span><br><span class="line-number">31</span><br><span class="line-number">32</span><br><span class="line-number">33</span><br><span class="line-number">34</span><br><span class="line-number">35</span><br><span class="line-number">36</span><br><span class="line-number">37</span><br><span class="line-number">38</span><br><span class="line-number">39</span><br><span class="line-number">40</span><br><span class="line-number">41</span><br><span class="line-number">42</span><br><span class="line-number">43</span><br><span class="line-number">44</span><br><span class="line-number">45</span><br><span class="line-number">46</span><br><span class="line-number">47</span><br><span class="line-number">48</span><br><span class="line-number">49</span><br><span class="line-number">50</span><br><span class="line-number">51</span><br><span class="line-number">52</span><br><span class="line-number">53</span><br></div></div><p>Add the trait to your Customer model.</p><p><code>app/Models/Customer.php</code></p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>&lt;?php</span></span>
<span class="line"><span></span></span>
<span class="line"><span>namespace App\\Models;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>use Illuminate\\Database\\Eloquent\\Model;</span></span>
<span class="line"><span>use App\\Models\\Concerns\\BelongsToTenant;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>class Customer extends Model</span></span>
<span class="line"><span>{</span></span>
<span class="line"><span>    use BelongsToTenant;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    protected $fillable = [</span></span>
<span class="line"><span>        &#39;name&#39;,</span></span>
<span class="line"><span>        &#39;phone&#39;,</span></span>
<span class="line"><span>        &#39;email&#39;,</span></span>
<span class="line"><span>    ];</span></span>
<span class="line"><span>}</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br><span class="line-number">10</span><br><span class="line-number">11</span><br><span class="line-number">12</span><br><span class="line-number">13</span><br><span class="line-number">14</span><br><span class="line-number">15</span><br><span class="line-number">16</span><br><span class="line-number">17</span><br></div></div><p>Now:</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>Customer::all();</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br></div></div><p>Automatically becomes equivalent to:</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>SELECT *</span></span>
<span class="line"><span>FROM customers</span></span>
<span class="line"><span>WHERE tenant_id = 1;</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br></div></div><p>For AlphaNet.</p><p>For Beta ISP, the same query becomes:</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>SELECT *</span></span>
<span class="line"><span>FROM customers</span></span>
<span class="line"><span>WHERE tenant_id = 2;</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br></div></div><p>No need to manually add tenant filters to every ordinary Eloquent query.</p><p><strong>Security caveat:</strong> Global scopes are defense in depth, not a complete authorization system. Raw SQL, unscoped queries, relationship mistakes and some bulk operations can bypass them. Use authorization policies and tenant ownership checks as well.</p><h1 id="_10-add-tenant-isolation-to-the-database-schema" tabindex="-1"><strong>10. Add tenant isolation to the database schema</strong> <a class="header-anchor" href="#_10-add-tenant-isolation-to-the-database-schema" aria-label="Permalink to &quot;**10. Add tenant isolation to the database schema**&quot;">​</a></h1><p>Your customers table must contain a tenant identifier.</p><p>Example migration:</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>Schema::table(&#39;customers&#39;, function (Blueprint $table) {</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    $table-&gt;foreignId(&#39;tenant_id&#39;)</span></span>
<span class="line"><span>        -&gt;after(&#39;id&#39;)</span></span>
<span class="line"><span>        -&gt;constrained(&#39;tenants&#39;)</span></span>
<span class="line"><span>        -&gt;restrictOnDelete();</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    $table-&gt;index([&#39;tenant_id&#39;, &#39;id&#39;]);</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    $table-&gt;unique([&#39;tenant_id&#39;, &#39;phone&#39;]);</span></span>
<span class="line"><span></span></span>
<span class="line"><span>});</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br><span class="line-number">10</span><br><span class="line-number">11</span><br><span class="line-number">12</span><br></div></div><p>For a new table, put <code>tenant_id</code> directly into its original migration instead.</p><p>Apply the same ownership principle to:</p><ul><li>Routers</li><li>PPPoE subscriptions</li><li>Hotspot vouchers</li><li>Transactions</li><li>Technicians</li><li>Support tickets</li><li>SMS logs</li></ul><p>Do not add <code>tenant_id</code> indiscriminately to central platform tables such as your global licensing plans.</p><h1 id="_11-important-correction-to-the-middleware-implementation" tabindex="-1"><strong>11. Important correction to the middleware implementation</strong> <a class="header-anchor" href="#_11-important-correction-to-the-middleware-implementation" aria-label="Permalink to &quot;**11. Important correction to the middleware implementation**&quot;">​</a></h1><p>There is one Laravel detail worth getting right: Laravel does not automatically inject arbitrary service dependencies into the third argument of <code>handle()</code>.</p><p>Use constructor injection instead.</p><p>Replace the middleware from section 5 with this corrected version:</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>&lt;?php</span></span>
<span class="line"><span></span></span>
<span class="line"><span>namespace App\\Http\\Middleware;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>use Closure;</span></span>
<span class="line"><span>use Illuminate\\Http\\Request;</span></span>
<span class="line"><span>use App\\Models\\Domain;</span></span>
<span class="line"><span>use App\\Tenancy\\TenantContext;</span></span>
<span class="line"><span>use Symfony\\Component\\HttpFoundation\\Response;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>class ResolveTenant</span></span>
<span class="line"><span>{</span></span>
<span class="line"><span>    public function __construct(</span></span>
<span class="line"><span>        private TenantContext $context</span></span>
<span class="line"><span>    ) {}</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    public function handle(</span></span>
<span class="line"><span>        Request $request,</span></span>
<span class="line"><span>        Closure $next</span></span>
<span class="line"><span>    ): Response {</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        $host = strtolower($request-&gt;getHost());</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        $domain = Domain::query()</span></span>
<span class="line"><span>            -&gt;with(&#39;tenant&#39;)</span></span>
<span class="line"><span>            -&gt;where(&#39;domain&#39;, $host)</span></span>
<span class="line"><span>            -&gt;first();</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        abort_unless($domain, 404, &#39;Tenant not found&#39;);</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        $tenant = $domain-&gt;tenant;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        abort_unless(</span></span>
<span class="line"><span>            $tenant &amp;&amp; $tenant-&gt;status === &#39;active&#39;,</span></span>
<span class="line"><span>            403,</span></span>
<span class="line"><span>            &#39;Tenant inactive&#39;</span></span>
<span class="line"><span>        );</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        $this-&gt;context-&gt;set($tenant);</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        try {</span></span>
<span class="line"><span>            return $next($request);</span></span>
<span class="line"><span>        } finally {</span></span>
<span class="line"><span>            $this-&gt;context-&gt;clear();</span></span>
<span class="line"><span>        }</span></span>
<span class="line"><span>    }</span></span>
<span class="line"><span>}</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br><span class="line-number">10</span><br><span class="line-number">11</span><br><span class="line-number">12</span><br><span class="line-number">13</span><br><span class="line-number">14</span><br><span class="line-number">15</span><br><span class="line-number">16</span><br><span class="line-number">17</span><br><span class="line-number">18</span><br><span class="line-number">19</span><br><span class="line-number">20</span><br><span class="line-number">21</span><br><span class="line-number">22</span><br><span class="line-number">23</span><br><span class="line-number">24</span><br><span class="line-number">25</span><br><span class="line-number">26</span><br><span class="line-number">27</span><br><span class="line-number">28</span><br><span class="line-number">29</span><br><span class="line-number">30</span><br><span class="line-number">31</span><br><span class="line-number">32</span><br><span class="line-number">33</span><br><span class="line-number">34</span><br><span class="line-number">35</span><br><span class="line-number">36</span><br><span class="line-number">37</span><br><span class="line-number">38</span><br><span class="line-number">39</span><br><span class="line-number">40</span><br><span class="line-number">41</span><br><span class="line-number">42</span><br><span class="line-number">43</span><br><span class="line-number">44</span><br><span class="line-number">45</span><br><span class="line-number">46</span><br><span class="line-number">47</span><br></div></div><h1 id="_12-add-an-additional-authentication-security-layer" tabindex="-1"><strong>12. Add an additional authentication security layer</strong> <a class="header-anchor" href="#_12-add-an-additional-authentication-security-layer" aria-label="Permalink to &quot;**12. Add an additional authentication security layer**&quot;">​</a></h1><p>Resolving a tenant does not automatically mean the logged-in user belongs to that tenant.</p><p>For example, an AlphaNet administrator must not access Beta ISP simply by visiting its subdomain.</p><p>Create another middleware:</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>php artisan make:middleware EnsureTenantUser</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br></div></div><p><code>app/Http/Middleware/EnsureTenantUser.php</code></p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>&lt;?php</span></span>
<span class="line"><span></span></span>
<span class="line"><span>namespace App\\Http\\Middleware;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>use Closure;</span></span>
<span class="line"><span>use Illuminate\\Http\\Request;</span></span>
<span class="line"><span>use App\\Tenancy\\TenantContext;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>class EnsureTenantUser</span></span>
<span class="line"><span>{</span></span>
<span class="line"><span>    public function __construct(</span></span>
<span class="line"><span>        private TenantContext $context</span></span>
<span class="line"><span>    ) {}</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    public function handle(Request $request, Closure $next)</span></span>
<span class="line"><span>    {</span></span>
<span class="line"><span>        $user = $request-&gt;user();</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        abort_unless($user, 401);</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        abort_unless(</span></span>
<span class="line"><span>            (int) $user-&gt;tenant_id === $this-&gt;context-&gt;id(),</span></span>
<span class="line"><span>            403,</span></span>
<span class="line"><span>            &#39;You cannot access another ISP account.&#39;</span></span>
<span class="line"><span>        );</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        return $next($request);</span></span>
<span class="line"><span>    }</span></span>
<span class="line"><span>}</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br><span class="line-number">10</span><br><span class="line-number">11</span><br><span class="line-number">12</span><br><span class="line-number">13</span><br><span class="line-number">14</span><br><span class="line-number">15</span><br><span class="line-number">16</span><br><span class="line-number">17</span><br><span class="line-number">18</span><br><span class="line-number">19</span><br><span class="line-number">20</span><br><span class="line-number">21</span><br><span class="line-number">22</span><br><span class="line-number">23</span><br><span class="line-number">24</span><br><span class="line-number">25</span><br><span class="line-number">26</span><br><span class="line-number">27</span><br><span class="line-number">28</span><br><span class="line-number">29</span><br></div></div><p>Register it:</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>$middleware-&gt;alias([</span></span>
<span class="line"><span>    &#39;tenant.resolve&#39; =&gt; ResolveTenant::class,</span></span>
<span class="line"><span>    &#39;tenant.user&#39; =&gt; EnsureTenantUser::class,</span></span>
<span class="line"><span>]);</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br></div></div><p>Then your authenticated routes become:</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>Route::domain(&#39;{subdomain}.alphaconnect.one&#39;)</span></span>
<span class="line"><span>    -&gt;middleware(&#39;tenant.resolve&#39;)</span></span>
<span class="line"><span>    -&gt;group(function () {</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        Route::get(&#39;/login&#39;, [LoginController::class, &#39;show&#39;]);</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        Route::middleware([</span></span>
<span class="line"><span>            &#39;auth&#39;,</span></span>
<span class="line"><span>            &#39;tenant.user&#39;,</span></span>
<span class="line"><span>        ])-&gt;group(function () {</span></span>
<span class="line"><span></span></span>
<span class="line"><span>            Route::get(</span></span>
<span class="line"><span>                &#39;/dashboard&#39;,</span></span>
<span class="line"><span>                [DashboardController::class, &#39;index&#39;]</span></span>
<span class="line"><span>            );</span></span>
<span class="line"><span></span></span>
<span class="line"><span>        });</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    });</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br><span class="line-number">10</span><br><span class="line-number">11</span><br><span class="line-number">12</span><br><span class="line-number">13</span><br><span class="line-number">14</span><br><span class="line-number">15</span><br><span class="line-number">16</span><br><span class="line-number">17</span><br><span class="line-number">18</span><br><span class="line-number">19</span><br></div></div><p>The login process must also authenticate users against the resolved tenant, not just check their email and password globally.</p><h1 id="_13-how-to-test-the-architecture" tabindex="-1"><strong>13. How to test the architecture</strong> <a class="header-anchor" href="#_13-how-to-test-the-architecture" aria-label="Permalink to &quot;**13. How to test the architecture**&quot;">​</a></h1><p>I would create automated tests for these scenarios before deploying.</p><table tabindex="0"><thead><tr><th>Test</th><th>Expected result</th></tr></thead><tbody><tr><td>Visit AlphaNet subdomain</td><td>Tenant ID 1</td></tr><tr><td>Visit Beta ISP subdomain</td><td>Tenant ID 2</td></tr><tr><td>Visit unregistered subdomain</td><td>404</td></tr><tr><td>Visit suspended ISP</td><td>403</td></tr><tr><td>AlphaNet queries customers</td><td>Only AlphaNet records</td></tr><tr><td>Beta ISP queries customers</td><td>Only Beta ISP records</td></tr><tr><td>AlphaNet administrator accesses Beta ISP</td><td>403</td></tr><tr><td>User submits another tenant&#39;s ID</td><td>Rejected</td></tr><tr><td>Queue processes AlphaNet job</td><td>AlphaNet context restored</td></tr></tbody></table><p>You should also test that context is cleared between requests, especially if you later deploy Laravel Octane.</p><h1 id="_14-what-happens-outside-laravel" tabindex="-1"><strong>14. What happens outside Laravel?</strong> <a class="header-anchor" href="#_14-what-happens-outside-laravel" aria-label="Permalink to &quot;**14. What happens outside Laravel?**&quot;">​</a></h1><p>Your application code is only one part of the implementation.</p><p>You must also configure DNS and your web server.</p><p><strong>Cloudflare DNS</strong></p><table tabindex="0"><thead><tr><th>Type</th><th>Name</th><th>Target</th></tr></thead><tbody><tr><td>A</td><td><code>@</code></td><td>Your server IP</td></tr><tr><td>A</td><td><code>*</code></td><td>Your server IP</td></tr></tbody></table><p><strong>Nginx server configuration</strong></p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>server {</span></span>
<span class="line"><span>    listen 443 ssl;</span></span>
<span class="line"><span>    server_name alphaconnect.one</span></span>
<span class="line"><span>                *.alphaconnect.one;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    root /var/www/alphaconnect/public;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    index index.php;</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    location / {</span></span>
<span class="line"><span>        try_files $uri $uri/ /index.php?$query_string;</span></span>
<span class="line"><span>    }</span></span>
<span class="line"><span></span></span>
<span class="line"><span>    location ~ \\.php$ {</span></span>
<span class="line"><span>        include fastcgi_params;</span></span>
<span class="line"><span>        fastcgi_pass unix:/run/php/php-fpm.sock;</span></span>
<span class="line"><span>        fastcgi_param SCRIPT_FILENAME</span></span>
<span class="line"><span>            $document_root$fastcgi_script_name;</span></span>
<span class="line"><span>    }</span></span>
<span class="line"><span>}</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br><span class="line-number">10</span><br><span class="line-number">11</span><br><span class="line-number">12</span><br><span class="line-number">13</span><br><span class="line-number">14</span><br><span class="line-number">15</span><br><span class="line-number">16</span><br><span class="line-number">17</span><br><span class="line-number">18</span><br><span class="line-number">19</span><br><span class="line-number">20</span><br></div></div><p>Illustrative Nginx configuration. Adjust the PHP-FPM socket, SSL configuration and security headers to your actual server.</p><p><strong>Wildcard SSL</strong></p><p>You need a valid wildcard certificate covering:</p><p><code>*.alphaconnect.one</code></p><p>Remember that a wildcard certificate for <code>*.alphaconnect.one</code> does not automatically cover the apex domain <code>alphaconnect.one</code>. Include both names in the certificate.</p><p>Also configure Laravel&#39;s trusted hosts to accept only your registered domain patterns and explicitly supported custom domains. Do not trust arbitrary incoming Host headers.</p><h1 id="_15-final-alphaconnect-implementation-structure" tabindex="-1"><strong>15. Final ALPHACONNECT implementation structure</strong> <a class="header-anchor" href="#_15-final-alphaconnect-implementation-structure" aria-label="Permalink to &quot;**15. Final ALPHACONNECT implementation structure**&quot;">​</a></h1><p>This is how I would organize the code in your Laravel project:</p><div class="language- vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang"></span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>app/</span></span>
<span class="line"><span>│</span></span>
<span class="line"><span>├── Models/</span></span>
<span class="line"><span>│   ├── Tenant.php</span></span>
<span class="line"><span>│   ├── Domain.php</span></span>
<span class="line"><span>│   ├── Customer.php</span></span>
<span class="line"><span>│   │</span></span>
<span class="line"><span>│   └── Concerns/</span></span>
<span class="line"><span>│       └── BelongsToTenant.php</span></span>
<span class="line"><span>│</span></span>
<span class="line"><span>├── Tenancy/</span></span>
<span class="line"><span>│   └── TenantContext.php</span></span>
<span class="line"><span>│</span></span>
<span class="line"><span>├── Http/</span></span>
<span class="line"><span>│   └── Middleware/</span></span>
<span class="line"><span>│       ├── ResolveTenant.php</span></span>
<span class="line"><span>│       └── EnsureTenantUser.php</span></span>
<span class="line"><span>│</span></span>
<span class="line"><span>├── Providers/</span></span>
<span class="line"><span>│   └── AppServiceProvider.php</span></span>
<span class="line"><span>│</span></span>
<span class="line"><span>└── Services/</span></span>
<span class="line"><span>    └── Tenant/</span></span>
<span class="line"><span>        ├── TenantResolver.php</span></span>
<span class="line"><span>        └── TenantProvisioner.php</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br><span class="line-number">10</span><br><span class="line-number">11</span><br><span class="line-number">12</span><br><span class="line-number">13</span><br><span class="line-number">14</span><br><span class="line-number">15</span><br><span class="line-number">16</span><br><span class="line-number">17</span><br><span class="line-number">18</span><br><span class="line-number">19</span><br><span class="line-number">20</span><br><span class="line-number">21</span><br><span class="line-number">22</span><br><span class="line-number">23</span><br><span class="line-number">24</span><br><span class="line-number">25</span><br></div></div><p>I would eventually extract domain lookup from the middleware into <code>TenantResolver.php</code> so that tenant identification is independently testable.</p><h2 id="my-final-architectural-advice" tabindex="-1"><strong>My final architectural advice</strong> <a class="header-anchor" href="#my-final-architectural-advice" aria-label="Permalink to &quot;**My final architectural advice**&quot;">​</a></h2><p>There are three different responsibilities here:</p><table tabindex="0"><thead><tr><th>Component</th><th>Responsibility</th></tr></thead><tbody><tr><td><code>ResolveTenant</code></td><td>Identify which ISP owns the incoming hostname</td></tr><tr><td><code>TenantContext</code></td><td>Maintain the current ISP context</td></tr><tr><td><code>BelongsToTenant</code></td><td>Automatically restrict tenant-owned database queries</td></tr></tbody></table><p>Keep these responsibilities separate.</p><p><strong>One additional consideration:</strong> Your tenant context must also be explicitly established when processing background jobs, scheduled tasks and WebSocket events. Those processes do not necessarily originate from an ISP subdomain.</p><p>For ALPHACONNECT, I would make this the foundation before building the router management, PPPoE, hotspot billing and M-Pesa modules on top of it.</p><p>other; Subdomain routing separates how a user reaches your application from how your database stores their data. Because both happen in different layers of your stack, your routing setup stays the exact same whether you use one shared database or hundreds of separate ones. Here is how a single request flows from a user&#39;s browser to the right tenant&#39;s data on your VPS.</p><p>Step 1: Wildcard DNS (*.yourapp.com)</p><p>• Single DNS Entry: Instead of creating a new DNS A record every time a customer signs up, you create one wildcard record (*.yourapp.com) pointing to your VPS&#39;s IPv4 address. • Instant Subdomains: Any subdomain—such as acme.yourapp.com or beta.yourapp.com—automatically resolves to your VPS without touching DNS settings again.</p><p>Step 2: Wildcard SSL &amp; Web Server (Nginx / Apache)</p><p>• One Certificate for All Tenants: You issue a single Let&#39;s Encrypt wildcard SSL certificate covering *.yourapp.com (via DNS-01 verification). Every tenant immediately gets HTTPS encryption. • Single Virtual Host: Your web server (or DirectAdmin virtual host) accepts traffic for *.yourapp.com and forwards every request to your single running application instance, passing along the original Host header (e.g., Host: acme.yourapp.com).</p><p>Step 3: Application Middleware (Tenant Resolution)</p><p>Before any controller or page logic runs, a small piece of middleware intercepts every incoming HTTP request:</p><ol><li>Extract Subdomain: It reads the Host header (acme.yourapp.com) and strips out the root domain to get the slug (acme).</li><li>Look Up Tenant: It checks a fast cache (like Redis) or a central tenants lookup table to verify that acme is active and retrieve their configuration.</li><li>Reject Unknowns: If acme does not exist, the middleware immediately returns a 404 Not Found page.</li></ol><p>Step 4: Branching to Your Database Strategy</p><p>Once the middleware identifies acme (say, tenant_id = 42), this is the only point where the two database architectures differ: • In a Shared Database Setup: Your middleware stores tenant_id = 42 in the request context (or sets SET app.current_tenant = 42 in PostgreSQL). Every SQL query automatically appends WHERE tenant_id = 42, using the exact same database connection pool. • In a Database-Per-Tenant Setup: Your middleware looks up acme&#39;s specific database credentials (e.g., db_acme), dynamically opens or grabs a connection to db_acme, and binds it to the current request.</p><p>Why This Architecture Is So Clean</p><p>• Zero Infrastructure Changes at Signup: Onboarding a new tenant is just inserting a row in your tenants table—no DNS updates, SSL generation, or Nginx reloads required. • Easy Future Upgrades: If you start with a shared database today and later land an enterprise client who demands their own isolated database, you only update Step 4 in your middleware without changing your URLs, SSL, or frontend co setup.</p>`,182)])])}const m=s(l,[["render",i]]);export{d as __pageData,m as default};
