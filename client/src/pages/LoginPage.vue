<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { GraduationCap, ArrowRight } from '@lucide/vue'
import { useAuth } from '../stores/auth'
import { message } from '../lib/http'
import { safeRedirect } from '../lib/access'
const auth = useAuth(),
  route = useRoute(),
  router = useRouter(),
  email = ref(''),
  password = ref(''),
  busy = ref(false),
  error = ref('')
async function submit() {
  busy.value = true
  error.value = ''
  try {
    await auth.login(email.value, password.value)
    await router.replace(safeRedirect(route.query.redirect))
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
          Examination services
        </p>
        <h1 tabindex="-1" class="max-w-lg text-5xl leading-tight !text-white">
          One workspace.<br />Clear responsibilities.
        </h1>
        <p class="mt-7 max-w-md text-lg leading-8 text-emerald-100/80">
          Access the academic information and actions assigned to you, with examination records
          protected throughout their lifecycle.
        </p>
      </div>
      <p class="text-sm text-emerald-100/60">Authorized university accounts only</p>
    </section>
    <section class="flex items-center justify-center px-6 py-14">
      <form class="w-full max-w-sm" @submit.prevent="submit">
        <p class="eyebrow">Welcome back</p>
        <h1 tabindex="-1">Sign in</h1>
        <p class="muted mt-3 mb-8">Use your assigned university account to continue.</p>
        <div
          v-if="error"
          id="login-error"
          role="alert"
          class="mb-6 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800"
        >
          {{ error }}
        </div>
        <div class="space-y-5">
          <div>
            <label for="email">Email address</label
            ><input
              id="email"
              v-model="email"
              type="email"
              autocomplete="username"
              required
              :disabled="busy"
              :aria-describedby="error ? 'login-error' : undefined"
            />
          </div>
          <div>
            <label for="password">Password</label
            ><input
              id="password"
              v-model="password"
              type="password"
              autocomplete="current-password"
              required
              :disabled="busy"
            />
          </div>
          <button class="primary w-full" :disabled="busy">
            {{ busy ? 'Signing in…' : 'Continue' }}<ArrowRight :size="17" />
          </button>
        </div>
        <p class="muted mt-7 text-xs">
          <router-link to="/forgot-password" class="text-brand-700 hover:underline"
            >Forgot password?</router-link
          >
          Need account access? Contact your authorized university administrator.
        </p>
      </form>
    </section>
  </main>
</template>
