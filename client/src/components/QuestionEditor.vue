<script setup lang="ts">
import { securityRedirect } from '../lib/access'
import { useAuth } from '../stores/auth'
import { ref, onMounted, onBeforeUnmount } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { api, message } from '../lib/http'
import {
  newDraft,
  fromVersion,
  questionNames,
  questionPayload,
  validateDraft,
  type QuestionVersion,
} from '../lib/questions'
import ConfirmDialog from './ConfirmDialog.vue'

const props = defineProps<{ categoryId: number; questionId?: number; version?: QuestionVersion }>()
const emit = defineEmits<{ saved: []; close: [] }>()
const d = ref(props.version ? fromVersion(props.version) : newDraft()),
  busy = ref(false),
  error = ref(''),
  dirty = ref(false),
  preview = ref(false),
  pendingDiscard = ref(false)
let resolveLeave: ((ok: boolean) => void) | null = null

function discard(callback?: () => void) {
  if (!dirty.value) { callback?.(); return true }
  pendingDiscard.value = true
  return false
}
function confirmDiscard() {
  pendingDiscard.value = false
  dirty.value = false
  if (resolveLeave) { resolveLeave(true); resolveLeave = null }
  emit('close')
}
function cancelDiscard() {
  pendingDiscard.value = false
  if (resolveLeave) { resolveLeave(false); resolveLeave = null }
}
function close() {
  if (!busy.value) discard(() => { dirty.value = false; emit('close') })
}
function optionRemove(i: number) {
  d.value.options.splice(i, 1)
  dirty.value = true
}
function optionAdd() {
  d.value.options.push({ body: '', is_correct: false })
  dirty.value = true
}
function rightAdd() {
  d.value.right.push('')
  dirty.value = true
}
function leftAdd() {
  d.value.left.push({ body: '', right: null })
  dirty.value = true
}
function leftRemove(i: number) {
  d.value.left.splice(i, 1)
  dirty.value = true
}
function removeRight(index: number) {
  d.value.right.splice(index, 1)
  for (const l of d.value.left) {
    if (l.right === index + 1) l.right = null
    else if (l.right && l.right > index + 1) l.right--
  }
  dirty.value = true
}
async function save() {
  if (busy.value) return
  error.value = validateDraft(d.value)
  if (error.value) return
  busy.value = true
  try {
    await api.post(
      props.questionId ? `/questions/${props.questionId}/versions` : '/questions',
      questionPayload(d.value, props.categoryId, props.version?.version_no),
    )
    dirty.value = false
    emit('saved')
  } catch (e) {
    error.value = message(e)
  } finally {
    busy.value = false
  }
}
function beforeUnload(e: BeforeUnloadEvent) {
  if (dirty.value) {
    e.preventDefault()
    e.returnValue = ''
  }
}
onMounted(() => window.addEventListener('beforeunload', beforeUnload))
onBeforeUnmount(() => window.removeEventListener('beforeunload', beforeUnload))
onBeforeRouteLeave((to) => {
  const security = securityRedirect(to, useAuth().user)
  if (security) return security
  if (busy.value) return false
  if (!dirty.value) return true
  pendingDiscard.value = true
  return new Promise<boolean>((resolve) => { resolveLeave = resolve })
})
</script>
<template>
  <section class="panel scroll-mt-24" aria-labelledby="question-editor-heading">
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
      <div>
        <p class="eyebrow">
          {{
            questionId
              ? `Question #${questionId} · based on v${version?.version_no}`
              : 'New question'
          }}
        </p>
        <h2 id="question-editor-heading" tabindex="-1" class="text-xl font-semibold">
          {{ questionId ? 'Create a new version' : 'Author question' }}
        </h2>
      </div>
      <button class="secondary" :disabled="busy" @click="close">Close editor</button>
    </div>
    <ConfirmDialog
      v-if="pendingDiscard"
      title="Discard this unsaved question?"
      message="You have unsaved question content. It will be lost if you close the editor."
      confirm-label="Discard question"
      danger
      @confirm="confirmDiscard"
      @cancel="cancelDiscard"
    />
    <p class="muted mb-5">
      Saving creates an immutable version. Questions already included in examination papers keep
      their original version.
    </p>
    <p v-if="error" role="alert" class="mb-5 rounded-lg bg-red-50 p-4 text-sm text-red-700">
      {{ error }}
    </p>
    <form @submit.prevent="save" @input="dirty = true" @change="dirty = true">
      <fieldset :disabled="busy" class="space-y-5">
        <div>
          <label for="question-type">Question type</label
          ><select id="question-type" v-model="d.type">
            <option v-for="(name, type) in questionNames" :key="type" :value="type">
              {{ name }}
            </option>
          </select>
        </div>
        <div>
          <label for="question-prompt">Question prompt *</label
          ><textarea id="question-prompt" v-model="d.prompt" required rows="5" maxlength="30000" />
        </div>
        <template v-if="d.type === 'mcq'"
          ><label class="flex items-center gap-3"
            ><input v-model="d.allow_multiple" type="checkbox" class="!w-5" />Allow multiple correct
            answers</label
          >
          <fieldset>
            <legend class="mb-3 text-sm font-semibold">Options and answer key</legend>
            <div
              v-for="(option, i) in d.options"
              :key="i"
              class="mb-3 rounded-lg border border-slate-200 p-3"
            >
              <label :for="`option-${i}`">Option {{ i + 1 }}</label
              ><textarea
                :id="`option-${i}`"
                v-model="option.body"
                required
                maxlength="10000"
                rows="2"
              />
              <div class="mt-2 flex items-center justify-between gap-3">
                <label class="!mb-0 flex items-center gap-2"
                  ><input v-model="option.is_correct" type="checkbox" class="!w-5" />Correct
                  answer</label
                ><button
                  type="button"
                  class="secondary !py-1.5"
                  :disabled="d.options.length <= 2"
                  @click="optionRemove(i)"
                >
                  Remove option {{ i + 1 }}
                </button>
              </div>
            </div>
            <button
              type="button"
              class="secondary"
              :disabled="d.options.length >= 20"
              @click="optionAdd()"
            >
              Add option
            </button>
          </fieldset></template
        >
        <div v-if="d.type === 'true_false'">
          <label for="boolean-key">Correct answer</label
          ><select id="boolean-key" v-model="d.correct_answer">
            <option :value="true">True</option>
            <option :value="false">False</option>
          </select>
        </div>
        <template v-if="d.type === 'matching'"
          ><label class="flex items-center gap-3"
            ><input v-model="d.allow_right_reuse" type="checkbox" class="!w-5" />Allow a right item
            to be reused</label
          >
          <div>
            <label for="matching-grading">Grading method</label
            ><select id="matching-grading" v-model="d.grading_method">
              <option value="manual">Manual</option>
              <option value="exact_pairs">Exact pairs</option>
              <option value="per_pair">Per pair</option>
            </select>
          </div>
          <div class="grid gap-5 md:grid-cols-2">
            <fieldset>
              <legend class="mb-3 font-semibold">Right items</legend>
              <div
                v-for="(_, i) in d.right"
                :key="i"
                class="mb-3 rounded-lg border border-slate-200 p-3"
              >
                <label :for="`right-${i}`">Right item {{ i + 1 }}</label
                ><textarea
                  :id="`right-${i}`"
                  v-model="d.right[i]"
                  required
                  maxlength="10000"
                  rows="2"
                /><button
                  type="button"
                  class="secondary mt-2 !py-1.5"
                  :disabled="d.right.length <= 2"
                  @click="removeRight(i)"
                >
                  Remove right {{ i + 1 }}
                </button>
              </div>
              <button
                type="button"
                class="secondary"
                :disabled="d.right.length >= 50"
                @click="rightAdd()"
              >
                Add right item
              </button>
            </fieldset>
            <fieldset>
              <legend class="mb-3 font-semibold">Left items and mappings</legend>
              <div
                v-for="(left, i) in d.left"
                :key="i"
                class="mb-3 rounded-lg border border-slate-200 p-3"
              >
                <label :for="`left-${i}`">Left item {{ i + 1 }}</label
                ><textarea
                  :id="`left-${i}`"
                  v-model="left.body"
                  required
                  maxlength="10000"
                  rows="2"
                /><label :for="`pair-${i}`" class="mt-2">Correct right item</label
                ><select :id="`pair-${i}`" v-model="left.right" required>
                  <option :value="null">Choose mapping</option>
                  <option v-for="(right, j) in d.right" :key="j" :value="j + 1">
                    {{ j + 1 }} — {{ right }}
                  </option></select
                ><button
                  type="button"
                  class="secondary mt-2 !py-1.5"
                  :disabled="d.left.length <= 2"
                  @click="leftRemove(i)"
                >
                  Remove left {{ i + 1 }}
                </button>
              </div>
              <button
                type="button"
                class="secondary"
                :disabled="d.left.length >= 50"
                @click="leftAdd()"
              >
                Add left item
              </button>
            </fieldset>
          </div></template
        >
        <p
          v-if="d.type === 'essay' || d.type === 'short_answer'"
          class="rounded-lg bg-slate-50 p-4 text-sm text-slate-600"
        >
          This question type is graded manually. Use the explanation for examiner guidance.
        </p>
        <div>
          <label for="question-explanation">Explanation / examiner guidance</label
          ><textarea id="question-explanation" v-model="d.explanation" maxlength="30000" rows="3" />
        </div>
        <div class="flex flex-wrap gap-3">
          <button class="primary">
            {{ busy ? 'Saving…' : questionId ? 'Save new version' : 'Save question' }}</button
          ><button type="button" class="secondary" @click="preview = !preview">
            {{ preview ? 'Hide preview' : 'Preview question' }}
          </button>
        </div>
      </fieldset>
    </form>
    <section v-if="preview" class="mt-6 rounded-lg bg-slate-50 p-5" aria-label="Question preview">
      <p class="eyebrow">{{ questionNames[d.type] }} · Preview</p>
      <p class="whitespace-pre-wrap break-words">{{ d.prompt }}</p>
      <ol v-if="d.type === 'mcq'" class="mt-3 list-inside list-decimal space-y-2">
        <li v-for="(o, i) in d.options" :key="i" class="whitespace-pre-wrap break-words">
          {{ o.body }}
        </li>
      </ol>
      <p v-if="d.type === 'true_false'" class="mt-3">○ True / ○ False</p>
      <div v-if="d.type === 'matching'" class="mt-3 grid grid-cols-2 gap-4">
        <ol class="list-inside list-decimal">
          <li v-for="(l, i) in d.left" :key="i" class="break-words">{{ l.body }}</li>
        </ol>
        <ol class="list-inside list-decimal">
          <li v-for="(r, i) in d.right" :key="i" class="break-words">{{ r }}</li>
        </ol>
      </div>
      <div
        v-if="d.type === 'short_answer' || d.type === 'essay'"
        class="mt-3 h-24 rounded-lg border border-dashed border-slate-300"
        aria-label="Student response area"
      />
    </section>
  </section>
</template>
