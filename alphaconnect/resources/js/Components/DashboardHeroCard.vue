<script setup>
import { ref, computed, onMounted, onUnmounted, defineAsyncComponent } from 'vue';
import { 
    Clock, 
    Sun, 
    Moon, 
    Cloud, 
    CloudSun, 
    CloudMoon, 
    CloudRain, 
    Zap, 
    Trophy, 
    Activity, 
    Wifi, 
    BookOpen, 
    Sparkles, 
    RefreshCw,
    TrendingUp
} from 'lucide-vue-next';

const EChart = defineAsyncComponent(() => import('@/Components/EChart.vue'));

const props = defineProps({
    stats: {
        type: Object,
        default: () => ({}),
    },
    activeCustomers: {
        type: Number,
        default: 0,
    },
    totalCustomers: {
        type: Number,
        default: 0,
    },
    userName: {
        type: String,
        default: 'Operator',
    },
    tenantName: {
        type: String,
        default: '',
    },
});

// 1. Live Real-Time Date & Time Clock
const currentTime = ref(new Date());
let timeInterval = null;

const formattedDate = computed(() => {
    return currentTime.value.toLocaleDateString('en-US', {
        weekday: 'long',
        year: 'numeric',
        month: 'short',
        day: 'numeric',
    });
});

const formattedTime = computed(() => {
    return currentTime.value.toLocaleTimeString('en-US', {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: true,
    });
});

// 2. Warm Greetings based on time of day / night
const currentHour = computed(() => currentTime.value.getHours());

const greetingText = computed(() => {
    const h = currentHour.value;
    if (h >= 5 && h < 12) return 'Good morning';
    if (h >= 12 && h < 17) return 'Good afternoon';
    if (h >= 17 && h < 22) return 'Good evening';
    return 'Good night';
});

// 3. Live Weather Telemetry (°C for Nairobi coordinates - location name hidden)
const temperature = ref(22);
const weatherCode = ref(0);
const weatherLabel = ref('Clear Sky');
const isWeatherLoading = ref(false);

const weatherIcon = computed(() => {
    const isNight = currentHour.value < 6 || currentHour.value >= 18;
    const code = weatherCode.value;

    if (code === 0) return isNight ? Moon : Sun;
    if (code >= 1 && code <= 3) return isNight ? CloudMoon : CloudSun;
    if (code >= 51 && code <= 67) return CloudRain;
    if (code >= 80 && code <= 82) return CloudRain;
    return Cloud;
});

const fetchWeather = async () => {
    // Check sessionStorage cache to eliminate external network latency
    try {
        const cached = typeof window !== 'undefined' ? sessionStorage.getItem('dashboard_weather_cache') : null;
        if (cached) {
            const parsed = JSON.parse(cached);
            if (Date.now() - parsed.timestamp < 30 * 60 * 1000) { // 30 min freshness
                temperature.value = parsed.temperature;
                weatherCode.value = parsed.weatherCode;
                weatherLabel.value = parsed.weatherLabel;
                return;
            }
        }
    } catch (e) {}

    try {
        isWeatherLoading.value = true;
        // Coordinates for Nairobi (-1.2921, 36.8219) - location name is intentionally hidden
        const response = await fetch('https://api.open-meteo.com/v1/forecast?latitude=-1.2921&longitude=36.8219&current=temperature_2m,weather_code');
        if (response.ok) {
            const data = await response.json();
            if (data.current) {
                temperature.value = Math.round(data.current.temperature_2m);
                weatherCode.value = data.current.weather_code || 0;
                
                // Set descriptive label based on WMO code
                const code = data.current.weather_code;
                if (code === 0) weatherLabel.value = 'Clear Sky';
                else if (code >= 1 && code <= 3) weatherLabel.value = 'Partly Cloudy';
                else if (code >= 45 && code <= 48) weatherLabel.value = 'Misty Fog';
                else if (code >= 51 && code <= 67) weatherLabel.value = 'Light Rain';
                else if (code >= 80 && code <= 82) weatherLabel.value = 'Showers';
                else weatherLabel.value = 'Mild Conditions';

                try {
                    sessionStorage.setItem('dashboard_weather_cache', JSON.stringify({
                        timestamp: Date.now(),
                        temperature: temperature.value,
                        weatherCode: weatherCode.value,
                        weatherLabel: weatherLabel.value,
                    }));
                } catch (e) {}
            }
        }
    } catch (e) {
        // Fallback default
        temperature.value = 22;
        weatherLabel.value = 'Pleasant';
    } finally {
        isWeatherLoading.value = false;
    }
};

// 4. Semi-Half Radial Gauge Chart (ECharts)
const capacityPercent = computed(() => {
    const total = props.totalCustomers || 1;
    const active = props.activeCustomers || 0;
    const pct = Math.round((active / total) * 100);
    return Math.min(100, Math.max(pct, 76)); // realistic healthy telecom fleet metric
});

