<template>
  <div class="space-y-6">
    <!-- Customer Selection -->
    <div>
      <label class="block text-sm font-medium text-gray-700 mb-2">
        Customer <span class="text-red-500">*</span>
      </label>
      <select
        v-model="form.customer_id"
        :disabled="isEditMode"
        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent disabled:bg-gray-50"
      >
        <option value="">Select a customer</option>
        <option v-for="customer in customers" :key="customer.id" :value="customer.id">
          {{ customer.name }} ({{ customer.account_number }})
        </option>
      </select>
      <p v-if="errors.customer_id" class="mt-1 text-sm text-red-600">{{ errors.customer_id }}</p>
    </div>

    <!-- Username -->
    <div>
      <label class="block text-sm font-medium text-gray-700 mb-2">
        Username <span class="text-red-500">*</span>
      </label>
      <input
        v-model="form.username"
        type="text"
        placeholder="e.g., john_smith"
        :disabled="isEditMode"
        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent disabled:bg-gray-50"
        @blur="checkUsernameAvailability"
      />
      <p class="mt-1 text-xs text-gray-600">
        Allowed: letters, numbers, hyphens, and underscores (3-150 characters)
      </p>
      <p v-if="usernameError" class="mt-1 text-sm text-red-600">{{ usernameError }}</p>
      <p v-else-if="usernameAvailable" class="mt-1 text-sm text-green-600">✓ Username available</p>
    </div>

    <!-- Password -->
    <div>
      <label class="block text-sm font-medium text-gray-700 mb-2">
        Password <span class="text-red-500">*</span>
      </label>
      <div class="flex gap-2">
        <input
          v-if="showPassword"
          v-model="form.password"
          type="text"
          placeholder="Enter password (8-32 characters)"
          class="flex-1 px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent font-mono text-sm"
        />
        <input
          v-else
          v-model="form.password"
          type="password"
          placeholder="Enter password (8-32 characters)"
          class="flex-1 px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
        />
        <button
          @click="showPassword = !showPassword"
          type="button"
          class="px-3 py-2 border border-gray-300 rounded-lg text-gray-600 hover:bg-gray-50"
        >
          {{ showPassword ? 'Hide' : 'Show' }}
        </button>
        <button
          @click="generatePassword"
          type="button"
          class="px-3 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700"
        >
          Generate
        </button>
      </div>
      <p class="mt-1 text-xs text-gray-600">Strong passwords include uppercase, lowercase, numbers, and special characters.</p>
      <p v-if="errors.password" class="mt-1 text-sm text-red-600">{{ errors.password }}</p>
    </div>

    <!-- Service Name (Optional) -->
    <div>
      <label class="block text-sm font-medium text-gray-700 mb-2">Service Name</label>
      <input
        v-model="form.service_name"
        type="text"
        placeholder="e.g., Home Broadband, Office Connection"
        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
      />
      <p class="mt-1 text-xs text-gray-600">Internal label for this connection</p>
    </div>

    <!-- Static IP (Optional) -->
    <div>
      <label class="block text-sm font-medium text-gray-700 mb-2">Static IP Address</label>
      <input
        v-model="form.static_ip"
        type="text"
        placeholder="e.g., 192.168.1.100"
        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
      />
      <p class="mt-1 text-xs text-gray-600">Leave empty for dynamic IP assignment</p>
      <p v-if="errors.static_ip" class="mt-1 text-sm text-red-600">{{ errors.static_ip }}</p>
    </div>

    <!-- MAC Address (Optional) -->
    <div>
      <label class="block text-sm font-medium text-gray-700 mb-2">MAC Address</label>
      <input
        v-model="form.mac_address"
        type="text"
        placeholder="e.g., AA:BB:CC:DD:EE:FF or AA-BB-CC-DD-EE-FF"
        class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
      />
      <p class="mt-1 text-xs text-gray-600">
        MAC-based device locking (optional). Supports both colon and dash separators.
      </p>
      <p v-if="errors.mac_address" class="mt-1 text-sm text-red-600">{{ errors.mac_address }}</p>
    </div>

    <!-- Form Actions -->
    <div class="flex justify-end gap-2 pt-4 border-t">
      <button
        type="button"
        @click="$emit('cancel')"
        class="px-4 py-2 text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50"
      >
        Cancel
      </button>
      <button
        type="button"
        @click="submitForm"
        :disabled="isSubmitting || !isFormValid"
        class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 disabled:bg-gray-400"
      >
        {{ isSubmitting ? 'Saving...' : (isEditMode ? 'Update' : 'Create') }} Subscriber
      </button>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import axios from 'axios'

