export type Scope = 'global' | 'unit' | 'assigned' | 'self'
export interface RoleGrant {
  assignment_id: number
  code: string
  name: string
  permission_codes: string[]
  scope_mode: Scope
  unit_ids: number[]
}
export interface DirectGrant {
  id: number
  permission_id: number
  code: string
  scope_mode: Scope
  unit_ids: number[]
  expires_at?: string | null
}
export interface Identity {
  id: number
  name: string
  email: string
  roles: RoleGrant[]
  permissions: string[]
  direct_permissions?: DirectGrant[]
}
export interface Envelope<T> {
  success: boolean
  data: T
  message: string
  errors?: Record<string, string[]>
  meta: {
    request_id: string
    pagination?: { current_page: number; last_page: number; per_page: number; total: number }
  }
}
export interface Notice {
  id: number
  type: string
  subject: string
  body: string
  read_at: string | null
  created_at: string
}
export interface Announcement {
  id: number
  title: string
  body: string
  published_at: string | null
  expires_at: string | null
}
export interface Role {
  id: number
  code: string
  name: string
  permission_ids: number[]
  allowed_scope_modes: Scope[]
}
export interface Permission {
  id: number
  code: string
  description: string
}
export interface Option {
  id: number
  name?: string
  code?: string
  title?: string
  email?: string
}
