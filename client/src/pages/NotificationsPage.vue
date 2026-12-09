<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { Check } from '@lucide/vue'
import { api, message } from '../lib/http'
import type { Envelope, Notice } from '../types'
import DataState from '../components/DataState.vue'
const rows = ref<Notice[]>([]),
  loading = ref(true),
  error = ref(''),
  page = ref(1),
  last = ref(1),
  busy = ref<number | null>(null)
async function load() {
  loading.value = true
  error.value = ''
  try {
    const r = (
      await api.get<Envelope<Notice[]>>('/notifications', { params: { page: page.value } })
    ).data
    rows.value = r.data
    last.value = r.meta.pagination?.last_page ?? 1
  } catch (e) {
    error.value = message(e)
  } finally {
    loading.value = false
  }
}
async function read(n: Notice) {
  busy.value = n.id
  try {
    await api.patch(`/notifications/${n.id}/read`, {})
    n.read_at = new Date().toISOString()
  } catch (e) {
    error.value = message(e)
  } finally {
    busy.value = null
  }
}
onMounted(load)
function changePage(delta: number) {
  page.value += delta
  void load()
}
</script>
<template>
  <div class="page-heading">
    <div>
      <p class="eyebrow">Your inbox</p>
      <h1 tabindex="-1">Notifications</h1>
      <p class="muted mt-2">Examination updates without sensitive answer or score content.</p>
    </div>
  </div>
  <DataState :loading="loading" :error="error" :empty="!rows.length" @retry="load"
    ><ul class="space-y-3">
      <li v-for="n in rows" :key="n.id" class="panel flex flex-wrap items-start gap-4">
        <span
          aria-hidden="true"
          :class="[
            'mt-2 h-2 w-2 shrink-0 rounded-full',
            n.read_at ? 'bg-slate-200' : 'bg-emerald-600',
          ]"
        />
        <div class="min-w-0 flex-1">
          <h2 class="font-semibold">
            {{ n.subject }}
            <span v-if="!n.read_at" class="sr-only">(Unread)</span>
          </h2>
          <p class="muted mt-2">{{ n.body }}</p>
          <p class="mt-3 text-xs text-slate-400">
            {{ new Date(n.created_at.replace(' ', 'T') + 'Z').toLocaleString() }}
          </p>
        </div>
        <button v-if="!n.read_at" class="secondary" :disabled="busy === n.id" @click="read(n)">
          <Check :size="15" />Mark read
        </button>
      </li>
    </ul>
    <div class="mt-5 flex items-center justify-between">
      <button class="secondary" :disabled="page <= 1 || loading" @click="changePage(-1)">
        Previous</button
      ><span class="muted">Page {{ page }} of {{ last }}</span
      ><button class="secondary" :disabled="page >= last || loading" @click="changePage(1)">
        Next
      </button>
    </div></DataState
  >
</template>
