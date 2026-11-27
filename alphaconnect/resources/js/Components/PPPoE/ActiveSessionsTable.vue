<template>
  <div class="space-y-4">
    <div class="flex justify-between items-center">
      <h3 class="text-lg font-medium text-gray-900">Active Sessions</h3>
      <div class="flex items-center gap-3">
        <!-- Live indicator dot -->
        <span class="flex items-center gap-1.5 text-xs text-gray-500">
          <span class="w-2 h-2 rounded-full bg-green-400 animate-pulse"></span>
          Live · refreshes every 10s
        </span>
        <button
          @click="refreshSessions"
          class="px-3 py-1 text-sm text-blue-600 hover:text-blue-800 border border-blue-200 rounded-lg hover:bg-blue-50 transition"
          :disabled="loadingSessions"
        >
          {{ loadingSessions ? 'Refreshing…' : '↻ Refresh' }}
        </button>
      </div>
    </div>

    <!-- Loading state -->
    <div v-if="loadingSessions && sessions.length === 0" class="text-center py-8">
      <svg class="w-8 h-8 mx-auto animate-spin text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
      </svg>
      <p class="mt-2 text-sm text-gray-500">Fetching active sessions…</p>
    </div>

    <!-- Empty state -->
    <div v-else-if="sessions.length === 0" class="text-center py-10 text-gray-500 bg-gray-50 rounded-lg border border-dashed border-gray-200">
      <svg class="w-12 h-12 mx-auto text-gray-300 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4" />
      </svg>
      <p class="font-medium">No active sessions</p>
      <p class="text-sm mt-1">{{ username ? `${username} is currently offline.` : 'No sessions found.' }}</p>
    </div>

    <!-- Sessions table -->
    <div v-else class="overflow-x-auto rounded-lg border border-gray-200">
      <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200">
          <tr>
            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Client IP</th>
            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">MAC Address</th>
            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Duration</th>
            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Upload</th>
            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Download</th>
            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase tracking-wider">Connected</th>
            <th class="px-4 py-3 text-right text-xs font-semibold text-gray-600 uppercase tracking-wider">Action</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100 bg-white">
          <!--
            Each row uses the corrected field names from PPPoESessionRepository::mapRadacctRow():
            - client_ip        (was: framedipaddr)
            - client_mac       (was: callingstationid)
            - duration_seconds (was: acctsessiontime)
            - bytes_uploaded   (was: acctinputoctets)
            - bytes_downloaded (was: acctoutputoctets)
            - acctuniqueid     → used for targeted per-session termination
          -->
          <tr
            v-for="session in sessions"
            :key="session.acctuniqueid || session.session_id"
            class="hover:bg-gray-50 transition"
          >
            <td class="px-4 py-3 font-mono text-xs text-gray-800">
              {{ session.client_ip || '—' }}
            </td>
            <td class="px-4 py-3 font-mono text-xs text-gray-600">
              {{ session.client_mac || '—' }}
            </td>
            <td class="px-4 py-3 text-gray-700">
              {{ formatDuration(session.duration_seconds) }}
            </td>
            <td class="px-4 py-3 text-emerald-700 font-medium">
              ↑ {{ formatBytes(session.bytes_uploaded) }}
            </td>
            <td class="px-4 py-3 text-blue-700 font-medium">
              ↓ {{ formatBytes(session.bytes_downloaded) }}
            </td>
            <td class="px-4 py-3 text-gray-500 text-xs">
              {{ formatDate(session.connected_at) }}
            </td>
            <td class="px-4 py-3 text-right">
              <button
                @click="terminateSession(session)"
                :disabled="terminatingId === (session.acctuniqueid || session.session_id)"
                class="text-xs px-2 py-1 text-red-600 hover:text-white hover:bg-red-600 border border-red-300 rounded transition disabled:opacity-50"
              >
                {{ terminatingId === (session.acctuniqueid || session.session_id) ? 'Terminating…' : 'Terminate' }}
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <!-- Error notice -->
    <p v-if="fetchError" class="text-xs text-red-500 text-center">{{ fetchError }}</p>
  </div>
