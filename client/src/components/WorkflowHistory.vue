<script setup lang="ts">
import { usePagedRows } from '../lib/usePagedRows'
import { recordTime as showTime } from '../lib/grading'
import DataState from './DataState.vue'
import RecordPager from './RecordPager.vue'
interface Row {
  id: number
  revision_no?: number
  score?: string
  method?: string
  graded_at?: string
  feedback?: string | null
  graded_by?: number | null
  decision?: string
  comments?: string | null
  reviewed_at?: string
  reviewer_id?: number
}
const props = defineProps<{ endpoint: string; kind: 'grades' | 'reviews' }>()
const { rows, loading, refreshing, error, page, last, total, load } = usePagedRows<Row>(
  () => props.endpoint,
)
</script>
<template>
  <section :aria-label="kind === 'grades' ? 'Grade revision history' : 'Result review history'">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
      <h2 class="font-semibold">
        {{ kind === 'grades' ? 'Grade revision history' : 'Result review history' }}
      </h2>
      <button class="secondary" :disabled="refreshing" @click="load()">Refresh history</button>
    </div>
    <DataState :loading="loading" :error="error" :empty="!rows.length" @retry="load()"
      ><ol class="space-y-3">
        <li
          v-for="row in rows"
          :key="row.id"
          class="rounded-lg border border-slate-200 bg-white p-4"
        >
          <template v-if="kind === 'grades'"
            ><p class="font-semibold">
              Revision {{ row.revision_no }} · {{ row.score }} marks · {{ row.method }}
            </p>
            <p class="muted text-xs">
              {{ row.graded_by ? `Actor #${row.graded_by}` : 'Automatic engine' }} ·
              {{ showTime(row.graded_at) }}
            </p>
            <p v-if="row.feedback" class="mt-3 whitespace-pre-wrap break-words text-sm">
              {{ row.feedback }}
            </p></template
          ><template v-else
            ><p class="font-semibold">{{ row.decision }}</p>
            <p class="muted text-xs">
              Reviewer #{{ row.reviewer_id }} · {{ showTime(row.reviewed_at) }}
            </p>
            <p v-if="row.comments" class="mt-3 whitespace-pre-wrap break-words text-sm">
              {{ row.comments }}
            </p></template
          >
        </li>
      </ol></DataState
    ><RecordPager
      :page="page"
      :last="last"
      :total="total"
      :busy="refreshing"
      @change="load($event)"
    />
  </section>
</template>
