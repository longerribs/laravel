<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex items-center justify-between">
      <div>
        <h1 class="text-3xl font-bold text-gray-900">PPPoE Subscribers</h1>
        <p class="mt-2 text-gray-600">Manage PPPoE broadband subscriptions and monitor live sessions</p>
      </div>
      <Link href="/pppoe/create" class="inline-flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700">
        <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
        </svg>
        New PPPoE Subscriber
      </Link>
    </div>

    <!-- Filters -->
    <div class="bg-white rounded-lg shadow p-4 space-y-4">
      <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <!-- Search -->
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Search Username</label>
          <input
            v-model="filters.search"
            type="text"
            placeholder="e.g., john_smith"
            class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
            @input="handleFilter"
          />
        </div>

        <!-- Status Filter -->
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
          <select
            v-model="filters.status"
            class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
            @change="handleFilter"
          >
            <option value="">All Statuses</option>
            <option value="active">Active</option>
            <option value="suspended">Suspended</option>
            <option value="terminated">Terminated</option>
          </select>
        </div>

        <!-- Customer Filter -->
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Customer</label>
          <input
            v-model="filters.customer_id"
            type="text"
            placeholder="Customer ID or name"
            class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent"
            @input="handleFilter"
          />
        </div>

        <!-- Refresh -->
        <div class="flex items-end">
          <button
            @click="fetchSubscribers"
            class="w-full px-4 py-2 bg-gray-200 text-gray-800 rounded-lg hover:bg-gray-300"
            :disabled="loading"
          >
            <svg v-if="loading" class="w-5 h-5 animate-spin mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
            </svg>
            <span v-else>Refresh</span>
          </button>
        </div>
      </div>
    </div>

    <!-- Subscribers Table -->
    <div class="bg-white rounded-lg shadow overflow-hidden">
      <table class="w-full">
        <thead class="bg-gray-50 border-b border-gray-200">
          <tr>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-700 uppercase tracking-wider">Username</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-700 uppercase tracking-wider">Customer</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-700 uppercase tracking-wider">Status</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-700 uppercase tracking-wider">Active Sessions</th>
            <th class="px-6 py-3 text-left text-xs font-medium text-gray-700 uppercase tracking-wider">Created</th>
            <th class="px-6 py-3 text-right text-xs font-medium text-gray-700 uppercase tracking-wider">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-200">
          <tr v-for="subscriber in subscribers" :key="subscriber.id" class="hover:bg-gray-50">
            <td class="px-6 py-4 whitespace-nowrap">
              <span class="font-medium text-gray-900">{{ subscriber.username }}</span>
            </td>
            <td class="px-6 py-4 whitespace-nowrap">
              <div class="text-sm">
                <div class="font-medium text-gray-900">{{ subscriber.customer.name }}</div>
                <div class="text-gray-500">{{ subscriber.customer.account_number }}</div>
              </div>
            </td>
            <td class="px-6 py-4 whitespace-nowrap">
              <span
                :class="[
                  'px-3 py-1 text-xs font-medium rounded-full',
                  subscriber.status === 'active'
                    ? 'bg-green-100 text-green-800'
                    : subscriber.status === 'suspended'
                      ? 'bg-yellow-100 text-yellow-800'
                      : 'bg-red-100 text-red-800'
                ]"
              >
                {{ subscriber.status }}
              </span>
            </td>
            <td class="px-6 py-4 whitespace-nowrap">
              <span class="text-sm text-gray-600">{{ getActiveSessionCount(subscriber.username) }}</span>
            </td>
            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">
              {{ formatDate(subscriber.created_at) }}
            </td>
            <td class="px-6 py-4 whitespace-nowrap text-right space-x-2">
              <Link
                :href="`/pppoe/${subscriber.id}`"
                class="inline-block px-3 py-1 text-sm text-blue-600 hover:text-blue-800 hover:underline"
              >
                Edit
              </Link>
              <button
                v-if="subscriber.status === 'active'"
                @click="suspendSubscriber(subscriber)"
                class="inline-block px-3 py-1 text-sm text-orange-600 hover:text-orange-800 hover:underline"
              >
                Suspend
              </button>
              <button
                v-else-if="subscriber.status === 'suspended'"
                @click="reactivateSubscriber(subscriber)"
                class="inline-block px-3 py-1 text-sm text-green-600 hover:text-green-800 hover:underline"
              >
                Reactivate
              </button>
              <button
                @click="deleteSubscriber(subscriber)"
                class="inline-block px-3 py-1 text-sm text-red-600 hover:text-red-800 hover:underline"
              >
                Terminate
              </button>
            </td>
          </tr>
        </tbody>
      </table>

      <!-- Empty State -->
      <div v-if="subscribers.length === 0 && !loading" class="text-center py-12">
        <svg class="mx-auto h-12 w-12 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4" />
        </svg>
        <h3 class="mt-4 text-lg font-medium text-gray-900">No PPPoE subscribers</h3>
        <p class="mt-2 text-gray-600">Get started by creating your first PPPoE subscriber.</p>
      </div>
    </div>

    <!-- Pagination -->
    <div v-if="pagination.last_page > 1" class="flex items-center justify-between">
      <p class="text-sm text-gray-600">
        Showing {{ (pagination.current_page - 1) * pagination.per_page + 1 }} to
        {{ Math.min(pagination.current_page * pagination.per_page, pagination.total) }} of
        {{ pagination.total }} subscribers
      </p>
      <div class="space-x-2">
        <button
          v-if="pagination.current_page > 1"
          @click="currentPage--; fetchSubscribers()"
          class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50"
        >
          Previous
        </button>
        <button
          v-if="pagination.current_page < pagination.last_page"
          @click="currentPage++; fetchSubscribers()"
          class="px-4 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50"
        >
          Next
        </button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { Link } from '@inertiajs/vue3'
