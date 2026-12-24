<template>
  <AuthenticatedLayout>
    <Head title="Real STK Payment Test" />
    <div class="portal-test-shell" :style="portalShellStyle">

      <!-- Warning ribbon -->
      <div class="test-ribbon">
        REAL PAYMENT TEST · production Daraja · <span>Pay buttons send a live M-Pesa prompt</span>
      </div>

      <main class="portal-frame">

        <!-- ═══ LEFT PANEL: Portal simulator ═══ -->
        <section class="portal-card">
          <header class="portal-header">
            <img v-if="selectedSite?.logo_url" :src="selectedSite.logo_url" :alt="selectedSite.brand_name" class="portal-logo" />
            <div v-else class="portal-logo portal-logo-fallback">{{ selectedSite?.brand_name?.slice(0, 1) || 'A' }}</div>
            <h1>{{ selectedSite?.brand_name || 'AlphaConnect' }}</h1>
            <p>{{ selectedSite?.welcome_text || 'Welcome to our network' }}</p>
          </header>

          <div class="portal-body">

            <!-- Site selector -->
            <label class="portal-label" for="site">Test hotspot site</label>
            <select id="site" v-model="siteCode" class="control" @change="onSiteChange">
              <option v-for="site in sites" :key="site.id" :value="site.site_code">{{ site.name }} / {{ site.site_code }}</option>
            </select>
            <div class="portal-meta">
              <span>{{ selectedSite?.theme?.name || 'Default theme' }}</span>
              <span v-if="selectedSite?.contact_phone">Support {{ selectedSite.contact_phone }}</span>
            </div>

            <!-- Top-level tabs: M-Pesa / Quick Connect -->
            <div class="portal-tabs">
              <button id="tab-mpesa" type="button" class="portal-tab" :class="{ 'tab-active': activeTab === 'mpesa' }" @click="activeTab = 'mpesa'">M-Pesa</button>
              <button id="tab-quick" type="button" class="portal-tab" :class="{ 'tab-active': activeTab === 'quick' }" @click="activeTab = 'quick'">Quick Connect</button>
            </div>

            <!-- Identity chip — shown after payment/autoconnect resolves a customer -->
            <div v-if="mockIdentity" class="identity-chip">
              <span class="id-icon">🪪</span>
              <div class="id-details">
                <strong>{{ mockIdentity.username }}</strong>
                <span>{{ mockIdentity.phone }} · {{ mockIdentity.account_number }}</span>
              </div>
              <span class="id-badge">Stable ID</span>
            </div>

            <!-- ─── TAB: M-Pesa STK ─── -->
            <template v-if="activeTab === 'mpesa'">

              <!-- Package type sub-tabs (Hotspot / TV) -->
              <div v-if="hasTvPlans" class="pkg-type-tabs">
                <button type="button" class="pkg-tab" :class="{ 'pkg-tab-active': pkgType === 'hotspot' }"
                  @click="pkgType = 'hotspot'; selectedPlanId = hotspotPlans[0]?.id ?? null">📶 Hotspot</button>
                <button type="button" class="pkg-tab" :class="{ 'pkg-tab-active': pkgType === 'tv' }"
                  @click="pkgType = 'tv'; selectedPlanId = tvPlans[0]?.id ?? null">📺 Smart TV</button>
              </div>

              <!-- Package cards -->
              <label class="portal-label">Choose your package</label>
              <div v-if="filteredPlans.length" class="portal-plans">
                <button v-for="plan in filteredPlans" :key="plan.id" type="button"
                  class="portal-plan" :class="{ selected: plan.id === selectedPlanId }"
                  @click="selectedPlanId = plan.id">
                  <span class="radio-mark"></span>
                  <!-- Auto-tag badge -->
                  <span v-if="plan.auto_tag" class="auto-tag" :class="tagClass(plan.auto_tag)">{{ plan.auto_tag }}</span>
                  <span class="portal-plan-copy">
                    <strong>{{ plan.name }}</strong>
                    <small>{{ duration(plan) }} · {{ dataAllowance(plan) }}</small>
                    <!-- Shared-users badge -->
                    <span v-if="plan.shared_users > 1" class="devices-badge">{{ plan.shared_users_label || `Up to ${plan.shared_users} Devices` }}</span>
                    <span v-else class="devices-badge single">{{ plan.time_policy === 'cumulative' ? '1 device at a time' : '1 Device' }}</span>
                  </span>
                  <b>KES {{ Number(plan.price).toFixed(2) }}</b>
                </button>
              </div>
              <div v-else class="empty-state">No active packages are configured for this site.</div>

              <!-- TV MAC input: only when TV package selected -->
              <template v-if="selectedPlan?.access_type === 'tv'">
                <label class="portal-label" for="tv-mac">Smart TV MAC address</label>
                <input id="tv-mac" v-model="tvMac" class="control" placeholder="e.g. 4C:EB:D6:78:2A:1B" autocomplete="off" spellcheck="false" />
                <p class="mac-hint">📺 Find your MAC: <strong>Settings → Network → Network Status → MAC Address</strong></p>
              </template>

              <!-- Phone -->
              <label class="portal-label" for="phone">M-Pesa phone number</label>
              <input id="phone" v-model="phone" class="control phone-control" inputmode="tel" placeholder="254711486334" />

              <!-- Total -->
              <div v-if="selectedPlan" class="pay-total">
                <span>Total to pay</span>
                <strong>KES {{ Number(selectedPlan.price).toFixed(2) }}</strong>
              </div>

              <!-- CTA -->
              <button id="btn-initiate" type="button" class="real-button"
                :disabled="busy || !selectedPlan || !phone || !selectedSite || tvMacRequired"
                @click="initiate">
                {{ busy ? 'Waiting for confirmation...' : (selectedSite?.cta_label || 'Pay with M-Pesa STK') }}
              </button>
              <p v-if="tvMacRequired" class="mac-error">Please enter a valid MAC address (XX:XX:XX:XX:XX:XX) to proceed.</p>
              <p class="portal-terms">By continuing, you agree to the network terms and conditions.</p>
            </template>

            <!-- ─── TAB: Quick Connect ─── -->
            <template v-else-if="activeTab === 'quick'">
              <div class="quick-tabs">
                <button type="button" class="quick-tab" :class="{ 'qt-active': quickMode === 'voucher' }" @click="quickMode = 'voucher'">🎟 Voucher</button>
                <button type="button" class="quick-tab" :class="{ 'qt-active': quickMode === 'account' }" @click="quickMode = 'account'">📱 My Account</button>
              </div>

              <!-- Voucher -->
              <template v-if="quickMode === 'voucher'">
                <label class="portal-label" for="voucher-code">Voucher code</label>
                <input id="voucher-code" v-model="voucherCode" class="control" placeholder="e.g. VCH-ABCD-1234" autocomplete="off" />
                <label class="portal-label" for="q-phone-v">Phone (for SMS confirmation)</label>
                <input id="q-phone-v" v-model="quickPhone" class="control phone-control" inputmode="tel" placeholder="254711..." />
                <button id="btn-voucher" type="button" class="real-button"
                  :disabled="quickBusy || !voucherCode || !quickPhone || !siteCode"
                  @click="redeemVoucher">
                  {{ quickBusy ? 'Connecting...' : 'Redeem Voucher' }}
                </button>
              </template>

              <!-- Account login — supports phone, account number, or simple username -->
              <template v-else>
                <label class="portal-label" for="q-identifier">Phone / Account no. / Username</label>
                <input id="q-identifier" v-model="quickPhone" class="control phone-control" inputmode="text"
                  placeholder="e.g. 254711… or ACC-001 or alice_5678" />
                <p class="id-hint">📌 Use any of the 3 identifiers linked to your account.</p>
                <button id="btn-account" type="button" class="real-button"
                  :disabled="quickBusy || !quickPhone || !siteCode"
                  @click="quickLogin">
                  {{ quickBusy ? 'Connecting...' : 'Connect Now' }}
                </button>
              </template>

              <!-- Result banner -->
              <div v-if="quickResult" class="quick-result" :class="quickResult.success ? 'qr-ok' : 'qr-err'">
                {{ quickResult.message }}
              </div>
            </template>

          </div>
          <footer>{{ selectedSite?.footer_text || 'Powered by AlphaConnect' }}</footer>
        </section>

        <!-- ═══ RIGHT PANEL: Live status ═══ -->
        <section class="status-card">

          <!-- ╔══════════════════════════════════════════════════╗ -->
          <!-- ║  Live portal preview — mirrors dynamic.blade.php ║ -->
          <!-- ╚══════════════════════════════════════════════════╝ -->
          <div v-if="selectedSite" class="pv-shell">
            <!-- Scale badge -->
            <div class="pv-scale-badge">Live preview · actual portal</div>

            <!-- Portal wrapper (card matching dynamic.blade.php .portal-wrapper) -->
            <div class="pv-wrapper" :style="{ '--pv-primary': pvPrimary, '--pv-secondary': pvSecondary, '--pv-surface': pvSurface, '--pv-text': pvText, '--pv-radius': pvRadius }">

              <!-- Header (white, brand + logo) -->
              <div class="pv-header">
                <div class="pv-brand-pill">
                  <img v-if="selectedSite.logo_url" :src="selectedSite.logo_url" class="pv-logo" />
                  <div v-else class="pv-logo pv-logo-fallback">{{ selectedSite.brand_name?.slice(0,1) }}</div>
                  <div>
                    <p class="pv-brand-title">{{ selectedSite.brand_name || 'AlphaConnect' }}</p>
                    <p class="pv-brand-sub">{{ selectedSite.welcome_text || 'Connect to get online' }}</p>
                  </div>
                </div>
              </div>

              <!-- Portal body -->
              <div class="pv-body">

                <!-- Active Subscription Detected (Cookie-based Auto-Connect / Resume Browsing) -->
                <div v-if="autoConnectData?.can_autoconnect" class="pv-active-card">
                  <div class="pv-active-header">
                    <span class="pv-pulse-dot"></span>
                    <span class="pv-active-tag">Active Subscription Detected</span>
                  </div>
                  <div class="pv-active-content">
                    <div>
                      <p class="pv-active-title">{{ autoConnectData.package_name }}</p>
                      <p class="pv-active-sub">Valid ({{ autoConnectData.expires_at }})<span v-if="autoConnectData.username"> · 🪪 {{ autoConnectData.username }}</span></p>
                      <p v-if="autoConnectData.username" class="pv-active-username">Login anytime with: <code>{{ autoConnectData.username }}</code></p>
                    </div>
                    <button type="button" class="pv-btn-resume" @click="resumeSession">⚡ Resume</button>
                  </div>
                </div>

                <!-- SMS Expiry notice mock (shown when access is within 1 hour of expiry) -->
                <div v-if="autoConnectData?.can_autoconnect && mockNearExpiry" class="pv-expiry-warning">
                  <span>⏰</span>
                  <div>
                    <p class="pv-expiry-title">Session expires soon</p>
                    <p class="pv-expiry-sub">An SMS reminder will be sent to <strong>{{ autoConnectData?.phone || phone }}</strong> when your session expires.</p>
                  </div>
                </div>

                <!-- Quick Connect card -->
                <div class="pv-quick-card" @click="openQuickModal">
                  <div>
                    <p class="pv-qc-title">⚡ Quick Connect</p>
                    <p class="pv-qc-desc">Have a voucher or previous account?</p>
                  </div>
                  <div class="pv-qc-arrow">›</div>
                </div>

                <!-- TV Setup card (only when TV plans exist) -->
                <div v-if="hasTvPlans" class="pv-tv-card">
                  <div class="pv-tv-icon">📺</div>
                  <p class="pv-tv-title">Smart TV Setup</p>
                  <p class="pv-tv-sub">Connect your television via MAC address</p>
                  <button class="pv-tv-btn" @click="openTvModal">Setup TV</button>
                </div>

                <!-- Session expired banner (mirrors dynamic.blade.php $previousSession) -->
                <div v-if="previousSession?.is_expired" class="pv-expired-card">
                  <span style="font-size: 14px;">⏳</span>
                  <div>
                    <p class="pv-expired-title">Your session has expired</p>
                    <p class="pv-expired-desc">Package: <strong>{{ previousSession.package_name }}</strong> · Choose a package below to get back online.</p>
                  </div>
                </div>

                <!-- Section heading -->
                <div class="pv-section-head">
                  <p class="pv-section-title">Choose a Plan</p>
                </div>

                <!-- 2-column package grid boxes -->
                <div class="pv-pkg-grid">
                  <div
                    v-for="plan in hotspotPlans.slice(0, 6)"
                    :key="plan.id"
                    class="pv-pkg-box"
                    :class="{ 'pv-pkg-selected': plan.id === selectedPlanId }"
                    @click="selectedPlanId = plan.id"
                  >
                    <!-- Auto-tag badge -->
                    <span v-if="plan.auto_tag" class="pv-badge" :class="{
                      'pv-badge-seller': plan.auto_tag === 'BEST SELLER',
                      'pv-badge-popular': plan.auto_tag === 'POPULAR',
                      'pv-badge-value':  plan.auto_tag === 'BEST VALUE',
                    }">{{ plan.auto_tag }}</span>

                    <!-- Plan name -->
                    <p class="pv-pkg-name">{{ plan.name }}</p>

                    <!-- Price -->
                    <div class="pv-pkg-price-row">
                      <span class="pv-pkg-currency">KES</span>
                      <span class="pv-pkg-amount">{{ Number(plan.price).toFixed(0) }}</span>
                    </div>
                    <p class="pv-pkg-duration">{{ duration(plan) }}</p>

                    <!-- Pills -->
                    <div class="pv-pills">
                      <span v-if="plan.speed_limit" class="pv-pill pv-pill-speed">{{ plan.speed_limit }}</span>
                      <span class="pv-pill pv-pill-cap" :title="plan.time_policy === 'cumulative' ? 'Combined upload and download data allowance' : 'Data allowance'">{{ dataAllowancePill(plan) }}</span>
                      <span v-if="plan.time_policy === 'cumulative'" class="pv-pill pv-pill-devices">1 device at a time</span>
                      <span v-else-if="plan.shared_users > 1" class="pv-pill pv-pill-devices">{{ plan.shared_users }} devices</span>
                    </div>

                    <!-- Buy button -->
                    <button class="pv-btn-buy" :style="plan.id === selectedPlanId ? { background: `linear-gradient(135deg, ${pvPrimary}, ${pvSecondary})` } : {}"
                      @click.stop="openCheckoutModal(plan)">
                      {{ plan.id === selectedPlanId ? '✓ Selected' : 'Buy Now' }}
                    </button>
                  </div>
                </div>

              </div><!-- /pv-body -->

              <!-- Footer -->
              <div class="pv-footer">
                {{ selectedSite.footer_text || 'Powered by AlphaConnect' }}
                <span class="pv-theme-tag">{{ selectedSite.theme?.name || 'Vera Rubin' }}</span>
              </div>

            </div><!-- /pv-wrapper -->
          </div><!-- /pv-shell -->

          <!-- Placeholder when no site is selected -->
          <div v-else class="pv-empty">
            <span>Select a site above to preview the portal</span>
          </div>


          <!-- Live result heading -->
          <div class="status-heading">
            <div><p class="eyebrow">Live result</p><h2>{{ statusTitle }}</h2></div>
            <span class="status-dot" :class="statusClass"></span>
          </div>
          <p class="status-message">{{ message }}</p>

          <!-- Step progress -->
          <div class="steps">
            <div v-for="step in steps" :key="step.key" class="step" :class="{ done: stepDone(step.key), current: step.key === flowState }">
              <span>{{ stepDone(step.key) ? '✓' : '' }}</span>
              <div><strong>{{ step.label }}</strong><small>{{ step.detail }}</small></div>
            </div>
          </div>

          <!-- Manual force-connect button -->
          <div v-if="showManualConnectButton" class="manual-connect-box">
            <p class="status-message">Payment confirmed! If you are not redirected automatically, click below to start browsing:</p>
            <button id="btn-force-connect" type="button" class="real-button connect-now-btn" :disabled="busyForceConnect" @click="forceConnect">
              {{ busyForceConnect ? 'Connecting...' : 'Start Browsing Now' }}
            </button>
            <small class="fine-print">We also sent your Wi-Fi login details via TalkSasa SMS to <code>{{ phone }}</code>.</small>
          </div>

          <!-- SMS notice -->
          <div v-if="['completed', 'provisioning', 'active'].includes(flowState)" class="sms-notice-card">
            <div class="sms-notice-header">
              <span class="sms-icon">📱</span>
              <div>
                <strong>TalkSasa SMS Backup Credentials Dispatched</strong>
                <small>Sent to <code>{{ phone }}</code> · Audited in <code>storage/logs/sms.log</code></small>
              </div>
            </div>
          </div>

          <!-- Transaction IDs -->
          <div v-if="checkoutId" class="ids">
            <div><small>Transaction</small><strong>#{{ transactionId }}</strong></div>
            <div><small>Checkout</small><code>{{ checkoutId }}</code></div>
          </div>
          <a v-if="accessReady" class="connect-button" :href="route('hotspot.connect')">Continue to network handoff</a>
        </section>

      </main>

      <!-- ═══ MODALS (mirror dynamic.blade.php) ═══ -->

      <!-- 1. M-Pesa Package Checkout Modal -->
      <div v-if="showCheckoutModal" class="modal-overlay" @click.self="closeModal('checkout')">
        <div class="modal-card">
          <button type="button" class="modal-close-btn" @click="closeModal('checkout')">×</button>
          <h3 class="modal-title">{{ modalPlanName }}</h3>
          <p class="modal-subtitle">Enter your M-Pesa number to receive the payment prompt.</p>
          <div class="modal-plan-details">
            <span>{{ modalPlanDuration }}</span>
            <span>{{ modalPlanDataAllowance }}</span>
          </div>

          <div v-if="modalAlert" class="modal-alert">{{ modalAlert }}</div>

          <div class="modal-total">
            <span>Total Amount</span>
            <div class="modal-total-amount">KES {{ Number(modalPlanPrice).toLocaleString() }}</div>
          </div>

          <label class="modal-label" for="modal-phone">M-Pesa Phone Number</label>
          <input id="modal-phone" v-model="modalPhone" type="tel" class="modal-input" placeholder="07XXXXXXXX or 2547XXXXXXXX" />

          <button type="button" class="modal-submit" :disabled="busy" @click="submitModalPurchase">
            {{ busy ? 'Sending STK Push...' : 'Pay with M-Pesa STK' }}
          </button>
        </div>
      </div>

      <!-- 2. Smart TV / Device Setup Modal -->
      <div v-if="showTvModal" class="modal-overlay" @click.self="closeModal('tv')">
        <div class="modal-card">
          <button type="button" class="modal-close-btn" @click="closeModal('tv')">×</button>
          <h3 class="modal-title">📺 Set up TV / Device</h3>
          <p class="modal-subtitle">Connect your Smart TV directly without captive portal popups.</p>

          <div v-if="tvAlert" class="modal-alert">{{ tvAlert }}</div>

          <!-- MAC location guide (mirrors dynamic.blade.php guide-box) -->
          <div class="modal-guide">
            <div class="modal-guide-title">How to find MAC Address on your TV:</div>
            <div class="modal-guide-item"><strong>Samsung Tizen:</strong> Settings → General → Network → Network Status → IP/MAC</div>
            <div class="modal-guide-item"><strong>LG webOS:</strong> Settings → All Settings → Connection → Wi-Fi → Advanced</div>
            <div class="modal-guide-item"><strong>Android / Google TV:</strong> Settings → Network &amp; Internet → View IP/MAC</div>
            <div class="modal-guide-item"><strong>Apple / Fire TV:</strong> Settings → Network / About → MAC Address</div>
          </div>

          <label class="modal-label" for="tv-modal-mac">TV MAC Address <span class="req">*</span></label>
          <input id="tv-modal-mac" v-model="tvModalMac" type="text" class="modal-input mac-input" placeholder="e.g. 4C:EB:D6:78:2A:1B" maxlength="17" />

          <label class="modal-label" for="tv-modal-plan">Select TV Package <span class="req">*</span></label>
          <select id="tv-modal-plan" v-model="tvModalPlanId" class="modal-input">
            <option v-for="p in tvPlans" :key="p.id" :value="p.id">
              {{ p.name }} — KES {{ Number(p.price).toFixed(0) }} ({{ p.duration_label || duration(p) }})
            </option>
          </select>

          <label class="modal-label" for="tv-modal-phone">M-Pesa Phone Number <span class="req">*</span></label>
          <input id="tv-modal-phone" v-model="tvModalPhone" type="tel" class="modal-input" placeholder="07XXXXXXXX or 2547XXXXXXXX" />

          <button type="button" class="modal-submit" :disabled="busy" @click="submitTvModalPurchase">
            {{ busy ? 'Registering TV Device...' : 'Pay & Connect TV Device' }}
          </button>
        </div>
      </div>

      <!-- 3. Quick Connect Modal -->
      <div v-if="showQuickModal" class="modal-overlay" @click.self="closeModal('quick')">
        <div class="modal-card">
          <button type="button" class="modal-close-btn" @click="closeModal('quick')">×</button>
          <h3 class="modal-title">⚡ Quick Connect</h3>
          <p class="modal-subtitle">Redeem a prepaid voucher or reconnect your phone account.</p>

          <div v-if="quickAlert" class="modal-alert">{{ quickAlert }}</div>

          <label class="modal-label" for="qm-voucher">Voucher Code</label>
          <input id="qm-voucher" v-model="quickModalVoucher" type="text" class="modal-input voucher-input" placeholder="e.g. VCH-12345" />

          <div class="modal-divider">— OR YOUR ACCOUNT —</div>

          <!-- Dual / Triple-key auth: phone, account number, OR stable username -->
          <label class="modal-label" for="qm-identifier">Phone / Account no. / Username</label>
          <input id="qm-identifier" v-model="quickModalPhone" type="text" class="modal-input"
            placeholder="07XXXXXXXX · ACC-001 · alice_5678" />
          <p class="modal-id-hint">💡 All 3 identifiers work. Your unique username never changes between renewals.</p>

          <button type="button" class="modal-submit" :disabled="quickBusy" @click="submitQuickModal">
            {{ quickBusy ? 'Verifying...' : 'Connect Now' }}
          </button>
        </div>
      </div>

      <!-- 4. Unified Live Status & Polling Modal -->
      <div v-if="showPollModal" class="modal-overlay">
        <div class="modal-card" style="text-align: center;">
          <div v-if="!pollReady && !pollSuccess" class="modal-spinner"></div>
          <h3 class="modal-title">{{ pollTitle }}</h3>
          <p class="modal-subtitle">{{ pollDesc }}</p>

          <div class="poll-pill" :class="{ 'poll-pill-ok': pollSuccess || pollReady }">{{ pollPill }}</div>

          <!-- Identity reveal card: shown once payment confirmed -->
          <div v-if="(pollReady || pollSuccess) && mockIdentity" class="poll-identity-card">
            <p class="poll-identity-label">Your Wi-Fi Login Credentials</p>
            <div class="poll-identity-row">
              <span>🪪 Username</span>
              <code>{{ mockIdentity.username }}</code>
            </div>
            <div class="poll-identity-row">
              <span>📱 Phone</span>
              <code>{{ mockIdentity.phone }}</code>
            </div>
            <p class="poll-identity-note">Your username stays the same across all renewals. An SMS confirmation has been sent to <code>{{ mockIdentity.phone }}</code>.</p>
          </div>

          <button v-if="pollReady && !pollSuccess" type="button" class="modal-force-connect"
            :disabled="busyForceConnect" @click="forceConnect">
            {{ busyForceConnect ? 'Connecting...' : 'Start Browsing Now' }}
          </button>
          <p v-if="pollReady && !pollSuccess" class="poll-sms-hint">
            We also sent your Wi-Fi credentials via SMS to <code>{{ phone }}</code>.
          </p>
        </div>
      </div>

    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

