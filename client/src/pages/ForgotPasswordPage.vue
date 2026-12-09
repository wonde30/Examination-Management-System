<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { GraduationCap, ArrowLeft, Mail } from '@lucide/vue'
import { api, message } from '../lib/http'
const router = useRouter(),
  email = ref(''),
  busy = ref(false),
  error = ref(''),
  success = ref(false)
async function submit() {
  busy.value = true
  error.value = ''
  success.value = false
  try {
    await api.post('/auth/forgot-password', { email: email.value })
    success.value = true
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
          Account recovery
        </p>
        <h1 tabindex="-1" class="max-w-lg text-5xl leading-tight !text-white">
          Reset your password
        </h1>
        <p class="mt-7 max-w-md text-lg leading-8 text-emerald-100/80">
          Enter your university email address and we'll send you a secure link to reset your
          password.
        </p>
      </div>
      <p class="text-sm text-emerald-100/60">Authorized university accounts only</p>
    </section>
    <section class="flex items-center justify-center px-6 py-14">
      <div class="w-full max-w-sm">
        <p class="eyebrow">Password recovery</p>
        <h1 tabindex="-1">Forgot password</h1>
        <p class="muted mt-3 mb-8">Enter your email address to receive a password reset link.</p>
        <div
          v-if="success"
          role="status"
          class="mb-6 rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800"
        >
          <div class="flex items-start gap-3">
            <Mail :size="20" class="mt-0.5 shrink-0 text-emerald-600" />
            <div>
              <p class="font-medium">Check your email</p>
              <p class="mt-1 text-emerald-700">
                If that email address is in our system, we have sent a password reset link to it.
                Please check your inbox and spam folder.
              </p>
            </div>
          </div>
        </div>
        <div
          v-if="error"
          id="forgot-error"
          role="alert"
          class="mb-6 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800"
        >
          {{ error }}
        </div>
        <form class="space-y-5" @submit.prevent="submit">
          <div>
            <label for="email">Email address</label
            ><input
              id="email"
              v-model="email"
              type="email"
              autocomplete="username"
              required
              :disabled="busy || success"
              :aria-describedby="error ? 'forgot-error' : undefined"
              placeholder="your.email@wuni.edu.et"
            />
          </div>
          <button class="primary w-full" :disabled="busy || success">
            {{ busy ? 'Sending…' : 'Send reset link' }}
          </button>
        </form>
        <div class="mt-7 flex items-center justify-between text-sm">
          <button class="secondary inline-flex items-center gap-2" @click="router.push('/login')">
            <ArrowLeft :size="16" />Back to sign in
          </button>
        </div>
      </div>
    </section>
  </main>
</template>