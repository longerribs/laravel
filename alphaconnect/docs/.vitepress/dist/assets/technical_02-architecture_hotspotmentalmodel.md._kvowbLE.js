import{_ as n,o as a,c as e,a3 as p}from"./chunks/framework.qENJAizb.js";const d=JSON.parse('{"title":"AlphaConnect HotSpot — Mental Model","description":"","frontmatter":{},"headers":[],"relativePath":"technical/02-architecture/hotspotmentalmodel.md","filePath":"technical/02-architecture/hotspotmentalmodel.md"}'),l={name:"technical/02-architecture/hotspotmentalmodel.md"};function r(t,s,i,c,o,b){return a(),e("div",null,[...s[0]||(s[0]=[p(`<h1 id="alphaconnect-hotspot-—-mental-model" tabindex="-1">AlphaConnect HotSpot — Mental Model <a class="header-anchor" href="#alphaconnect-hotspot-—-mental-model" aria-label="Permalink to &quot;AlphaConnect HotSpot — Mental Model&quot;">​</a></h1><blockquote><p><strong>The fundamental distinction:</strong> The MikroTik router intercepts first. Laravel only sees the browser <em>after</em> the router has attached its context to the URL.</p></blockquote><hr><h2 id="_1-the-complete-customer-journey" tabindex="-1">1. The Complete Customer Journey <a class="header-anchor" href="#_1-the-complete-customer-journey" aria-label="Permalink to &quot;1. The Complete Customer Journey&quot;">​</a></h2><div class="language-text vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang">text</span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>1. Customer connects to the MikroTik HotSpot Wi-Fi SSID.</span></span>
<span class="line"><span>         ↓</span></span>
<span class="line"><span>2. MikroTik DHCP assigns IP; router detects the device is unauthenticated.</span></span>
<span class="line"><span>         ↓</span></span>
<span class="line"><span>3. Customer opens a browser or OS triggers captive portal detection</span></span>
<span class="line"><span>   (e.g. requests http://connectivitycheck.gstatic.com/generate_204).</span></span>
<span class="line"><span>         ↓</span></span>
<span class="line"><span>4. Router intercepts the request and serves rlogin.html (or redirect.html).</span></span>
<span class="line"><span>   RouterOS substitutes variables before delivering the page:</span></span>
<span class="line"><span>     $(hotspot)         → HotSpot server name</span></span>
<span class="line"><span>     $(link-orig)       → Original destination URL (dst)</span></span>
<span class="line"><span>     $(link-login-only) → Internal RouterOS login POST endpoint</span></span>
<span class="line"><span>     $(chap-id)         → CHAP session identifier</span></span>
<span class="line"><span>     $(chap-challenge)  → CHAP challenge bytes</span></span>
<span class="line"><span>     $(mac)             → Client MAC address</span></span>
<span class="line"><span>     $(ip)              → Client DHCP IP address</span></span>
<span class="line"><span>         ↓</span></span>
<span class="line"><span>5. JavaScript in rlogin.html redirects the browser to the Laravel portal:</span></span>
<span class="line"><span>   GET /portal/login?site=MOLO01&amp;mac=AA:BB:CC:DD:EE:FF&amp;dst=...&amp;link_login_only=...</span></span>
<span class="line"><span>         ↓</span></span>
<span class="line"><span>6. PortalController@login resolves the site (by site_code, hotspot_server_name, or id)</span></span>
<span class="line"><span>   and stores the complete router context in session(&#39;hotspot_context&#39;):</span></span>
<span class="line"><span>     site_id, site_code, tenant_id, mac, ip, dst, link_login_only, chap_id, chap_challenge</span></span>
<span class="line"><span>         ↓</span></span>
<span class="line"><span>7. Portal renders dynamic.blade.php — the captive portal UI:</span></span>
<span class="line"><span>   - Branded per tenant (theme, logo, colors from portal_themes)</span></span>
<span class="line"><span>   - Lists available plans for that site&#39;s tenant from DB1</span></span>
<span class="line"><span>   - Customer sees two tabs: M-Pesa STK | Voucher</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br><span class="line-number">10</span><br><span class="line-number">11</span><br><span class="line-number">12</span><br><span class="line-number">13</span><br><span class="line-number">14</span><br><span class="line-number">15</span><br><span class="line-number">16</span><br><span class="line-number">17</span><br><span class="line-number">18</span><br><span class="line-number">19</span><br><span class="line-number">20</span><br><span class="line-number">21</span><br><span class="line-number">22</span><br><span class="line-number">23</span><br><span class="line-number">24</span><br><span class="line-number">25</span><br><span class="line-number">26</span><br><span class="line-number">27</span><br><span class="line-number">28</span><br></div></div><hr><h2 id="_2-path-a-m-pesa-payment" tabindex="-1">2. Path A: M-Pesa Payment <a class="header-anchor" href="#_2-path-a-m-pesa-payment" aria-label="Permalink to &quot;2. Path A: M-Pesa Payment&quot;">​</a></h2><div class="language-text vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang">text</span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>8. Customer selects a plan (e.g. &quot;24HR Unlimited — KES 50&quot;) and enters 07XXXXXXXX.</span></span>
<span class="line"><span>         ↓</span></span>
<span class="line"><span>9. Browser sends POST /hotspot/payment/initiate (plan_id + msisdn only).</span></span>
<span class="line"><span>   Server:</span></span>
<span class="line"><span>   - Fetches authoritative price from DB1 (never trusted from browser)</span></span>
<span class="line"><span>   - Creates TransActionKe (status = pending)</span></span>
<span class="line"><span>   - Creates HotspotAccess (status = pending, linked via transaction_id)</span></span>
<span class="line"><span>   - Calls DarajaClient → sends STK push to Safaricom</span></span>
<span class="line"><span>         ↓</span></span>
<span class="line"><span>10. Safaricom sends STK prompt to customer&#39;s phone.</span></span>
<span class="line"><span>    Portal modal polls GET /hotspot/payment/status every 2 seconds.</span></span>
<span class="line"><span>         ↓</span></span>
<span class="line"><span>11. Customer enters M-Pesa PIN on phone.</span></span>
<span class="line"><span>         ↓</span></span>
<span class="line"><span>12. Safaricom sends callback to POST /payment/callback/mpesa.</span></span>
<span class="line"><span>    CallbackController (fast HTTP 200 ACK immediately).</span></span>
<span class="line"><span>    PaymentCallbackProcessor (transactional, in background):</span></span>
<span class="line"><span>    - Validates CheckoutRequestID, MpesaReceiptNumber (unique), Amount (authoritative)</span></span>
<span class="line"><span>    - Marks TransActionKe = completed</span></span>
<span class="line"><span>    - Creates Payment audit record</span></span>
<span class="line"><span>    - Dispatches ActivateHotspotAccess queue job</span></span>
<span class="line"><span>         ↓</span></span>
<span class="line"><span>13. ActivateHotspotAccess job (retryable):</span></span>
<span class="line"><span>    AccessActivationService:</span></span>
<span class="line"><span>    - Generates random 16-char RADIUS password</span></span>
<span class="line"><span>    - Stores encrypted in hotspot_accesses.encrypted_radius_password</span></span>
<span class="line"><span>    - status: pending → provisioning</span></span>
<span class="line"><span>    HotspotRadiusSyncService writes to radius_db:</span></span>
<span class="line"><span>    - radcheck: username / Cleartext-Password / := / &lt;password&gt;</span></span>
<span class="line"><span>    - radreply: Session-Timeout, Mikrotik-Rate-Limit</span></span>
<span class="line"><span>    - radusergroup: username → plan_N</span></span>
<span class="line"><span>    - status: provisioning → active</span></span>
<span class="line"><span>         ↓</span></span>
<span class="line"><span>14. Polling detects status = completed. Browser redirects to GET /hotspot/connect.</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br><span class="line-number">10</span><br><span class="line-number">11</span><br><span class="line-number">12</span><br><span class="line-number">13</span><br><span class="line-number">14</span><br><span class="line-number">15</span><br><span class="line-number">16</span><br><span class="line-number">17</span><br><span class="line-number">18</span><br><span class="line-number">19</span><br><span class="line-number">20</span><br><span class="line-number">21</span><br><span class="line-number">22</span><br><span class="line-number">23</span><br><span class="line-number">24</span><br><span class="line-number">25</span><br><span class="line-number">26</span><br><span class="line-number">27</span><br><span class="line-number">28</span><br><span class="line-number">29</span><br><span class="line-number">30</span><br><span class="line-number">31</span><br><span class="line-number">32</span><br><span class="line-number">33</span><br><span class="line-number">34</span><br></div></div><hr><h2 id="_3-path-b-voucher-redemption" tabindex="-1">3. Path B: Voucher Redemption <a class="header-anchor" href="#_3-path-b-voucher-redemption" aria-label="Permalink to &quot;3. Path B: Voucher Redemption&quot;">​</a></h2><div class="language-text vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang">text</span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>8. Customer enters a voucher code (e.g. &quot;VCH-7890-ABCD&quot;) on the Voucher tab.</span></span>
<span class="line"><span>         ↓</span></span>
<span class="line"><span>9. Browser sends POST /hotspot/voucher/redeem (voucher_code, phone, site_code).</span></span>
<span class="line"><span>   VoucherRedemptionService:</span></span>
<span class="line"><span>   - Locks voucher row (lockForUpdate)</span></span>
<span class="line"><span>   - Verifies status = &#39;available&#39;</span></span>
<span class="line"><span>   - Verifies expiry not reached</span></span>
<span class="line"><span>   - Marks voucher = &#39;used&#39;</span></span>
<span class="line"><span>   - Creates HotspotAccess entitlement</span></span>
<span class="line"><span>   - Calls AccessActivationService (same RADIUS provisioning as Path A)</span></span>
<span class="line"><span>         ↓</span></span>
<span class="line"><span>10. Browser receives { success: true, access_id: 42, username: &quot;hs_1_42&quot; }.</span></span>
<span class="line"><span>    Redirects to GET /hotspot/connect?access_id=42.</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br><span class="line-number">10</span><br><span class="line-number">11</span><br><span class="line-number">12</span><br><span class="line-number">13</span><br></div></div><hr><h2 id="_4-connectcontroller-—-the-final-handoff" tabindex="-1">4. ConnectController — The Final Handoff <a class="header-anchor" href="#_4-connectcontroller-—-the-final-handoff" aria-label="Permalink to &quot;4. ConnectController — The Final Handoff&quot;">​</a></h2><div class="language-text vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang">text</span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>15. GET/POST /hotspot/connect</span></span>
<span class="line"><span>    ConnectController:</span></span>
<span class="line"><span>    - Validates HotspotAccess is active</span></span>
<span class="line"><span>    - Verifies access belongs to session site/tenant</span></span>
<span class="line"><span>    - Crypt::decryptString(encrypted_radius_password) → raw password</span></span>
<span class="line"><span>    - Retrieves link_login_only and CHAP tokens from session context</span></span>
<span class="line"><span>         ↓</span></span>
<span class="line"><span>16. Renders connect_handoff.blade.php:</span></span>
<span class="line"><span>    - If chap_id AND chap_challenge are present (http-chap profile):</span></span>
<span class="line"><span>        password = hexMD5(chap_id + raw_password + chap_challenge)</span></span>
<span class="line"><span>    - If absent (http-pap or mac-cookie):</span></span>
<span class="line"><span>        password = raw_password (cleartext)</span></span>
<span class="line"><span>    - Auto-submits POST to $(link-login-only) (e.g. http://172.19.2.1/login)</span></span>
<span class="line"><span>         ↓</span></span>
<span class="line"><span>17. MikroTik receives credentials → sends RADIUS Access-Request to FreeRADIUS.</span></span>
<span class="line"><span>         ↓</span></span>
<span class="line"><span>18. FreeRADIUS checks radcheck (Cleartext-Password), radreply, radusergroup.</span></span>
<span class="line"><span>    Returns Access-Accept with Session-Timeout and Mikrotik-Rate-Limit.</span></span>
<span class="line"><span>         ↓</span></span>
<span class="line"><span>19. MikroTik authorizes device and redirects browser to $(link-orig) / dst.</span></span>
<span class="line"><span>         ↓</span></span>
<span class="line"><span>20. Customer is on the Internet!</span></span>
<span class="line"><span>         ↓</span></span>
<span class="line"><span>21. RouterOS sends Accounting-Start, interim Accounting-Update, and</span></span>
<span class="line"><span>    Accounting-Stop records to FreeRADIUS → written to radacct.</span></span>
<span class="line"><span>         ↓</span></span>
<span class="line"><span>22. Session expires when Session-Timeout fires (hardware-enforced by router).</span></span>
<span class="line"><span>    No application polling daemon needed — the router handles it.</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br><span class="line-number">10</span><br><span class="line-number">11</span><br><span class="line-number">12</span><br><span class="line-number">13</span><br><span class="line-number">14</span><br><span class="line-number">15</span><br><span class="line-number">16</span><br><span class="line-number">17</span><br><span class="line-number">18</span><br><span class="line-number">19</span><br><span class="line-number">20</span><br><span class="line-number">21</span><br><span class="line-number">22</span><br><span class="line-number">23</span><br><span class="line-number">24</span><br><span class="line-number">25</span><br><span class="line-number">26</span><br><span class="line-number">27</span><br><span class="line-number">28</span><br></div></div><hr><h2 id="_5-the-two-critical-boundaries" tabindex="-1">5. The Two Critical Boundaries <a class="header-anchor" href="#_5-the-two-critical-boundaries" aria-label="Permalink to &quot;5. The Two Critical Boundaries&quot;">​</a></h2><h3 id="boundary-1-what-the-router-owns-vs-what-laravel-owns" tabindex="-1">Boundary 1: What the router owns vs. what Laravel owns <a class="header-anchor" href="#boundary-1-what-the-router-owns-vs-what-laravel-owns" aria-label="Permalink to &quot;Boundary 1: What the router owns vs. what Laravel owns&quot;">​</a></h3><div class="language-text vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang">text</span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>MikroTik Router:</span></span>
<span class="line"><span>  network interception, DHCP, session variables, login servlet,</span></span>
<span class="line"><span>  RADIUS client, accounting client, session enforcement</span></span>
<span class="line"><span></span></span>
<span class="line"><span>Laravel (AlphaConnect):</span></span>
<span class="line"><span>  business logic, payment, theme, plans, vouchers, access records,</span></span>
<span class="line"><span>  FreeRADIUS provisioning, admin UI, tenant management</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br></div></div><h3 id="boundary-2-db1-business-vs-db2-aaa" tabindex="-1">Boundary 2: DB1 (business) vs. DB2 (AAA) <a class="header-anchor" href="#boundary-2-db1-business-vs-db2-aaa" aria-label="Permalink to &quot;Boundary 2: DB1 (business) vs. DB2 (AAA)&quot;">​</a></h3><div class="language-text vp-adaptive-theme line-numbers-mode"><button title="Copy Code" class="copy"></button><span class="lang">text</span><pre class="shiki shiki-themes github-light github-dark vp-code" tabindex="0"><code><span class="line"><span>DB1 (alphaconnect):                     DB2 (radius_db):</span></span>
<span class="line"><span>  tenants                                 nas</span></span>
<span class="line"><span>  hotspot_sites                           radcheck</span></span>
<span class="line"><span>  portal_themes                           radreply</span></span>
<span class="line"><span>  plans                                   radusergroup</span></span>
<span class="line"><span>  customers                               radgroupcheck</span></span>
<span class="line"><span>  trans_actions_ke                        radgroupreply</span></span>
<span class="line"><span>  payments                                radacct</span></span>
<span class="line"><span>  hotspot_accesses                        radpostauth</span></span>
<span class="line"><span>  hotspot_vouchers</span></span>
<span class="line"><span>  routers</span></span></code></pre><div class="line-numbers-wrapper" aria-hidden="true"><span class="line-number">1</span><br><span class="line-number">2</span><br><span class="line-number">3</span><br><span class="line-number">4</span><br><span class="line-number">5</span><br><span class="line-number">6</span><br><span class="line-number">7</span><br><span class="line-number">8</span><br><span class="line-number">9</span><br><span class="line-number">10</span><br><span class="line-number">11</span><br></div></div><p>The two databases talk only through Laravel (never via joins or shared connections at the database level).</p><hr><h2 id="_6-what-not-to-do" tabindex="-1">6. What NOT to Do <a class="header-anchor" href="#_6-what-not-to-do" aria-label="Permalink to &quot;6. What NOT to Do&quot;">​</a></h2><ul><li><strong>Do not</strong> trust <code>plan_id</code> price from the browser — always load from DB1.</li><li><strong>Do not</strong> store raw passwords — always encrypt with <code>Crypt::encryptString</code>.</li><li><strong>Do not</strong> trust <code>site</code> or <code>mac</code> without server-side lookup to prevent spoofing.</li><li><strong>Do not</strong> build a session expiry polling daemon — router enforces it via <code>Session-Timeout</code>.</li><li><strong>Do not</strong> put payment + session + accounting data all in <code>trans_actions_ke</code> — keep concerns separated.</li></ul>`,24)])])}const m=n(l,[["render",r]]);export{d as __pageData,m as default};