// ── Props ────────────────────────────────────────────────────────────────────
const props = defineProps({
  sites: { type: Array, default: () => [] },
  // Mirrors $previousSession in dynamic.blade.php — set when a subscriber session expired
  previousSession: { type: Object, default: null },
});
const sites = props.sites;

// ── Site / plan state ────────────────────────────────────────────────────────
const siteCode      = ref(sites[0]?.site_code ?? '');
const selectedPlanId = ref(null);
const phone         = ref('254711486334');
const tvMac         = ref('');
const autoConnectData = ref(null);

// ── Mock: Stable Identity (populated after payment confirmed or autoconnect) ──
/**
 * In production this data comes from the payment callback / quick-connect response.
 * We seed it here so the UI mockup is visible without a real payment.
 */
const mockIdentity = ref(null);   // { username, phone, account_number }
const mockNearExpiry = ref(false); // toggle to preview the expiry-warning banner

// Top-level tabs
const activeTab  = ref('mpesa');   // 'mpesa' | 'quick'
const pkgType    = ref('hotspot'); // 'hotspot' | 'tv'

// Quick Connect
const quickMode   = ref('voucher'); // 'voucher' | 'account'
const voucherCode = ref('');
const quickPhone  = ref('');
const quickPin    = ref('');
const quickBusy   = ref(false);
const quickResult = ref(null);

