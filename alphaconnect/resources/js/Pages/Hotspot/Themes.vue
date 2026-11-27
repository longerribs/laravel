<template>
  <AuthenticatedLayout>
    <Head title="Hotspot Themes" />

    <div class="oled-card p-6">
      <div class="flex items-center justify-between">
        <div>
          <h2 class="text-lg font-bold text-[var(--text-main)]">Hotspot Themes</h2>
          <div class="text-xs text-[var(--text-muted)]">Branding, welcome message, colors and portal template config</div>
        </div>
        <div>
          <Link :href="route('hotspot.sites.index')" class="px-3 py-1 rounded-md border border-[var(--border-card)] text-[var(--text-muted)] mr-2">Sites</Link>
          <a href="#create" class="px-3 py-1 rounded-md bg-[var(--brand)] text-black">New Theme</a>
        </div>
      </div>

      <div class="mt-6 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          <div v-for="t in themes.data" :key="t.id" class="oled-card p-4">
          <div class="flex items-start justify-between gap-4">
            <div>
              <div class="font-semibold text-[var(--text-main)]">{{ t.name }}</div>
              <div class="text-xs text-[var(--text-muted)]">template: {{ t.template || 'aurora' }}</div>
              <div class="text-xs text-[var(--text-muted)] mt-2">{{ t.packages?.length || 0 }} packages</div>
            </div>
            <div class="text-right">
              <a :href="route('hotspot.preview.theme', { id: t.id })" target="_blank" class="text-[var(--brand)]">Preview</a>
              <div class="mt-2">
                  <button @click.prevent="openEdit(t)" class="px-2 py-1 rounded border border-[var(--border-card)] text-xs">Edit</button>
              </div>
            </div>
          </div>
        </div>
      </div>
        <Modal :show="showEdit" @close="showEdit = false">
          <div class="p-4">
            <h3 class="text-lg font-bold mb-2">Edit theme</h3>
            <div class="space-y-2">
              <label class="text-xs text-[var(--text-muted)]">Name</label>
              <input name="name" v-model="editing.name" class="oled-input w-full" />
              <label class="text-xs text-[var(--text-muted)]">Slug</label>
              <input name="slug" v-model="editing.slug" class="oled-input w-full" />
              <label class="text-xs text-[var(--text-muted)]">Primary color</label>
              <input v-model="editing.config.primary_color" class="oled-input w-full" />
              <input name="primary_color" v-model="editing.config.primary_color" class="oled-input w-full" />
              <label class="text-xs text-[var(--text-muted)] mt-2">Secondary color</label>
              <input name="secondary_color" v-model="editing.config.secondary_color" class="oled-input w-full" />
              <label class="text-xs text-[var(--text-muted)] mt-2">Contact phone</label>
              <input name="contact_phone" v-model="editing.config.contact_phone" class="oled-input w-full" />
              <label class="text-xs text-[var(--text-muted)] mt-2">Welcome text</label>
              <input name="welcome_text" v-model="editing.config.welcome_text" class="oled-input w-full" />
              <label class="text-xs text-[var(--text-muted)] mt-2">Footer text</label>
              <input name="footer_text" v-model="editing.config.footer_text" class="oled-input w-full" />
              <label class="text-xs text-[var(--text-muted)] mt-2">CTA label</label>
              <input name="cta_label" v-model="editing.config.cta_label" class="oled-input w-full" />
              <label class="text-xs text-[var(--text-muted)] mt-2">Custom CSS</label>
              <textarea name="custom_css" v-model="editing.config.custom_css" class="oled-input w-full h-24"></textarea>
              <label class="text-xs text-[var(--text-muted)] mt-2">Logo</label>
              <div class="flex items-center gap-2">
                <input ref="logoInput" type="file" @change="uploadLogo" accept="image/*" />
                <img v-if="editing.config.logo_url" :src="editing.config.logo_url" class="h-10" />
              </div>
              <div class="mt-3 flex gap-2 justify-end">
                <button class="px-3 py-1 rounded border" @click="showEdit = false">Cancel</button>
                <button class="px-3 py-1 rounded bg-[var(--brand)] text-black" @click="saveEdit">Save</button>
              </div>
            </div>
          </div>
        </Modal>

      <div class="mt-6">
        <paginate :meta="themes" />
      </div>
    </div>
  </AuthenticatedLayout>
