<script setup lang="ts">
import { computed } from 'vue'
import { useData } from 'vitepress'

const { page } = useData()

const breadcrumbItems = computed(() => {
  const parts = page.value.relativePath.replace(/\.md$/, '').split('/')
  const section = parts[0]
  const labels: Record<string, string> = {
    product: 'Product Guides',
    technical: 'Technical Reference',
  }

  if (!labels[section]) {
    return [{ text: 'Documentation', href: '/' }]
  }

  return [
    { text: 'Documentation', href: '/' },
    {
      text: labels[section],
      href: section === 'product' ? '/product/' : '/technical/README',
    },
    ...parts.slice(1, -1).map((part) => ({
      text: part.replace(/^\d+[-_. ]*/, '').replace(/[-_]/g, ' '),
    })),
  ]
})
</script>

<template>
  <nav class="doc-breadcrumbs" aria-label="Breadcrumb">
    <ol>
      <li v-for="(item, index) in breadcrumbItems" :key="`${item.text}-${index}`">
        <span class="doc-breadcrumbs__separator" aria-hidden="true">/</span>
        <a v-if="item.href" :href="item.href">{{ item.text }}</a>
        <span v-else>{{ item.text }}</span>
      </li>
    </ol>
  </nav>
</template>