// M-Pesa flow state
const busy             = ref(false);
const busyForceConnect = ref(false);
const flowState        = ref('idle');
const message          = ref('No payment request has been sent.');
const transactionId    = ref(null);
const checkoutId       = ref(null);
const accessReady      = ref(false);
let pollTimer = null;

// ── Modal state (mirrors dynamic.blade.php modals) ───────────────────────────
const showCheckoutModal = ref(false);
const showTvModal       = ref(false);
const showQuickModal    = ref(false);
const showPollModal     = ref(false);

// Checkout modal
const modalPlanId   = ref(null);
const modalPlanName = ref('');
const modalPlanPrice = ref(0);
const modalPlanDuration = ref('');
const modalPlanDataAllowance = ref('');
const modalPhone    = ref('');
const modalAlert    = ref('');

// TV setup modal (dedicated package select + MAC guide, like dynamic.blade.php)
const tvModalPlanId = ref(null);
const tvModalMac    = ref('');
const tvModalPhone  = ref('');
const tvAlert       = ref('');

// Quick connect modal
const quickModalVoucher = ref('');
const quickModalPhone   = ref('');
const quickAlert        = ref('');

// Polling modal
const pollTitle   = ref('Processing...');
const pollDesc    = ref('Please wait while we confirm your payment.');
const pollPill    = ref('Waiting for confirmation...');
const pollSuccess = ref(false); // access ready → redirect
const pollReady   = ref(false); // payment confirmed, show "Start Browsing Now"

// ── Derived collections ───────────────────────────────────────────────────────
const selectedSite   = computed(() => sites.find(s => s.site_code === siteCode.value));
const availablePlans = computed(() => selectedSite.value?.packages ?? []);

const hotspotPlans = computed(() =>
  availablePlans.value.filter(p => ['hotspot', 'both'].includes(p.access_type || 'hotspot'))
);
const tvPlans = computed(() => {
  if (selectedSite.value?.tv_packages && selectedSite.value.tv_packages.length > 0) {
    return selectedSite.value.tv_packages;
  }
  return availablePlans.value.filter(p => p.access_type === 'tv');
});
const hasTvPlans    = computed(() => tvPlans.value.length > 0);
const filteredPlans = computed(() =>
  pkgType.value === 'tv' ? tvPlans.value : hotspotPlans.value
);
const selectedPlan  = computed(() =>
  filteredPlans.value.find(p => p.id === selectedPlanId.value) ?? filteredPlans.value[0]
);

