<script setup lang="ts">
import { usePagedRows } from '../lib/usePagedRows'
import type { WorkItem } from '../lib/grading'
import { recordTime as showTime } from '../lib/grading'
import DataState from '../components/DataState.vue'
import RecordPager from '../components/RecordPager.vue'
const props = defineProps<{ mode: 'grading' | 'results' }>()
const { rows, loading, refreshing, error, page, last, total, load } = usePagedRows<WorkItem>(() =>
  props.mode === 'grading' ? '/grading/attempts' : '/results/attempts',
)
</script>
<template>
  <div class="page-heading">
    <div>
      <p class="eyebrow">Assessment operations</p>
      <h1 tabindex="-1">{{ mode === 'grading' ? 'Grading workspace' : 'Result workspace' }}</h1>
      <p class="muted mt-2">
        Closed attempts within your current
        {{ mode === 'grading' ? 'script-reading' : 'result-reading' }} scope. Each action has its
        own permission.
      </p>
    </div>
    <button class="secondary" :disabled="refreshing" @click="load()">Refresh workspace</button>
  </div>
  <DataState :loading="loading" :error="error" :empty="!rows.length" @retry="load()"
    ><section class="panel !p-0">
      <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <caption class="sr-only">
            Authorized closed examination attempts
          </caption>
          <thead class="bg-slate-50">
            <tr>
              <th class="p-4" scope="col">Examination</th>
              <th class="p-4" scope="col">Student</th>
              <th class="p-4" scope="col">Attempt</th>
              <th class="p-4" scope="col">Marking / result</th>
              <th class="p-4" scope="col">Open</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="row in rows" :key="row.id">
              <td class="p-4">
                <p class="font-semibold">{{ row.title }}</p>
                <p class="muted text-xs">{{ row.examination_code }}</p>
              </td>
              <td class="p-4">
                <template v-if="row.student"
                  ><p>{{ row.student.name }}</p>
                  <p class="muted text-xs">{{ row.student.student_number }}</p></template
                ><span v-else class="muted">Identity restricted</span>
              </td>
              <td class="p-4">
                <p>#{{ row.id }} · Attempt {{ row.attempt_no }}</p>
                <p class="muted text-xs">{{ row.status }} · {{ showTime(row.submitted_at) }}</p>
              </td>
              <td class="p-4">
                <p v-if="row.graded_question_count !== null">
                  {{ row.graded_question_count }} / {{ row.question_count }} questions graded
                </p>
                <p v-if="row.capabilities.view_results" class="muted text-xs">
                  {{
                    row.latest_result
                      ? `Version ${row.latest_result.version_no} · ${row.latest_result.status}`
                      : 'No calculated result'
                  }}
                </p>
                <p v-if="row.active_publication" class="text-xs text-brand-700">
                  Published version {{ row.active_publication.version_no }}
                </p>
                <p v-if="row.publication_ambiguous" class="text-xs text-red-700">
                  Publication integrity review required
                </p>
              </td>
              <td class="p-4">
                <RouterLink
                  class="secondary whitespace-nowrap"
                  :to="
                    mode === 'grading'
                      ? `/grading/attempts/${row.id}`
                      : `/results/attempts/${row.id}`
                  "
                  >{{ mode === 'grading' ? 'Open script' : 'Open result history' }}</RouterLink
                >
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section></DataState
  ><RecordPager
    :page="page"
    :last="last"
    :total="total"
    :busy="refreshing"
    @change="load($event)"
  />
</template>
