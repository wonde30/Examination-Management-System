<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { RefreshCw } from '@lucide/vue'
import { api, message } from '../lib/http'
import type { Envelope } from '../types'
import DataState from '../components/DataState.vue'
const loading = ref(true),
  error = ref(''),
  widgets = ref<Record<string, number | { status: string; total: number }[]>>({}),
  generated = ref('')
async function load() {
  loading.value = true
  error.value = ''
  try {
    const d = (
      await api.get<Envelope<{ widgets: typeof widgets.value; generated_at: string }>>('/dashboard')
    ).data.data
    widgets.value = d.widgets
    generated.value = d.generated_at
  } catch (e) {
    error.value = message(e)
  } finally {
    loading.value = false
  }
}
const label = (s: string) => s.replaceAll('_', ' ')
onMounted(load)
</script>
<template>
  <div class="page-heading">
    <div>
      <p class="eyebrow">Workspace overview</p>
      <h1 tabindex="-1">Your academic activity</h1>
      <p class="muted mt-2">Live information within your assigned permissions and scope.</p>
    </div>
    <button class="secondary" :disabled="loading" @click="load">
      <RefreshCw :size="16" />Refresh
    </button>
  </div>
  <DataState :loading="loading" :error="error" :empty="!Object.keys(widgets).length" @retry="load"
    ><div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
      <section v-for="(value, key) in widgets" :key="key" class="panel">
        <h2 class="text-base font-semibold capitalize text-slate-700">{{ label(String(key)) }}</h2>
        <p
          v-if="typeof value === 'number'"
          class="mt-5 text-4xl font-semibold tracking-tight text-brand-900"
        >
          {{ value }}
        </p>
        <div v-else class="mt-5 space-y-4">
          <p v-if="!value.length" class="muted">No attempts recorded.</p>
          <div v-for="status in value" :key="status.status">
            <div class="mb-1 flex justify-between text-sm">
              <span class="capitalize">{{ label(status.status) }}</span
              ><strong>{{ status.total }}</strong>
            </div>
            <div class="h-1.5 rounded bg-slate-100" aria-hidden="true">
              <div
                class="h-full rounded bg-brand-700"
                :style="{
                  width: `${(status.total / Math.max(1, ...value.map((x) => x.total))) * 100}%`,
                }"
              />
            </div>
          </div>
        </div>
      </section>
    </div>
    <p class="muted mt-5 text-xs">Updated {{ new Date(generated).toLocaleString() }}</p></DataState
  >
</template>
