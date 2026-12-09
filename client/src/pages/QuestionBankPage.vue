<script setup lang="ts">
import { securityRedirect } from '../lib/access'
import { ref, computed, onMounted, onBeforeUnmount, nextTick } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { api, message } from '../lib/http'
import { useAuth } from '../stores/auth'
import type { Envelope } from '../types'
import type { RecordRow } from '../academic'
import type { QuestionVersion } from '../lib/questions'
import DataState from '../components/DataState.vue'
import ReferencePicker from '../components/ReferencePicker.vue'
import QuestionEditor from '../components/QuestionEditor.vue'
import QuestionVersionView from '../components/QuestionVersionView.vue'
import ConfirmDialog from '../components/ConfirmDialog.vue'
interface Question extends RecordRow {
  question_category_id: number
  status: string
  latest_version_no: number
  latest_prompt: string
  capabilities: { revise: boolean; archive: boolean; keys: boolean }
}
interface Category extends RecordRow {
  course_id: number
  name: string
  parent_id: number | null
  capabilities: { update: boolean; delete: boolean }
}
interface Detail {
  question: { id: number; question_category_id: number }
  versions: { id: number; version_no: number; created_at: string }[]
}
const auth = useAuth(),
  tab = ref<'questions' | 'categories'>('questions'),
  rows = ref<Question[]>([]),
  categories = ref<Category[]>([]),
  loading = ref(true),
  error = ref(''),
  success = ref(''),
  page = ref(1),
  last = ref(1),
  total = ref(0),
  course = ref<number | null>(null),
  status = ref(''),
  busy = ref(false)
const selected = ref<Question | null>(null),
  detail = ref<Detail | null>(null),
  versionId = ref<number | null>(null),
  version = ref<QuestionVersion | null>(null),
  withKeys = ref(false),
  detailBusy = ref(false),
  detailError = ref(''),
  archiveConfirm = ref(false)
const editor = ref(false),
  editVersion = ref<QuestionVersion | undefined>(),
  editQuestion = ref<number | undefined>(),
  editCategory = ref<number | null>(null)
const categoryEdit = ref(false),
  category = ref<Category | null>(null),
  categoryName = ref(''),
  categoryCourse = ref<number | null>(null),
  categoryParent = ref<number | null>(null),
  categoryError = ref(''),
  categoryPendingDiscard = ref(false)
let generation = 0,
  detailGeneration = 0,
  resolveLeave: ((ok: boolean) => void) | null = null