/** True when a TV plan is selected but the MAC field is not yet valid. */
const tvMacRequired = computed(() => {
  if (selectedPlan.value?.access_type !== 'tv') return false;
  return !/^([0-9A-Fa-f]{2}:){5}[0-9A-Fa-f]{2}$/.test(tvMac.value.trim());
});

// ── CSS token variables (Theme-driven palette) ──────────────────────────────────
const portalShellStyle = computed(() => ({
  '--portal-primary':   selectedSite.value?.tokens?.primary_color   || '#0ea5e9',
  '--portal-secondary': selectedSite.value?.tokens?.secondary_color || '#1d4ed8',
  '--portal-surface':   selectedSite.value?.tokens?.surface_color   || '#141007',
  '--portal-text':      selectedSite.value?.tokens?.text_color      || '#F0E6C8',
  '--portal-radius':    selectedSite.value?.tokens?.radius          || '16px',
}));
const portalPreviewStyle = computed(() => ({
  '--preview-primary':   selectedSite.value?.tokens?.primary_color   || '#0ea5e9',
  '--preview-secondary': selectedSite.value?.tokens?.secondary_color || '#1d4ed8',
  backgroundImage: selectedSite.value?.background_url
    ? `linear-gradient(#07101699,#07101699), url(${selectedSite.value.background_url})`
    : undefined,
}));

// ── Portal-preview shorthand tokens (for .pv-wrapper CSS vars) ────────────────
const pvPrimary   = computed(() => selectedSite.value?.tokens?.primary_color   || '#0ea5e9');
const pvSecondary = computed(() => selectedSite.value?.tokens?.secondary_color || '#1d4ed8');
const pvSurface   = computed(() => selectedSite.value?.tokens?.surface_color   || '#f8fafc');
const pvText      = computed(() => selectedSite.value?.tokens?.text_color      || '#0f172a');
const pvRadius    = computed(() => selectedSite.value?.tokens?.radius          || '16px');

// ── Status helpers ────────────────────────────────────────────────────────────
const statusTitle = computed(() => {
  const map = {
    failed: 'Request failed', active: 'Access active',
    provisioning: 'Provisioning access', completed: 'Payment confirmed',
    activation_queued: 'Activation queued', pending: 'Prompt pending',
  };
  return map[flowState.value] ?? 'Ready to test';
});
const statusClass = computed(() =>
  flowState.value === 'failed' ? 'failed' : flowState.value === 'active' ? 'active' : 'waiting'
);
const steps = [
  { key: 'pending',           label: 'STK prompt',           detail: 'Daraja request accepted' },
  { key: 'completed',         label: 'Payment callback',     detail: 'Transaction settled' },
  { key: 'activation_queued', label: 'Activation queued',    detail: 'Waiting for Laravel queue worker' },
  { key: 'provisioning',      label: 'Network provisioning', detail: 'FreeRADIUS sync' },
  { key: 'active',            label: 'Access active',        detail: 'Ready for RouterOS handoff' },
];
function stepDone(key) {
  const order = { idle: 0, pending: 1, completed: 2, activation_queued: 3, provisioning: 4, active: 5, failed: 0 };
  return order[flowState.value] >= order[key] && flowState.value !== 'failed';
}

/**
 * Computed: show the manual connect button when payment is confirmed
 * but RADIUS activation has not yet completed (access not active).
 */
const showManualConnectButton = computed(() =>
  ['completed', 'activation_queued', 'provisioning'].includes(flowState.value) && !accessReady.value
);

// ── Utilities ─────────────────────────────────────────────────────────────────
function csrf() { return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''; }
function duration(plan) {
  if (plan.time_policy === 'cumulative') {
    const connectedTime = formatTimeLimit(plan.cumulative_quota_seconds);
    const validity = formatTimeLimit(plan.validity_seconds);
    const details = [];
    if (connectedTime) details.push(`${connectedTime} connected`);
    if (validity) details.push(`use within ${validity} of activation`);
    return details.length ? details.join(' · ') : 'Metered time limits unavailable';
  }
  return plan.duration_label || (plan.duration_hours ? `${plan.duration_hours}h` : (plan.billing_cycle || 'custom'));
}
function formatTimeLimit(seconds) {
  const totalMinutes = Math.round(Number(seconds || 0) / 60);
  if (totalMinutes <= 0) return '';

  const hours = Math.floor(totalMinutes / 60);
  const minutes = totalMinutes % 60;
  if (hours && minutes) return `${hours}h ${minutes}m`;
  if (hours) return `${hours}h`;
  return `${totalMinutes} min`;
}
function dataAllowance(plan) {
  const limitMb = Number(plan?.data_limit_mb || 0);
  if (limitMb <= 0) return 'Unlimited data';
  return plan.time_policy === 'cumulative'
    ? `${limitMb.toLocaleString()} MB total (upload + download)`
    : `${limitMb.toLocaleString()} MB`;
}
function dataAllowancePill(plan) {
  const limitMb = Number(plan?.data_limit_mb || 0);
  if (limitMb <= 0) return 'Unlimited';
  return `${limitMb.toLocaleString()}MB${plan.time_policy === 'cumulative' ? ' total' : ''}`;
}
function tagClass(tag) {
  if (tag === 'BEST SELLER') return 'tag-best-seller';
  if (tag === 'POPULAR')     return 'tag-popular';
  if (tag === 'BEST VALUE')  return 'tag-best-value';
  return '';
}
function onSiteChange() {
  pkgType.value        = 'hotspot';
  selectedPlanId.value = hotspotPlans.value[0]?.id ?? null;
  tvMac.value          = '';
  quickResult.value    = null;
}

// ── Modal controllers (mirror dynamic.blade.php) ──────────────────────────────
function openCheckoutModal(plan) {
  modalPlanId.value    = plan.id;
  modalPlanName.value  = plan.name;
  modalPlanPrice.value = plan.price;
  modalPlanDuration.value = duration(plan);
  modalPlanDataAllowance.value = dataAllowance(plan);
  modalPhone.value     = phone.value;
  modalAlert.value     = '';
  showCheckoutModal.value = true;
}
function openTvModal() {
  tvModalPlanId.value = tvPlans.value[0]?.id ?? null;
  tvModalMac.value    = tvMac.value;
  tvModalPhone.value  = phone.value;
  tvAlert.value       = '';
  showTvModal.value   = true;
}
function openQuickModal() {
  quickModalVoucher.value = voucherCode.value;
  quickModalPhone.value   = quickPhone.value;
  quickAlert.value        = '';
  showQuickModal.value    = true;
}
function closeModal(which) {
  if (which === 'checkout') showCheckoutModal.value = false;
  if (which === 'tv')       showTvModal.value = false;
  if (which === 'quick')    showQuickModal.value = false;
  if (which === 'poll')     showPollModal.value = false;
}

/** Open the unified polling modal (mirrors startPollingModal in dynamic.blade.php). */
function openPollModal(title, desc) {
  pollTitle.value   = title;
  pollDesc.value    = desc;
  pollPill.value    = 'Waiting for confirmation...';
  pollSuccess.value = false;
  pollReady.value   = false;
  showPollModal.value = true;
}

// ── Modal: M-Pesa package checkout ────────────────────────────────────────────
async function submitModalPurchase() {
  modalAlert.value = '';
  if (!modalPhone.value || modalPhone.value.length < 9) {
    modalAlert.value = 'Please enter a valid M-Pesa phone number.';
    return;
  }
  const plan = availablePlans.value.find(p => p.id === modalPlanId.value);
  if (!plan) { modalAlert.value = 'Package not found.'; return; }

  busy.value      = true;
  flowState.value = 'pending';
  try {
    const response = await fetch(route('hotspot.payment.initiate'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
      body: JSON.stringify({ plan_id: plan.id, msisdn: modalPhone.value, site_code: siteCode.value }),
    });
    const data = await response.json();
    if (!response.ok || !data.success) throw new Error(data.message || 'Failed to send M-Pesa prompt.');
    transactionId.value = data.transaction_id;
    checkoutId.value    = data.checkout_request_id;
    phone.value         = modalPhone.value;
    closeModal('checkout');
    openPollModal('M-Pesa Prompt Sent!', data.message || 'Check your phone and enter your PIN.');
    message.value = pollDesc.value;
    startPolling();
  } catch (e) {
    modalAlert.value = e.message || 'Network error. Please try again.';
    busy.value       = false;
    flowState.value  = 'failed';
  }
}

