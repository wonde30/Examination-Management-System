<script setup lang="ts">
import type { Receipt } from '../lib/delivery'
import { showTime } from '../lib/examinations'
defineProps<{ receipt: Receipt }>()
</script>
<template>
  <section class="panel" aria-label="Server attempt receipt">
    <p class="eyebrow">Server receipt · Attempt #{{ receipt.id }}</p>
    <h2 class="text-xl font-semibold">
      {{ receipt.examination_code }} · Attempt {{ receipt.attempt_no }}
    </h2>
    <dl class="mt-5 grid gap-4 text-sm sm:grid-cols-2">
      <div>
        <dt class="muted">Status</dt>
        <dd class="font-semibold">{{ receipt.status }}</dd>
      </div>
      <div>
        <dt class="muted">Started</dt>
        <dd>{{ showTime(receipt.started_at) }}</dd>
      </div>
      <div>
        <dt class="muted">Effective deadline</dt>
        <dd>{{ showTime(receipt.deadline_at) }}</dd>
      </div>
      <div>
        <dt class="muted">Submitted</dt>
        <dd>{{ receipt.submitted_at ? showTime(receipt.submitted_at) : 'Not recorded' }}</dd>
      </div>
      <div>
        <dt class="muted">Question count</dt>
        <dd>{{ receipt.question_count }}</dd>
      </div>
      <div>
        <dt class="muted">Response records</dt>
        <dd>{{ receipt.saved_response_count }}</dd>
      </div>
    </dl>
    <p class="muted mt-5 text-xs">
      Response records include saved blanks and grading aggregates. This receipt is not an
      answered-question count, score or published result.
    </p>
    <p v-if="receipt.deadline_elapsed" class="mt-4 text-sm text-amber-800">
      The deadline has elapsed. This metadata row may await the server expiry pass; it does not
      permit further answers.
    </p>
  </section>
</template>