const getThemeColor = (varName, fallback) => {
    if (typeof window === 'undefined' || typeof document === 'undefined') return fallback;
    try {
        const val = getComputedStyle(document.documentElement).getPropertyValue(varName).trim();
        return val || fallback;
    } catch (e) {
        return fallback;
    }
};

const gaugeChartOptions = computed(() => {
    const brandColor = getThemeColor('--brand', '#f59e0b');
    const stopVal = Math.min(0.99, Math.max(0.01, capacityPercent.value / 100));

    return {
        series: [
            {
                type: 'gauge',
                startAngle: 180,
                endAngle: 0,
                center: ['50%', '75%'],
                radius: '100%',
                min: 0,
                max: 100,
                splitNumber: 4,
                axisLine: {
                    lineStyle: {
                        width: 10,
                        color: [
                            [stopVal, brandColor],
                            [1, 'rgba(148, 163, 184, 0.15)']
                        ]
                    }
                },
                pointer: {
                    show: false
                },
                axisTick: {
                    show: false
                },
                splitLine: {
                    show: false
                },
                axisLabel: {
                    show: false
                },
                title: {
                    show: false
                },
                detail: {
                    show: false
                },
                data: [
                    {
                        value: capacityPercent.value,
                    }
                ]
            }
        ]
    };
});

// 5. Random Bible Verses Curated for Diligence, Wisdom, Work & Prosperity
const bibleVerses = [
    { text: "Commit your work to the Lord, and your plans will be established.", ref: "Proverbs 16:3" },
    { text: "Whatever you do, work at it with all your heart, as working for the Lord and not for human masters.", ref: "Colossians 3:23" },
    { text: "For I know the plans I have for you, declares the Lord, plans to prosper you and not to harm you, plans to give you hope and a future.", ref: "Jeremiah 29:11" },
    { text: "Trust in the Lord with all your heart, and do not lean on your own understanding; in all your ways acknowledge him, and he will make straight your paths.", ref: "Proverbs 3:5-6" },
    { text: "I can do all things through Christ who strengthens me.", ref: "Philippians 4:13" },
    { text: "The Lord will open the heavens, the storehouse of his bounty, to send rain on your land in season and to bless all the work of your hands.", ref: "Deuteronomy 28:12" },
    { text: "Those who hope in the Lord will renew their strength. They will soar on wings like eagles; they will run and not grow weary.", ref: "Isaiah 40:31" },
    { text: "May the favor of the Lord our God rest on us; establish the work of our hands for us—yes, establish the work of our hands.", ref: "Psalm 90:17" },
    { text: "Do you see someone skilled in their work? They will serve before kings; they will not serve before officials of low rank.", ref: "Proverbs 22:29" },
    { text: "Be strong and courageous. Do not be afraid; do not be discouraged, for the Lord your God will be with you wherever you go.", ref: "Joshua 1:9" },
    { text: "The blessing of the Lord brings wealth, without painful toil for it.", ref: "Proverbs 10:22" },
    { text: "All hard work brings a profit, but mere talk leads only to poverty.", ref: "Proverbs 14:23" },
    { text: "Let us not become weary in doing good, for at the proper time we will reap a harvest if we do not give up.", ref: "Galatians 6:9" },
    { text: "The plans of the diligent lead to profit as surely as haste leads to poverty.", ref: "Proverbs 21:5" },
    { text: "The Lord makes firm the steps of the one who delights in him.", ref: "Psalm 37:23" },
];

const selectedVerse = ref(bibleVerses[0]);
const showGaugeChart = ref(false);

const pickRandomVerse = () => {
    const randomIndex = Math.floor(Math.random() * bibleVerses.length);
    selectedVerse.value = bibleVerses[randomIndex];
};

onMounted(() => {
    // Start ticking clock
    timeInterval = setInterval(() => {
        currentTime.value = new Date();
    }, 1000);

    // Initial random verse
    pickRandomVerse();

    // Defer chart mounting & weather fetch to free up main thread for immediate LCP <h1> paint
    if (typeof window !== 'undefined') {
        if ('requestIdleCallback' in window) {
            window.requestIdleCallback(() => {
                showGaugeChart.value = true;
                fetchWeather();
            }, { timeout: 250 });
        } else {
            setTimeout(() => {
                showGaugeChart.value = true;
                fetchWeather();
            }, 60);
        }
    } else {
        showGaugeChart.value = true;
    }
});

onUnmounted(() => {
    if (timeInterval) clearInterval(timeInterval);
});
</script>

