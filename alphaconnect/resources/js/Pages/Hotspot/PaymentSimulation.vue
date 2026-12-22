<template>
  <Head title="Payment Flow Simulation" />

  <div class="simulation-shell">
    <header class="simulation-header">
      <div>
        <p class="eyebrow">AlphaConnect / QA Surface</p>
        <h1>Payment flow simulation</h1>
        <p class="lede">Walk the captive portal purchase path with real package data, Fast-Path inline webhooks, manual "Start Browsing" button, TalkSasa SMS backup, and cron fallbacks.</p>
      </div>
      <div class="mode-badge"><span></span> No external side effects</div>
    </header>

    <main class="simulation-grid">
      <section class="panel setup-panel">
        <div class="panel-heading">
          <div>
            <p class="eyebrow">01 / Configure</p>
            <h2>Choose a package</h2>
          </div>
          <span class="contract-label">POST-compatible</span>
        </div>

        <div v-if="!sites.length || !plans.length" class="empty-state">
          <strong>Simulation data is unavailable.</strong>
          <span>Create an active hotspot site and hotspot-visible plan first.</span>
        </div>

        <template v-else>
          <label class="field-label" for="site">Hotspot site</label>
          <select id="site" v-model="siteCode" class="field-control">
            <option v-for="site in sites" :key="site.id" :value="site.site_code">{{ site.name }} / {{ site.site_code }}</option>
          </select>

          <label class="field-label">Packages</label>
          <div class="package-list">
            <button
              v-for="plan in availablePlans"
              :key="plan.id"
              type="button"
              class="package-option"
              :class="{ selected: selectedPlanId === plan.id }"
              @click="selectedPlanId = plan.id"
            >
              <span>
                <strong>{{ plan.name }}</strong>
                <small>{{ durationLabel(plan) }} / {{ plan.access_type }} / {{ plan.data_limit_mb ? `${plan.data_limit_mb} MB cap` : 'No data cap' }}</small>
              </span>
              <b>KES {{ plan.price.toFixed(2) }}</b>
            </button>
          </div>

          <label class="field-label" for="phone">M-Pesa phone</label>
          <input id="phone" v-model="phone" class="field-control" inputmode="tel" placeholder="0711486334 or 254711486334" />

          <label class="field-label" for="outcome">Mock pipeline outcome</label>
          <select id="outcome" v-model="outcome" class="field-control">
            <option value="success">Fast-path inline webhook activation (~20ms)</option>
            <option value="fastpath_deferred">Deferred fast-path (Manual "Start Browsing" or Cron required)</option>
            <option value="provider_failure">Customer cancellation (M-Pesa ResultCode 1032)</option>
            <option value="amount_mismatch">Callback amount mismatch</option>
            <option value="radius_failure">FreeRADIUS provisioning failure</option>
          </select>

          <button type="button" class="primary-button" :disabled="busy || !selectedPlan || !phone" @click="startSimulation">
            <span class="button-dot"></span>
            {{ busy ? 'Working...' : 'Create mock STK prompt' }}
          </button>
        </template>
      </section>

      <section class="panel flow-panel">
        <div class="panel-heading">
          <div>
            <p class="eyebrow">02 / Observe</p>
            <h2>State machine</h2>
          </div>
          <button v-if="state" type="button" class="text-button" @click="resetSimulation">Reset</button>
        </div>

        <div class="status-banner" :class="stateClass">
          <span class="status-pulse"></span>
          <div>
            <small>Current state</small>
            <strong>{{ state?.state ?? 'idle' }}</strong>
          </div>
          <button v-if="state && !terminalState" type="button" class="advance-button" :disabled="busy" @click="advanceSimulation">{{ state.state === 'active' ? 'Handoff' : 'Advance' }}</button>
        </div>

        <div class="timeline">
          <div v-for="item in timeline" :key="item.key" class="timeline-item" :class="{ reached: reached(item.key), current: state?.state === item.key }">
            <span class="timeline-marker"></span>
            <div><strong>{{ item.label }}</strong><small>{{ item.detail }}</small></div>
          </div>
        </div>

        <!-- Manual Connect Button: Test self-service "Start Browsing Now" flow -->
        <div v-if="showManualConnectButton" class="manual-connect-card">
          <p class="manual-connect-title">Payment confirmed! Fast-path RADIUS sync was deferred.</p>
          <button type="button" class="connect-now-btn" :disabled="busyForceConnect" @click="forceConnectSim">
            {{ busyForceConnect ? 'Connecting...' : 'Start Browsing Now' }}
          </button>
          <small class="sms-hint-sim">Clicking executes synchronous RADIUS activation (POST /hotspot/payment/force-activate).</small>
        </div>

        <!-- TalkSasa SMS Backup Credentials Delivery Preview -->
        <div v-if="state?.sms_credentials && ['payment_completed', 'provisioning', 'active', 'handoff_ready'].includes(state?.state)" class="sms-card">
          <div class="card-heading">
            <span>TalkSasa SMS Backup Delivery</span>
            <small>Dispatched to {{ state.sms_credentials.phone }}</small>
          </div>
          <p class="sms-text">{{ state.sms_credentials.text }}</p>
        </div>

        <div v-if="state" class="payload-grid">
          <div class="payload-card">
            <div class="card-heading"><span>Portal request</span><small>same shape as production</small></div>
            <pre>{{ pretty(state.request) }}</pre>
          </div>
          <div class="payload-card">
            <div class="card-heading"><span>Mock provider</span><small>no Daraja call</small></div>
            <pre>{{ pretty(state.provider) }}</pre>
          </div>
        </div>

        <div v-if="state" class="router-card">
          <div class="card-heading"><span>Mocked MikroTik context</span><small>read-only handoff</small></div>
          <div class="router-grid">
            <div v-for="(value, key) in state.router" :key="key"><small>{{ key }}</small><code>{{ value }}</code></div>
          </div>
        </div>

        <div v-if="state?.history?.length" class="history">
          <div v-for="entry in state.history" :key="entry.state + entry.label" class="history-row">
            <span>{{ entry.state }}</span><strong>{{ entry.label }}</strong>
          </div>
        </div>
      </section>
    </main>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import { Head } from '@inertiajs/vue3';

