<script setup lang="ts">
import { usePagedRows } from '../lib/usePagedRows'
import type { PublishedResult } from '../lib/grading'
import { recordTime as showTime } from '../lib/grading'
import DataState from '../components/DataState.vue'
import RecordPager from '../components/RecordPager.vue'
const { rows, loading, refreshing, error, page, last, total, load } = usePagedRows<PublishedResult>(
  () => '/student/results',
  true,
)
</script>
<template>
  <div class="page-heading">
    <div>
      <p class="eyebrow">My examination record</p>
      <h1 tabindex="-1">My published results</h1>
      <p class="muted mt-2">
        Only currently published results for your own examination attempts appear here.
      </p>
    </div>
    <button class="secondary" :disabled="refreshing" @click="load()">
      Refresh published results
    </button>
  </div>
  <DataState :loading="loading" :error="error" :empty="!rows.length" @retry="load()"
    ><div class="grid gap-5 lg:grid-cols-2">
      <article v-for="row in rows" :key="row.id" class="panel min-w-0">
        <p class="eyebrow">{{ row.examination_code }} · Attempt {{ row.attempt_no }}</p>
        <h2 class="text-xl font-semibold break-words">{{ row.title }}</h2>
        <dl class="mt-5 grid grid-cols-2 gap-4">
          <div>
            <dt class="muted text-xs">Marks</dt>
            <dd class="font-semibold">{{ row.raw_score }} / {{ row.total_possible }}</dd>
          </div>
          <div>
            <dt class="muted text-xs">Percentage</dt>
            <dd class="font-semibold">{{ row.percentage }}%</dd>
          </div>
        </dl>
        <p class="muted mt-4 text-xs">
          Published version {{ row.version_no }} · {{ showTime(row.published_at) }}
        </p>
        <RouterLink class="secondary mt-4" :to="`/student/results/${row.id}`"
          >View published result</RouterLink
        >
      </article>
    </div></DataState
  ><RecordPager
    :page="page"
    :last="last"
    :total="total"
    :busy="refreshing"
    @change="load($event)"
  />
  <p class="muted mt-5 text-xs">
    This list refreshes every 30 seconds while visible. Pending drafts and review decisions are
    private. Each result represents one attempt; no course-wide or retake aggregation rule is
    assumed.
  </p>
</template>
