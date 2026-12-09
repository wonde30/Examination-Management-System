<script setup lang="ts">
import { securityRedirect } from '../lib/access'
import { useAuth } from '../stores/auth'
import { ref, onMounted, onBeforeUnmount } from 'vue'
import { useRouter, onBeforeRouteLeave } from 'vue-router'
import ExamSettingsForm from '../components/ExamSettingsForm.vue'
import ConfirmDialog from '../components/ConfirmDialog.vue'

const router = useRouter(),
  dirty = ref(false),
  busy = ref(false),
  pendingDiscard = ref(false)
let resolveLeave: ((ok: boolean) => void) | null = null

function unload(e: BeforeUnloadEvent) {
  if (dirty.value) {
    e.preventDefault()
    e.returnValue = ''
  }
}

onBeforeRouteLeave((to) => {
  const security = securityRedirect(to, useAuth().user)
  if (security) return security
  if (busy.value) return false
  if (!dirty.value) return true
  pendingDiscard.value = true
  return new Promise<boolean>((resolve) => { resolveLeave = resolve })
})

function confirmDiscard() {
  pendingDiscard.value = false
  dirty.value = false
  if (resolveLeave) { resolveLeave(true); resolveLeave = null }
}
function cancelDiscard() {
  pendingDiscard.value = false
  if (resolveLeave) { resolveLeave(false); resolveLeave = null }
}

onMounted(() => window.addEventListener('beforeunload', unload))
onBeforeUnmount(() => window.removeEventListener('beforeunload', unload))
function saved(id: number) {
  dirty.value = false
  void router.replace(`/examinations/${id}`)
}
</script>
<template>
  <div class="page-heading">
    <div>
      <RouterLink to="/examinations" class="mb-3 inline-block text-sm text-brand-700"
        >← Examinations</RouterLink
      >
      <h1 tabindex="-1">New examination</h1>
    </div>
  </div>
  <ConfirmDialog
    v-if="pendingDiscard"
    title="Discard the unsaved examination draft?"
    message="You have an unsaved examination draft. It will be lost if you navigate away."
    confirm-label="Discard draft"
    danger
    @confirm="confirmDiscard"
    @cancel="cancelDiscard"
  />
  <ExamSettingsForm @dirty="dirty = $event" @busy="busy = $event" @saved="saved" />
</template>
