<script setup lang="ts">
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { api, message } from '../lib/http'
import { useAuth } from '../stores/auth'
import type { Envelope } from '../types'
import type { QuestionVersion } from '../lib/questions'
import {
  paperPayload,
  totalMarks,
  type Revision,
  type PaperItem,
  type PaperResponse,
} from '../lib/examinations'
import QuestionVersionView from './QuestionVersionView.vue'
import DataState from './DataState.vue'
const props = defineProps<{ revision: Revision }>(),
  emit = defineEmits<{ saved: []; dirty: [boolean]; busy: [boolean] }>()
const auth = useAuth(),
  items = ref<PaperItem[]>([]),
  loading = ref(true),
  error = ref(''),
  saveError = ref(''),
  busy = ref(false),
  expanded = ref<number | null>(null)
const bank = ref<{ id: number; latest_prompt: string; latest_version_no: number }[]>([]),
  bankPage = ref(1),
  bankLast = ref(1),
  bankLoading = ref(false),
  bankError = ref(''),
  questionId = ref<number | null>(null),
  versions = ref<{ id: number; version_no: number }[]>([]),
  versionId = ref<number | null>(null),
  preview = ref<QuestionVersion | null>(null),
  previewBusy = ref(false),
  previewError = ref(''),
  mark = ref('')
let generation = 0,
  bankGeneration = 0,
  previewGeneration = 0
