<script setup lang="ts">
import type { Totals } from '../lib/grading'
defineProps<{ result: Totals }>()
</script>
<template>
  <section aria-label="Calculated result totals" class="panel">
    <dl class="grid gap-6 sm:grid-cols-2 xl:grid-cols-4">
      <div>
        <dt class="muted text-xs">Marks</dt>
        <dd class="mt-1 text-2xl font-semibold tabular-nums">
          {{ result.raw_score }}
          <span class="text-sm font-normal text-slate-500">/ {{ result.total_possible }}</span>
        </dd>
      </div>
      <div>
        <dt class="muted text-xs">Percentage</dt>
        <dd class="mt-1 text-2xl font-semibold tabular-nums">{{ result.percentage }}%</dd>
      </div>
      <div>
        <dt class="muted text-xs">Weighted contribution</dt>
        <dd class="mt-1 text-2xl font-semibold tabular-nums">
          {{ result.weighted_score }} <span class="text-sm font-normal">points</span>
        </dd>
        <p class="muted text-xs">At {{ result.weight_percent }}% examination weight</p>
      </div>
      <div>
        <dt class="muted text-xs">Configured grade label</dt>
        <dd class="mt-1 text-xl font-semibold break-words">
          {{ result.grade_label ?? 'No configured label' }}
        </dd>
      </div>
    </dl>
    <p class="muted mt-5 text-xs">
      Percentages use {{ result.rounding_places }} display decimal places. Grade labels use the
      exact ratio and the examination’s pinned scale. This is one examination attempt, not a
      combined course result.
    </p>
  </section>
</template>
