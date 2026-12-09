import { describe, it, expect } from 'vitest'
import { can, safeRedirect } from './access'
import type { Identity } from '../types'
const user: Identity = {
  id: 1,
  name: 'Synthetic user',
  email: 'fixture@example.test',
  permissions: ['reports.view'],
  roles: [
    {
      assignment_id: 1,
      code: 'department_head',
      name: 'Head',
      permission_codes: ['reports.view'],
      scope_mode: 'unit',
      unit_ids: [3],
    },
    {
      assignment_id: 2,
      code: 'ict_support_officer',
      name: 'ICT',
      permission_codes: [],
      scope_mode: 'global',
      unit_ids: [],
    },
  ],
  direct_permissions: [],
}
describe('capability and scope stay together', () => {
  it('does not borrow global scope from an unrelated role', () => {
    expect(can(user, 'reports.view', 'unit')).toBe(true)
    expect(can(user, 'reports.view', 'global')).toBe(false)
  })
  it('accepts only the scope on the matching direct grant', () => {
    const direct = {
      ...user,
      direct_permissions: [
        {
          id: 3,
          permission_id: 4,
          code: 'reports.export',
          scope_mode: 'assigned' as const,
          unit_ids: [],
        },
      ],
    }
    expect(can(direct, 'reports.export', 'assigned')).toBe(true)
    expect(can(direct, 'reports.export', 'global')).toBe(false)
  })
  it('anonymous context never permits actions', () => expect(can(null, 'reports.view')).toBe(false))
})
describe('redirect handling', () => {
  for (const path of [
    'https://evil.test',
    '//evil.test',
    '/%2f%2fevil.test',
    '/%252f%252fevil.test',
    '/\\evil.test',
    '/login',
  ])
    it(`rejects ${path}`, () => expect(safeRedirect(path)).toBe('/'))
  it('preserves an internal report query', () =>
    expect(safeRedirect('/reports?page=2')).toBe('/reports?page=2'))
})

// Route-level all-required/global constraints also apply after permission refresh.
import { routeAllowed, securityRedirect } from './access'
describe('Route permission lifecycle', () => {
  it('requires both permissions on an all-required route', () => {
    const check = (p: string) => p === 'examinations.view'
    expect(
      routeAllowed(check, { permissions: ['examinations.view', 'examinations.manage'], all: true }),
    ).toBe(false)
    expect(routeAllowed(check, { permissions: ['examinations.view', 'examinations.manage'] })).toBe(
      true,
    )
  })
  it('preserves capability-specific global scope and fails closed on empty metadata', () => {
    const check = (p: string, scope?: string) => p === 'users.view' && scope === undefined
    expect(routeAllowed(check, { permissions: ['users.view'], global: true })).toBe(false)
    expect(routeAllowed(check, { permissions: [], all: true })).toBe(false)
  })
  it('lets mandatory security redirects clear in-memory drafts', () => {
    expect(securityRedirect({ name: 'login' }, null)).toBe(true)
    expect(securityRedirect({ name: 'forbidden' }, null)).toBe(true)
    expect(securityRedirect({ name: 'examinations' }, null)).toBe(false)
  })
})

it('requires self scope on student delivery routes instead of accepting an unrelated global grant', () => {
  const check = (permission: string, scope?: string) =>
    permission === 'delivery.view' && scope === 'global'
  expect(routeAllowed(check, { permissions: ['delivery.view'], scope: 'self' })).toBe(false)
})

import { landingName } from './access'
it('lands a monitoring-only account in its first authorized workspace instead of an unavailable dashboard', () => {
  expect(
    landingName(
      (p) => p === 'attempts.view',
      [
        { name: 'dashboard', permission: ['dashboard.view'] },
        { name: 'monitoring', permission: ['attempts.view'] },
      ],
    ),
  ).toBe('monitoring')
  expect(landingName(() => false, [{ name: 'dashboard', permission: ['dashboard.view'] }])).toBe(
    'forbidden',
  )
})