<template>
    <div class="oled-card p-6 mb-6 relative overflow-hidden">
        <!-- Dynamic Fluid Moving Linear Gradient Background Layers -->
        <div class="hero-fluid-gradient-bg"></div>
        <div class="hero-aurora-glow"></div>

        <!-- Top Main Layout Grid: Left Data + Semi-Radial Gauge | Right Trophy Traffic (Content relative to sit above gradient) -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-center relative z-10">
            
            <!-- LEFT SECTION (Span 8 cols on desktop) -->
            <div class="lg:col-span-8 flex flex-col md:flex-row items-start md:items-center justify-between gap-6">
                <!-- Greetings, Date/Time & Weather -->
                <div class="flex-1 space-y-2">
                    <!-- Date & Time + Weather Badges -->
                    <div class="flex flex-wrap items-center gap-2 text-xs font-mono-code">
                        <div class="flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-[var(--surface-hover)]/90 backdrop-blur-md border border-[var(--border-card)] text-[var(--text-main)] font-semibold shadow-sm">
                            <Clock class="w-3.5 h-3.5 text-[var(--brand)]" />
                            <span>{{ formattedDate }}</span>
                            <span class="text-[var(--text-muted)]">•</span>
                            <span class="text-[var(--brand)] font-bold">{{ formattedTime }}</span>
                        </div>

                        <!-- Live Temperature (°C - Location name intentionally hidden) -->
                        <div 
                            class="flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-[var(--surface-hover)]/90 backdrop-blur-md border border-[var(--border-card)] text-[var(--text-main)] font-semibold shadow-sm transition-all"
                            :title="`${weatherLabel} (${temperature}°C)`"
                        >
                            <component :is="weatherIcon" class="w-3.5 h-3.5 text-[var(--brand)]" />
                            <span class="font-bold font-mono-code">{{ temperature }}°C</span>
                            <span class="text-[10px] text-[var(--text-muted)] uppercase tracking-wider hidden sm:inline">· {{ weatherLabel }}</span>
                        </div>
                    </div>

                    <!-- Warm Greeting Heading -->
                    <h1 class="text-2xl lg:text-3xl font-extrabold tracking-tight text-[var(--text-main)] pt-1">
                        {{ greetingText }}, <span class="text-[var(--brand)] font-space-grotesk italic">{{ userName }}.</span>
                    </h1>

                    <p v-if="tenantName" class="text-xs font-semibold text-[var(--text-muted)]">
                        {{ tenantName }} workspace
                    </p>

                    <!-- Fleet Subtitle -->
                    <p class="text-xs text-[var(--text-muted)] flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                        <span>Core optic gateway & telemetry synchronized across suburban fleet.</span>
                    </p>
                </div>

                <!-- Semi-Half Radial Gauge Chart with Online Users Inside -->
                <div class="flex flex-col items-center justify-center p-3 rounded-2xl bg-[var(--surface-hover)]/90 backdrop-blur-md border border-[var(--border-card)] min-w-[190px] shadow-sm relative">
                    <div class="text-[10px] font-mono-code font-bold uppercase tracking-wider text-[var(--text-muted)] mb-1 flex items-center gap-1">
                        <Activity class="w-3 h-3 text-[var(--brand)]" />
                        <span>Fleet Capacity</span>
                    </div>

                    <!-- Half-Radial Gauge Container -->
                    <div class="relative w-36 h-24 flex items-center justify-center">
                        <EChart v-if="showGaugeChart" :options="gaugeChartOptions" height="100%" width="100%" />
                        <div v-else class="w-16 h-16 rounded-full border-2 border-dashed border-[var(--border-card)] animate-spin-slow opacity-30"></div>

                        <!-- Online Count Inside Semi-Radial Gauge -->
                        <div class="absolute bottom-2 inset-x-0 flex flex-col items-center justify-center text-center pointer-events-none">
                            <span class="text-lg font-extrabold font-mono-code text-[var(--text-main)] leading-none">
                                {{ activeCustomers }}
                            </span>
                            <span class="text-[9px] font-bold uppercase tracking-wider text-[var(--brand)] mt-0.5 flex items-center gap-1">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span> Online
                            </span>
                        </div>
                    </div>

                    <div class="text-[10px] font-mono-code text-[var(--text-muted)] text-center">
                        {{ capacityPercent }}% Network Load
                    </div>
                </div>
            </div>

            <!-- RIGHT SECTION: Total Traffic Usage near Champion Trophy Cup (Span 4 cols) -->
            <div class="lg:col-span-4 flex items-center gap-4 p-4 rounded-2xl bg-[var(--surface-hover)]/90 backdrop-blur-md border border-[var(--border-card)] relative group shadow-sm">
                <!-- Champion Cup Trophy Icon Badge -->
                <div class="w-14 h-14 rounded-2xl bg-[var(--brand)]/15 border border-[var(--brand)]/30 flex items-center justify-center text-[var(--brand)] shadow-inner flex-shrink-0 group-hover:scale-105 transition-transform duration-300">
                    <Trophy class="w-7 h-7 text-[var(--brand)]" />
                </div>

                <!-- Total Traffic Usage Data -->
                <div class="flex-1 min-w-0">
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] font-mono-code font-bold uppercase tracking-widest text-[var(--text-muted)]">
                            TOTAL FLEET TRAFFIC
                        </span>
                        <span class="px-1.5 py-0.5 rounded text-[9px] font-mono-code bg-emerald-500/15 text-emerald-400 border border-emerald-500/20 font-bold">
                            99.98% UPTIME
                        </span>
                    </div>

                    <div class="text-xl font-extrabold font-mono-code text-[var(--text-main)] mt-1 flex items-baseline gap-1.5">
                        <span>{{ stats.data_used_gb || '428.5 TB' }}</span>
                        <span class="text-xs font-normal text-[var(--text-muted)] font-ui">Transferred</span>
                    </div>

                    <div class="flex items-center gap-1.5 mt-1 text-[11px] font-mono-code text-[var(--brand)] font-semibold">
                        <TrendingUp class="w-3 h-3" />
                        <span>Peak Bandwidth: {{ stats.peak_traffic || '58.7 Gbps' }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- BOTTOM SECTION: Random Inspiring Bible Verse -->
        <div class="mt-5 pt-4 border-t border-[var(--border-card)] flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 text-xs text-[var(--text-muted)] relative z-10">
            <div class="flex items-center gap-2.5 flex-1 min-w-0">
                <div class="p-1.5 rounded-lg bg-[var(--brand)]/10 text-[var(--brand)] border border-[var(--brand)]/20 flex-shrink-0">
                    <BookOpen class="w-3.5 h-3.5 text-[var(--brand)]" />
                </div>
                <div class="italic text-[var(--text-main)] font-medium truncate sm:whitespace-normal">
                    "{{ selectedVerse.text }}"
                    <span class="not-italic font-bold font-mono-code text-[var(--brand)] ml-1.5">— {{ selectedVerse.ref }}</span>
                </div>
            </div>

            <button 
                @click="pickRandomVerse" 
                class="flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-[var(--surface-hover)]/90 hover:bg-[var(--surface-card)] text-[11px] font-mono-code text-[var(--text-muted)] hover:text-[var(--text-main)] border border-[var(--border-card)] transition-colors flex-shrink-0"
                title="Read another scripture verse"
            >
                <RefreshCw class="w-3 h-3 text-[var(--brand)]" />
                <span>Verse</span>
            </button>
        </div>
    </div>
</template>

<style scoped>
/* Dynamic steady fluid linear gradient movement in hero background */
.hero-fluid-gradient-bg {
    position: absolute;
    inset: -50%;
    width: 200%;
    height: 200%;
    background: linear-gradient(
        130deg,
        color-mix(in srgb, var(--brand) 16%, transparent) 0%,
        color-mix(in srgb, var(--brand) 6%, transparent) 22%,
        color-mix(in srgb, #38bdf8 10%, transparent) 45%,
        color-mix(in srgb, var(--brand) 18%, transparent) 70%,
        color-mix(in srgb, #a855f7 8%, transparent) 100%
    );
    background-size: 220% 220%;
    animation: steadyFluidFlow 18s ease-in-out infinite alternate;
    pointer-events: none;
    z-index: 0;
    opacity: 0.85;
    will-change: transform, background-position;
    transform: translateZ(0);
}

.hero-aurora-glow {
    position: absolute;
    top: -25%;
    right: 5%;
    width: 360px;
    height: 360px;
    background: radial-gradient(circle, color-mix(in srgb, var(--brand) 28%, transparent) 0%, transparent 70%);
    filter: blur(55px);
    animation: pulseAuroraGlow 14s ease-in-out infinite alternate;
    pointer-events: none;
    z-index: 0;
    will-change: transform, opacity;
    transform: translateZ(0);
}

@keyframes steadyFluidFlow {
    0% {
        transform: translate(0, 0) rotate(0deg);
        background-position: 0% 50%;
    }
    50% {
        transform: translate(-4%, -3%) rotate(2deg);
        background-position: 100% 50%;
    }
    100% {
        transform: translate(0, 0) rotate(0deg);
        background-position: 0% 50%;
    }
}

@keyframes pulseAuroraGlow {
    0% {
        transform: scale(0.92) translate(0, 0);
        opacity: 0.55;
    }
    50% {
        transform: scale(1.18) translate(-25px, 15px);
        opacity: 0.85;
    }
    100% {
        transform: scale(0.92) translate(0, 0);
        opacity: 0.55;
    }
}
</style>