import axios from 'axios'

const subscribers = ref([])
const sessions = ref({})
const loading = ref(false)
const currentPage = ref(1)
const pagination = ref({})

const filters = ref({
  search: '',
  status: '',
  customer_id: '',
})

onMounted(() => {
  fetchSubscribers()
  fetchSessions()
  // Refresh sessions every 10 seconds
  setInterval(fetchSessions, 10000)
})

const fetchSubscribers = async () => {
  loading.value = true
  try {
    const response = await axios.get('/api/pppoe', {
      params: {
        ...filters.value,
        page: currentPage.value,
        per_page: 50,
      },
    })
    subscribers.value = response.data.data
    pagination.value = response.data.pagination
  } catch (error) {
    console.error('Failed to fetch subscribers:', error)
    alert('Failed to load PPPoE subscribers')
  } finally {
    loading.value = false
  }
}

const fetchSessions = async () => {
  try {
    const response = await axios.get('/api/pppoe/sessions', {
      params: { per_page: 1000 },
    })
    sessions.value = {}
    response.data.data.forEach((session) => {
      sessions.value[session.username] = session
    })
  } catch (error) {
    console.error('Failed to fetch sessions:', error)
  }
}

const handleFilter = () => {
  currentPage.value = 1
  fetchSubscribers()
}

const getActiveSessionCount = (username) => {
  return sessions.value[username] ? 1 : 0
}

const suspendSubscriber = async (subscriber) => {
  if (!confirm(`Suspend PPPoE subscriber ${subscriber.username}?`)) return
  try {
    await axios.patch(`/api/pppoe/${subscriber.id}/suspend`)
    alert('Subscriber suspended')
    fetchSubscribers()
  } catch (error) {
    alert('Failed to suspend subscriber: ' + error.response?.data?.message)
  }
}

const reactivateSubscriber = async (subscriber) => {
  if (!confirm(`Reactivate PPPoE subscriber ${subscriber.username}?`)) return
  try {
    await axios.patch(`/api/pppoe/${subscriber.id}/reactivate`)
    alert('Subscriber reactivated')
    fetchSubscribers()
  } catch (error) {
    alert('Failed to reactivate subscriber: ' + error.response?.data?.message)
  }
}

const deleteSubscriber = async (subscriber) => {
  if (!confirm(`Permanently terminate ${subscriber.username}? This cannot be undone.`)) return
  try {
    await axios.delete(`/api/pppoe/${subscriber.id}`)
    alert('Subscriber terminated')
    fetchSubscribers()
  } catch (error) {
    alert('Failed to terminate subscriber: ' + error.response?.data?.message)
  }
}

const formatDate = (date) => {
  return new Date(date).toLocaleDateString('en-US', {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  })
}
</script>
