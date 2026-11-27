<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex items-center justify-between">
      <div>
        <h1 class="text-3xl font-bold text-gray-900">PPPoE Subscriber</h1>
        <p v-if="subscriber" class="mt-2 text-gray-600">{{ subscriber.username }} • Customer: {{ subscriber.customer.name }}</p>
      </div>
      <Link href="/pppoe" class="inline-flex items-center px-4 py-2 text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50">
        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
        </svg>
        Back to List
      </Link>
    </div>

    <div v-if="loading" class="text-center py-12">
      <svg class="w-12 h-12 mx-auto animate-spin text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
      </svg>
      <p class="mt-4 text-gray-600">Loading subscriber details...</p>
    </div>

    <div v-else-if="subscriber" class="space-y-6">
      <!-- Quick Actions -->
      <div class="bg-white rounded-lg shadow p-4 flex gap-2 flex-wrap">
        <button
          v-if="subscriber.status === 'active'"
          @click="suspendSubscriber"
          class="px-4 py-2 bg-orange-600 text-white rounded-lg hover:bg-orange-700"
        >
          Suspend Access
        </button>
        <button
          v-else-if="subscriber.status === 'suspended'"
          @click="reactivateSubscriber"
          class="px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700"
        >
          Reactivate
        </button>
        <button
          @click="resetPassword"
          class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700"
        >
          Generate New Password
        </button>
        <button
          @click="terminateSubscriber"
          class="px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700"
        >
          Terminate
        </button>
      </div>

      <!-- Tabs -->
      <div class="bg-white rounded-lg shadow">
        <div class="border-b border-gray-200">
          <nav class="flex space-x-8 px-6" role="tablist">
            <button
              v-for="tab in tabs"
              :key="tab"
              @click="activeTab = tab"
              :class="[
                'py-4 px-1 border-b-2 font-medium text-sm',
                activeTab === tab
                  ? 'border-blue-500 text-blue-600'
                  : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'
              ]"
            >
              {{ tab }}
            </button>
          </nav>
        </div>

        <!-- Tab Content -->
        <div class="p-6">
          <!-- General Tab -->
          <div v-if="activeTab === 'General'" class="space-y-6">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
              <!-- Username (read-only) -->
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Username</label>
                <input
                  type="text"
                  :value="subscriber.username"
                  disabled
                  class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-50 text-gray-600 cursor-not-allowed"
                />
                <p class="mt-1 text-xs text-gray-500">Cannot change after creation</p>
              </div>

              <!-- Service Name -->
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Service Name</label>
                <input
                  v-model="editForm.service_name"
                  type="text"
                  placeholder="e.g., Home Broadband"
                  class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                />
              </div>

              <!-- Static IP -->
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">Static IP (Optional)</label>
                <input
                  v-model="editForm.static_ip"
                  type="text"
                  placeholder="e.g., 192.168.1.100"
                  class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                />
              </div>

              <!-- MAC Address -->
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-2">MAC Address (Optional)</label>
                <input
                  v-model="editForm.mac_address"
                  type="text"
                  placeholder="e.g., AA:BB:CC:DD:EE:FF"
                  class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
                />
              </div>

              <!-- Password (show/regenerate) -->
              <div class="md:col-span-2">
                <label class="block text-sm font-medium text-gray-700 mb-2">Password</label>
                <div class="flex gap-2">
                  <input
                    v-if="showPassword"
                    :value="editForm.password"
                    type="text"
                    disabled
                    class="flex-1 px-3 py-2 border border-gray-300 rounded-lg bg-gray-50 font-mono text-sm"
                  />
                  <input
                    v-else
                    type="password"
                    value="••••••••"
                    disabled
                    class="flex-1 px-3 py-2 border border-gray-300 rounded-lg bg-gray-50"
                  />
                  <button
                    @click="showPassword = !showPassword"
                    class="px-3 py-2 border border-gray-300 rounded-lg text-gray-600 hover:bg-gray-50"
                  >
                    {{ showPassword ? 'Hide' : 'Show' }}
                  </button>
                  <button
                    @click="generateNewPassword"
                    class="px-3 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700"
                  >
                    Generate
                  </button>
                </div>
              </div>
            </div>

            <!-- Save Button -->
            <div class="flex justify-end gap-2">
              <button
                @click="cancelEdit"
                class="px-4 py-2 text-gray-700 border border-gray-300 rounded-lg hover:bg-gray-50"
              >
                Cancel
              </button>
              <button
                @click="saveChanges"
                :disabled="savingChanges"
                class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 disabled:bg-gray-400"
              >
                {{ savingChanges ? 'Saving...' : 'Save Changes' }}
              </button>
            </div>
          </div>

          <!-- Active Sessions Tab -->
          <div v-else-if="activeTab === 'Active Sessions'">
            <ActiveSessionsTable :username="subscriber.username" />
          </div>

          <!-- Sync History Tab -->
          <div v-else-if="activeTab === 'Sync History'" class="space-y-4">
            <div class="flex justify-between items-center mb-4">
              <h3 class="text-lg font-medium">RADIUS Sync History</h3>
              <button
                @click="fetchSyncLogs"
                class="px-3 py-1 text-sm text-blue-600 hover:text-blue-800"
              >
                Refresh
              </button>
            </div>

            <div v-if="syncLogs.length === 0" class="text-center py-8 text-gray-600">
              No sync operations recorded
            </div>

            <div v-else class="space-y-3">
              <div
                v-for="log in syncLogs"
                :key="log.id"
                class="border border-gray-200 rounded-lg p-4"
              >
                <div class="flex items-start justify-between mb-2">
                  <div>
                    <h4 class="font-medium text-gray-900">{{ log.action }}</h4>
                    <p class="text-sm text-gray-600">{{ formatDate(log.created_at) }}</p>
                  </div>
                  <span
                    :class="[
                      'px-3 py-1 text-xs font-medium rounded-full',
                      log.status === 'success'
                        ? 'bg-green-100 text-green-800'
                        : log.status === 'failed'
                          ? 'bg-red-100 text-red-800'
                          : 'bg-yellow-100 text-yellow-800'
                    ]"
                  >
                    {{ log.status }}
                  </span>
                </div>
                <p v-if="log.error_message" class="text-sm text-red-600 mb-2">
                  Error: {{ log.error_message }}
                </p>
                <p class="text-xs text-gray-500">Duration: {{ log.duration_ms }}ms</p>
                <details v-if="log.details" class="mt-2">
                  <summary class="text-xs text-gray-600 cursor-pointer hover:text-gray-800">
                    Show details
                  </summary>
                  <pre class="mt-2 bg-gray-50 p-2 rounded text-xs overflow-auto">{{ JSON.stringify(log.details, null, 2) }}</pre>
                </details>
              </div>
            </div>
          </div>

          <!-- Audit Trail Tab -->
          <div v-else-if="activeTab === 'Audit Trail'" class="space-y-4">
            <div class="grid grid-cols-2 gap-4">
              <div>
                <label class="text-sm font-medium text-gray-700">Created</label>
                <p class="mt-1 text-gray-900">{{ formatDate(subscriber.created_at) }}</p>
              </div>
              <div>
                <label class="text-sm font-medium text-gray-700">Last Updated</label>
                <p class="mt-1 text-gray-900">{{ formatDate(subscriber.updated_at) }}</p>
              </div>
              <div v-if="subscriber.created_by" class="col-span-2">
                <label class="text-sm font-medium text-gray-700">Created By</label>
                <p class="mt-1 text-gray-900">{{ subscriber.created_by }}</p>
              </div>
            </div>

            <!-- Service Status Timeline -->
            <div class="mt-6 border-t pt-6">
              <h4 class="font-medium text-gray-900 mb-4">Status Timeline</h4>
              <div class="space-y-3">
                <div class="flex items-start">
                  <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center flex-shrink-0">
                    <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                  </div>
                  <div class="ml-4">
                    <p class="font-medium text-gray-900">Created</p>
                    <p class="text-sm text-gray-600">{{ formatDate(subscriber.created_at) }}</p>
                  </div>
                </div>
                <div v-if="subscriber.status === 'active'" class="flex items-start">
                  <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center flex-shrink-0">
                    <svg class="w-6 h-6 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                  </div>
                  <div class="ml-4">
                    <p class="font-medium text-gray-900">Active</p>
                    <p class="text-sm text-gray-600">Service is operational</p>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import axios from 'axios'
