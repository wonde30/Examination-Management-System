<script setup lang="ts">
/**
 * ConfirmDialog — inline accessible confirmation panel.
 *
 * Use this instead of window.confirm() for in-app confirmations. Renders an
 * amber-bordered panel with a clear message, Cancel and Confirm buttons, and
 * proper ARIA roles.
 * Focus moves to the heading on open and returns to the control that opened the
 * panel when it closes. Escape closes without confirming.
 *
 * Usage:
 *   <ConfirmDialog
 *     v-if="pendingDiscard"
 *     title="Discard unsaved changes?"
 *     message="You have unsaved edits. They will be lost if you proceed."
 *     confirm-label="Discard changes"
 *     :busy="saving"
 *     @confirm="doDiscard"
 *     @cancel="pendingDiscard = false"
 *   />
 */
import { onMounted, onBeforeUnmount, ref } from 'vue'

const props = withDefaults(defineProps<{
  title: string
  message?: string
  confirmLabel?: string
  cancelLabel?: string
  danger?: boolean
  busy?: boolean
  confirmDisabled?: boolean
}>(), {
  message: '',
  confirmLabel: 'Confirm',
  cancelLabel: 'Cancel',
  danger: false,
  busy: false,
  confirmDisabled: false,
})

const emit = defineEmits<{
  confirm: []
  cancel: []
}>()

const heading = ref<HTMLElement | null>(null)
const returnFocus = ref<HTMLElement | null>(null)

function handleKey(e: KeyboardEvent) {
  if (e.key === 'Escape' && !props.busy) emit('cancel')
}

onMounted(() => {
  returnFocus.value = document.activeElement instanceof HTMLElement ? document.activeElement : null
  heading.value?.focus()
  window.addEventListener('keydown', handleKey)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleKey)
  if (returnFocus.value?.isConnected) returnFocus.value.focus()
})
</script>

<template>
  <div
    role="alertdialog"
    :aria-labelledby="`confirm-title-${$.uid}`"
    :aria-describedby="message ? `confirm-desc-${$.uid}` : undefined"
    class="mt-5 rounded-xl border border-amber-300 bg-amber-50 p-5"
  >
    <h3
      :id="`confirm-title-${$.uid}`"
      ref="heading"
      tabindex="-1"
      class="text-base font-semibold text-amber-900"
    >
      {{ title }}
    </h3>
    <p v-if="message" :id="`confirm-desc-${$.uid}`" class="mt-2 text-sm text-amber-800">
      {{ message }}
    </p>
    <div class="mt-4 flex flex-wrap gap-3">
      <button class="secondary" :disabled="busy" @click="emit('cancel')">
        {{ cancelLabel }}
      </button>
      <button
        :class="danger ? 'danger' : 'primary'"
        :disabled="busy || confirmDisabled"
        @click="emit('confirm')"
      >
        {{ busy ? 'Please wait…' : confirmLabel }}
      </button>
    </div>
    <p class="mt-3 text-xs text-amber-700">Press Escape to cancel.</p>
  </div>
</template>
