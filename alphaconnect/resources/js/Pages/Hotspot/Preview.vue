<template>
  <AuthenticatedLayout>
    <Head title="Captive Portal Preview" />

    <div class="space-y-6 pb-16">
      <!-- ══════════════════════════════════════════════════════════════ -->
      <!-- TOP HEADER BAR                                               -->
      <!-- ══════════════════════════════════════════════════════════════ -->
      <div class="oled-card p-6 border border-[var(--border-card)] bg-[var(--surface-card)] rounded-2xl shadow-xl">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
          <div>
            <div class="flex items-center gap-3">
              <div class="w-10 h-10 rounded-xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-400 font-black text-lg shadow-inner">
                🎨
              </div>
              <div>
                <h1 class="text-xl font-bold text-white tracking-tight flex items-center gap-2">
                  Portal Template Preview
                  <span class="text-xs px-2.5 py-0.5 rounded-full bg-amber-500/20 border border-amber-500/30 text-amber-300 font-semibold tracking-normal">
                    {{ themesList.length }} Themes
                  </span>
                </h1>
                <p class="text-xs text-slate-400 mt-0.5">
                  Pick a look. Hover a card and tap the expand icon to preview it full-screen or apply directly to your hotspot site.
                </p>
              </div>
            </div>
          </div>

          <!-- Quick Navigation Links -->
          <div class="flex flex-wrap items-center gap-2">
            <Link :href="route('hotspot.sites.index')" class="px-3 py-1.5 rounded-lg border border-slate-700 bg-slate-800/80 hover:bg-slate-700 text-xs font-semibold text-slate-300 transition flex items-center gap-1.5">
              <span>📡</span> Sites
            </Link>
            <Link :href="route('hotspot.themes.index')" class="px-3 py-1.5 rounded-lg border border-slate-700 bg-slate-800/80 hover:bg-slate-700 text-xs font-semibold text-slate-300 transition flex items-center gap-1.5">
              <span>⚙️</span> Theme Config
            </Link>
            <Link :href="route('hotspot.payment.simulation')" class="px-3 py-1.5 rounded-lg border border-emerald-500/30 bg-emerald-950/40 hover:bg-emerald-900/40 text-xs font-semibold text-emerald-300 transition flex items-center gap-1.5">
              <span>💳</span> Simulator
            </Link>
            <Link :href="route('hotspot.real.payment.test')" class="px-3 py-1.5 rounded-lg border border-rose-500/30 bg-rose-950/40 hover:bg-rose-900/40 text-xs font-semibold text-rose-300 transition flex items-center gap-1.5">
              <span>⚡</span> Real STK Test
            </Link>
          </div>
        </div>

        <!-- Controls Toolbar (Site Selector + Theme Filter Tabs + Action Button) -->
        <div class="mt-6 pt-5 border-t border-slate-800 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
          <!-- Left: Site Selector -->
          <div class="flex items-center gap-3">
            <label class="text-xs font-bold uppercase tracking-wider text-slate-400 whitespace-nowrap">
              Target Site:
            </label>
            <div class="relative min-w-[260px]">
              <select 
                v-model="selectedSiteId" 
                class="w-full bg-slate-900 border border-slate-700 text-white rounded-xl px-3 py-2 text-xs font-medium focus:ring-2 focus:ring-amber-500 focus:border-amber-500 outline-none transition"
              >
                <option v-for="s in sites" :key="s.id" :value="s.id">
                  {{ s.name || s.site_code }} ({{ s.site_code }}) — {{ s.tenant?.name || 'Tenant' }}
                </option>
              </select>
            </div>
            <div v-if="currentSiteActiveTheme" class="hidden sm:inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-amber-500/10 border border-amber-500/20 text-[11px] font-semibold text-amber-300">
              <span class="w-1.5 h-1.5 rounded-full bg-amber-400 animate-pulse"></span>
              Live: {{ currentSiteActiveTheme.name }}
            </div>
          </div>

          <!-- Center: Filter Tabs -->
          <div class="flex items-center gap-1 bg-slate-900/80 p-1 rounded-xl border border-slate-800 overflow-x-auto">
            <button 
              v-for="cat in categories" 
              :key="cat.id"
              @click="activeCategory = cat.id"
              :class="[
                'px-3 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-all duration-200',
                activeCategory === cat.id 
                  ? 'bg-amber-500 text-slate-950 shadow-md shadow-amber-500/20 font-bold' 
                  : 'text-slate-400 hover:text-white hover:bg-slate-800/60'
              ]"
            >
              {{ cat.label }}
            </button>
          </div>

          <!-- Right: Apply Selected Theme Button -->
          <div class="flex items-center gap-2">
            <button 
              @click="applyActiveThemeToSite"
              :disabled="isApplying || !activeTheme || isThemeActiveOnSite(activeTheme)"
              :class="[
                'px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-2 shadow-lg',
                isThemeActiveOnSite(activeTheme)
                  ? 'bg-emerald-500/20 border border-emerald-500/30 text-emerald-300 cursor-default'
                  : 'bg-gradient-to-r from-amber-500 to-amber-600 hover:from-amber-400 hover:to-amber-500 text-slate-950 shadow-amber-500/20'
              ]"
            >
              <span v-if="isApplying" class="inline-block animate-spin">⌛</span>
              <span v-else-if="isThemeActiveOnSite(activeTheme)">✓ In Use on Site</span>
              <span v-else>Apply "{{ activeTheme?.name || 'Selected' }}" to Site</span>
            </button>
          </div>
        </div>
      </div>

      <!-- ══════════════════════════════════════════════════════════════ -->
      <!-- THEME GALLERY GRID (Realistic Phone Mockups)                  -->
      <!-- ══════════════════════════════════════════════════════════════ -->
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-6 gap-6">
        <div 
          v-for="theme in filteredThemes" 
          :key="theme.id"
          class="theme-card group flex flex-col items-center"
          @click="selectTheme(theme)"
        >
          <!-- Phone Frame Mockup -->
          <div 
            :class="[
              'phone-mockup relative w-full aspect-[9/18.5] max-w-[260px] rounded-[32px] p-2.5 transition-all duration-300 cursor-pointer overflow-hidden flex flex-col',
              theme.id === activeTheme?.id
                ? 'ring-4 ring-amber-500 shadow-2xl shadow-amber-500/30 scale-[1.02] bg-slate-900'
                : isThemeActiveOnSite(theme)
                  ? 'ring-2 ring-emerald-500 shadow-xl shadow-emerald-500/20 bg-slate-900'
                  : 'ring-1 ring-slate-800 bg-slate-950 hover:ring-slate-700 hover:scale-[1.01] hover:shadow-xl'
            ]"
            :style="{
              '--p-primary': theme.config?.primary_color || '#d97706',
              '--p-secondary': theme.config?.secondary_color || '#b45309',
              '--p-surface': theme.config?.surface_color || '#ffffff',
              '--p-text': theme.config?.text_color || '#0f172a',
            }"
          >
            <!-- Phone Outer Bezel Accent -->
            <div class="absolute inset-0 rounded-[32px] border border-slate-800 pointer-events-none z-30"></div>

            <!-- Phone Speaker / Dynamic Island Top Notch -->
            <div class="absolute top-2.5 left-1/2 -translate-x-1/2 w-20 h-4 bg-slate-950 rounded-full z-40 flex items-center justify-center gap-1.5 shadow-md">
              <div class="w-1.5 h-1.5 rounded-full bg-slate-800"></div>
              <div class="w-8 h-1 rounded-full bg-slate-800"></div>
            </div>

            <!-- Top Left Status / Active Pill -->
            <div class="absolute top-4 left-4 z-40">
              <div 
                v-if="isThemeActiveOnSite(theme)" 
                class="w-6 h-6 rounded-full bg-amber-500 text-slate-950 flex items-center justify-center font-black text-xs shadow-md shadow-amber-500/40"
                title="Active on selected site"
              >
                ✓
              </div>
              <div 
                v-else-if="theme.id === activeTheme?.id" 
                class="w-6 h-6 rounded-full bg-amber-400/30 border border-amber-400 text-amber-300 flex items-center justify-center font-bold text-[10px]"
              >
                ●
              </div>
            </div>

            <!-- Top Right Expand / Full-screen Button -->
            <button 
              @click.stop="openModalPreview(theme)"
              class="absolute top-4 right-4 z-40 w-7 h-7 rounded-full bg-black/60 hover:bg-black/90 backdrop-blur text-white flex items-center justify-center text-xs opacity-80 hover:opacity-100 transition shadow-md group-hover:scale-110"
              title="Expand full screen preview"
            >
              ⛶
            </button>

            <!-- Phone Screen Content (Scaled Interactive/Faithful Portal Render) -->
            <div 
              class="phone-screen w-full h-full rounded-[24px] overflow-hidden flex flex-col relative z-20 select-none transition-colors"
              :style="{ 
                background: theme.config?.surface_color || '#ffffff',
                color: theme.config?.text_color || '#0f172a'
              }"
            >
              <!-- Portal Header -->
              <div 
                class="screen-header px-3 pt-6 pb-2 text-center border-b transition"
                :style="{ 
                  background: theme.config?.surface_color || '#ffffff',
                  borderBottomColor: theme.config?.card_border || '#e2e8f0'
                }"
              >
                <div class="text-[11px] font-black tracking-tight" :style="{ color: theme.config?.primary_color || '#d97706' }">
                  {{ selectedSiteObj?.brand_name || 'ALPHANET' }}
                </div>
                <div class="text-[7.5px] font-semibold truncate mt-0.5" :style="{ color: theme.config?.text_color ? theme.config.text_color + 'bb' : '#64748b' }">
                  {{ theme.config?.welcome_text || 'Welcome to our network' }}
                </div>
                <div v-if="selectedSiteObj?.contact_phone || theme.config?.contact_phone" class="text-[6.5px] font-bold mt-0.5" :style="{ color: theme.config?.primary_color || '#d97706' }">
                  📞 {{ selectedSiteObj?.contact_phone || theme.config?.contact_phone }}
                </div>
              </div>

              <!-- Portal Body -->
              <div 
                class="screen-body flex-1 p-2 overflow-y-auto space-y-1.5 transition-colors"
                :style="{ 
                  background: theme.config?.card_bg || '#f8fafc' 
                }"
              >
                <!-- Quick Connect Pill -->
                <div 
                  class="rounded-lg p-1.5 border shadow-xs flex items-center justify-between transition-colors"
                  :style="{ 
                    background: theme.config?.surface_color || '#ffffff',
                    borderColor: theme.config?.card_border || '#e2e8f0'
                  }"
                >
                  <div class="flex items-center gap-1">
                    <span class="text-[8px]">🔑</span>
                    <span class="text-[7.5px] font-bold" :style="{ color: theme.config?.text_color || '#1e293b' }">Quick Connect</span>
                  </div>
                  <span class="text-[7px]" :style="{ color: theme.config?.primary_color || '#d97706' }">›</span>
                </div>

                <!-- TV Setup Banner (if TV plans exist) -->
                <div 
                  v-if="hasTvPlans" 
                  class="rounded-lg p-1.5 flex items-center justify-between border"
                  :style="{ 
                    background: (theme.config?.primary_color || '#d97706') + '15',
                    borderColor: (theme.config?.primary_color || '#d97706') + '30'
                  }"
                >
                  <div class="flex items-center gap-1">
                    <span class="text-[8px]">📺</span>
                    <span class="text-[7px] font-bold" :style="{ color: theme.config?.text_color || '#1e293b' }">Smart TV setup</span>
                  </div>
                  <span 
                    class="text-[6px] px-1 py-0.5 rounded font-bold text-white"
                    :style="{ background: theme.config?.primary_color || '#d97706' }"
                  >
                    SETUP
                  </span>
                </div>

                <!-- Section Heading -->
                <div 
                  class="text-[7.5px] font-extrabold uppercase tracking-wider text-center pt-0.5"
                  :style="{ color: theme.config?.text_color ? theme.config.text_color + '99' : '#94a3b8' }"
                >
                  Choose a Plan
                </div>

                <!-- 2-Column Mini Package Grid -->
                <div class="grid grid-cols-2 gap-1.5">
                  <div 
                    v-for="(pkg, idx) in previewPackages.slice(0, 4)" 
                    :key="pkg.id || idx"
                    class="rounded-lg p-1.5 border shadow-xs flex flex-col justify-between transition-colors"
                    :style="{ 
                      background: theme.config?.surface_color || '#ffffff',
                      borderColor: theme.config?.card_border || '#e2e8f0'
                    }"
                  >
                    <div>
                      <!-- Auto Tag Badge -->
                      <div 
                        v-if="pkg.auto_tag" 
                        class="text-[5.5px] font-extrabold px-1 py-0.2 rounded uppercase tracking-tight inline-block mb-0.5"
                        :style="{ 
                          background: (theme.config?.primary_color || '#d97706') + '22',
                          color: theme.config?.primary_color || '#d97706'
                        }"
                      >
                        {{ pkg.auto_tag }}
                      </div>
                      <div 
                        class="text-[7.5px] font-bold leading-tight truncate"
                        :style="{ color: theme.config?.text_color || '#1e293b' }"
                      >
                        {{ pkg.name }}
                      </div>
                      <div class="text-[9px] font-black mt-0.5" :style="{ color: theme.config?.primary_color || '#d97706' }">
                        KES {{ Math.round(pkg.price) }}
                      </div>
                    </div>

                    <div class="mt-1">
                      <div 
                        class="text-[6px] flex items-center justify-between"
                        :style="{ color: theme.config?.text_color ? theme.config.text_color + '88' : '#64748b' }"
                      >
                        <span>{{ pkg.duration_formatted || pkg.duration_hours + 'h' }}</span>
                        <span v-if="pkg.shared_users > 1">👥 {{ pkg.shared_users }}</span>
                      </div>
                      <button 
                        class="w-full mt-1 py-0.5 rounded text-[6.5px] font-black uppercase text-white tracking-tight"
                        :style="{ background: theme.config?.primary_color || '#d97706' }"
                      >
                        {{ theme.config?.cta_label || 'Buy Now' }}
                      </button>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Portal Mini Footer -->
              <div 
                class="screen-footer px-2 py-1 border-t text-[6.5px] text-center font-medium truncate"
                :style="{ 
                  background: theme.config?.surface_color || '#ffffff',
                  borderTopColor: theme.config?.card_border || '#e2e8f0',
                  color: theme.config?.text_color ? theme.config.text_color + '88' : '#94a3b8'
                }"
              >
                {{ theme.config?.footer_text || 'Powered by AlphaConnect' }}
              </div>
            </div>
          </div>

          <!-- Theme Card Label & Info -->
          <div class="mt-3 text-center w-full px-2">
            <div class="flex items-center justify-center gap-1.5">
              <span class="font-bold text-sm text-white">{{ theme.name }}</span>
              <span 
                v-if="theme.slug === 'vera-rubin' || theme.is_default" 
                class="text-[9px] font-extrabold uppercase px-1.5 py-0.5 rounded bg-amber-500/20 text-amber-300 border border-amber-500/30"
              >
                DEFAULT
              </span>
              <span 
                v-else-if="isThemeActiveOnSite(theme)" 
                class="text-[9px] font-extrabold uppercase px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-300 border border-emerald-500/30"
              >
                IN USE
              </span>
            </div>
            
            <div class="flex items-center justify-center gap-2 mt-1">
              <span class="text-[11px] text-slate-400 capitalize">{{ theme.template || 'modern' }}</span>
              <span class="text-slate-600">•</span>
              <!-- Color Swatch Dots -->
              <div class="flex items-center gap-1">
                <span class="w-2.5 h-2.5 rounded-full border border-black/40" :style="{ backgroundColor: theme.config?.primary_color || '#d97706' }"></span>
                <span class="w-2.5 h-2.5 rounded-full border border-black/40" :style="{ backgroundColor: theme.config?.secondary_color || '#b45309' }"></span>
              </div>
            </div>

            <!-- Action Button -->
            <button 
              @click.stop="applySpecificTheme(theme)"
              :disabled="isApplying || isThemeActiveOnSite(theme)"
              :class="[
                'mt-2.5 w-full py-1.5 rounded-xl text-xs font-bold transition',
                isThemeActiveOnSite(theme)
                  ? 'bg-slate-800 text-emerald-400 border border-emerald-500/20 cursor-default'
                  : 'bg-slate-800 hover:bg-amber-500 hover:text-slate-950 text-slate-300 border border-slate-700'
              ]"
            >
              {{ isThemeActiveOnSite(theme) ? '✓ Active on Site' : 'Select Theme' }}
            </button>
          </div>
        </div>
      </div>

      <!-- ══════════════════════════════════════════════════════════════ -->
      <!-- FULL-SCREEN INTERACTIVE PREVIEW MODAL                         -->
      <!-- ══════════════════════════════════════════════════════════════ -->
      <div 
        v-if="modalTheme" 
        class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/85 backdrop-blur-md animate-fadeIn"
        @click.self="modalTheme = null"
      >
        <div class="relative w-full max-w-4xl max-h-[92vh] bg-slate-900 border border-slate-800 rounded-3xl shadow-2xl overflow-hidden flex flex-col">
          <!-- Modal Top Bar -->
          <div class="px-6 py-4 border-b border-slate-800 bg-slate-950 flex items-center justify-between">
            <div class="flex items-center gap-3">
              <span class="w-3.5 h-3.5 rounded-full" :style="{ backgroundColor: modalTheme.config?.primary_color || '#d97706' }"></span>
              <div>
                <h3 class="text-base font-bold text-white">{{ modalTheme.name }} — Live Preview</h3>
                <p class="text-xs text-slate-400">Site: {{ selectedSiteObj?.name || 'Default' }} ({{ selectedSiteObj?.site_code }})</p>
              </div>
            </div>

            <div class="flex items-center gap-3">
              <!-- Device Frame Toggle -->
              <div class="flex items-center bg-slate-900 p-1 rounded-xl border border-slate-800 text-xs">
                <button 
                  @click="modalDevice = 'mobile'" 
                  :class="['px-2.5 py-1 rounded-lg font-semibold transition', modalDevice === 'mobile' ? 'bg-amber-500 text-slate-950' : 'text-slate-400 hover:text-white']"
                >
                  📱 Phone
                </button>
                <button 
                  @click="modalDevice = 'tablet'" 
                  :class="['px-2.5 py-1 rounded-lg font-semibold transition', modalDevice === 'tablet' ? 'bg-amber-500 text-slate-950' : 'text-slate-400 hover:text-white']"
                >
                  📱 Tablet
                </button>
                <button 
                  @click="modalDevice = 'desktop'" 
                  :class="['px-2.5 py-1 rounded-lg font-semibold transition', modalDevice === 'desktop' ? 'bg-amber-500 text-slate-950' : 'text-slate-400 hover:text-white']"
                >
                  💻 Desktop
                </button>
              </div>

              <!-- Apply Button in Modal -->
              <button 
                @click="applySpecificTheme(modalTheme)"
                :disabled="isApplying || isThemeActiveOnSite(modalTheme)"
                class="px-3.5 py-1.5 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 text-xs font-bold transition shadow-md"
              >
                {{ isThemeActiveOnSite(modalTheme) ? '✓ In Use' : 'Apply Theme' }}
              </button>

              <!-- Close Button -->
              <button 
                @click="modalTheme = null"
                class="w-8 h-8 rounded-full bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white flex items-center justify-center text-sm font-bold transition"
              >
                ✕
              </button>
            </div>
          </div>

          <!-- Modal Body with Scaled Interactive Iframe -->
          <div class="flex-1 p-6 bg-[radial-gradient(circle_at_center,#1e293b_0%,#090d16_100%)] overflow-y-auto flex items-center justify-center">
            <div 
              :class="[
                'transition-all duration-300 overflow-hidden shadow-2xl rounded-[32px] border-[8px] border-slate-800 bg-white',
                modalDevice === 'mobile' ? 'w-[380px] h-[720px]' : modalDevice === 'tablet' ? 'w-[560px] h-[720px]' : 'w-full h-[720px]'
              ]"
            >
              <iframe 
                :src="getModalIframeUrl(modalTheme)" 
                class="w-full h-full border-0 bg-white"
                title="Captive Portal Full Preview"
              ></iframe>
            </div>
          </div>
        </div>
      </div>

      <!-- ══════════════════════════════════════════════════════════════ -->
      <!-- TOAST NOTIFICATION                                           -->
      <!-- ══════════════════════════════════════════════════════════════ -->
      <div 
        v-if="toast.show" 
        :class="[
          'fixed bottom-6 right-6 z-50 max-w-md rounded-2xl border px-5 py-4 text-sm shadow-2xl backdrop-blur-md flex items-center gap-3 animate-slideUp',
          toast.type === 'error' ? 'border-red-500/50 bg-red-950/90 text-red-100' : 'border-emerald-500/50 bg-emerald-950/90 text-emerald-100'
        ]"
      >
        <span class="text-lg">{{ toast.type === 'error' ? '⚠️' : '✅' }}</span>
        <div class="font-medium">{{ toast.message }}</div>
      </div>
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';