</template>

<script setup>
import { Head, router, Link } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Paginate from '@/Components/Paginate.vue';
import Modal from '@/Components/Modal.vue';
import { ref } from 'vue';

const props = defineProps({
  themes: Object,
  packages: Array,
});

const showEdit = ref(false);
const editing = ref(null);
const toast = ref({ show: false, type: 'success', message: '' });
const logoInput = ref(null);

function showToast(message, type = 'success') {
  toast.value = { show: true, type, message };
  window.clearTimeout(showToast.timer);
  showToast.timer = window.setTimeout(() => {
    toast.value.show = false;
  }, 5000);
}

function openEdit(t){
  editing.value = {
    ...JSON.parse(JSON.stringify(t || {})),
    config: { ...(t?.config ?? {}) },
  };
  showEdit.value = true;
}

async function saveEdit(){
  if(!editing.value) return;
  const url = route('hotspot.themes.update', { theme: editing.value.id });
  const token = document.head.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
  const config = editing.value.config ?? {};

  const payload = {
    name: editing.value.name,
    slug: editing.value.slug,
    template: editing.value.template,
    layout: editing.value.layout,
    primary_color: config.primary_color,
    secondary_color: config.secondary_color,
    logo_url: config.logo_url,
    contact_phone: config.contact_phone,
    welcome_text: config.welcome_text,
    footer_text: config.footer_text,
    cta_label: config.cta_label,
    custom_css: config.custom_css,
  };

  try {
    console.info('Saving theme update', { url, payload });

    const res = await fetch(url, {
      method: 'PUT',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        ...(token ? { 'X-CSRF-TOKEN': token } : {}),
      },
      body: JSON.stringify(payload),
    });

    const responseText = await res.text();
    let responseBody = null;

    try {
      responseBody = responseText ? JSON.parse(responseText) : null;
    } catch (e) {
      responseBody = responseText;
    }

    if(res.ok){
      showToast('Theme settings saved successfully.', 'success');
      showEdit.value = false;
      try { router.reload(); } catch (e) { window.location.reload(); }
      return;
    }

    const errorText = responseBody?.message || responseBody?.error || responseText || 'Theme save failed.';
    console.error('Theme save failed', { status: res.status, url, payload, responseText: errorText });
    showToast(errorText, 'error');
  } catch (error) {
    console.error('Theme save request threw an exception', error);
    showToast(error?.message || 'Theme save request failed unexpectedly.', 'error');
  }
}

async function uploadLogo(e){
  if(!editing.value) return;
  const file = e.target.files?.[0];
  if(!file) return;

  const url = route('hotspot.themes.uploadLogo', { theme: editing.value.id });
  const token = document.head.querySelector('meta[name="csrf-token"]')?.getAttribute('content');

  const form = new FormData();
  form.append('logo', file);

  try{
    const res = await fetch(url, {
      method: 'POST',
      headers: {
        ...(token ? { 'X-CSRF-TOKEN': token } : {}),
      },
      body: form,
    });
    if(!res.ok){
      const txt = await res.text();
      showToast('Logo upload failed: ' + txt, 'error');
      return;
    }
    const body = await res.json();
    editing.value.config = editing.value.config || {};
    editing.value.config.logo_url = body.logo_url;
    showToast('Logo uploaded', 'success');
  }catch(err){
    console.error(err);
    showToast('Logo upload error', 'error');
  }
}
</script>

<style scoped>
</style>
