import { createApp } from 'vue'
import { createPinia } from 'pinia'
import App from './App.vue'
import { router } from './router'
import { useAuth } from './stores/auth'
import { setAuthHandlers } from './lib/http'
import { safeRedirect, routeAllowed } from './lib/access'
import './style.css'
const app = createApp(App)
app.use(createPinia())
app.use(router)
const auth = useAuth()
setAuthHandlers(
  () => {
    auth.clear()
    if (router.currentRoute.value.name !== 'login')
      void router.replace({
        name: 'login',
        query: { redirect: safeRedirect(router.currentRoute.value.fullPath) },
      })
  },
  () => {
    void auth
      .refresh()
      .then(() => {
        if (!routeAllowed(auth.can, router.currentRoute.value.meta))
          void router.replace({ name: 'forbidden' })
      })
      .catch(() => {})
  },
)
window.addEventListener('focus', () => {
  if (auth.user)
    void auth
      .refresh()
      .then(() => {
        if (!auth.user)
          void router.replace({
            name: 'login',
            query: { redirect: safeRedirect(router.currentRoute.value.fullPath) },
          })
        else if (!routeAllowed(auth.can, router.currentRoute.value.meta))
          void router.replace({ name: 'forbidden' })
      })
      .catch(() => {})
})
app.mount('#app')