const props = defineProps({
  sites: { type: Array, default: () => [] },
  plans: { type: Array, default: () => [] },
  state: { type: Object, default: null },
});

const sites = props.sites;
const plans = props.plans;
const siteCode = ref(sites[0]?.site_code ?? '');
const selectedPlanId = ref(plans[0]?.id ?? null);
const phone = ref('0711486334');
const outcome = ref('success');
const simulationState = ref(props.state);
const busy = ref(false);
const busyForceConnect = ref(false);

const selectedSite = computed(() => sites.find((site) => site.site_code === siteCode.value));
const availablePlans = computed(() => plans.filter((plan) => plan.tenant_id === selectedSite.value?.tenant_id));
const selectedPlan = computed(() => availablePlans.value.find((plan) => plan.id === selectedPlanId.value) ?? availablePlans.value[0]);
const state = computed(() => simulationState.value);
const terminalState = computed(() => ['handoff_ready', 'failed'].includes(state.value?.state));
const stateClass = computed(() => state.value?.state === 'failed' ? 'danger' : state.value?.state === 'active' ? 'success' : 'waiting');

const showManualConnectButton = computed(() =>
  ['payment_completed', 'provisioning'].includes(state.value?.state)
  && !['active', 'handoff_ready', 'failed'].includes(state.value?.state)
);

const timeline = [
  { key: 'pending', label: 'STK pending', detail: 'Prompt created' },
  { key: 'callback_accepted', label: 'Callback accepted', detail: 'Safaricom webhook received' },
  { key: 'payment_completed', label: 'Payment completed', detail: 'Ledger transaction committed' },
  { key: 'provisioning', label: 'Provisioning', detail: 'Fast-path or cron RADIUS sync' },
  { key: 'active', label: 'Access active', detail: 'FreeRADIUS tables written' },
  { key: 'handoff_ready', label: 'RouterOS handoff', detail: 'Redirect to portal login' },
];

function csrf() {
  return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

async function post(url, body = {}) {
  const response = await fetch(url, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
    body: JSON.stringify(body),
  });
  if (!response.ok) throw new Error('Simulation request failed.');
  return response.json();
}