const props = defineProps({
  themes: { type: Array, default: () => [] },
  sites: { type: Array, default: () => [] },
  packages: { type: Array, default: () => [] },
  defaultTheme: { type: Object, default: null },
  selectedSite: { type: Object, default: null },
});

const route = window.route;

// State
const sites = ref(props.sites || []);
const themesList = ref(props.themes || []);
const selectedSiteId = ref(props.selectedSite?.id || props.sites?.[0]?.id || 1);
const activeTheme = ref(props.defaultTheme || themesList.value[0] || null);
const activeCategory = ref('all');
const isApplying = ref(false);
const modalTheme = ref(null);
const modalDevice = ref('mobile');

const toast = ref({ show: false, type: 'success', message: '' });

function showToast(message, type = 'success') {
  toast.value = { show: true, type, message };
  window.clearTimeout(showToast.timer);
  showToast.timer = window.setTimeout(() => {
    toast.value.show = false;
  }, 4000);
}

// Categories
const categories = [
  { id: 'all', label: 'All Looks' },
  { id: 'vera', label: '⭐ Vera Rubin & Gold' },
  { id: 'dark', label: '🌙 OLED Dark' },
  { id: 'light', label: '☀️ Minimal / Light' },
  { id: 'vibrant', label: '🎨 Colorful & Vibrant' },
];