const manager = computed(() => auth.can('question_bank.manage'))
async function load(next = 1) {
  const request = ++generation
  loading.value = true
  error.value = ''
  try {
    const params: Record<string, unknown> = { page: next, per_page: 20 }
    if (course.value) params.course_id = course.value
    if (status.value && tab.value === 'questions') params.status = status.value
    const r = (
      await api.get<Envelope<Question[] | Category[]>>(
        tab.value === 'questions' ? '/questions' : '/question-categories',
        { params },
      )
    ).data
    if (request !== generation) return
    if (tab.value === 'questions') rows.value = r.data as Question[]
    else categories.value = r.data as Category[]
    page.value = r.meta.pagination?.current_page ?? next
    last.value = r.meta.pagination?.last_page ?? 1
    total.value = r.meta.pagination?.total ?? r.data.length
  } catch (e) {
    if (request === generation) error.value = message(e)
  } finally {
    if (request === generation) loading.value = false
  }
}
function changeTab(value: 'questions' | 'categories') {
  tab.value = value
  selected.value = null
  detail.value = null
  version.value = null
  detailGeneration++
  void load()
}
async function read(row: Question) {
  const request = ++detailGeneration
  selected.value = row
  detail.value = null
  version.value = null
  withKeys.value = false
  detailBusy.value = true
  detailError.value = ''
  archiveConfirm.value = false
  try {
    const r = (await api.get<Envelope<Detail>>(`/questions/${row.id}`)).data.data
    if (request !== detailGeneration) return
    detail.value = r
    versionId.value = r.versions.at(-1)?.id ?? null
    await readVersion(false)
  } catch (e) {
    if (request === detailGeneration) detailError.value = message(e)
  } finally {
    if (request === detailGeneration) detailBusy.value = false
  }
  await nextTick()
  document.getElementById('question-detail')?.scrollIntoView({ block: 'start' })
}
async function readVersion(keys = false) {
  if (!selected.value || !versionId.value) return
  const request = ++detailGeneration
  detailBusy.value = true
  detailError.value = ''
  version.value = null
  withKeys.value = false
  try {
    const r = (
      await api.get<Envelope<QuestionVersion>>(
        `/questions/${selected.value.id}/versions/${versionId.value}${keys ? '/keys' : ''}`,
      )
    ).data.data
    if (request !== detailGeneration) return
    version.value = r
    withKeys.value = keys
  } catch (e) {
    if (request === detailGeneration) detailError.value = message(e)
  } finally {
    if (request === detailGeneration) detailBusy.value = false
  }
}
async function begin(revise = false) {
  if (revise) {
    if (!selected.value?.capabilities.revise || !selected.value.capabilities.keys || !detail.value)
      return
    const latest = detail.value.versions.at(-1)
    if (!latest) return
    busy.value = true
    detailError.value = ''
    try {
      const v = (
        await api.get<Envelope<QuestionVersion>>(
          `/questions/${selected.value.id}/versions/${latest.id}/keys`,
        )
      ).data.data
      editVersion.value = v
      editQuestion.value = selected.value.id
      editCategory.value = selected.value.question_category_id
      editor.value = true
    } catch (e) {
      detailError.value = message(e)
    } finally {
      busy.value = false
    }
  } else {
    editVersion.value = undefined
    editQuestion.value = undefined
    editCategory.value = null
    editor.value = true
  }
  await nextTick()
  document.getElementById('question-editor-heading')?.focus()
}
async function saved() {
  editor.value = false
  success.value = 'Question version saved.'
  selected.value = null
  detail.value = null
  version.value = null
  await load()
}
async function archive() {
  if (!selected.value || busy.value) return
  busy.value = true
  detailError.value = ''
  try {
    await api.post(`/questions/${selected.value.id}/archive`, {})
    archiveConfirm.value = false
    success.value = 'Question archived. Existing paper references are retained.'
    selected.value = null
    detail.value = null
    version.value = null
    await load(page.value)
  } catch (e) {
    detailError.value = message(e)
  } finally {
    busy.value = false
  }
}
function courseChange(value: number | null) {
  categoryCourse.value = value
  categoryParent.value = null
}
function closeDetail() {
  selected.value = null
  detailGeneration++
}
function categoryOpen(row?: Category) {
  if (categoryEdit.value) {
    categoryPendingDiscard.value = true
    return
  }
  _doCategoryOpen(row)
}
function _doCategoryOpen(row?: Category) {
  category.value = row ?? null
  categoryName.value = row?.name ?? ''
  categoryCourse.value = row?.course_id ?? null
  categoryParent.value = row?.parent_id ?? null
  categoryError.value = ''
  categoryEdit.value = true
}
function confirmCategoryDiscard() {
  categoryPendingDiscard.value = false
  categoryEdit.value = false
  if (resolveLeave) { resolveLeave(true); resolveLeave = null }
}
function cancelCategoryDiscard() {
  categoryPendingDiscard.value = false
  if (resolveLeave) { resolveLeave(false); resolveLeave = null }
}
async function categorySave() {
  if (busy.value) return
  busy.value = true
  categoryError.value = ''
  try {
    const body = {
      name: categoryName.value,
      parent_id: categoryParent.value,
      ...(!category.value ? { course_id: categoryCourse.value } : {}),
    }
    if (category.value) await api.patch(`/question-categories/${category.value.id}`, body)
    else await api.post('/question-categories', body)
    categoryEdit.value = false
    success.value = 'Category saved.'
    await load(page.value)
  } catch (e) {
    categoryError.value = message(e)
  } finally {
    busy.value = false
  }
}
function categoryClose() {
  if (!busy.value) categoryPendingDiscard.value = true
}
onBeforeRouteLeave((to) => {
  const security = securityRedirect(to, auth.user)
  if (security) return security
  if (busy.value) return false
  if (!categoryEdit.value) return true
  categoryPendingDiscard.value = true
  return new Promise<boolean>((resolve) => { resolveLeave = resolve })
})
onMounted(() => load())
onBeforeUnmount(() => {
  generation++
  detailGeneration++
})
</script>
<template>
  <div class="page-heading">
    <div>
      <p class="eyebrow">Question authoring</p>
      <h1 tabindex="-1">Question bank</h1>
      <p class="muted mt-2">
        Organize questions by course and category. Version history preserves existing examination
        papers.
      </p>
    </div>
    <div v-if="manager && !editor" class="flex flex-wrap gap-3">
      <button class="secondary" :disabled="busy || categoryEdit" @click="categoryOpen()">
        Create category</button
      ><button class="primary" :disabled="busy || categoryEdit" @click="begin()">
        Create question
      </button>
    </div>
  </div>
  <p v-if="success" role="status" class="banner-success mb-5">
    {{ success }}
  </p>
  <ConfirmDialog
    v-if="categoryPendingDiscard"
    title="Discard the open category form?"
    message="You have unsaved category changes. They will be lost if you proceed."
    confirm-label="Discard category"
    danger
    @confirm="confirmCategoryDiscard"
    @cancel="cancelCategoryDiscard"
  />
  <template v-if="editor">
    <section v-if="!editQuestion" class="panel mb-5">
      <label for="new-question-category">Question category *</label
      ><ReferencePicker
        id="new-question-category"
        source="question-categories"
        permission="question_bank.view"
        :model-value="editCategory"
        :disabled="!!editCategory"
        required
        @update:model-value="editCategory = $event"
      />
      <p class="muted mt-2">Select a category before writing the question.</p>
      <button v-if="!editCategory" class="secondary mt-4" @click="editor = false">Cancel</button>
    </section>
    <QuestionEditor
      v-if="editCategory"
      :key="editQuestion ?? 'new'"
      :category-id="editCategory"
      :question-id="editQuestion"
      :version="editVersion"
      @saved="saved"
      @close="editor = false"
    />
  </template>
  <template v-else>
    <section v-if="categoryEdit" class="panel mb-6">
      <h2 class="mb-4 text-xl font-semibold">
        {{ category ? 'Edit category' : 'Create category' }}
      </h2>
      <p v-if="categoryError" role="alert" class="mb-4 text-sm text-red-700">{{ categoryError }}</p>
      <form @submit.prevent="categorySave">
        <fieldset :disabled="busy" class="grid gap-4 md:grid-cols-2">
          <div>
            <label for="category-name">Category name *</label
            ><input id="category-name" v-model="categoryName" required maxlength="120" />
          </div>
          <div v-if="!category">
            <label for="category-course">Course *</label
            ><ReferencePicker
              id="category-course"
              source="courses"
              permission="courses.view"
              :model-value="categoryCourse"
              required
              @update:model-value="courseChange($event)"
            />
          </div>
          <div>
            <label for="category-parent">Parent category (optional)</label
            ><ReferencePicker
              id="category-parent"
              :filters="categoryCourse ? { course_id: categoryCourse } : undefined"
              source="question-categories"
              permission="question_bank.view"
              :model-value="categoryParent"
              @update:model-value="categoryParent = $event"
            />
            <p class="muted mt-1 text-xs">
              The parent must belong to the same course. Cycles are refused.
            </p>
          </div>
        </fieldset>
        <div class="mt-5 flex gap-3">
          <button class="primary" :disabled="busy || (!category && !auth.can('courses.view'))">
            Save category</button
          ><button type="button" class="secondary" :disabled="busy" @click="categoryClose">
            Close category
          </button>
        </div>
      </form>
    </section>
    <nav aria-label="Question bank sections" class="mb-5 flex gap-2">
      <button
        class="secondary"
        :class="{ '!border-brand-700 !text-brand-700': tab === 'questions' }"
        :aria-pressed="tab === 'questions'"
        :disabled="busy"
        @click="changeTab('questions')"
      >
        Questions</button
      ><button
        class="secondary"
        :class="{ '!border-brand-700 !text-brand-700': tab === 'categories' }"
        :aria-pressed="tab === 'categories'"
        :disabled="busy"
        @click="changeTab('categories')"
      >
        Categories
      </button>
    </nav>
    <form class="panel mb-5 flex flex-wrap items-end gap-4" @submit.prevent="load()">
      <div class="min-w-48 flex-1">
        <label for="bank-course">Filter by course</label>
        <ReferencePicker
          id="bank-course"
          source="courses"
          permission="courses.view"
          :model-value="course"
          @update:model-value="course = $event"
        />
      </div>
      <div v-if="tab === 'questions'">
        <label for="bank-status">Status</label
        ><select id="bank-status" v-model="status">
          <option value="">All</option>
          <option value="active">Active</option>
          <option value="archived">Archived</option>
        </select>
      </div>
      <button class="secondary" :disabled="loading">Apply filters</button>
    </form>
    <DataState
      :loading="loading"
      :error="error"
      :empty="tab === 'questions' ? !rows.length : !categories.length"
      @retry="load(page)"
    >
      <div v-if="tab === 'questions'" class="space-y-3">
        <article
          v-for="q in rows"
          :key="q.id"
          class="panel flex flex-wrap items-center justify-between gap-4"
        >
          <div class="min-w-0 flex-1">
            <p class="mb-2 text-xs font-semibold text-brand-700">
              Question #{{ q.id }} · v{{ q.latest_version_no }} · {{ q.status }}
            </p>
            <p class="line-clamp-2 whitespace-pre-wrap break-words font-medium">
              {{ q.latest_prompt ?? 'No version available' }}
            </p>
            <p class="muted mt-2 text-xs">Category #{{ q.question_category_id }}</p>
          </div>
          <button class="secondary" :disabled="busy" @click="read(q)">
            View question #{{ q.id }}
          </button>
        </article>
      </div>
      <div v-else class="grid gap-4 md:grid-cols-2">
        <article v-for="c in categories" :key="c.id" class="panel">
          <p class="eyebrow">Category #{{ c.id }}</p>
          <h2 class="break-words text-lg font-semibold">{{ c.name }}</h2>
          <p class="muted mt-2">
            Course #{{ c.course_id }} ·
            {{ c.parent_id ? `Parent #${c.parent_id}` : 'Root category' }}
          </p>
          <button
            v-if="c.capabilities.update"
            class="secondary mt-4"
            :disabled="busy"
            @click="categoryOpen(c)"
          >
            Edit category #{{ c.id }}
          </button>
        </article>
      </div>
    </DataState>
    <nav
      aria-label="Question bank pagination"
      class="my-5 flex flex-wrap items-center justify-between gap-3"
    >
      <p class="muted">{{ total }} records · Page {{ page }} of {{ last }}</p>
      <div class="flex gap-2">
        <button class="secondary" :disabled="loading || page <= 1" @click="load(page - 1)">
          Previous</button
        ><button class="secondary" :disabled="loading || page >= last" @click="load(page + 1)">
          Next
        </button>
      </div>
    </nav>
    <section v-if="selected" id="question-detail" class="panel scroll-mt-24">
      <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-xl font-semibold">Question #{{ selected.id }}</h2>
        <button class="secondary" @click="closeDetail()">Close details</button>
      </div>
      <p v-if="detailError" role="alert" class="mb-4 text-sm text-red-700">
        {{ detailError }} <button class="underline" @click="read(selected!)">Reload details</button>
      </p>
      <p v-if="detailBusy" role="status" class="muted">Loading question version…</p>
      <div v-if="detail" class="mb-5 flex flex-wrap items-end gap-3">
        <div class="min-w-44 flex-1">
          <label for="bank-version">Version history</label
          ><select
            id="bank-version"
            v-model="versionId"
            :disabled="detailBusy || busy"
            @change="readVersion(false)"
          >
            <option v-for="v in detail.versions" :key="v.id" :value="v.id">
              Version {{ v.version_no }} · {{ v.created_at }}
            </option>
          </select>
        </div>
        <button
          v-if="selected.capabilities.keys"
          class="secondary"
          :disabled="detailBusy || busy"
          @click="readVersion(!withKeys)"
        >
          {{ withKeys ? 'Hide answer keys' : 'Reveal answer keys' }}
        </button>
      </div>
      <QuestionVersionView v-if="version" :version="version" :with-keys="withKeys" />
      <div class="mt-5 flex flex-wrap gap-3">
        <button
          v-if="selected.capabilities.revise && selected.capabilities.keys"
          class="primary"
          :disabled="busy || detailBusy || !detail"
          @click="begin(true)"
        >
          Revise latest version</button
        ><button
          v-if="selected.capabilities.archive"
          class="secondary !text-red-700"
          :disabled="busy"
          @click="archiveConfirm = true"
        >
          Archive question
        </button>
      </div>
      <p v-if="selected.capabilities.revise && !selected.capabilities.keys" class="muted mt-3">
        Reading the answer key is required to prefill a complete revision. Ask your access manager
        to review key access.
      </p>
      <ConfirmDialog
        v-if="archiveConfirm"
        :title="`Archive question #${selected.id}?`"
        message="It cannot receive further revisions. Existing examination papers keep their references."
        confirm-label="Archive question"
        danger
        :busy="busy"
        @confirm="archive"
        @cancel="archiveConfirm = false"
      />
    </section>
  </template>
</template>
