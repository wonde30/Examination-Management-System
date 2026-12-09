import type { Identity, Scope } from '../types'
export function can(user: Identity | null, permission: string, scope?: Scope): boolean {
  if (!user) return false
  if (!scope) return user.permissions.includes(permission)
  return (
    user.roles.some((r) => r.scope_mode === scope && r.permission_codes.includes(permission)) ||
    (user.direct_permissions ?? []).some((g) => g.scope_mode === scope && g.code === permission)
  )
}
export function safeRedirect(value: unknown): string {
  if (typeof value !== 'string' || !value.startsWith('/') || value.startsWith('//')) return '/'
  let decoded = value
  try {
    for (let n = 0; n < 3; n++) {
      const next = decodeURIComponent(decoded)
      if (next === decoded) break
      decoded = next
    }
  } catch {
    return '/'
  }
  if (
    !decoded.startsWith('/') ||
    decoded.startsWith('//') ||
    decoded.includes('\\') ||
    Array.from(decoded).some((c) => c.charCodeAt(0) <= 32)
  )
    return '/'
  const url = new URL(value, 'https://workspace.invalid')
  return url.origin === 'https://workspace.invalid' &&
    !['/login', '/forbidden', '/connection'].includes(url.pathname)
    ? url.pathname + url.search + url.hash
    : '/'
}

export function routeAllowed(
  check: (permission: string, scope?: Scope) => boolean,
  meta: { permissions?: unknown; all?: unknown; global?: unknown; scope?: unknown },
): boolean {
  if (meta.permissions === undefined) return true
  if (
    !Array.isArray(meta.permissions) ||
    !meta.permissions.length ||
    meta.permissions.some((p) => typeof p !== 'string')
  )
    return false
  const scope = meta.global ? 'global' : meta.scope === 'self' ? 'self' : undefined
  return meta.all
    ? meta.permissions.every((p) => check(p, scope))
    : meta.permissions.some((p) => check(p, scope))
}

export function securityRedirect(to: { name?: unknown }, user: Identity | null): boolean {
  return to.name === 'forbidden' || (to.name === 'login' && !user)
}

export function landingName(
  check: (permission: string, scope?: Scope) => boolean,
  entries: readonly { name: string; permission: readonly string[]; scope?: Scope }[],
): string {
  return (
    entries.find((entry) => entry.permission.some((p) => check(p, entry.scope)))?.name ??
    'forbidden'
  )
}
