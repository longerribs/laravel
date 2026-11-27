<script setup>
import { ref, onMounted, onUnmounted, watch, nextTick } from 'vue';
import * as echarts from 'echarts/core';
import {
    BarChart,
    LineChart,
    PieChart,
} from 'echarts/charts';
import {
    TitleComponent,
    TooltipComponent,
    GridComponent,
    LegendComponent,
    DatasetComponent,
} from 'echarts/components';
import { CanvasRenderer } from 'echarts/renderers';

// Register only the components required across the application
echarts.use([
    BarChart,
    LineChart,
    PieChart,
    TitleComponent,
    TooltipComponent,
    GridComponent,
    LegendComponent,
    DatasetComponent,
    CanvasRenderer,
]);

const props = defineProps({
    options: {
        type: Object,
        required: true,
    },
    height: {
        type: String,
        default: '100%',
    },
    width: {
        type: String,
        default: '100%',
    },
    theme: {
        type: String,
        default: null,
    },
});

const chartRef = ref(null);
const isReady = ref(false);
let chartInstance = null;
let resizeObserver = null;

const initChart = () => {
    if (!chartRef.value) return;

    try {
        if (chartInstance) {
            chartInstance.dispose();
            chartInstance = null;
        }

        chartInstance = echarts.init(chartRef.value, props.theme);

        if (props.options) {
            chartInstance.setOption(props.options, true);
        }
        isReady.value = true;
    } catch (e) {
        console.warn('EChart init warning:', e);
    }
};

const updateChart = () => {
    if (chartInstance && props.options) {
        try {
            chartInstance.setOption(props.options, true);
        } catch (e) {
            console.warn('EChart update warning:', e);
        }
    }
};

const handleResize = () => {
    if (chartInstance) {
        try {
            chartInstance.resize();
        } catch (e) {}
    }
};

const setupResizeObserver = () => {
    if (typeof window !== 'undefined' && window.ResizeObserver && chartRef.value) {
        resizeObserver = new ResizeObserver(() => {
            if (chartInstance) {
                try {
                    chartInstance.resize();
                } catch (e) {}
            }
        });
        resizeObserver.observe(chartRef.value);
        window.addEventListener('resize', handleResize);
    }
};

onMounted(() => {
    // Schedule chart initialization during idle time to free up main thread for LCP paint
    const scheduleInit = () => {
        nextTick(() => {
            initChart();
            setupResizeObserver();
        });
    };

    if (typeof window !== 'undefined') {
        if ('requestIdleCallback' in window) {
            window.requestIdleCallback(() => scheduleInit(), { timeout: 250 });
        } else {
            setTimeout(scheduleInit, 60);
        }
    } else {
        scheduleInit();
    }
});

watch(
    () => props.options,
    () => {
        updateChart();
    },
    { deep: true }
);

onUnmounted(() => {
    if (resizeObserver) {
        resizeObserver.disconnect();
    }
    if (typeof window !== 'undefined') {
        window.removeEventListener('resize', handleResize);
    }
    if (chartInstance) {
        chartInstance.dispose();
        chartInstance = null;
    }
});
</script>

<template>
    <div
        ref="chartRef"
        :style="{ height: props.height, width: props.width }"
        class="echart-container transition-opacity duration-300"
        :class="isReady ? 'opacity-100' : 'opacity-0'"
    />
</template>

<style scoped>
.echart-container {
    min-height: 50px;
    position: relative;
}
</style>
