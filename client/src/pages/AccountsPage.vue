<script setup lang="ts">
import { securityRedirect } from '../lib/access'
import { ref, onMounted, onBeforeUnmount, computed } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { api, message } from '../lib/http'
import { useAuth } from '../stores/auth'
import type { Envelope } from '../types'
import DataState from '../components/DataState.vue'
import UserRoleAssignments from '../components/UserRoleAssignments.vue'
import ConfirmDialog from '../components/ConfirmDialog.vue'
interface Account {
  id: number
  name: string
  email: string
  is_active: boolean
}
const auth = useAuth(),
  rows = ref<Account[]>([]),
  search = ref(''),
  loading = ref(true),
  error = ref(''),
  success = ref(''),
  page = ref(1),
  last = ref(1),
  total = ref(0),
  editor = ref(false),
  selected = ref<Account | null>(null),
  name = ref(''),
  email = ref(''),
  active = ref(true),
  password = ref(''),
  confirmation = ref(''),
  saveError = ref(''),
  busy = ref(false),
  dirty = ref(false),
  reset = ref(false),
  pendingDiscard = ref(false)
let generation = 0,
  pendingDiscardCallback: (() => void) | null = null,
  resolveLeave: ((ok: boolean) => void) | null = null
const manage = computed(() => auth.can('users.manage', 'global'))
async function load(next = page.value) {
  const request = ++generation
  loading.value = true
  error.value = ''
  try {
    const r = (
      await api.get<Envelope<Account[]>>('/users', {
        params: {
          page: next,
          per_page: 20,
          ...(search.value.trim() ? { search: search.value.trim() } : {}),
        },
      })
    ).data
    if (request !== generation) return
    rows.value = r.data
    page.value = next
    last.value = r.meta.pagination?.last_page ?? 1
    total.value = r.meta.pagination?.total ?? r.data.length
  } catch (e) {
    if (request === generation) error.value = message(e)
  } finally {
    if (request === generation) loading.value = false
  }
}
function toggleReset() {
  reset.value = !reset.value
  password.value = ''
  confirmation.value = ''
}
function discard(callback?: () => void) {
  if (!dirty.value) { callback?.(); return true }
  pendingDiscardCallback = callback ?? null
  pendingDiscard.value = true
  return false
}
function confirmDiscard() {
  pendingDiscard.value = false
  dirty.value = false
  const callback = pendingDiscardCallback
  pendingDiscardCallback = null
  callback?.()
  if (resolveLeave) { resolveLeave(true); resolveLeave = null }
}
function cancelDiscard() {
  pendingDiscard.value = false
  pendingDiscardCallback = null
  if (resolveLeave) { resolveLeave(false); resolveLeave = null }
}
function open(row?: Account) {
  discard(() => _open(row))
}
function _open(row?: Account) {
  selected.value = row ?? null
  name.value = row?.name ?? ''
  email.value = row?.email ?? ''
  active.value = row?.is_active ?? true
  password.value = ''
  confirmation.value = ''
  reset.value = false
  dirty.value = false
  saveError.value = ''
  editor.value = true
}
async function save() {
  if (busy.value || !manage.value) return
  busy.value = true
  saveError.value = ''
  try {
    const body = { name: name.value, email: email.value, is_active: active.value }
    if (selected.value) await api.patch(`/users/${selected.value.id}`, body)
    else
      await api.post('/users', {
        ...body,
        password: password.value,
        password_confirmation: confirmation.value,
      })
    dirty.value = false
    editor.value = false
    password.value = ''
    confirmation.value = ''
    success.value = 'Account saved. Configure its profile and role assignment explicitly.'
    await load()
  } catch (e) {
    saveError.value = message(e)
  } finally {
    busy.value = false
  }
}
async function passwordSave() {
  if (!selected.value || busy.value) return
  busy.value = true
  saveError.value = ''
  try {
    await api.put(`/users/${selected.value.id}/password`, {
      password: password.value,
      password_confirmation: confirmation.value,
    })
    password.value = ''
    confirmation.value = ''
    reset.value = false
    dirty.value = false
    success.value = 'Password reset. Existing sessions for this account are invalidated.'
  } catch (e) {
    saveError.value = message(e)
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
onMounted(() => {
  void load()
  window.addEventListener('beforeunload', beforeUnload)
})
onBeforeUnmount(() => {
  generation++
  window.removeEventListener('beforeunload', beforeUnload)
})
onBeforeRouteLeave((to) => {
  const security = securityRedirect(to, auth.user)
  if (security) return security
  if (busy.value) return false
  if (!dirty.value) return true
  pendingDiscard.value = true
  pendingDiscardCallback = null
  return new Promise<boolean>((resolve) => {
    resolveLeave = resolve
  })
})
</script>
<template>
  <div class="page-heading">
    <div>
      <RouterLink to="/profiles" class="mb-3 inline-block text-sm text-brand-700"
        >← Accounts & profiles</RouterLink
      >
      <h1 tabindex="-1">User accounts</h1>
      <p class="muted mt-2">
        Create an account, attach its academic profile, then assign the appropriate role.
      </p>
    </div>
    <button v-if="manage" class="primary" :disabled="busy" @click="open()">Create account</button>
  </div>
  <p v-if="success" role="status" class="banner-success mb-5">
    {{ success }}
  </p>
  <ConfirmDialog
    v-if="pendingDiscard"
    title="Discard unsaved account changes?"
    message="You have unsaved changes to this account. They will be lost if you proceed."
    confirm-label="Discard changes"
    danger
    @confirm="confirmDiscard"
    @cancel="cancelDiscard"
  />
  <form class="panel mb-5 flex items-end gap-3" @submit.prevent="load(1)">
    <div class="min-w-0 flex-1">
      <label for="account-search">Search accounts</label
      ><input
        id="account-search"
        v-model="search"
        type="search"
        maxlength="200"
        placeholder="Name or email"
      />
    </div>
    <button class="secondary" :disabled="loading">Search</button>
  </form>
  <DataState :loading="loading" :error="error" :empty="!rows.length" @retry="load()"
    ><section class="panel !p-0">
      <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
          <caption class="sr-only">
            User accounts
          </caption>
          <thead class="border-b bg-slate-50">
            <tr>
              <th class="p-4" scope="col">Account</th>
              <th class="p-4" scope="col">Email</th>
              <th class="p-4" scope="col">Status</th>
              <th class="p-4" scope="col">Action</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr v-for="u in rows" :key="u.id">
              <td class="p-4">
                {{ u.name }}<span class="block text-xs text-slate-500">#{{ u.id }}</span>
              </td>
              <td class="p-4">{{ u.email }}</td>
              <td class="p-4">{{ u.is_active ? 'Active' : 'Inactive' }}</td>
              <td class="p-4">
                <button class="secondary whitespace-nowrap" :disabled="busy" @click="open(u)">
                  View account #{{ u.id }}
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section></DataState
  >
  <nav
    aria-label="Account pagination"
    class="my-5 flex flex-wrap items-center justify-between gap-3"
  >
    <p class="muted">{{ total }} accounts · Page {{ page }} / {{ last }}</p>
    <div class="flex gap-2">
      <button class="secondary" :disabled="loading || page <= 1" @click="load(page - 1)">
        Previous</button
      ><button class="secondary" :disabled="loading || page >= last" @click="load(page + 1)">
        Next
      </button>
    </div>
  </nav>
  <section v-if="editor" class="panel">
    <div class="mb-5 flex items-center justify-between gap-3">
      <h2 class="text-xl font-semibold">
        {{ selected ? `Account #${selected.id}` : 'Create account' }}
      </h2>
      <button
        class="secondary"
        :disabled="busy"
        @click="discard(() => { editor = false; dirty = false })"
      >
        Close
      </button>
    </div>
    <p v-if="saveError" role="alert" class="mb-4 text-sm text-red-700">{{ saveError }}</p>
    <form @submit.prevent="save" @input="dirty = manage">
      <fieldset :disabled="busy || !manage" class="grid gap-4 md:grid-cols-2">
        <div>
          <label for="account-name">Full name</label
          ><input id="account-name" v-model="name" required maxlength="120" autocomplete="name" />
        </div>
        <div>
          <label for="account-email">Email</label
          ><input
            id="account-email"
            v-model="email"
            required
            type="email"
            maxlength="254"
            autocomplete="email"
          />
        </div>
        <label class="flex items-center gap-3"
          ><input v-model="active" type="checkbox" class="!w-5" />Active account</label
        ><template v-if="!selected"
          ><div>
            <label for="account-password">Initial password</label
            ><input
              id="account-password"
              v-model="password"
              type="password"
              required
              minlength="12"
              autocomplete="new-password"
            />
          </div>
          <div>
            <label for="account-password-confirm">Confirm password</label
            ><input
              id="account-password-confirm"
              v-model="confirmation"
              type="password"
              required
              minlength="12"
              autocomplete="new-password"
            />
          </div>
          <p class="muted text-xs">
            Use at least 12 characters with uppercase, lowercase, numbers and symbols.
          </p></template
        >
      </fieldset>
      <button v-if="manage" class="primary mt-5" :disabled="busy">
        {{ busy ? 'Saving…' : 'Save account' }}
      </button>
    </form>
    <template v-if="selected && auth.can('users.reset_password', 'global')"
      ><button class="secondary mt-5" :disabled="busy" @click="toggleReset()">
        {{ reset ? 'Cancel password reset' : 'Reset password' }}
      </button>
      <form
        v-if="reset"
        class="mt-4 rounded border border-amber-200 p-4"
        @submit.prevent="passwordSave"
        @input="dirty = true"
      >
        <p class="mb-4 text-sm">
          Resetting credentials invalidates the account’s current sessions.
        </p>
        <div class="grid gap-4 md:grid-cols-2">
          <div>
            <label for="reset-password">New password</label
            ><input
              id="reset-password"
              v-model="password"
              type="password"
              required
              minlength="12"
              autocomplete="new-password"
              :disabled="busy"
            />
          </div>
          <div>
            <label for="reset-confirmation">Confirm new password</label
            ><input
              id="reset-confirmation"
              v-model="confirmation"
              type="password"
              required
              minlength="12"
              autocomplete="new-password"
              :disabled="busy"
            />
          </div>
        </div>
        <p class="muted mt-2 text-xs">
          At least 12 characters with uppercase, lowercase, numbers and symbols.
        </p>
        <button class="primary mt-4" :disabled="busy">Confirm password reset</button>
      </form></template
    >
    <UserRoleAssignments
      v-if="selected && auth.can('access.view', 'global')"
      :key="selected.id"
      :user-id="selected.id"
    />
  </section>
</template>
