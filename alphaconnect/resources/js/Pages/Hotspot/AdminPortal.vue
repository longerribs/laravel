<template>
  <AuthenticatedLayout>
    <Head title="Portal Admin" />

    <div class="max-w-7xl mx-auto p-6">
      <div class="grid grid-cols-1 xl:grid-cols-[420px_minmax(0,1fr)] gap-6">
        <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-5 shadow-lg shadow-black/20">
          <div class="mb-4">
            <h2 class="text-xl font-bold text-[var(--text-main)]">Live Portal Synchronizer</h2>
            <p class="mt-1 text-sm text-[var(--text-muted)]">Save the full site/theme settings and update the active theme immediately.</p>
          </div>

          <div class="space-y-4">
            <div>
              <label class="mb-1 block text-[10px] uppercase tracking-[0.18em] text-[var(--text-muted)]">Target site</label>
              <select name="site_id" v-model="selectedSiteId" class="oled-input w-full" @change="onSiteChange">
                <option v-for="site in sites" :key="site.id" :value="site.id">
                  {{ site.name }} ({{ site.site_code }})
                </option>
              </select>
            </div>

            <div>
              <label class="mb-1 block text-[10px] uppercase tracking-[0.18em] text-[var(--text-muted)]">Active theme</label>
              <select name="active_theme_id" v-model="form.active_theme_id" class="oled-input w-full" @change="applyThemeSelectionPreview">
                <option v-for="theme in themes" :key="theme.id" :value="theme.id">
                  {{ theme.name }} [{{ theme.template || 'aurora' }}]
                </option>
              </select>
            </div>

            <div>
              <label class="mb-1 block text-[10px] uppercase tracking-[0.18em] text-[var(--text-muted)]">Brand name</label>
              <input name="brand_name" v-model="form.brand_name" class="oled-input w-full" />
            </div>

            <div>
              <label class="mb-1 block text-[10px] uppercase tracking-[0.18em] text-[var(--text-muted)]">Contact phone</label>
              <input name="contact_phone" v-model="form.contact_phone" class="oled-input w-full" />
            </div>

            <div class="grid grid-cols-2 gap-3">
              <div>
                <label class="mb-1 block text-[10px] uppercase tracking-[0.18em] text-[var(--text-muted)]">Primary</label>
                <div class="flex items-center gap-2 rounded-xl border border-[var(--border-card)] bg-[#030712] p-2">
                  <input v-model="form.primary_color" type="color" class="h-8 w-8 rounded-md border-0 bg-transparent" />
                  <input name="primary_color" v-model="form.primary_color" class="oled-input w-full" />
                </div>
              </div>
              <div>
                <label class="mb-1 block text-[10px] uppercase tracking-[0.18em] text-[var(--text-muted)]">Secondary</label>
                <div class="flex items-center gap-2 rounded-xl border border-[var(--border-card)] bg-[#030712] p-2">
                  <input v-model="form.secondary_color" type="color" class="h-8 w-8 rounded-md border-0 bg-transparent" />
                  <input name="secondary_color" v-model="form.secondary_color" class="oled-input w-full" />
                </div>
              </div>
            </div>

            <div>
              <label class="mb-1 block text-[10px] uppercase tracking-[0.18em] text-[var(--text-muted)]">Welcome message</label>
              <input name="welcome_text" v-model="form.welcome_text" class="oled-input w-full" />
            </div>

            <div>
              <label class="mb-1 block text-[10px] uppercase tracking-[0.18em] text-[var(--text-muted)]">Footer text</label>
              <input name="footer_text" v-model="form.footer_text" class="oled-input w-full" />
            </div>

            <div>
              <label class="mb-1 block text-[10px] uppercase tracking-[0.18em] text-[var(--text-muted)]">CTA label</label>
              <input name="cta_label" v-model="form.cta_label" class="oled-input w-full" />
            </div>

            <div>
              <label class="mb-1 block text-[10px] uppercase tracking-[0.18em] text-[var(--text-muted)]">Portal mode</label>
              <select name="portal_mode" v-model="form.portal_mode" class="oled-input w-full">
                <option value="live">live</option>
                <option value="static">static</option>
                <option value="preview">preview</option>
              </select>
            </div>

            <div>
              <label class="mb-1 block text-[10px] uppercase tracking-[0.18em] text-[var(--text-muted)]">Custom CSS</label>
              <textarea name="custom_css" v-model="form.custom_css" rows="5" class="oled-input w-full"></textarea>
            </div>

            <button @click="savePortal" class="w-full rounded-xl bg-[var(--brand)] px-4 py-3 font-bold text-black shadow-lg shadow-cyan-500/20 transition hover:brightness-110">
              Save & Sync Portal
            </button>
          </div>
        </div>

        <div class="rounded-2xl border border-[var(--border-card)] bg-[var(--surface-card)] p-5">
          <div class="mb-4 flex items-center justify-between gap-4">
            <div class="inline-flex items-center gap-2 rounded-full border border-emerald-500/20 bg-emerald-500/10 px-3 py-1 text-xs font-semibold text-emerald-300">
              <span class="h-2 w-2 rounded-full bg-emerald-400"></span>
              Live DB Sync Active
            </div>
            <div class="text-sm text-[var(--text-muted)]">
              {{ currentSiteLabel }}
            </div>
          </div>

          <div class="flex min-h-[620px] items-center justify-center rounded-2xl border border-[var(--border-card)] bg-[radial-gradient(circle_at_center,#1e293b_0%,#0f172a_100%)] p-6">
            <div class="h-[710px] w-[390px] overflow-hidden rounded-[2rem] border-[10px] border-slate-700 bg-black shadow-2xl shadow-black/60">
              <iframe :src="previewUrl" class="h-full w-full border-0 bg-white" title="Portal preview" />
            </div>
          </div>
        </div>
      </div>
    </div>

    <div v-if="toast.show" :class="['fixed bottom-6 right-6 z-50 max-w-md rounded-xl border px-4 py-3 text-sm shadow-2xl backdrop-blur', toast.type === 'error' ? 'border-red-500/50 bg-red-950/90 text-red-100' : 'border-emerald-500/50 bg-emerald-950/90 text-emerald-100']">
      {{ toast.message }}
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { computed, reactive, ref } from 'vue';