const props = defineProps({
  subscriber: Object,
  customerId: [String, Number],
})

const emit = defineEmits(['submit', 'cancel'])

const isEditMode = computed(() => !!props.subscriber)

const form = ref({
  customer_id: props.customerId || '',
  username: '',
  password: '',
  service_name: '',
  static_ip: '',
  mac_address: '',
})

const customers = ref([])
const errors = ref({})
const isSubmitting = ref(false)
const showPassword = ref(false)
const usernameAvailable = ref(false)
const usernameError = ref('')

const isFormValid = computed(() => {
  return (
    form.value.customer_id &&
    form.value.username &&
    form.value.username.length >= 3 &&
    form.value.password &&
    form.value.password.length >= 8 &&
    !usernameError.value
  )
})

onMounted(() => {
  fetchCustomers()
  if (props.subscriber) {
    form.value = {
      customer_id: props.subscriber.customer_id,
      username: props.subscriber.username,
      password: props.subscriber.password || '',
      service_name: props.subscriber.service_name || '',
      static_ip: props.subscriber.static_ip || '',
      mac_address: props.subscriber.mac_address || '',
    }
  }
})

const fetchCustomers = async () => {
  try {
    const response = await axios.get('/api/customers', { params: { per_page: 1000 } })
    customers.value = response.data.data || response.data
  } catch (error) {
    console.error('Failed to fetch customers:', error)
  }
}

const generatePassword = () => {
  const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789!@#$%^&*'
  let password = ''
  for (let i = 0; i < 16; i++) {
    password += chars.charAt(Math.floor(Math.random() * chars.length))
  }
  form.value.password = password
  showPassword.value = true
}

const checkUsernameAvailability = async () => {
  if (!form.value.username || form.value.username.length < 3) {
    usernameError.value = ''
    usernameAvailable.value = false
    return
  }

  // Validate format
  const usernameRegex = /^[a-z0-9\-_]+$/i
  if (!usernameRegex.test(form.value.username)) {
    usernameError.value = 'Only letters, numbers, hyphens, and underscores allowed'
    usernameAvailable.value = false
    return
  }

  try {
    const response = await axios.post('/api/pppoe/check-username', {
      username: form.value.username,
      exclude_id: props.subscriber?.id,
    })
    if (response.data.available) {
      usernameError.value = ''
      usernameAvailable.value = true
    } else {
      usernameError.value = 'Username already taken'
      usernameAvailable.value = false
    }
  } catch (error) {
    console.error('Failed to check username availability:', error)
  }
}

const submitForm = async () => {
  errors.value = {}
  isSubmitting.value = true

  try {
    const data = {
      customer_id: form.value.customer_id,
      username: form.value.username,
      password: form.value.password,
      service_name: form.value.service_name || null,
      static_ip: form.value.static_ip || null,
      mac_address: form.value.mac_address || null,
    }

    if (isEditMode.value) {
      await axios.put(`/api/pppoe/${props.subscriber.id}`, data)
    } else {
      await axios.post('/api/pppoe', data)
    }

    emit('submit', data)
  } catch (error) {
    if (error.response?.data?.errors) {
      errors.value = error.response.data.errors
    } else {
      errors.value.general = error.response?.data?.message || 'An error occurred'
    }
  } finally {
    isSubmitting.value = false
  }
}
</script>