</template>

<script setup>
import { ref, onMounted, onUnmounted } from 'vue'
import axios from 'axios'

const props = defineProps({
  /** PPPoE username — if provided, fetches sessions for this specific subscriber */
  username: { type: String, default: null },
})

const sessions       = ref([])
const loadingSessions = ref(false)
const terminatingId  = ref(null)
const fetchError     = ref(null)
let   refreshInterval = null

// ── Lifecycle ──────────────────────────────────────────────────────────────
onMounted(() => {
  refreshSessions()
  // Auto-refresh every 10 seconds; pauses when browser tab is not visible
  refreshInterval = setInterval(() => {
    if (!document.hidden) refreshSessions()
  }, 10000)
})

onUnmounted(() => {
  if (refreshInterval) clearInterval(refreshInterval)
})

// ── Data Fetching ──────────────────────────────────────────────────────────
const refreshSessions = async () => {
  loadingSessions.value = true
  fetchError.value      = null
  try {
    let response
    if (props.username) {
      // Per-subscriber: GET /api/pppoe/sessions/{username} → returns { success, data: [...], count }
      response = await axios.get(`/api/pppoe/sessions/${props.username}`)
      sessions.value = response.data?.data ?? []
    } else {
      // All active sessions: GET /api/pppoe/sessions → returns { success, data: [...] }
      response = await axios.get('/api/pppoe/sessions')
      sessions.value = response.data?.data ?? []
    }
  } catch (error) {
    console.error('Failed to fetch sessions:', error)
    fetchError.value = error.response?.data?.message || 'Failed to load sessions'
    sessions.value = []
  } finally {
    loadingSessions.value = false
  }
}

// ── Session Termination ────────────────────────────────────────────────────
const terminateSession = async (session) => {
  // Use acctuniqueid for targeted single-session termination (REVIEW-005 fix)
  const uniqueId = session.acctuniqueid || session.session_id
  if (!confirm(`Terminate session for ${props.username || session.username}?\n\nSession ID: ${uniqueId}`)) return

  terminatingId.value = uniqueId
  try {
    await axios.post('/api/sessions/pppoe/terminate', {
      acctuniqueid: uniqueId,
    })
    await refreshSessions()
  } catch (error) {
    alert('Failed to terminate session: ' + (error.response?.data?.message || error.message))
  } finally {
    terminatingId.value = null
  }
}

// ── Formatting Helpers ─────────────────────────────────────────────────────

/** Format duration seconds as HH:MM:SS or "X days HH:MM:SS" */
const formatDuration = (seconds) => {
  if (!seconds || seconds <= 0) return '—'
  const d = Math.floor(seconds / 86400)
  const h = Math.floor((seconds % 86400) / 3600)
  const m = Math.floor((seconds % 3600) / 60)
  const s = Math.floor(seconds % 60)
  const hms = `${String(h).padStart(2,'0')}:${String(m).padStart(2,'0')}:${String(s).padStart(2,'0')}`
  return d > 0 ? `${d}d ${hms}` : hms
}

/** Format bytes as auto-scaled B / KB / MB / GB / TB */
const formatBytes = (bytes) => {
  if (!bytes || bytes <= 0) return '0 B'
  const units = ['B', 'KB', 'MB', 'GB', 'TB']
  let size = bytes
  let i = 0
  while (size >= 1024 && i < units.length - 1) { size /= 1024; i++ }
  return `${size.toFixed(i === 0 ? 0 : 1)} ${units[i]}`
}

/** Format ISO date string as a readable local date/time */
const formatDate = (dateStr) => {
  if (!dateStr) return '—'
  return new Date(dateStr).toLocaleString('en-KE', {
    year: 'numeric', month: 'short', day: 'numeric',
    hour: '2-digit', minute: '2-digit',
  })
}
</script>