async function startSimulation() {
  busy.value = true;
  try {
    simulationState.value = await post(route('hotspot.payment.simulation.start'), {
      site_code: siteCode.value,
      plan_id: selectedPlan.value.id,
      msisdn: phone.value,
      outcome: outcome.value,
    });
  } finally { busy.value = false; }
}

async function advanceSimulation() {
  busy.value = true;
  try { simulationState.value = await post(route('hotspot.payment.simulation.advance')); }
  finally { busy.value = false; }
}

async function forceConnectSim() {
  busyForceConnect.value = true;
  try { simulationState.value = await post(route('hotspot.payment.simulation.force_activate')); }
  finally { busyForceConnect.value = false; }
}

async function resetSimulation() {
  await post(route('hotspot.payment.simulation.reset'));
  simulationState.value = null;
}

function reached(key) {
  if (!state.value) return false;
  const index = timeline.findIndex((item) => item.key === state.value.state);
  return timeline.findIndex((item) => item.key === key) <= index && state.value.state !== 'failed';
}

function durationLabel(plan) {
  if (plan.time_policy === 'cumulative') {
    const connectedMinutes = Number(plan.cumulative_quota_seconds || 0) / 60;
    const validityHours = Number(plan.validity_seconds || 0) / 3600;
    return `Connected ${connectedMinutes.toFixed(1)} min · use within ${validityHours.toFixed(2)}h of activation`;
  }
  return plan.duration_hours ? `${plan.duration_hours} hours` : (plan.billing_cycle ?? 'custom');
}

function pretty(value) { return JSON.stringify(value, null, 2); }
</script>

