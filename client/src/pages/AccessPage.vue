<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { api, message } from '../lib/http'
import { useAuth } from '../stores/auth'
import { utcTime, expiryText } from '../lib/examinations'
import type { Envelope, Role, Permission, Option, DirectGrant, Scope } from '../types'
import DataState from '../components/DataState.vue'
const auth = useAuth(),
  loading = ref(true),
  error = ref(''),
  success = ref(''),
  actionError = ref(''),
  busy = ref(false),
  roles = ref<Role[]>([]),
  permissions = ref<Permission[]>([]),
  roleId = ref<number | null>(null),
  selected = ref<number[]>([]),
  users = ref<Option[]>([]),
  units = ref<Option[]>([]),
  userId = ref<number | null>(null),
  permissionId = ref<number | null>(null),
  mode = ref<Scope>('unit'),
  unitIds = ref<number[]>([]),
  grantExpires = ref(''),
  grants = ref<DirectGrant[]>([]),
  search = ref('')
const manager = computed(() => auth.can('access.manage', 'global'))
async function load() {
  loading.value = true
  error.value = ''
  try {
    roles.value = (await api.get<Envelope<Role[]>>('/roles')).data.data
    permissions.value = (await api.get<Envelope<Permission[]>>('/permissions')).data.data
    if (!roles.value.some((r) => r.id === roleId.value)) roleId.value = roles.value[0]?.id ?? null
    chooseRole()
    if (manager.value && auth.can('users.view', 'global')) {
      await people()
      units.value = (
        await api.get<Envelope<Option[]>>('/academic-units', { params: { per_page: 100 } })
      ).data.data
    }
  } catch (e) {
    error.value = message(e)
  } finally {
    loading.value = false
  }
}
function chooseRole() {
  selected.value = [...(roles.value.find((r) => r.id === roleId.value)?.permission_ids ?? [])]
}
async function people() {
  try {
    users.value = (
      await api.get<Envelope<Option[]>>('/users', {
        params: { search: search.value, per_page: 25 },
      })
    ).data.data
  } catch (e) {
    actionError.value = message(e)
  }
}
async function roleSave() {
  if (!roleId.value) return
  busy.value = true
  actionError.value = ''
  try {
    await api.put(`/roles/${roleId.value}/permissions`, { permission_ids: selected.value })
    success.value = 'Role permissions updated. Your own context has been refreshed.'
    await auth.refresh()
    await load()
  } catch (e) {
    actionError.value = message(e)
  } finally {
    busy.value = false
  }
}
async function directLoad() {
  if (!userId.value) return
  try {
    grants.value = (
      await api.get<Envelope<DirectGrant[]>>(`/users/${userId.value}/direct-permissions`)
    ).data.data
  } catch (e) {
    actionError.value = message(e)
  }
}
async function grant() {
  if (!userId.value || !permissionId.value) return
  busy.value = true
  actionError.value = ''
  try {
    await api.put(`/users/${userId.value}/direct-permissions/${permissionId.value}`, {
      scope_mode: mode.value,
      unit_ids: mode.value === 'unit' ? unitIds.value : [],
      ...(grantExpires.value ? { expires_at: utcTime(grantExpires.value) } : {}),
    })
    await directLoad()
    await auth.refresh()
    success.value = 'Scoped direct grant saved.'
  } catch (e) {
    actionError.value = message(e)
  } finally {
    busy.value = false
  }
}
async function revoke(g: DirectGrant) {
  if (!userId.value) return
  busy.value = true
  try {
    await api.delete(`/users/${userId.value}/direct-permissions/${g.permission_id}`)
    await directLoad()
    await auth.refresh()
    success.value = 'Direct grant removed. Any role-derived grant still applies.'
  } catch (e) {
    actionError.value = message(e)
  } finally {
    busy.value = false
  }
}
onMounted(load)
</script>
<template>
  <div class="page-heading">
    <div>
      <p class="eyebrow">Authorization workspace</p>
      <h1 tabindex="-1">Roles & direct grants</h1>
      <p class="muted mt-2">
        Server-defined capabilities, with scope kept on each individual grant.
      </p>
    </div>
  </div>
  <p v-if="success" role="status" class="banner-success mb-5">
    {{ success }}
  </p>
  <DataState :loading="loading" :error="error" @retry="load"
    ><section class="panel mb-6">
      <div class="mb-5 max-w-sm">
        <label for="role">Role</label
        ><select id="role" v-model="roleId" @change="chooseRole">
          <option v-for="r in roles" :key="r.id" :value="r.id">{{ r.name }}</option>
        </select>
      </div>
      <fieldset>
        <legend class="mb-3 text-sm font-semibold">Role capabilities</legend>
        <div class="grid max-h-96 gap-2 overflow-y-auto sm:grid-cols-2 xl:grid-cols-3">
          <label
            v-for="p in permissions"
            :key="p.id"
            class="!mb-0 flex items-center gap-3 rounded-lg border border-slate-100 p-3 text-xs"
            ><input
              v-model="selected"
              type="checkbox"
              :value="p.id"
              :disabled="!manager || busy"
              class="!w-4"
            /><span class="break-all">{{ p.code }}</span></label
          >
        </div>
      </fieldset>
      <button v-if="manager" class="primary mt-5" :disabled="busy" @click="roleSave">
        Save role capabilities
      </button>
      <p v-if="actionError" role="alert" class="banner-error mt-3">{{ actionError }}</p>
      <p class="muted mt-3 text-xs">
        Core access-manager protections are enforced by the backend. Removing a direct grant does
        not deny a capability supplied by a role.
      </p>
    </section>
    <section v-if="manager && auth.can('users.view', 'global')" class="panel">
      <h2 class="mb-5 text-lg font-semibold">Scoped direct user permissions</h2>
      <div class="mb-4 flex items-end gap-3">
        <div class="flex-1">
          <label for="user-search">Search accounts</label
          ><input id="user-search" v-model="search" type="search" />
        </div>
        <button class="secondary" @click="people">Search</button>
      </div>
      <div class="grid gap-4 md:grid-cols-2">
        <div>
          <label for="grant-user">Target account</label
          ><select id="grant-user" v-model="userId" @change="directLoad">
            <option :value="null">Select an account</option>
            <option v-for="u in users" :key="u.id" :value="u.id">
              {{ u.name }} ({{ u.email }})
            </option>
          </select>
        </div>
        <div>
          <label for="grant-cap">Capability</label
          ><select id="grant-cap" v-model="permissionId">
            <option :value="null">Select a capability</option>
            <option v-for="p in permissions" :key="p.id" :value="p.id">{{ p.code }}</option>
          </select>
        </div>
        <div>
          <label for="grant-scope">Scope mode</label
          ><select id="grant-scope" v-model="mode">
            <option value="unit">Unit and descendants</option>
            <option value="assigned">Assigned instructor offerings</option>
            <option value="self">Student self access</option>
            <option value="global">Global access</option>
          </select>
        </div>
        <div v-if="mode === 'unit'">
          <label for="grant-unit">Academic units</label
          ><select id="grant-unit" v-model="unitIds" multiple size="4">
            <option v-for="u in units" :key="u.id" :value="u.id">
              {{ u.code }} — {{ u.name }}
            </option>
          </select>
        </div>
        <div>
          <label for="grant-expires">Grant expires at (optional, EAT)</label
          ><input
            id="grant-expires"
            v-model="grantExpires"
            type="datetime-local"
            step="1"
            placeholder="Leave empty for a grant without an expiry"
          />
          <p class="muted mt-1 text-xs">
            An expired grant stops applying immediately; the server filters it on every request.
          </p>
        </div>
      </div>
      <p class="muted mt-4 text-xs">
        Self/assigned modes require the matching profile. Administrative capabilities may require
        global scope. The server validates each request.
      </p>
      <button class="primary mt-4" :disabled="busy || !userId || !permissionId" @click="grant">
        Save direct grant
      </button>
      <ul class="mt-6 divide-y divide-slate-100">
        <li
          v-for="g in grants"
          :key="g.id"
          class="flex flex-wrap items-center justify-between gap-3 py-3"
        >
          <div>
            <p class="text-sm font-semibold">{{ g.code }}</p>
            <p class="muted text-xs">
              {{ g.scope_mode }}
              <span v-if="g.unit_ids.length">· units {{ g.unit_ids.join(', ') }}</span>
              <span v-if="g.expires_at" class="ml-2 rounded bg-slate-100 px-2 py-1">{{
                expiryText(g.expires_at)
              }}</span>
            </p>
          </div>
          <button class="secondary" :disabled="busy" @click="revoke(g)">Remove direct grant</button>
        </li>
      </ul>
    </section></DataState
  >
</template>
