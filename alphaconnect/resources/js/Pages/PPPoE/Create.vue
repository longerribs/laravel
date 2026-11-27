<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex items-center justify-between">
      <div>
        <h1 class="text-3xl font-bold text-gray-900">Create PPPoE Subscriber</h1>
        <p class="mt-2 text-gray-600">Add a new PPPoE broadband subscription</p>
      </div>
      <Link href="/pppoe" class="inline-flex items-center px-4 py-2 text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50">
        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
        </svg>
        Back to List
      </Link>
    </div>

    <!-- Form Container -->
    <div class="bg-white rounded-lg shadow p-6">
      <SubscriberForm
        @submit="handleFormSubmit"
        @cancel="handleCancel"
        :customerId="customerId"
      />
    </div>

    <!-- Info Panel -->
    <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
      <div class="flex">
        <svg class="w-5 h-5 text-blue-600 mr-3 mt-0.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
          <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd" />
        </svg>
        <div>
          <h3 class="font-medium text-blue-900 mb-1">About PPPoE Subscriptions</h3>
          <ul class="text-sm text-blue-800 space-y-1">
            <li>• Each subscriber gets a unique username and password</li>
            <li>• Passwords are encrypted and secure in the system</li>
            <li>• Optional static IP or MAC-based device locking can be enabled</li>
            <li>• Subscribers can have multiple simultaneous sessions (configurable)</li>
            <li>• All RADIUS changes are logged for audit purposes</li>
          </ul>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import SubscriberForm from '@/Components/PPPoE/SubscriberForm.vue'

const props = defineProps({
  customerId: [String, Number],
})

const handleFormSubmit = async (data) => {
  alert('PPPoE subscriber created successfully!')
  router.visit('/pppoe')
}

const handleCancel = () => {
  router.visit('/pppoe')
}
</script>