<style scoped>
:global(body){margin:0;background:#071016;color:#e8f0ed;font-family:ui-sans-serif,system-ui,sans-serif}
.simulation-shell{min-height:100vh;padding:42px clamp(18px,4vw,64px);background:radial-gradient(circle at 15% 0%,#163d3d 0,#071016 38%),#071016}
.simulation-header{max-width:1240px;margin:0 auto 28px;display:flex;justify-content:space-between;gap:24px;align-items:flex-start}.simulation-header h1{font-size:clamp(2rem,4vw,4.5rem);line-height:.95;max-width:620px;margin:8px 0 14px;letter-spacing:-.04em}.lede{max-width:650px;color:#98aaa5;line-height:1.6;margin:0}.eyebrow{color:#83e0bd;font-size:11px;letter-spacing:.16em;text-transform:uppercase;font-weight:800;margin:0}.mode-badge{border:1px solid #2c6658;background:#0e2925;color:#9ee8c9;padding:9px 12px;border-radius:999px;font-size:12px;white-space:nowrap}.mode-badge span{display:inline-block;width:7px;height:7px;border-radius:50%;background:#5ee0ae;margin-right:7px}.simulation-grid{max-width:1240px;margin:auto;display:grid;grid-template-columns:minmax(280px,390px) minmax(0,1fr);gap:18px}.panel{background:rgba(10,27,29,.87);border:1px solid #1d403b;border-radius:18px;padding:22px;box-shadow:0 18px 45px #0004}.panel-heading{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;margin-bottom:22px}.panel h2{margin:7px 0 0;font-size:22px}.contract-label,.card-heading small{color:#78928b;font-size:11px}.field-label{display:block;color:#a9c0b9;font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.1em;margin:18px 0 8px}.field-control{width:100%;border:1px solid #28514a;border-radius:10px;background:#081719;color:#e8f0ed;padding:12px;font:inherit}.package-list{display:grid;gap:8px}.package-option{display:flex;justify-content:space-between;text-align:left;gap:12px;width:100%;padding:13px;border:1px solid #234b44;border-radius:11px;background:#0b1e1d;color:#dcebe6;cursor:pointer}.package-option:hover,.package-option.selected{border-color:#62d8ad;background:#10302b}.package-option strong,.package-option small{display:block}.package-option small{color:#88a39c;font-size:11px;margin-top:5px}.package-option b{color:#76dfb5;white-space:nowrap}.primary-button,.advance-button{border:0;border-radius:10px;padding:12px 15px;background:#62d8ad;color:#062019;font-weight:900;cursor:pointer}.primary-button{width:100%;margin-top:22px}.primary-button:disabled,.advance-button:disabled{opacity:.5;cursor:not-allowed}.button-dot{display:inline-block;width:7px;height:7px;background:#0a4234;border-radius:50%;margin-right:6px}.text-button{background:none;border:0;color:#82dcb8;cursor:pointer}.status-banner{display:flex;align-items:center;gap:12px;border:1px solid #28514a;background:#0d2825;border-radius:13px;padding:14px}.status-banner.danger{border-color:#854b4b;background:#321a1d}.status-banner.success{border-color:#2f8b69;background:#103b31}.status-banner small,.timeline-item small,.router-grid small{display:block;color:#87a29a;font-size:11px}.status-banner strong{display:block;font-size:16px;margin-top:3px}.status-pulse{width:10px;height:10px;border-radius:50%;background:#f2c66d;box-shadow:0 0 0 5px #f2c66d22}.danger .status-pulse{background:#fb8585}.success .status-pulse{background:#62d8ad}.advance-button{margin-left:auto;padding:8px 11px}.timeline{display:grid;gap:0;margin:24px 0}.timeline-item{display:grid;grid-template-columns:22px 1fr;gap:10px;min-height:52px;position:relative;color:#5e7871}.timeline-item:not(:last-child):before{content:"";position:absolute;left:6px;top:14px;bottom:0;border-left:1px dashed #28514a}.timeline-item.reached,.timeline-item.current{color:#e2f5ed}.timeline-marker{width:13px;height:13px;border:2px solid #42635c;border-radius:50%;margin-top:2px;background:#081719;z-index:1}.reached .timeline-marker,.current .timeline-marker{border-color:#62d8ad;background:#62d8ad}.timeline-item strong,.timeline-item small{display:block}.timeline-item strong{font-size:13px}.timeline-item small{margin-top:4px}.manual-connect-card{margin:18px 0;padding:16px 18px;border:1px solid #1e4d35;border-radius:12px;background:#071510;text-align:center}.manual-connect-title{margin:0 0 10px;font-size:13px;color:#a8e7c9;font-weight:700}.connect-now-btn{width:100%;border:0;border-radius:9px;padding:13px;background:#22c55e;color:#052e16;font-weight:900;font-size:14px;cursor:pointer;box-shadow:0 4px 12px rgba(34,197,94,0.25)}.connect-now-btn:hover:not(:disabled){background:#16a34a}.connect-now-btn:disabled{opacity:.5;cursor:not-allowed}.sms-hint-sim{display:block;margin-top:10px;color:#78928b;font-size:11px}.sms-hint-sim code{color:#9ee8c9}.sms-card{margin-top:14px;border:1px solid #1d403b;border-radius:12px;background:#071513;padding:14px}.sms-text{margin:10px 0 0;font-size:12px;color:#a8e7c9;font-family:ui-monospace,SFMono-Regular,Consolas,monospace;background:#030c0a;padding:10px;border-radius:8px;border:1px solid #122e28}.payload-grid{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:14px}.payload-card,.router-card{border:1px solid #21453e;border-radius:12px;background:#081719;padding:13px}.card-heading{display:flex;justify-content:space-between;gap:12px;color:#b9d2c9;font-weight:800;font-size:12px}.payload-card pre{white-space:pre-wrap;overflow:auto;color:#a8e7c9;font-size:11px;line-height:1.5;margin:12px 0 0}.router-card{margin-top:10px}.router-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin-top:14px}.router-grid code{display:block;color:#d6e9e1;font-size:11px;margin-top:4px;overflow-wrap:anywhere}.history{margin-top:14px;border-top:1px solid #21453e;padding-top:12px}.history-row{display:flex;gap:10px;align-items:baseline;padding:5px 0;font-size:11px}.history-row span{color:#76dfb5;min-width:130px}.history-row strong{color:#9bb7ae;font-weight:500}.empty-state{border:1px dashed #42635c;border-radius:12px;padding:18px;color:#a9c0b9;display:grid;gap:6px}.empty-state span{font-size:12px;color:#78928b}@media(max-width:850px){.simulation-header{display:block}.mode-badge{display:inline-block;margin-top:18px}.simulation-grid{grid-template-columns:1fr}.payload-grid{grid-template-columns:1fr}}
</style>
