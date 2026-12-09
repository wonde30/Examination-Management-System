import { beforeEach, describe, it, expect, vi } from 'vitest'
import { setActivePinia, createPinia } from 'pinia'
import { useAuth } from './auth'
import { api, transport } from '../lib/http'
beforeEach(() => setActivePinia(createPinia()))
describe('cookie authentication lifecycle', () => {
  it('does not restore a cleared identity from a delayed refresh', async () => {
    let resolve!: (value: unknown) => void
    vi.spyOn(api, 'get').mockImplementationOnce(() => new Promise((r) => (resolve = r)))
    const a = useAuth()
    const refreshing = a.refresh()
    a.clear()
    resolve({ data: { data: { id: 1, name: 'Old session', roles: [], permissions: [] } } })
    await refreshing
    expect(a.user).toBeNull()
  })
  it('does not clear a new login from a delayed anonymous refresh', async () => {
    let reject!: (reason: unknown) => void
    vi.spyOn(api, 'get').mockImplementationOnce(() => new Promise((_, r) => (reject = r)))
    vi.spyOn(transport, 'get').mockResolvedValue({ data: null })
    vi.spyOn(api, 'post').mockResolvedValue({
      data: { data: { id: 2, name: 'New session', roles: [], permissions: [] } },
    })
    const a = useAuth()
    const refreshing = a.refresh()
    await a.login('new@example.test', 'synthetic')
    reject({ response: { status: 401 } })
    await refreshing
    expect(a.user?.id).toBe(2)
  })
  it('deduplicates simultaneous identity bootstrap requests', async () => {
    const get = vi.spyOn(api, 'get').mockResolvedValue({
      data: {
        data: { id: 1, name: 'Fixture', email: 'test@example.test', roles: [], permissions: [] },
      },
    })
    const a = useAuth()
    await Promise.all([a.ensure(), a.ensure()])
    expect(get).toHaveBeenCalledTimes(1)
    expect(a.user?.id).toBe(1)
  })
  it('requests CSRF cookie before login and never creates a token store', async () => {
    const calls: string[] = []
    vi.spyOn(transport, 'get').mockImplementation(async () => {
      calls.push('csrf')
      return { data: null }
    })
    vi.spyOn(api, 'post').mockImplementation(async () => {
      calls.push('login')
      return {
        data: {
          data: { id: 2, name: 'Fixture', email: 'test@example.test', roles: [], permissions: [] },
        },
      }
    })
    const a = useAuth()
    await a.login('test@example.test', 'synthetic')
    expect(calls).toEqual(['csrf', 'login'])
    expect(a.user?.id).toBe(2)
    expect('token' in a).toBe(false)
  })
  it('network failure is not treated as successful anonymous bootstrap', async () => {
    vi.spyOn(api, 'get').mockRejectedValue(new Error('offline'))
    const a = useAuth()
    await expect(a.ensure()).rejects.toThrow('offline')
    expect(a.ready).toBe(false)
  })
})