// ── Modal: Smart TV setup & purchase (mirrors submitTvPurchase) ───────────────
async function submitTvModalPurchase() {
  tvAlert.value = '';
  const mac = tvModalMac.value.trim();
  if (!/^([0-9A-Fa-f]{2}:){5}[0-9A-Fa-f]{2}$/.test(mac)) {
    tvAlert.value = 'Please enter a valid TV MAC address (e.g. 4C:EB:D6:78:2A:1B).';
    return;
  }
  if (!tvModalPhone.value || tvModalPhone.value.length < 9) {
    tvAlert.value = 'Please enter a valid M-Pesa phone number.';
    return;
  }
  if (!tvModalPlanId.value) {
    tvAlert.value = 'Please select a TV package.';
    return;
  }

  busy.value      = true;
  flowState.value = 'pending';
  try {
    const response = await fetch(route('hotspot.payment.initiate'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
      body: JSON.stringify({
        plan_id: tvModalPlanId.value,
        msisdn: tvModalPhone.value,
        site_code: siteCode.value,
        tv_mac: mac,
        device_name: 'Smart TV',
      }),
    });
    const data = await response.json();
    if (!response.ok || !data.success) throw new Error(data.message || 'Failed to initiate TV setup.');
    transactionId.value = data.transaction_id;
    checkoutId.value    = data.checkout_request_id;
    phone.value         = tvModalPhone.value;
    tvMac.value         = mac;
    closeModal('tv');
    openPollModal('TV Device Registered!', data.message || 'Complete the M-Pesa PIN on your phone to activate direct TV access.');
    message.value = pollDesc.value;
    startPolling();
  } catch (e) {
    tvAlert.value   = e.message || 'Network error. Please try again.';
    busy.value      = false;
    flowState.value = 'failed';
  }
}

// ── Modal: Quick Connect (voucher or phone account) ───────────────────────────
async function submitQuickModal() {
  quickAlert.value = '';
  if (!quickModalVoucher.value.trim() && !quickModalPhone.value.trim()) {
    quickAlert.value = 'Please enter a voucher code or phone number.';
    return;
  }
  quickBusy.value = true;
  try {
    const response = await fetch(route('hotspot.quick_connect'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
      body: JSON.stringify({
        site_code: siteCode.value,
        voucher_code: quickModalVoucher.value.trim(),
        msisdn: quickModalPhone.value.trim(),
      }),
    });
    const data = await response.json();
    if (response.ok && data.success) {
      quickAlert.value = '';
      closeModal('quick');
      quickResult.value = { success: true, message: data.message || 'Connected! Redirecting...' };
      if (data.redirect_url) setTimeout(() => { window.location.href = data.redirect_url; }, 800);
    } else {
      quickAlert.value = data.message || 'Invalid voucher or phone record.';
    }
  } catch (e) {
    quickAlert.value = 'Network error. Please try again.';
  } finally {
    quickBusy.value = false;
  }
}

// ── M-Pesa STK Push ───────────────────────────────────────────────────────────
async function initiate() {
  busy.value      = true;
  flowState.value = 'pending';
  message.value   = 'Sending one real production STK request...';
  try {
    const body = { plan_id: selectedPlan.value.id, msisdn: phone.value, site_code: siteCode.value };
    // Forward TV MAC when a TV plan is selected
    if (selectedPlan.value?.access_type === 'tv') body.tv_mac = tvMac.value.trim();

    const response = await fetch(route('hotspot.payment.initiate'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
      body: JSON.stringify(body),
    });
    const data = await response.json();
    if (!response.ok || !data.success) throw new Error(data.message || 'STK initiation failed.');
    transactionId.value = data.transaction_id;
    checkoutId.value    = data.checkout_request_id;
    message.value = data.message || 'Check the customer phone and enter the M-Pesa PIN.';
    startPolling();
  } catch (error) {
    flowState.value = 'failed';
    message.value   = error.message;
    busy.value      = false;
  }
}

// ── Force Activate (manual RADIUS handoff) ────────────────────────────────────
/**
 * Call POST /hotspot/payment/force-activate to manually trigger RADIUS provisioning.
 * On success, redirects the user directly to /hotspot/connect.
 */
async function forceConnect() {
  busyForceConnect.value = true;
  message.value = 'Connecting to network...';
  try {
    const response = await fetch(route('hotspot.payment.force_activate'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
      body: JSON.stringify({ transaction_id: transactionId.value, checkout_id: checkoutId.value }),
    });
    const data = await response.json();
    if (!response.ok || !data.success) throw new Error(data.message || 'Connection failed.');
    if (data.redirect_url) { showPollModal.value = false; window.location.href = data.redirect_url; }
  } catch (error) {
    message.value = error.message || 'Unable to connect. Please use the Wi-Fi credentials sent via SMS to your phone.';
  } finally {
    busyForceConnect.value = false;
  }
}

// ── STK Status Polling ────────────────────────────────────────────────────────
function startPolling() {
  let attempts = 0;
  clearInterval(pollTimer);
  pollTimer = setInterval(async () => {
    attempts += 1;
    try {
      const response = await fetch(
        `${route('hotspot.payment.status')}?checkout_id=${encodeURIComponent(checkoutId.value)}&transaction_id=${transactionId.value}`,
        { headers: { Accept: 'application/json' } }
      );
      const data = await response.json();
      if (!response.ok || !data.success) {
        if (response.status === 401) message.value = 'Payment session expired. Reopen this page before polling again.';
        return;
      }
      if (data.status === 'completed' && data.access_status === 'pending')      { flowState.value = 'activation_queued'; message.value = 'Payment confirmed. Waiting for the activation queue worker.'; }
      if (data.status === 'completed' && data.access_status === 'provisioning') { flowState.value = 'provisioning';      message.value = 'Payment confirmed; network access is being provisioned.'; }
      if (data.access_ready) {
        flowState.value = 'active'; accessReady.value = true; busy.value = false;
        message.value = 'Payment confirmed and hotspot access is active.';
        pollTitle.value = 'Payment Confirmed!';
        pollDesc.value  = 'Connecting to high-speed internet...';
        pollPill.value  = 'Connected!';
        pollSuccess.value = true;
        // Populate mock identity card from poll response (username returned by backend)
        if (data.username || data.account_number) {
          mockIdentity.value = {
            username:       data.username       || '—',
            phone:          data.msisdn         || phone.value,
            account_number: data.account_number || '—',
          };
        }
        clearInterval(pollTimer);
        setTimeout(() => { window.location.href = route('hotspot.connect'); }, 1200);
      }
      if (data.status === 'completed' && !data.access_ready && ['pending', 'provisioning'].includes(data.access_status)) {
        // Mirror dynamic.blade.php: payment received but handoff pending → show force-connect
        pollTitle.value = 'Payment Received!';
        pollDesc.value  = 'Your payment was confirmed. Click below to activate browsing:';
        pollPill.value  = 'Ready to connect';
        pollReady.value = true;
        // Populate mock identity from payment confirmation response
        if (data.username || data.account_number) {
          mockIdentity.value = {
            username:       data.username       || '—',
            phone:          data.msisdn         || phone.value,
            account_number: data.account_number || '—',
          };
        }
      }
      if (data.status === 'completed' && data.access_status === 'failed')       { flowState.value = 'failed'; busy.value = false; message.value = 'Payment completed, but network provisioning failed. Check the activation job.'; pollDesc.value = message.value; clearInterval(pollTimer); }
      if (data.status === 'failed' || data.status === 'cancelled')              { flowState.value = 'failed'; busy.value = false; message.value = 'The payment was cancelled or failed.'; showPollModal.value = false; clearInterval(pollTimer); }
    } catch (error) {
      message.value = 'Unable to poll payment status. The transaction remains recorded; check the ledger before retrying.';
    }
    if (attempts >= 60) { busy.value = false; message.value = 'Polling timed out. Check the transaction in the admin ledger.'; clearInterval(pollTimer); }
  }, 2000);
}

// ── Quick Connect: Voucher redemption ─────────────────────────────────────────
async function redeemVoucher() {
  quickBusy.value   = true;
  quickResult.value = null;
  try {
    const response = await fetch(route('hotspot.quick_connect'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
      body: JSON.stringify({ site_code: siteCode.value, voucher_code: voucherCode.value, msisdn: quickPhone.value }),
    });
    const data = await response.json();
    quickResult.value = { success: data.success, message: data.message || (data.success ? 'Voucher redeemed! Connecting...' : 'Redemption failed.') };
    if (data.success && data.redirect_url) setTimeout(() => { window.location.href = data.redirect_url; }, 1500);
  } catch (e) {
    quickResult.value = { success: false, message: e.message || 'Network error.' };
  } finally {
    quickBusy.value = false;
  }
}

// ── Auto-Connect Cookie Detection ──────────────────────────────────────────
async function checkAutoConnect() {
  try {
    const res = await fetch(route('hotspot.autoconnect.check'), {
      headers: { Accept: 'application/json' },
    });
    if (!res.ok) return;
    const data = await res.json();
    if (data && data.can_autoconnect) {
      autoConnectData.value = data;
      // Seed identity chip from auto-connect data
      if (data.username) {
        mockIdentity.value = {
          username:       data.username       || '—',
          phone:          data.phone          || '',
          account_number: data.account_number || '—',
        };
      }
    }
  } catch (e) {
    // Ignore error
  }
}

function resumeSession() {
  window.location.href = autoConnectData.value?.redirect_url || route('hotspot.connect');
}

onMounted(() => {
  checkAutoConnect();
});

// ── Quick Connect: Account phone login ────────────────────────────────────────
async function quickLogin() {
  quickBusy.value   = true;
  quickResult.value = null;
  try {
    const response = await fetch(route('hotspot.quick_connect'), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
      body: JSON.stringify({ site_code: siteCode.value, msisdn: quickPhone.value, pin: quickPin.value }),
    });
    const data = await response.json();
    quickResult.value = { success: data.success, message: data.message || (data.success ? 'Login successful! Connecting...' : 'Login failed.') };
    if (data.success && data.redirect_url) setTimeout(() => { window.location.href = data.redirect_url; }, 1500);
  } catch (e) {
    quickResult.value = { success: false, message: e.message || 'Network error.' };
  } finally {
    quickBusy.value = false;
  }
}