// Computed
const selectedSiteObj = computed(() => {
  return sites.value.find(s => s.id === selectedSiteId.value) || sites.value[0] || null;
});

const currentSiteActiveTheme = computed(() => {
  if (!selectedSiteObj.value?.active_theme_id) return null;
  return themesList.value.find(t => t.id === selectedSiteObj.value.active_theme_id) || null;
});

const previewPackages = computed(() => {
  if (props.packages && props.packages.length) {
    return props.packages;
  }
  return [
    { id: 1, name: 'Quickie Unlimited', price: 15, duration_formatted: '2 Hours', speed_formatted: '5 Mbps', shared_users: 1, auto_tag: 'BEST SELLER' },
    { id: 2, name: '3+1 Hour Offer', price: 20, duration_formatted: '4 Hours', speed_formatted: '5 Mbps', shared_users: 1, auto_tag: 'POPULAR' },
    { id: 3, name: '8 Hours Boost', price: 35, duration_formatted: '8 Hours', speed_formatted: '8 Mbps', shared_users: 2, auto_tag: 'BEST VALUE' },
    { id: 4, name: '24 Hours Unlimited', price: 50, duration_formatted: '1 Day', speed_formatted: '10 Mbps', shared_users: 2 },
  ];
});

const hasTvPlans = computed(() => {
  return props.packages?.some(p => p.access_type === 'tv' || p.is_tv);
});

