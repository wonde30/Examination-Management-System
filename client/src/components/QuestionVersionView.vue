<script setup lang="ts">
import { questionNames, type QuestionVersion } from '../lib/questions'
defineProps<{ version: QuestionVersion; withKeys: boolean }>()
</script>
<template>
  <article class="rounded-lg border border-slate-200 p-5">
    <p class="eyebrow">{{ questionNames[version.type] }} · Version {{ version.version_no }}</p>
    <p v-if="withKeys" class="mb-3 rounded bg-amber-50 p-2 text-xs font-semibold text-amber-900">
      Answer keys visible
    </p>
    <p class="whitespace-pre-wrap break-words">{{ version.prompt }}</p>
    <ol v-if="version.options" class="mt-4 space-y-2">
      <li v-for="(o, i) in version.options" :key="o.id" class="rounded-lg bg-slate-50 p-3">
        <span class="whitespace-pre-wrap break-words">{{ i + 1 }}. {{ o.body }}</span
        ><span v-if="withKeys" class="ml-2 text-xs font-semibold">{{
          o.is_correct ? '✓ Correct' : 'Incorrect'
        }}</span>
      </li>
    </ol>
    <p v-if="withKeys && version.type === 'true_false'" class="mt-4 font-semibold">
      Correct answer: {{ version.correct_answer ? 'True' : 'False' }}
    </p>
    <div v-if="version.type === 'matching'" class="mt-4 grid grid-cols-2 gap-4">
      <ol class="list-inside list-decimal space-y-2">
        <li v-for="l in version.left" :key="l.id" class="break-words">
          {{ l.body
          }}<span v-if="withKeys" class="block text-xs font-semibold"
            >→
            {{
              version.right?.find(
                (r) => r.id === version.pairs?.find((p) => p.left_item_id === l.id)?.right_item_id,
              )?.body ?? 'Missing mapping'
            }}</span
          >
        </li>
      </ol>
      <ol class="list-inside list-decimal space-y-2">
        <li v-for="r in version.right" :key="r.id" class="break-words">{{ r.body }}</li>
      </ol>
    </div>
    <div v-if="withKeys && version.explanation" class="mt-5 border-t border-slate-200 pt-4">
      <h3 class="text-sm font-semibold">Explanation / guidance</h3>
      <p class="mt-2 whitespace-pre-wrap break-words text-sm">{{ version.explanation }}</p>
    </div>
  </article>
</template>