onBeforeUnmount(() => clearInterval(pollTimer));
</script>

<style scoped>
/* ── Shell (Vera Rubin palette: deep amber/gold on OLED dark) ─── */
.portal-test-shell {
  min-height: 100vh;
  padding: 28px 16px 48px;
  background: radial-gradient(circle at 50% 0%, #1a1200 0, #0b0a05 55%), #0b0a05;
  color: #F0E6C8;
  font-family: 'Inter', system-ui, sans-serif;
}

/* ── Identity chip (stable username display below tabs) ───────── */
.identity-chip {
  display: flex; align-items: center; gap: 10px;
  margin: 0 0 4px; padding: 8px 12px;
  background: #110e02; border: 1px solid #3a2e10; border-radius: 10px;
}
.id-icon { font-size: 16px; }
.id-details { flex: 1; min-width: 0; }
.id-details strong { display: block; font-size: 13px; color: #E5A93C; }
.id-details span   { display: block; font-size: 10px; color: #9a8c64; margin-top: 1px; }
.id-badge {
  font-size: 9px; font-weight: 900; letter-spacing: .06em; text-transform: uppercase;
  padding: 3px 8px; border-radius: 6px; background: #2a2010; color: #E5A93C; border: 1px solid #3a2e10;
}

/* ── ID hint text under quick-connect input ───────────────────── */
.id-hint { font-size: 10px; color: #6a5c34; margin: 4px 0 10px; line-height: 1.4; }
.test-ribbon {
  max-width: 960px; margin: 0 auto 14px; text-align: center;
  color: #E5A93C; font-size: 10px; letter-spacing: .14em; text-transform: uppercase;
}
.test-ribbon span { color: #9a8c64; }

/* ── Two-column layout ────────────────────────────────────────── */
.portal-frame {
  max-width: 960px; margin: 0 auto; display: grid;
  grid-template-columns: minmax(300px, 430px) minmax(260px, 1fr);
  align-items: start; gap: 22px;
}

/* ── Portal card (left) ───────────────────────────────────────── */
.portal-card {
  background: #141007; border: 1px solid #3a2e10;
  border-radius: 18px; overflow: hidden; box-shadow: 0 28px 72px #00000088;
}
.portal-header {
  padding: 30px 24px 22px; text-align: center;
  background: linear-gradient(135deg, var(--portal-primary, #E5A93C), var(--portal-secondary, #B07D1A));
  color: #1a1200;
}
.portal-logo { width: 60px; height: 60px; object-fit: contain; margin: 0 auto 12px; border-radius: 14px; background: rgba(0,0,0,.2); padding: 8px; }
.portal-logo-fallback { display: grid; place-items: center; font-size: 26px; font-weight: 900; }
.portal-header h1 { font-size: 20px; margin: 0; font-weight: 900; }
.portal-header p  { font-size: 13px; opacity: .85; margin: 6px 0 0; }
.portal-body { padding: 22px; }
.portal-card footer { text-align: center; padding: 12px; color: #8a7a44; background: #0f0c04; font-size: 11px; }

/* ── Labels / controls ────────────────────────────────────────── */
.portal-label { display: block; color: #9a8c64; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: .09em; margin: 14px 0 7px; }
.portal-meta  { display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap; color: #6a5c34; font-size: 11px; margin: 10px 0 16px; }
.control {
  width: 100%; box-sizing: border-box; background: #0a0800; border: 1px solid #3a2e10;
  color: #F0E6C8; border-radius: 10px; padding: 11px 13px; font: inherit;
}
.control:focus { outline: none; border-color: var(--portal-primary, #E5A93C); }
.phone-control { background: #0a0800 !important; }

/* ── Top-level tabs (M-Pesa / Quick Connect) ──────────────────── */
.portal-tabs {
  display: grid; grid-template-columns: 1fr 1fr;
  background: #1c1500; border: 1px solid #3a2e10; border-radius: 11px; padding: 3px; margin: 16px 0;
}
.portal-tab { padding: 9px; border-radius: 9px; border: 0; background: transparent; color: #8a7a44; font-size: 12px; font-weight: 800; cursor: pointer; transition: background .15s, color .15s; }
.portal-tab.tab-active { background: var(--portal-primary, #E5A93C); color: #1a1200; }

/* ── Package type sub-tabs (Hotspot / TV) ─────────────────────── */
.pkg-type-tabs { display: flex; gap: 8px; margin-bottom: 14px; }
.pkg-tab { padding: 6px 14px; border-radius: 8px; border: 1px solid #3a2e10; background: #1c1500; color: #9a8c64; font-size: 11px; font-weight: 800; cursor: pointer; transition: background .15s, color .15s; }
.pkg-tab.pkg-tab-active { background: var(--portal-primary, #E5A93C); border-color: var(--portal-primary, #E5A93C); color: #1a1200; }

/* ── Plan cards ───────────────────────────────────────────────── */
.portal-plans { display: grid; gap: 8px; }
.portal-plan {
  display: flex; align-items: flex-start; gap: 9px;
  width: 100%; text-align: left; border: 1.5px solid #3a2e10; border-radius: 12px;
  background: #0f0c04; padding: 12px 13px; color: #F0E6C8; cursor: pointer; position: relative;
  transition: border-color .15s, box-shadow .15s;
}
.portal-plan.selected { border-color: var(--portal-primary, #E5A93C); box-shadow: 0 0 0 2px color-mix(in srgb, var(--portal-primary, #E5A93C) 25%, transparent); }
.radio-mark { width: 14px; height: 14px; flex: 0 0 auto; margin-top: 2px; border: 2px solid #5a4a1c; border-radius: 50%; }
.portal-plan.selected .radio-mark { border-color: var(--portal-primary, #E5A93C); background: var(--portal-primary, #E5A93C); box-shadow: inset 0 0 0 3px #0f0c04; }
.portal-plan-copy { flex: 1; min-width: 0; }
.portal-plan-copy strong { display: block; font-size: 13px; }
.portal-plan-copy small  { display: block; color: #9a8c64; font-size: 11px; margin-top: 2px; }
.portal-plan b { color: var(--portal-primary, #E5A93C); white-space: nowrap; font-size: 14px; }

/* Auto-tag badge */
.auto-tag { position: absolute; top: 8px; right: 10px; font-size: 9px; font-weight: 900; letter-spacing: .08em; padding: 2px 7px; border-radius: 6px; text-transform: uppercase; }
.tag-best-seller { background: #B07D1A; color: #fff8e1; }
.tag-popular     { background: #2a6ad4; color: #fff; }
.tag-best-value  { background: #1a6a3a; color: #c6f0d8; }

/* Devices badge */
.devices-badge { display: inline-block; margin-top: 4px; font-size: 9px; font-weight: 800; letter-spacing: .05em; padding: 1px 6px; border-radius: 5px; background: #2a2010; color: #E5A93C; border: 1px solid #3a2e10; }
.devices-badge.single { color: #9a8c64; }

/* TV MAC field */
.mac-hint  { font-size: 11px; color: #9a8c64; margin: 5px 0 0; line-height: 1.5; }
.mac-error { font-size: 11px; color: #E5A93C; margin: 6px 0 0; }

/* Pay total / CTA */
.pay-total { display: flex; justify-content: space-between; align-items: center; border-top: 1px solid #2a2010; margin-top: 18px; padding-top: 14px; color: #9a8c64; font-size: 13px; }
.pay-total strong { font-size: 22px; color: var(--portal-primary, #E5A93C); }
.portal-terms { text-align: center; color: #5a4a2c; font-size: 10px; margin: 12px 0 0; }
.real-button, .connect-button {
  display: block; width: 100%; border: 0; border-radius: 10px; margin-top: 16px; padding: 13px;
  background: var(--portal-primary, #E5A93C); color: #1a1200;
  font-weight: 900; text-align: center; text-decoration: none; cursor: pointer; font-size: 14px;
  transition: opacity .15s;
}
.real-button:disabled { opacity: .4; cursor: not-allowed; }

/* Quick Connect */
.quick-tabs { display: flex; gap: 8px; margin: 4px 0 14px; }
.quick-tab { flex: 1; padding: 8px; border-radius: 9px; border: 1px solid #3a2e10; background: #1c1500; color: #9a8c64; font-size: 12px; font-weight: 800; cursor: pointer; transition: background .15s, color .15s; }
.quick-tab.qt-active { background: var(--portal-primary, #E5A93C); color: #1a1200; border-color: var(--portal-primary, #E5A93C); }
.quick-result { margin-top: 12px; padding: 10px 13px; border-radius: 10px; font-size: 13px; font-weight: 600; text-align: center; }
.qr-ok  { background: #0e2b1a; color: #6ee7b7; border: 1px solid #1a5c38; }
.qr-err { background: #2b1010; color: #fca5a5; border: 1px solid #7f1d1d; }

/* ── Status panel (right) ─────────────────────────────────────── */
.status-card { border: 1px solid #3a2e10; background: #0f0c04; border-radius: 18px; padding: 22px; color: #F0E6C8; box-shadow: 0 18px 48px #00000077; }
.status-heading { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 10px; }
.eyebrow { color: #E5A93C; font-size: 10px; font-weight: 800; letter-spacing: .15em; text-transform: uppercase; margin: 0; }
.status-heading h2 { font-size: 22px; margin: 4px 0 0; }
.status-dot { width: 12px; height: 12px; border-radius: 50%; flex: 0 0 auto; margin-top: 6px; background: #5a4a2c; }
.status-dot.active  { background: #22c55e; box-shadow: 0 0 8px #22c55e88; }
.status-dot.failed  { background: #ef4444; }
.status-dot.waiting { background: #E5A93C; animation: pulse .9s infinite alternate; }
@keyframes pulse { to { opacity: .35; } }
.status-message { font-size: 13px; color: #9a8c64; margin: 0 0 16px; }

/* Steps */
.steps { display: grid; gap: 10px; margin: 16px 0; }
.step { display: flex; gap: 10px; align-items: flex-start; padding: 10px 12px; border-radius: 10px; border: 1px solid #2a2010; background: #0a0800; opacity: .45; transition: opacity .2s; }
.step.done, .step.current { opacity: 1; }
.step.current { border-color: var(--portal-primary, #E5A93C); }
.step span { width: 20px; height: 20px; border-radius: 50%; flex: 0 0 auto; background: #2a2010; display: grid; place-items: center; font-size: 11px; color: var(--portal-primary, #E5A93C); }
.step.done span { background: var(--portal-primary, #E5A93C); color: #1a1200; }
.step strong { display: block; font-size: 12px; }
.step small   { display: block; color: #6a5c34; font-size: 11px; }

/* Manual connect */
.manual-connect-box { margin-top: 18px; padding: 16px 18px; border: 1px solid #1a5c38; border-radius: 12px; background: #051507; text-align: center; }
.connect-now-btn { background: #22c55e; color: #052e16; margin-top: 12px; }
.connect-now-btn:hover:not(:disabled) { background: #16a34a; }
.connect-now-btn:disabled { opacity: .5; cursor: not-allowed; }

/* SMS notice */
.sms-notice-card { margin-top: 14px; padding: 12px 14px; border: 1px solid #1e3a35; border-radius: 10px; background: #091a17; color: #a8e7c9; }
.sms-notice-header { display: flex; align-items: center; gap: 10px; }
.sms-notice-header strong { display: block; font-size: 12px; color: #a8e7c9; }
.sms-notice-header small  { display: block; font-size: 10px; color: #78928b; margin-top: 2px; }
.sms-icon { font-size: 18px; }
.fine-print { color: #6a5c34; font-size: 11px; line-height: 1.5; display: block; margin-top: 8px; }
.fine-print code { color: #E5A93C; }

/* ── Poll modal: identity reveal card ─────────────────────────── */
.poll-identity-card {
  margin: 14px 0 6px; background: #f8fafc; border: 1.5px solid #e2e8f0;
  border-radius: 12px; padding: 12px 14px; text-align: left;
}
.poll-identity-label { font-size: .7rem; font-weight: 800; text-transform: uppercase; letter-spacing: .06em; color: #64748b; margin: 0 0 8px; }
.poll-identity-row { display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; font-size: .8rem; color: #475569; }
.poll-identity-row code { font-size: .78rem; color: #d97706; font-weight: 700; }
.poll-identity-note { font-size: .7rem; color: #94a3b8; margin: 8px 0 0; line-height: 1.5; }
.poll-identity-note code { color: #d97706; }

/* ── Quick connect modal: identifier hint ────────────────────── */
.modal-id-hint { font-size: .72rem; color: #64748b; margin: -6px 0 12px; line-height: 1.4; }

/* Transaction IDs */
.ids { display: flex; gap: 14px; flex-wrap: wrap; margin-top: 18px; padding-top: 14px; border-top: 1px solid #2a2010; }
.ids div { flex: 1; }
.ids small { display: block; color: #6a5c34; font-size: 10px; margin-bottom: 2px; }
.ids strong, .ids code { display: block; font-size: 13px; color: var(--portal-primary, #E5A93C); word-break: break-all; }

/* ── Live portal preview (faithful replica of dynamic.blade.php) ──────────── */
.pv-shell {
  margin-bottom: 22px;
}
.pv-scale-badge {
  font-size: 9px; font-weight: 800; letter-spacing: .1em; text-transform: uppercase;
  color: #6a5c34; text-align: center; margin-bottom: 8px;
}

/* Portal wrapper — white card on dark backdrop */
.pv-wrapper {
  background: #f8fafc;
  border-radius: 16px;
  overflow: hidden;
  border: 1px solid #2a2010;
  box-shadow: 0 8px 28px #00000055;
  font-size: 11px; /* scale everything down */
}

/* Header */
.pv-header {
  background: #ffffff;
  padding: 14px 14px 10px;
  border-bottom: 1px solid #f1f5f9;
}
.pv-brand-pill { display: flex; align-items: center; gap: 8px; }
.pv-logo { width: 30px; height: 30px; object-fit: contain; border-radius: 8px; border: 1px solid #e2e8f0; background: #f8fafc; padding: 3px; flex: 0 0 auto; }
.pv-logo-fallback { display: grid; place-items: center; font-weight: 900; font-size: 13px; color: #0f172a; background: #f1f5f9; }
.pv-brand-title { font-size: 12px; font-weight: 900; color: #0f172a; margin: 0; letter-spacing: -0.02em; }
.pv-brand-sub   { font-size: 10px; color: #64748b; margin: 2px 0 0; }

/* Body */
.pv-body {
  padding: 10px 10px 14px;
  background: #f8fafc;
  display: flex; flex-direction: column; gap: 8px;
}

/* Active Subscription Detected Banner (Live Preview) */
.pv-active-card {
  background: linear-gradient(135deg, #064e3b 0%, #022c22 100%);
  border: 1.5px solid #059669;
  border-radius: 10px;
  padding: 8px 10px;
  color: #ecfdf5;
  box-shadow: 0 4px 14px rgba(5, 150, 105, 0.2);
}
.pv-active-header {
  display: flex; align-items: center; gap: 6px; margin-bottom: 4px;
}
.pv-pulse-dot {
  width: 6px; height: 6px; background: #34d399; border-radius: 50%;
  box-shadow: 0 0 6px #34d399;
}
.pv-active-tag {
  font-size: 8px; font-weight: 800; text-transform: uppercase; letter-spacing: .06em; color: #6ee7b7;
}
.pv-active-content {
  display: flex; align-items: center; justify-content: space-between; gap: 8px;
}
.pv-active-title {
  font-size: 10px; font-weight: 900; margin: 0; color: #ffffff;
}
.pv-active-sub {
  font-size: 8px; color: #a7f3d0; margin: 1px 0 0;
}
.pv-active-username {
  font-size: 7.5px; color: #6ee7b7; margin: 3px 0 0;
}
.pv-active-username code { font-weight: 800; color: #34d399; background: rgba(52,211,153,.12); padding: 1px 4px; border-radius: 4px; }

/* Expiry warning banner (preview of SMS-on-expiry UX) */
.pv-expiry-warning {
  display: flex; align-items: flex-start; gap: 7px;
  background: #fff7ed; border: 1.5px solid #fed7aa; border-radius: 10px;
  padding: 8px 10px; font-size: 9px;
}
.pv-expiry-title { font-size: 9px; font-weight: 800; color: #9a3412; margin: 0 0 1px; }
.pv-expiry-sub   { font-size: 8.5px; color: #c2410c; margin: 0; line-height: 1.4; }
.pv-btn-resume {
  background: #10b981; color: #064e3b; font-weight: 900; font-size: 8.5px;
  padding: 4px 10px; border-radius: 7px; border: none; cursor: pointer;
  transition: transform .15s; white-space: nowrap;
}
.pv-btn-resume:hover {
  background: #34d399; transform: translateY(-1px);
}

/* Quick Connect card */
.pv-quick-card {
  background: #ffffff; border: 1.5px solid #e2e8f0; border-radius: 10px;
  padding: 9px 11px; display: flex; align-items: center; justify-content: space-between;
  cursor: pointer; transition: border-color .15s;
}
.pv-quick-card:hover { border-color: var(--pv-primary, #d97706); }
.pv-qc-title { font-size: 11px; font-weight: 800; color: #0f172a; margin: 0; }
.pv-qc-desc  { font-size: 9px; color: #64748b; margin: 2px 0 0; }
.pv-qc-arrow { width: 20px; height: 20px; border-radius: 50%; background: #f1f5f9; display: grid; place-items: center; font-size: 12px; font-weight: 900; color: #475569; flex-shrink: 0; }

/* TV Setup banner */
.pv-tv-card {
  background: #ffffff; border: 1.5px solid #e2e8f0; border-radius: 10px;
  padding: 10px; text-align: center; display: flex; flex-direction: column; align-items: center; gap: 3px;
}
.pv-tv-icon   { width: 26px; height: 26px; border-radius: 7px; background: rgba(217,119,6,.1); color: var(--pv-primary, #d97706); display: grid; place-items: center; font-size: 13px; }
.pv-tv-title  { font-size: 11px; font-weight: 800; color: #0f172a; margin: 0; }
.pv-tv-sub    { font-size: 9px; color: #64748b; margin: 0; }
.pv-tv-btn    { margin-top: 5px; background: linear-gradient(135deg, var(--pv-primary, #d97706), var(--pv-secondary, #b45309)); color: #fff; font-weight: 800; font-size: 9px; padding: 5px 13px; border-radius: 8px; border: none; cursor: pointer; }

/* Section heading */
.pv-section-head { text-align: center; }
.pv-section-title { font-size: 11px; font-weight: 900; color: #0f172a; margin: 0; letter-spacing: -0.01em; }

/* 2-column package grid */
.pv-pkg-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 7px; }
.pv-pkg-box {
  background: #ffffff; border: 1.5px solid #e2e8f0; border-radius: 10px;
  padding: 9px 8px; text-align: center; position: relative;
  cursor: pointer; transition: border-color .15s, transform .15s;
}
.pv-pkg-box:hover { border-color: var(--pv-primary, #d97706); transform: translateY(-1px); }
.pv-pkg-box.pv-pkg-selected { border-color: var(--pv-primary, #d97706); box-shadow: 0 0 0 2px color-mix(in srgb, var(--pv-primary, #d97706) 20%, transparent); }

/* Auto-tag badge */
.pv-badge {
  position: absolute; top: -7px; right: 8px;
  font-size: 7px; font-weight: 900; padding: 2px 5px; border-radius: 999px;
  text-transform: uppercase; letter-spacing: .04em;
}
.pv-badge-seller  { background: #d97706; color: #fff; }
.pv-badge-popular { background: #fef3c7; color: #92400e; border: 1px solid #fde68a; }
.pv-badge-value   { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }

.pv-pkg-name { font-size: 10px; font-weight: 800; color: #0f172a; margin: 2px 0 4px; min-height: 22px; display: flex; align-items: center; justify-content: center; }

.pv-pkg-price-row { margin: 2px 0 3px; }
.pv-pkg-currency  { font-size: 8px; font-weight: 800; color: var(--pv-primary, #d97706); margin-right: 1px; }
.pv-pkg-amount    { font-size: 16px; font-weight: 900; color: #0f172a; letter-spacing: -0.03em; }
.pv-pkg-duration  { font-size: 9px; color: #64748b; font-weight: 600; margin: 0 0 5px; }

/* Pills */
.pv-pills { display: flex; align-items: center; justify-content: center; gap: 3px; flex-wrap: wrap; margin-bottom: 7px; }
.pv-pill  { font-size: 7px; font-weight: 800; padding: 1px 5px; border-radius: 5px; }
.pv-pill-speed   { background: #fef3c7; color: #b45309; border: 1px solid #fde68a; }
.pv-pill-cap     { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
.pv-pill-devices { background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; }

/* Buy button */
.pv-btn-buy {
  width: 100%; background: #1e293b; color: #fff; font-weight: 800;
  font-size: 9px; padding: 6px; border-radius: 7px; border: none; cursor: pointer;
  transition: background .15s;
}
.pv-pkg-box:hover .pv-btn-buy { background: linear-gradient(135deg, var(--pv-primary, #d97706), var(--pv-secondary, #b45309)); }

/* Footer */
.pv-footer {
  padding: 7px 10px; text-align: center; background: #ffffff; color: #94a3b8;
  font-size: 9px; border-top: 1px solid #f1f5f9;
  display: flex; justify-content: space-between; align-items: center;
}
.pv-theme-tag { background: #f1f5f9; color: #475569; padding: 2px 6px; border-radius: 5px; font-weight: 800; font-size: 8px; }

/* Empty state */
.pv-empty { border: 1px dashed #3a2e10; border-radius: 10px; padding: 14px; color: #9a8c64; font-size: 11px; text-align: center; margin-bottom: 18px; }
.empty-state { border: 1px dashed #3a2e10; border-radius: 10px; padding: 14px; color: #9a8c64; font-size: 12px; }

/* ── Session expired banner (preview) ─────────────────────────── */
.pv-expired-card {
  background: #fff7ed; border: 1.5px solid #fed7aa; border-radius: 10px;
  padding: 8px 10px; display: flex; align-items: center; gap: 8px;
}
.pv-expired-title { font-size: 10px; font-weight: 800; color: #9a3412; margin: 0; }
.pv-expired-desc  { font-size: 9px; color: #c2410c; margin: 0; }

/* ── Modals (mirror dynamic.blade.php) ────────────────────────── */
.modal-overlay {
  position: fixed; inset: 0; z-index: 999;
  background: rgba(9, 13, 22, 0.85); backdrop-filter: blur(4px);
  display: flex; align-items: center; justify-content: center; padding: 16px;
}
.modal-card {
  background: #ffffff; border-radius: 20px; padding: 24px;
  width: min(100%, 420px); max-height: 90vh; overflow-y: auto;
  box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5);
  position: relative; color: #0f172a;
  animation: modalPop .25s cubic-bezier(0.16, 1, 0.3, 1);
}
@keyframes modalPop { from { transform: scale(.95); opacity: 0; } to { transform: scale(1); opacity: 1; } }
.modal-close-btn {
  position: absolute; top: 16px; right: 16px; width: 28px; height: 28px;
  background: #f1f5f9; border: none; border-radius: 50%;
  font-weight: 900; color: #64748b; cursor: pointer;
  display: flex; align-items: center; justify-content: center;
}
.modal-title    { font-size: 1.15rem; font-weight: 900; margin: 0 0 4px; }
.modal-subtitle { font-size: .78rem; color: #64748b; margin: 0 0 16px; }
.modal-plan-details {
  display: grid; gap: 4px; margin: -8px 0 16px; padding: 10px 12px;
  border-radius: 10px; background: #f8fafc; color: #475569; font-size: .75rem;
}
.modal-label {
  display: block; font-size: .75rem; font-weight: 800; color: #475569;
  text-transform: uppercase; letter-spacing: .04em; margin-bottom: 6px;
}
.modal-label .req { color: #dc2626; }
.modal-input {
  width: 100%; box-sizing: border-box; padding: 12px 14px; margin-bottom: 12px;
  border-radius: 12px; border: 1.5px solid #cbd5e1;
  font-size: .92rem; font-family: inherit; outline: none; transition: all .2s;
}
.modal-input:focus { border-color: #d97706; box-shadow: 0 0 0 3px rgba(217, 119, 6, .15); }
.mac-input     { text-transform: uppercase; font-family: monospace; font-weight: 700; }
.voucher-input { text-transform: uppercase; font-weight: 800; letter-spacing: .05em; }
.modal-submit {
  width: 100%; padding: 12px; border: none; border-radius: 12px; cursor: pointer;
  background: linear-gradient(135deg, #d97706, #b45309); color: #fff;
  font-weight: 800; font-size: .92rem;
  box-shadow: 0 4px 14px rgba(217, 119, 6, .3); transition: all .2s;
}
.modal-submit:hover:not(:disabled) { opacity: .95; transform: translateY(-1px); }
.modal-submit:disabled { opacity: .6; cursor: not-allowed; }
.modal-alert {
  padding: 10px 12px; border-radius: 10px; margin-bottom: 12px;
  background: #fee2e2; color: #991b1b; border: 1px solid #fecaca;
  font-size: .78rem; font-weight: 600;
}
.modal-total {
  background: #f8fafc; border: 1.5px solid #e2e8f0; border-radius: 12px;
  padding: 12px; margin-bottom: 14px; text-align: center;
}
.modal-total span { font-size: .75rem; color: #64748b; font-weight: 700; text-transform: uppercase; }
.modal-total-amount { font-size: 1.5rem; font-weight: 900; color: #d97706; }
.modal-guide {
  background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px;
  padding: 10px 12px; margin-bottom: 14px; font-size: .78rem;
}
.modal-guide-title { font-weight: 800; color: #0f172a; margin-bottom: 6px; }
.modal-guide-item  { margin-bottom: 6px; line-height: 1.35; color: #475569; }
.modal-guide-item strong { color: #0f172a; }
.modal-divider {
  text-align: center; margin: 6px 0 10px;
  color: #94a3b8; font-size: .75rem; font-weight: 700;
}

/* Polling modal */
.modal-spinner {
  border: 4px solid #f1f5f9; width: 44px; height: 44px; border-radius: 50%;
  border-left-color: #d97706; animation: spin .8s linear infinite; margin: 0 auto 16px;
}
@keyframes spin { to { transform: rotate(360deg); } }
.poll-pill {
  display: inline-block; font-size: .75rem; font-weight: 800;
  color: #b45309; background: #fef3c7; padding: 4px 12px; border-radius: 999px;
}
.poll-pill-ok { background: #dcfce7; color: #166534; }
.modal-force-connect {
  display: block; width: 100%; padding: 12px; margin-top: 14px;
  border: none; border-radius: 12px; cursor: pointer;
  background: #16a34a; color: #fff; font-size: .9rem; font-weight: 800;
  box-shadow: 0 4px 12px rgba(22, 163, 74, .3); transition: background .2s;
}
.modal-force-connect:disabled { opacity: .5; cursor: not-allowed; }
.poll-sms-hint { font-size: .75rem; color: #64748b; margin: 8px 0 0; }
.poll-sms-hint code { color: #d97706; }

@media (max-width: 850px) {
  .portal-frame { grid-template-columns: 1fr; }
}
</style>
