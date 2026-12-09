import { defineStore } from 'pinia'
import { ref } from 'vue'
import { api, transport } from '../lib/http'
import { can as allowed } from '../lib/access'
import type { Envelope, Identity, Scope } from '../types'
export const useAuth = defineStore('auth', () => {
  const user = ref<Identity | null>(null),
    ready = ref(false)
  let flight: Promise<void> | null = null
  let generation = 0
  function clear() {
    generation++
    flight = null
    user.value = null
    ready.value = true
  }
  async function refresh() {
    if (flight) return flight
    const request = generation
    flight = (async () => {
      try {
        const identity = (await api.get<Envelope<Identity>>('/auth/me')).data.data
        if (request !== generation) return
        user.value = identity
        ready.value = true
      } catch (e) {
        if (request !== generation) return
        if ((e as { response?: { status: number } }).response?.status === 401) {
          clear()
          return
        }
        throw e
      } finally {
        if (request === generation) flight = null
      }
    })()
    return flight
  }
  async function ensure() {
    if (!ready.value) await refresh()
  }
  async function login(email: string, password: string) {
    const request = ++generation
    flight = null
    await transport.get('/sanctum/csrf-cookie')
    if (request !== generation) return
    const response = await api.post<Envelope<Identity>>('/auth/login', { email, password })
    if (request !== generation) return
    user.value = response.data.data
    ready.value = true
  }
  async function logout() {
    const request = ++generation
    flight = null
    await api.post('/auth/logout', {})
    if (request === generation) clear()
  }
  function can(permission: string, scope?: Scope) {
    return allowed(user.value, permission, scope)
  }
  return { user, ready, ensure, refresh, login, logout, clear, can }
})