const props = defineProps({
  sites: Array,
  themes: Array,
});

const selectedSiteId = ref(props.sites?.[0]?.id ?? null);
const currentSite = computed(() => props.sites.find((site) => site.id === selectedSiteId.value) || props.sites?.[0] || null);
const currentSiteLabel = computed(() => currentSite.value ? `Site: ${currentSite.value.name} (${currentSite.value.site_code})` : 'No site selected');
const toast = ref({ show: false, type: 'success', message: '' });

function showToast(message, type = 'success') {
  toast.value = { show: true, type, message };
  window.clearTimeout(showToast.timer);
  showToast.timer = window.setTimeout(() => {
    toast.value.show = false;
  }, 5000);
}

const defaultForm = (site) => ({
  name: site?.name ?? '',
  site_code: site?.site_code ?? '',
  active_theme_id: site?.active_theme_id ?? props.themes?.[0]?.id ?? null,
  brand_name: site?.brand_name ?? '',
  contact_phone: site?.contact_phone ?? '',
  primary_color: site?.config_overrides?.primary_color ?? site?.theme?.config?.primary_color ?? props.themes?.[0]?.config?.primary_color ?? '#0ea5e9',
  secondary_color: site?.config_overrides?.secondary_color ?? site?.theme?.config?.secondary_color ?? props.themes?.[0]?.config?.secondary_color ?? '#1d4ed8',
  welcome_text: site?.config_overrides?.welcome_text ?? site?.theme?.config?.welcome_text ?? props.themes?.[0]?.config?.welcome_text ?? 'Welcome to our network',
  footer_text: site?.config_overrides?.footer_text ?? site?.theme?.config?.footer_text ?? props.themes?.[0]?.config?.footer_text ?? 'Powered by AlphaConnect',
  cta_label: site?.config_overrides?.cta_label ?? site?.theme?.config?.cta_label ?? props.themes?.[0]?.config?.cta_label ?? 'Connect now',
  logo_url: site?.config_overrides?.logo_url ?? site?.theme?.config?.logo_url ?? props.themes?.[0]?.config?.logo_url ?? '/images/logo-default.png',
  portal_mode: site?.portal_mode ?? 'live',
  custom_css: site?.custom_css ?? site?.config_overrides?.custom_css ?? '',
});