const filteredThemes = computed(() => {
  if (activeCategory.value === 'all') return themesList.value;

  if (activeCategory.value === 'vera') {
    return themesList.value.filter(t => 
      ['vera-rubin', 'default', 'wise', 'halo'].includes(t.slug) ||
      (t.config?.primary_color && ['#d97706', '#b45309', '#f59e0b', '#e5a93c'].includes(t.config.primary_color))
    );
  }

  if (activeCategory.value === 'dark') {
    return themesList.value.filter(t => 
      ['lumen-dark', 'monochrome', 'minimal'].includes(t.slug) ||
      t.layout === 'dark' ||
      t.config?.surface_color === '#18181b' ||
      t.config?.surface_color === '#0f172a'
    );
  }

  if (activeCategory.value === 'light') {
    return themesList.value.filter(t => 
      ['lumen', 'classic', 'minimal', 'badge'].includes(t.slug) ||
      t.layout === 'light' ||
      t.layout === 'classic'
    );
  }

  if (activeCategory.value === 'vibrant') {
    return themesList.value.filter(t => 
      ['aurora', 'modern', 'gradient', 'haraka', 'clay', 'grid', 'neon', 'lagoon', 'sunrise'].includes(t.slug)
    );
  }

  return themesList.value;
});

function isThemeActiveOnSite(theme) {
  if (!theme || !selectedSiteObj.value) return false;
  return selectedSiteObj.value.active_theme_id === theme.id;
}

