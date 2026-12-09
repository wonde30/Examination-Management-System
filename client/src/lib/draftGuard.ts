import { ref, onMounted, onBeforeUnmount } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { useAuth } from '../stores/auth'
import { securityRedirect } from './access'

/**
 * draftGuard — prevents navigation away from unsaved grading/workflow work.
 *
 * Returns:
 *   discard()     — synchronous guard. Returns true immediately if nothing is dirty.
 *                   If dirty, sets pendingLeave=true (shows inline confirm) and returns false.
 *                   Call @confirm="confirmLeave()" @cancel="cancelLeave()" on the ConfirmDialog.
 *   pendingLeave  — reactive ref; true when the user tried to navigate away with unsaved work
 *   confirmLeave  — call when user confirms discard; proceeds with the blocked navigation
 *   cancelLeave   — call when user cancels; clears the pending state
 */
export function draftGuard(dirty: () => boolean, busy: () => boolean) {
  const auth = useAuth()
  const pendingLeave = ref(false)

  let resolveLeave: ((ok: boolean) => void) | null = null

  // browser unload (tab close / hard navigation)
  const unload = (e: BeforeUnloadEvent) => {
    if (dirty() || busy()) {
      e.preventDefault()
      e.returnValue = ''
    }
  }

  // in-app route-leave: use inline dialog instead of window.confirm
  onBeforeRouteLeave((to) => {
    const security = securityRedirect(to, auth.user)
    if (security) return security
    if (busy()) return false
    if (!dirty()) return true
    pendingLeave.value = true
    return new Promise<boolean>((resolve) => {
      resolveLeave = resolve
    })
  })

  /**
   * Synchronous guard for in-page action buttons (reload, select, etc.).
   * If dirty, shows the confirm panel and returns false (caller aborts the action).
   * The ConfirmDialog's @confirm should call confirmLeave() and then re-invoke the action.
   */
  function discard(): boolean {
    if (!dirty()) return true
    pendingLeave.value = true
    return false
  }

  function confirmLeave() {
    pendingLeave.value = false
    if (resolveLeave) {
      resolveLeave(true)
      resolveLeave = null
    }
  }

  function cancelLeave() {
    pendingLeave.value = false
    if (resolveLeave) {
      resolveLeave(false)
      resolveLeave = null
    }
  }

  onMounted(() => window.addEventListener('beforeunload', unload))
  onBeforeUnmount(() => window.removeEventListener('beforeunload', unload))

  return { discard, pendingLeave, confirmLeave, cancelLeave }
}
