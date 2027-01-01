import { mount, flushPromises } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import UserRoleAssignments from './UserRoleAssignments.vue'
const { get, post } = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }))
vi.mock('../lib/http', () => ({ api: { get, post }, message: () => 'Assignment failed' }))
vi.mock('../stores/auth', () => ({
  useAuth: () => ({ can: () => true, refresh: vi.fn(async () => undefined) }),
}))
const roles = [
  { id: 2, code: 'department_head', name: 'Department head', permission_ids: [], allowed_scope_modes: ['unit'] },
]
const assignments = [
  {
    id: 9,
    role_id: 2,
    role_code: 'department_head',
    scope_mode: 'unit',
    unit_ids: [3],
    expires_at: '2026-12-31T00:00:00Z',
  },
]
beforeEach(() => {
  vi.clearAllMocks()
  get.mockImplementation((url: string) =>
    url === '/roles'
      ? Promise.resolve({ data: { data: roles } })
      : Promise.resolve({ data: { data: assignments } }),
  )
})
describe('Acting role expiry wiring', () => {
  it('renders an expiry badge and sends the optional expires_at in UTC form', async () => {
    post.mockResolvedValue({ data: { data: {} } })
    const w = mount(UserRoleAssignments, {
      props: { userId: 4 },
      global: { stubs: { ReferencePicker: true } },
    })
    await flushPromises()
    expect(w.text()).toContain('expires 2026-12-31 03:00:00 EAT')
    await w.get('#account-role').setValue('2')
    await w.get('#account-role-expires').setValue('2027-03-01T10:30')
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(post).toHaveBeenCalledWith('/users/4/role-assignments', {
      role_id: 2,
      scope_mode: 'unit',
      unit_ids: [],
      expires_at: '2027-03-01T07:30:00Z',
    })
    w.unmount()
  })
  it('omits expires_at entirely when the optional field stays empty', async () => {
    post.mockResolvedValue({ data: { data: {} } })
    const w = mount(UserRoleAssignments, {
      props: { userId: 4 },
      global: { stubs: { ReferencePicker: true } },
    })
    await flushPromises()
    await w.get('#account-role').setValue('2')
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(post.mock.calls[0]![1]).not.toHaveProperty('expires_at')
    w.unmount()
  })
})