function selectTheme(theme) {
  activeTheme.value = theme;
}

function openModalPreview(theme) {
  modalTheme.value = theme;
}

function getModalIframeUrl(theme) {
  if (!theme) return '#';
  const siteParam = selectedSiteId.value ? `?site_id=${selectedSiteId.value}` : '';
  return route('hotspot.preview.theme', { id: theme.id }) + siteParam;
}

async function applySpecificTheme(theme) {
  if (!theme || !selectedSiteId.value) return;
  activeTheme.value = theme;
  await applyActiveThemeToSite();
}

async function applyActiveThemeToSite() {
  if (!activeTheme.value || !selectedSiteId.value || isApplying.value) return;
  isApplying.value = true;

  const url = route('hotspot.preview.apply');
  const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

  try {
    const res = await fetch(url, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        ...(token ? { 'X-CSRF-TOKEN': token } : {})
      },
      body: JSON.stringify({
        site_id: selectedSiteId.value,
        theme_id: activeTheme.value.id
      })
    });

    const data = await res.json();
    if (res.ok && data.ok) {
      // Update local site model
      const targetSite = sites.value.find(s => s.id === selectedSiteId.value);
      if (targetSite) {
        targetSite.active_theme_id = activeTheme.value.id;
      }
      showToast(`Applied "${activeTheme.value.name}" to ${targetSite?.name || 'site'} successfully!`, 'success');
    } else {
      showToast(data.message || 'Failed to apply theme.', 'error');
    }
  } catch (err) {
    console.error('Theme apply error:', err);
    showToast('Failed to apply theme to site.', 'error');
  } finally {
    isApplying.value = false;
  }
}
</script>

<style scoped>
.theme-card {
  perspective: 1000px;
}

.phone-mockup {
  box-shadow: 0 20px 40px -15px rgba(0, 0, 0, 0.7), 0 0 0 1px rgba(255, 255, 255, 0.05);
}

@keyframes fadeIn {
  from { opacity: 0; transform: scale(0.98); }
  to { opacity: 1; transform: scale(1); }
}

@keyframes slideUp {
  from { opacity: 0; transform: translateY(12px); }
  to { opacity: 1; transform: translateY(0); }
}

.animate-fadeIn {
  animation: fadeIn 0.2s cubic-bezier(0.16, 1, 0.3, 1) forwards;
}

.animate-slideUp {
  animation: slideUp 0.25s cubic-bezier(0.16, 1, 0.3, 1) forwards;
}

/* Custom scrollbar for mini mockup screens */
.screen-body::-webkit-scrollbar {
  width: 2px;
}
.screen-body::-webkit-scrollbar-thumb {
  background: rgba(0, 0, 0, 0.15);
  border-radius: 4px;
}
</style>
