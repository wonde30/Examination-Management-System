<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { api, message } from '../lib/http'
import { useAuth } from '../stores/auth'
import type { Announcement, Envelope, Option } from '../types'
import DataState from '../components/DataState.vue'
const auth = useAuth(),
  rows = ref<Announcement[]>([]),
  drafts = ref<Announcement[]>([]),
  loading = ref(true),
  error = ref(''),
  busy = ref(false),
  success = ref(''),
  actionError = ref(''),
  title = ref(''),
  body = ref(''),
  mode = ref<'global' | 'targeted'>('targeted'),
  roles = ref<number[]>([]),
  units = ref<number[]>([]),
  courses = ref<number[]>([]),
  options = ref<{ roles: Option[]; units: Option[]; offerings: Option[] }>({
    roles: [],
    units: [],
    offerings: [],
  }),
  page = ref(1),
  last = ref(1)
async function load() {
  loading.value = true
  error.value = ''
  try {
    const r = (
      await api.get<Envelope<Announcement[]>>('/announcements', { params: { page: page.value } })
    ).data
    rows.value = r.data
    last.value = r.meta.pagination?.last_page ?? 1
    if (auth.can('announcements.manage')) {
      options.value = (
        await api.get<Envelope<typeof options.value>>('/announcement-options')
      ).data.data
      drafts.value = (await api.get<Envelope<Announcement[]>>('/managed-announcements')).data.data
    }
  } catch (e) {
    error.value = message(e)
  } finally {
    loading.value = false
  }
}
async function create() {
  busy.value = true
  actionError.value = ''
  success.value = ''
  try {
    await api.post('/announcements', {
      title: title.value,
      body: body.value,
      audience_mode: mode.value,
      role_ids: mode.value === 'targeted' ? roles.value : [],
      unit_ids: mode.value === 'targeted' ? units.value : [],
      course_offering_ids: mode.value === 'targeted' ? courses.value : [],
    })
    title.value = ''
    body.value = ''
    success.value = 'Draft created. Review its audience before publishing.'
    await load()
  } catch (e) {
    actionError.value = message(e)
  } finally {
    busy.value = false
  }
}
async function publish(a: Announcement) {
  busy.value = true
  actionError.value = ''
  try {
    await api.post(`/announcements/${a.id}/publication`, {
      action: a.published_at ? 'retract' : 'publish',
    })
    success.value = 'Publication state updated.'
    await load()
  } catch (e) {
    actionError.value = message(e)
  } finally {
    busy.value = false
  }
}
onMounted(load)
function changePage(delta: number) {
  if (loading.value || busy.value) return
  page.value += delta
  void load()
}
</script>
<template>
  <div class="page-heading">
    <div>
      <p class="eyebrow">Academic communications</p>
      <h1 tabindex="-1">Announcements</h1>
      <p class="muted mt-2">Published content is evaluated against its current audience.</p>
    </div>
  </div>
  <p v-if="success" role="status" class="banner-success mb-5">
    {{ success }}
  </p>
  <DataState :loading="loading" :error="error" @retry="load"
    ><div class="grid items-start gap-6 xl:grid-cols-[1fr_360px]">
      <section>
        <div v-if="!rows.length" class="panel muted">
          No current announcements for your audience.
        </div>
        <article v-for="a in rows" :key="a.id" class="panel mb-4">
          <p class="eyebrow">Academic notice</p>
          <h2 class="text-lg font-semibold">{{ a.title }}</h2>
          <p class="mt-4 whitespace-pre-wrap text-sm leading-7 text-slate-600">{{ a.body }}</p>
        </article>
        <div v-if="last > 1" class="flex justify-between">
          <button class="secondary" :disabled="loading || busy || page <= 1" @click="changePage(-1)">Previous</button
          ><span class="muted">{{ page }} / {{ last }}</span
          ><button class="secondary" :disabled="loading || busy || page >= last" @click="changePage(1)">Next</button>
        </div>
      </section>
      <aside v-if="auth.can('announcements.manage')" class="space-y-5">
        <form class="panel space-y-4" @submit.prevent="create">
          <h2 class="font-semibold">Create announcement draft</h2>
          <div>
            <label for="notice-title">Title</label
            ><input id="notice-title" v-model="title" maxlength="255" required />
          </div>
          <div>
            <label for="notice-body">Content</label
            ><textarea id="notice-body" v-model="body" maxlength="30000" rows="4" required />
          </div>
          <div>
            <label for="notice-mode">Audience</label
            ><select id="notice-mode" v-model="mode">
              <option value="targeted">Targeted audience</option>
              <option v-if="auth.can('announcements.manage', 'global')" value="global">
                All active users
              </option>
            </select>
          </div>
          <template v-if="mode === 'targeted'"
            ><p class="muted text-xs">
              Selected dimensions are combined with AND. Within a dimension, any selected value
              matches. Leave unused dimensions empty.
            </p>
            <div>
              <label for="notice-roles">Roles (optional)</label
              ><select id="notice-roles" v-model="roles" multiple size="4">
                <option v-for="o in options.roles" :key="o.id" :value="o.id">{{ o.name }}</option>
              </select>
            </div>
            <div>
              <label for="notice-units">Units (optional)</label
              ><select id="notice-units" v-model="units" multiple size="4">
                <option v-for="o in options.units" :key="o.id" :value="o.id">
                  {{ o.code }} — {{ o.name }}
                </option>
              </select>
            </div>
            <div>
              <label for="notice-courses">Course offerings (optional)</label
              ><select id="notice-courses" v-model="courses" multiple size="4">
                <option v-for="o in options.offerings" :key="o.id" :value="o.id">
                  {{ o.name }}
                </option>
              </select>
            </div>
            <p class="muted text-xs">
              The options endpoint returns up to 200 scoped units/offerings. The API supports
              explicit validated targets for larger catalogs.
            </p></template
          ><button class="primary w-full" :disabled="busy">
            {{ busy ? 'Saving…' : 'Save draft' }}
          </button>
          <p v-if="actionError" role="alert" class="banner-error mt-3">{{ actionError }}</p>
        </form>
        <section class="panel">
          <h2 class="mb-4 font-semibold">Managed drafts & publications</h2>
          <p v-if="!drafts.length" class="muted">No managed announcements.</p>
          <div v-for="a in drafts" :key="a.id" class="border-t border-slate-100 py-3">
            <p class="text-sm font-medium">{{ a.title }}</p>
            <button class="secondary mt-2" :disabled="busy" @click="publish(a)">
              {{ a.published_at ? 'Retract' : 'Publish' }}
            </button>
          </div>
        </section>
      </aside>
    </div></DataState
  >
</template>
