<template>
  <div class="flex items-center gap-2 text-xs text-[var(--text-muted)]">
    <button @click="visit(meta.prev_page_url)" :disabled="!meta.prev_page_url" class="px-3 py-1 rounded border border-[var(--border-card)]">Prev</button>
    <div>Page {{ meta.current_page }} of {{ meta.last_page }}</div>
    <button @click="visit(meta.next_page_url)" :disabled="!meta.next_page_url" class="px-3 py-1 rounded border border-[var(--border-card)]">Next</button>
  </div>
</template>

<script setup>
import { router } from '@inertiajs/vue3';
const props = defineProps({ meta: Object });

function visit(url){
  if(!url) return;
  // use Inertia router to navigate client-side
  try {
    router.visit(url, { preserveState: false });
  } catch (e) {
    window.location.href = url;
  }
}
</script>

<style scoped>
button:disabled{opacity:0.4;cursor:not-allowed}
</style>