const form = reactive(defaultForm(currentSite.value));

const previewUrl = computed(() => {
  const theme = props.themes.find((item) => item.id === form.active_theme_id) || props.themes[0];
  if (!theme || !currentSite.value) return '';
  const template = theme.template || 'aurora';
  const route = window.route;
  return `${route('hotspot.preview.render', { id: theme.id, template })}?site_id=${currentSite.value.id}&t=${Date.now()}`;
});

function onSiteChange() {
  const site = currentSite.value;
  if (!site) return;

  Object.assign(form, defaultForm(site));
}

function applyThemeSelectionPreview() {
  const theme = props.themes.find((item) => item.id === Number(form.active_theme_id));
  if (!theme) return;

  form.primary_color = theme.config?.primary_color ?? form.primary_color;
  form.secondary_color = theme.config?.secondary_color ?? form.secondary_color;
  form.welcome_text = theme.config?.welcome_text ?? form.welcome_text;
  form.footer_text = theme.config?.footer_text ?? form.footer_text;
  form.cta_label = theme.config?.cta_label ?? form.cta_label;
  form.logo_url = theme.config?.logo_url ?? form.logo_url;
}

async function savePortal() {
  const site = currentSite.value;
  if (!site) return;

  const url = route('hotspot.sites.update', { site: site.id });
  const token = document.head.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

  const payload = {
    name: form.name,
    site_code: form.site_code,
    active_theme_id: form.active_theme_id,
    brand_name: form.brand_name,
    contact_phone: form.contact_phone,
    portal_mode: form.portal_mode,
    custom_css: form.custom_css,
    primary_color: form.primary_color,
    secondary_color: form.secondary_color,
    welcome_text: form.welcome_text,
    footer_text: form.footer_text,
    cta_label: form.cta_label,
    logo_url: form.logo_url,
  };

  try {
    console.info('Saving portal update', { url, payload });

    const response = await fetch(url, {
      method: 'PUT',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        ...(token ? { 'X-CSRF-TOKEN': token } : {}),
      },
      body: JSON.stringify(payload),
    });

    const responseText = await response.text();
    let responseBody = null;

    try {
      responseBody = responseText ? JSON.parse(responseText) : null;
    } catch (e) {
      responseBody = responseText;
    }

    if (!response.ok) {
      const errorText = responseBody?.message || responseBody?.error || responseText || 'Portal save failed.';
      console.error('Portal save failed', { status: response.status, url, payload, responseText: errorText });
      showToast(errorText, 'error');
      return;
    }

    const data = await response.json();
      if (data?.ok) {
      const selected = props.sites.find((item) => item.id === site.id);
      if (selected) {
        selected.active_theme_id = form.active_theme_id;
        selected.brand_name = form.brand_name;
        selected.contact_phone = form.contact_phone;
        selected.portal_mode = form.portal_mode;
      }
      showToast('Portal settings saved successfully and hotspot files were rebuilt automatically.', 'success');
      window.setTimeout(() => {
        try { router.reload(); } catch (e) { window.location.reload(); }
      }, 500);
    } else {
      const message = data?.message || 'Portal save completed without a valid response.';
      console.warn('Portal save result was not ok', data);
      showToast(message, 'error');
    }
  } catch (error) {
    console.error('Portal save request threw an exception', error);
    showToast(error?.message || 'Portal save request failed unexpectedly.', 'error');
  }
}
</script>
