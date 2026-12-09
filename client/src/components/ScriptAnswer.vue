<script setup lang="ts">
import { ref, onBeforeUnmount } from 'vue'
import { api, message } from '../lib/http'
import type { Envelope } from '../types'
import type { MarkedQuestion } from '../lib/grading'
import type { QuestionVersion } from '../lib/questions'
import { answerText } from '../lib/delivery'
import { questionNames } from '../lib/questions'
import QuestionVersionView from './QuestionVersionView.vue'
const props = defineProps<{ question: MarkedQuestion }>()
const keys = ref<QuestionVersion | null>(null),
  loading = ref(false),
  error = ref('')
let active = true
async function reveal() {
  if (loading.value || !props.question.capabilities.keys) return
  if (keys.value) {
    keys.value = null
    return
  }
  loading.value = true
  error.value = ''
  try {
    const r = (
      await api.get<Envelope<QuestionVersion>>(
        `/questions/${props.question.question_id}/versions/${props.question.question_version_id}/keys`,
      )
    ).data.data
    if (active) keys.value = r
  } catch (e) {
    if (active) {
      keys.value = null
      error.value = message(e)
    }
  } finally {
    if (active) loading.value = false
  }
}
onBeforeUnmount(() => {
  active = false
  keys.value = null
})
</script>
<template>
  <section aria-label="Saved answer script" class="panel">
    <p class="eyebrow">
      Question {{ question.position }} · {{ questionNames[question.type] }} ·
      {{ question.max_mark }} marks
    </p>
    <h2 class="whitespace-pre-wrap break-words text-lg font-semibold">{{ question.prompt }}</h2>
    <ul v-if="question.options" class="mt-4 space-y-2">
      <li
        v-for="option in question.options"
        :key="option.id"
        class="rounded border border-slate-200 p-3 text-sm whitespace-pre-wrap break-words"
      >
        {{ option.body }}
      </li>
    </ul>
    <div v-if="question.type === 'matching'" class="mt-4 grid gap-4 sm:grid-cols-2">
      <div>
        <h3 class="text-xs font-semibold">Left items</h3>
        <p
          v-for="item in question.left"
          :key="item.id"
          class="mt-2 text-sm whitespace-pre-wrap break-words"
        >
          {{ item.body }}
        </p>
      </div>
      <div>
        <h3 class="text-xs font-semibold">Right items</h3>
        <p
          v-for="item in question.right"
          :key="item.id"
          class="mt-2 text-sm whitespace-pre-wrap break-words"
        >
          {{ item.body }}
        </p>
      </div>
    </div>
    <h3 class="mt-6 text-sm font-semibold">Student’s saved response</h3>
    <pre
      class="mt-2 max-h-96 overflow-auto rounded-lg bg-slate-50 p-4 font-sans text-sm whitespace-pre-wrap break-words"
      >{{ answerText(question, question.answer) }}</pre>
    <p class="muted mt-3 text-xs">
      Frozen attempt content · {{ question.grading_mode }} marking. A blank response requires
      deliberate assessment under the applicable marking policy.
    </p>
    <button
      v-if="question.capabilities.keys"
      class="secondary mt-4"
      :disabled="loading"
      @click="reveal"
    >
      {{
        loading
          ? 'Loading authorized keys…'
          : keys
            ? 'Hide pinned answer keys'
            : 'Reveal pinned answer keys'
      }}
    </button>
    <p v-if="error" role="alert" class="mt-3 text-sm text-red-700">{{ error }}</p>
    <div v-if="keys" class="mt-4"><QuestionVersionView :version="keys" :with-keys="true" /></div>
  </section>
</template>
