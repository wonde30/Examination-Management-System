<script setup lang="ts">
import { computed, ref, onMounted, onUnmounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import {
  LayoutDashboard,
  Bell,
  Megaphone,
  FileText,
  Shield,
  Database,
  LogOut,
  Menu,
  X,
  GraduationCap,
  BookOpen,
  Users,
  UserPlus,
  Library,
  ClipboardList,
  Settings,
  ClipboardCheck,
  History,
  Activity,
  ScrollText,
  Award,
  PencilLine,
  ListChecks,
} from '@lucide/vue'
import { navigation } from './router'
import { useAuth } from './stores/auth'
import { message } from './lib/http'
const route = useRoute(),
  router = useRouter(),
  auth = useAuth(),
  open = ref(false),
  error = ref(''),
  busy = ref(false)
const mobile = ref(window.matchMedia('(max-width: 1023px)').matches)
function resize() {
  mobile.value = window.matchMedia('(max-width: 1023px)').matches
}
onMounted(() => window.addEventListener('resize', resize))
onUnmounted(() => window.removeEventListener('resize', resize))
const icons = {
  audit: ScrollText,
  'student-results': Award,
  grading: PencilLine,
  results: ListChecks,
  'student-examinations': ClipboardCheck,
  'student-attempts': History,
  monitoring: Activity,
  dashboard: LayoutDashboard,
  notifications: Bell,
  announcements: Megaphone,
  reports: FileText,
  access: Shield,
  backups: Database,
  academic: BookOpen,
  profiles: Users,
  enrollments: UserPlus,
  questions: Library,
  examinations: ClipboardList,
  'examination-configuration': Settings,
}
const menu = computed(() =>
  navigation.filter((n) =>
    n.permission.some((p) => auth.can(p, 'scope' in n ? n.scope : undefined)),
  ),
)
async function logout() {
  busy.value = true
  error.value = ''
  try {
    await auth.logout()
    await router.replace('/login')
  } catch (e) {
    error.value = message(e)
  } finally {
    busy.value = false
  }
}
</script>
<template>
  <a
    href="#main"
    class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:bg-white focus:p-3"
    >Skip to main content</a
  >
  <RouterView v-if="route.meta.guest" />
  <div v-else class="min-h-screen lg:pl-64">
    <header
      class="sticky top-0 z-20 flex h-18 items-center justify-between border-b border-slate-200 bg-white/95 px-5 backdrop-blur lg:px-8"
    >
      <button
        class="secondary lg:hidden"
        :aria-expanded="open"
        aria-controls="workspace-nav"
        aria-label="Toggle navigation"
        @click="open = !open"
      >
        <Menu :size="20" />
      </button>
      <span class="text-sm font-medium text-slate-500">Academic examination workspace</span>
      <div class="text-right">
        <p class="text-sm font-semibold">{{ auth.user?.name ?? 'Workspace' }}</p>
        <p class="text-xs text-slate-500">{{ auth.user?.roles.map((r) => r.name).join(' · ') }}</p>
      </div>
    </header>
    <button
      v-if="open"
      class="fixed inset-0 z-20 bg-black/30 lg:hidden"
      aria-label="Close navigation overlay"
      @click="open = false"
    />
    <aside
      id="workspace-nav"
      :inert="mobile && !open"
      :class="[
        open ? 'translate-x-0' : '-translate-x-full',
        'fixed inset-y-0 left-0 z-30 flex w-64 flex-col border-r border-slate-200 bg-white p-5 transition-transform motion-reduce:transition-none lg:translate-x-0',
      ]"
    >
      <div class="mb-5 flex items-center gap-3 py-2">
        <div class="rounded-xl bg-brand-700 p-2 text-white"><GraduationCap :size="26" /></div>
        <div>
          <p class="font-bold text-brand-900">Wollo University</p>
          <p class="text-xs text-slate-500">Examination services</p>
        </div>
        <button class="ml-auto lg:hidden" aria-label="Close navigation" @click="open = false">
          <X :size="18" />
        </button>
      </div>
      <p class="mb-3 px-3 text-[10px] font-bold uppercase tracking-[0.18em] text-slate-400">
        Workspace
      </p>
      <nav aria-label="Main navigation" class="min-h-0 flex-1 space-y-1 overflow-y-auto">
        <RouterLink
          v-for="item in menu"
          :key="item.name"
          :to="{ name: item.name }"
          class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50"
          active-class="!bg-brand-50 !text-brand-700"
          @click="open = false"
          ><component :is="icons[item.name]" :size="18" />{{ item.label }}</RouterLink
        >
      </nav>
      <div class="mt-auto border-t border-slate-100 pt-5">
        <p v-if="error" role="alert" class="mb-3 text-sm text-red-700">{{ error }}</p>
        <button
          v-if="auth.user"
          class="flex w-full items-center gap-3 rounded-lg p-3 text-sm font-medium text-slate-600 hover:bg-slate-50"
          :disabled="busy"
          @click="logout"
        >
          <LogOut :size="18" />{{ busy ? 'Signing out…' : 'Sign out' }}
        </button>
        <p class="mt-4 px-3 text-xs leading-5 text-slate-400">
          Permissions and data scope are verified by the server.
        </p>
      </div>
    </aside>
    <main id="main" class="mx-auto max-w-7xl px-5 py-8 md:px-8 md:py-10">
      <RouterView :key="route.fullPath" />
    </main>
  </div>
</template>