import ActiveSessionsTable from '@/Components/PPPoE/ActiveSessionsTable.vue'

const props = defineProps({
  id: String,
})

const subscriber = ref(null)
const loading = ref(true)
const activeTab = ref('General')
const showPassword = ref(false)
const savingChanges = ref(false)
const syncLogs = ref([])

const tabs = ['General', 'Active Sessions', 'Sync History', 'Audit Trail']

const editForm = ref({
  username: '',
  password: '',
  service_name: '',
  static_ip: '',
  mac_address: '',
})

const originalForm = ref({})

onMounted(() => {
  fetchSubscriber()
})

const fetchSubscriber = async () => {
  loading.value = true
  try {
    const response = await axios.get(`/api/pppoe/${props.id}`)
    subscriber.value = response.data
    editForm.value = {
      username: subscriber.value.username,
      password: subscriber.value.password || '',
      service_name: subscriber.value.service_name || '',
      static_ip: subscriber.value.static_ip || '',
      mac_address: subscriber.value.mac_address || '',
    }
    originalForm.value = JSON.parse(JSON.stringify(editForm.value))
    fetchSyncLogs()
  } catch (error) {
    console.error('Failed to fetch subscriber:', error)
    alert('Failed to load subscriber details')
  } finally {
    loading.value = false
  }
}