const writable = computed(
  () => props.revision.capabilities.edit_paper && auth.can('question_bank.view'),
)
const total = computed(() => totalMarks(items.value))
async function load() {
  const request = ++generation
  loading.value = true
  error.value = ''
  try {
    const p = (
      await api.get<Envelope<PaperResponse>>(`/examination-revisions/${props.revision.id}/paper`)
    ).data.data
    if (request !== generation) return
    items.value = p.questions.map((q) => ({
      question_version_id: q.paper_question.question_version_id,
      max_mark: q.paper_question.max_mark,
      content: q.content,
    }))
    if (writable.value) await loadBank()
  } catch (e) {
    if (request === generation) error.value = message(e)
  } finally {
    if (request === generation) loading.value = false
  }
}
async function loadBank(next = 1) {
  const request = ++bankGeneration
  bankLoading.value = true
  bankError.value = ''
  try {
    const r = (
      await api.get<Envelope<typeof bank.value>>('/questions', {
        params: {
          course_id: props.revision.context.course_id,
          status: 'active',
          page: next,
          per_page: 20,
        },
      })
    ).data
    if (request !== bankGeneration) return
    bank.value = r.data
    bankPage.value = next
    bankLast.value = r.meta.pagination?.last_page ?? 1
  } catch (e) {
    if (request === bankGeneration) bankError.value = message(e)
  } finally {
    if (request === bankGeneration) bankLoading.value = false
  }
}
async function chooseQuestion(id: number) {
  const request = ++previewGeneration
  questionId.value = id
  versions.value = []
  preview.value = null
  previewError.value = ''
  previewBusy.value = true
  try {
    const r = (
      await api.get<Envelope<{ versions: { id: number; version_no: number }[] }>>(
        `/questions/${id}`,
      )
    ).data.data
    if (request !== previewGeneration) return
    versions.value = r.versions
    versionId.value = r.versions.at(-1)?.id ?? null
    await loadPreview()
  } catch (e) {
    if (request === previewGeneration) previewError.value = message(e)
  } finally {
    if (request === previewGeneration) previewBusy.value = false
  }
}
async function loadPreview() {
  if (!questionId.value || !versionId.value) return
  const request = ++previewGeneration
  preview.value = null
  previewBusy.value = true
  previewError.value = ''
  try {
    const v = (
      await api.get<Envelope<QuestionVersion>>(
        `/questions/${questionId.value}/versions/${versionId.value}`,
      )
    ).data.data
    if (request === previewGeneration) preview.value = v
  } catch (e) {
    if (request === previewGeneration) previewError.value = message(e)
  } finally {
    if (request === previewGeneration) previewBusy.value = false
  }
}
function add() {
  if (!preview.value || items.value.length >= 300) return
  if (items.value.some((i) => i.content.question_id === preview.value!.question_id)) {
    previewError.value =
      'This logical question is already included. Remove it before selecting another version.'
    return
  }
  items.value.push({
    question_version_id: preview.value.id,
    max_mark: mark.value,
    content: preview.value,
  })
  mark.value = ''
  emit('dirty', true)
}
function move(i: number, direction: number) {
  const next = i + direction
  if (next < 0 || next >= items.value.length) return
  const row = items.value.splice(i, 1)[0]!
  items.value.splice(next, 0, row)
  emit('dirty', true)
}
function remove(i: number) {
  items.value.splice(i, 1)
  emit('dirty', true)
}
async function save() {
  if (busy.value) return
  busy.value = true
  emit('busy', true)
  saveError.value = ''
  try {
    await api.put(
      `/examination-revisions/${props.revision.id}/paper`,
      paperPayload(items.value, props.revision.updated_at),
    )
    emit('dirty', false)
    emit('saved')
  } catch (e) {
    saveError.value = message(e)
  } finally {
    busy.value = false
    emit('busy', false)
  }
}
onMounted(load)
onBeforeUnmount(() => {
  generation++
  bankGeneration++
  previewGeneration++
})
</script>
<template>
  <DataState :loading="loading" :error="error" @retry="load"
    ><section class="panel mb-5">
      <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-xl font-semibold">Exact-version examination paper</h2>
        <p class="text-sm font-semibold">{{ items.length }} questions · {{ total }} marks</p>
      </div>
      <p class="muted mb-5">
        List order defines fixed order. Random delivery uses the saved selection. Changes to the
        question bank never replace a pinned version automatically.
      </p>
      <p
        v-if="revision.capabilities.edit_paper && !auth.can('question_bank.view')"
        role="status"
        class="mb-4 text-sm text-amber-800"
      >
        You can read this paper, but question-bank read access is needed to compose it in this
        workspace.
      </p>
      <p v-if="saveError" role="alert" class="mb-4 rounded bg-red-50 p-3 text-sm text-red-700">
        {{ saveError }} Your composition has been kept.
      </p>
      <p v-if="!items.length" class="muted">
        No questions selected. Add at least one question before submission.
      </p>
      <ol class="space-y-4">
        <li
          v-for="(item, i) in items"
          :key="item.question_version_id"
          class="rounded-lg border border-slate-200 p-4"
        >
          <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
            <p class="text-xs font-semibold text-brand-700">
              Position {{ i + 1 }} · Question #{{ item.content.question_id }} · Version
              {{ item.content.version_no }} (ID {{ item.question_version_id }})
            </p>
            <div v-if="writable" class="flex gap-2">
              <button
                type="button"
                class="secondary !p-2"
                :aria-label="`Move question ${i + 1} up`"
                :disabled="busy || i === 0"
                @click="move(i, -1)"
              >
                ↑</button
              ><button
                type="button"
                class="secondary !p-2"
                :aria-label="`Move question ${i + 1} down`"
                :disabled="busy || i === items.length - 1"
                @click="move(i, 1)"
              >
                ↓</button
              ><button type="button" class="secondary !p-2" :disabled="busy" @click="remove(i)">
                Remove question {{ i + 1 }}
              </button>
            </div>
          </div>
          <p class="whitespace-pre-wrap break-words text-sm">{{ item.content.prompt }}</p>
          <div class="mt-3 flex flex-wrap items-end gap-3">
            <div class="max-w-48">
              <label :for="`paper-mark-${i}`">Maximum mark</label
              ><input
                :id="`paper-mark-${i}`"
                v-model="item.max_mark"
                inputmode="decimal"
                :disabled="!writable || busy"
                @input="emit('dirty', true)"
              />
            </div>
            <button
              type="button"
              class="secondary"
              @click="
                expanded = expanded === item.question_version_id ? null : item.question_version_id
              "
            >
              {{ expanded === item.question_version_id ? 'Hide content' : 'View full content' }}
            </button>
          </div>
          <QuestionVersionView
            v-if="expanded === item.question_version_id"
            class="mt-4"
            :version="item.content"
            :with-keys="false"
          />
        </li>
      </ol>
      <button v-if="writable" class="primary mt-5" :disabled="busy || !items.length" @click="save">
        {{ busy ? 'Saving paper…' : 'Save paper composition' }}
      </button>
    </section>
    <section v-if="writable" class="panel">
      <h2 class="mb-3 text-xl font-semibold">Add from the course question bank</h2>
      <p class="muted mb-5">
        Only active questions from course #{{ revision.context.course_id }} and your own bank scope
        are listed. Select a version and mark before adding.
      </p>
      <p v-if="bankLoading" role="status" class="muted">Loading course questions…</p>
      <p v-if="bankError" role="alert" class="text-sm text-red-700">
        {{ bankError }} <button class="underline" @click="loadBank(bankPage)">Retry bank</button>
      </p>
      <div class="space-y-2">
        <button
          v-for="q in bank"
          :key="q.id"
          type="button"
          class="block w-full rounded-lg border p-3 text-left text-sm hover:border-brand-700"
          :class="questionId === q.id ? 'border-brand-700 bg-brand-50' : 'border-slate-200'"
          :disabled="busy || previewBusy"
          @click="chooseQuestion(q.id)"
        >
          <span class="font-semibold">Question #{{ q.id }} · Latest v{{ q.latest_version_no }}</span
          ><span class="mt-1 block truncate">{{ q.latest_prompt }}</span>
        </button>
        <p v-if="!bank.length && !bankLoading && !bankError" class="muted">
          No active questions available in this course and scope.
        </p>
      </div>
      <nav aria-label="Course bank pagination" class="my-4 flex items-center gap-3">
        <button
          class="secondary"
          :disabled="bankLoading || bankPage <= 1"
          @click="loadBank(bankPage - 1)"
        >
          Previous bank page</button
        ><span class="text-xs">{{ bankPage }} / {{ bankLast }}</span
        ><button
          class="secondary"
          :disabled="bankLoading || bankPage >= bankLast"
          @click="loadBank(bankPage + 1)"
        >
          Next bank page
        </button>
      </nav>
      <div v-if="questionId" class="mt-4 space-y-4 border-t border-slate-200 pt-5">
        <div>
          <label for="paper-bank-version">Question version</label
          ><select
            id="paper-bank-version"
            v-model="versionId"
            :disabled="previewBusy || busy"
            @change="loadPreview"
          >
            <option v-for="v in versions" :key="v.id" :value="v.id">
              Version {{ v.version_no }} · ID {{ v.id }}
            </option>
          </select>
        </div>
        <p v-if="previewBusy" role="status" class="muted">Loading exact content…</p>
        <p v-if="previewError" role="alert" class="text-sm text-red-700">{{ previewError }}</p>
        <QuestionVersionView v-if="preview" :version="preview" :with-keys="false" />
        <div>
          <label for="paper-bank-mark">Mark for this question</label
          ><input
            id="paper-bank-mark"
            v-model="mark"
            inputmode="decimal"
            placeholder="Approved positive mark"
            :disabled="busy"
          />
        </div>
        <button
          class="secondary"
          :disabled="busy || !preview || previewBusy || !mark || items.length >= 300"
          @click="add"
        >
          Add selected version
        </button>
      </div>
    </section></DataState
  >
</template>
