import { expect, it, vi } from 'vitest'
import { createPinia } from 'pinia'
import { defineComponent, h } from 'vue'
import { createRouter, createMemoryHistory, RouterView } from 'vue-router'
import { mount, flushPromises } from '@vue/test-utils'
import { draftGuard } from './draftGuard'
import { useAuth } from '../stores/auth'
it('cannot block mandatory security navigation even with a dirty busy grading editor', async () => {
  const pinia = createPinia()
  const protectedPage = defineComponent({
    setup() {
      draftGuard(
        () => true,
        () => true,
      )
      return () => h('div', 'Private editor')
    },
  })
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/mark', component: protectedPage },
      { path: '/login', name: 'login', component: { template: '<p>Login</p>' } },
      { path: '/forbidden', name: 'forbidden', component: { template: '<p>Forbidden</p>' } },
    ],
  })
  await router.push('/mark')
  const w = mount(RouterView, { global: { plugins: [pinia, router] } })
  await flushPromises()
  useAuth(pinia).clear()
  const confirm = vi.spyOn(window, 'confirm').mockReturnValue(false)
  await router.push('/login')
  expect(router.currentRoute.value.name).toBe('login')
  expect(confirm).not.toHaveBeenCalled()
  await router.push('/mark')
  await router.push('/forbidden')
  expect(router.currentRoute.value.name).toBe('forbidden')
  w.unmount()
  confirm.mockRestore()
})