const fetchSyncLogs = async () => {
  try {
    const response = await axios.get(`/api/pppoe/${props.id}/sync-logs`)
    syncLogs.value = response.data.data || []
  } catch (error) {
    console.error('Failed to fetch sync logs:', error)
  }
}

const saveChanges = async () => {
  savingChanges.value = true
  try {
    const changedFields = {}
    for (const key in editForm.value) {
      if (editForm.value[key] !== originalForm.value[key]) {
        changedFields[key] = editForm.value[key]
      }
    }

    if (Object.keys(changedFields).length === 0) {
      alert('No changes to save')
      savingChanges.value = false
      return
    }

    await axios.put(`/api/pppoe/${props.id}`, changedFields)
    alert('Subscriber updated successfully')
    fetchSubscriber()
  } catch (error) {
    alert('Failed to save changes: ' + error.response?.data?.message)
  } finally {
    savingChanges.value = false
  }
}

const cancelEdit = () => {
  editForm.value = JSON.parse(JSON.stringify(originalForm.value))
}

const generateNewPassword = () => {
  // Generate a random 16-character password
  const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789!@#$%'
  let password = ''
  for (let i = 0; i < 16; i++) {
    password += chars.charAt(Math.floor(Math.random() * chars.length))
  }
  editForm.value.password = password
}

const suspendSubscriber = async () => {
  if (!confirm('Suspend this PPPoE subscriber? Access will be blocked.')) return
  try {
    await axios.patch(`/api/pppoe/${props.id}/suspend`)
    alert('Subscriber suspended')
    fetchSubscriber()
  } catch (error) {
    alert('Failed to suspend: ' + error.response?.data?.message)
  }
}

const reactivateSubscriber = async () => {
  if (!confirm('Reactivate this PPPoE subscriber?')) return
  try {
    await axios.patch(`/api/pppoe/${props.id}/reactivate`)
    alert('Subscriber reactivated')
    fetchSubscriber()
  } catch (error) {
    alert('Failed to reactivate: ' + error.response?.data?.message)
  }
}

const resetPassword = async () => {
  generateNewPassword()
  alert('New password generated. Click "Save Changes" to apply.')
}

const terminateSubscriber = async () => {
  if (!confirm('Permanently terminate this subscriber? This cannot be undone.')) return
  try {
    await axios.delete(`/api/pppoe/${props.id}`)
    alert('Subscriber terminated')
    router.visit('/pppoe')
  } catch (error) {
    alert('Failed to terminate: ' + error.response?.data?.message)
  }
}

const formatDate = (date) => {
  return new Date(date).toLocaleDateString('en-US', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}
</script>
