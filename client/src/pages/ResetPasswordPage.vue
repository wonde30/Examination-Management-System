<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { GraduationCap, ArrowRight, CheckCircle2, AlertCircle } from '@lucide/vue'
import { api, message } from '../lib/http'
const route = useRoute(),
  router = useRouter(),
  token = ref(''),
  email = ref(''),
  password = ref(''),
  passwordConfirmation = ref(''),
  busy = ref(false),
  error = ref(''),
  success = ref(false)
const passwordsMatch = computed(() => password.value === passwordConfirmation.value)
const passwordValid = computed(() => password.value.length >= 12)
onMounted(() => {
  token.value = (route.query.token as string) || ''
  email.value = (route.query.email as string) || ''
  if (!token.value || !email.value) {
    error.value = 'Invalid password reset link. Please request a new one.'
  }
})
async function submit() {
  if (!passwordValid.value) {
    error.value = 'Password must be at least 12 characters long.'
    return
  }
  if (!passwordsMatch.value) {
    error.value = 'Passwords do not match.'
    return
  }
  busy.value = true
  error.value = ''
  try {
    await api.post('/auth/reset-password', {
      token: token.value,
      email: email.value,
      password: password.value,
      password_confirmation: passwordConfirmation.value,
    })
    success.value = true
    setTimeout(() => router.push('/login'), 3000)
  } catch (e) {
    error.value = message(e)
  } finally {
    busy.value = false
  }
}
</script>
<template>
  <main id="main" class="grid min-h-screen lg:grid-cols-2">
    <section class="hidden flex-col justify-between bg-brand-900 p-14 text-white lg:flex">
      <div class="flex items-center gap-3">
        <GraduationCap :size="36" /><span class="text-lg font-semibold">Wollo University</span>
      </div>
      <div>
        <p class="mb-5 text-sm uppercase tracking-[0.18em] text-emerald-200">
          Account security
        </p>
        <h1 tabindex="-1" class="max-w-lg text-5xl leading-tight !text-white">
          Set a new password
        </h1>
        <p class="mt-7 max-w-md text-lg leading-8 text-emerald-100/80">
          Choose a strong, unique password to secure your university account.
        </p>
      </div>
      <p class="text-sm text-emerald-100/60">Authorized university accounts only</p>
    </section>
    <section class="flex items-center justify-center px-6 py-14">
      <div class="w-full max-w-sm">
        <p class="eyebrow">Password reset</p>
        <h1 tabindex="-1">Create new password</h1>
        <p class="muted mt-3 mb-8">Enter your new password below.</p>
        <div
          v-if="success"
          role="status"
          class="mb-6 rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800"
        >
          <div class="flex items-start gap-3">
            <CheckCircle2 :size="20" class="mt-0.5 shrink-0 text-emerald-600" />
            <div>
              <p class="font-medium">Password reset successful</p>
              <p class="mt-1 text-emerald-700">
                Your password has been updated. Redirecting to sign in…
              </p>
            </div>
          </div>
        </div>
        <div
          v-if="error"
          id="reset-error"
          role="alert"
          class="mb-6 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800"
        >
          <div class="flex items-start gap-3">
            <AlertCircle :size="20" class="mt-0.5 shrink-0 text-red-600" />
            <div>{{ error }}</div>
          </div>
        </div>
        <form v-if="!success" class="space-y-5" @submit.prevent="submit">
          <div>
            <label for="email">Email address</label
            ><input
              id="email"
              v-model="email"
              type="email"
              autocomplete="username"
              required
              disabled
            />
          </div>
          <div>
            <label for="password">New password</label
            ><input
              id="password"
              v-model="password"
              type="password"
              autocomplete="new-password"
              required
              :disabled="busy"
              :aria-describedby="error ? 'reset-error' : undefined"
              placeholder="At least 12 characters"
            />
            <p class="mt-1.5 text-xs text-neutral-600">
              <span :class="passwordValid ? 'text-emerald-600' : ''">
                {{ passwordValid ? '✓' : '○' }} At least 12 characters
              </span>
            </p>
          </div>
          <div>
            <label for="password-confirmation">Confirm new password</label
            ><input
              id="password-confirmation"
              v-model="passwordConfirmation"
              type="password"
              autocomplete="new-password"
              required
              :disabled="busy"
            />
            <p
              v-if="passwordConfirmation"
              class="mt-1.5 text-xs"
              :class="passwordsMatch ? 'text-emerald-600' : 'text-red-600'"
            >
              {{ passwordsMatch ? '✓ Passwords match' : '✗ Passwords do not match' }}
            </p>
          </div>
          <button
            class="primary w-full"
            :disabled="busy || !passwordValid || !passwordsMatch || !token || !email"
          >
            {{ busy ? 'Resetting password…' : 'Reset password' }}<ArrowRight :size="17" />
          </button>
        </form>
        <p class="muted mt-7 text-xs">
          After resetting your password, all active sessions will be logged out for security.
        </p>
      </div>
    </section>
  </main>
</template>