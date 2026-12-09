import axios from 'axios'
import type { Envelope } from '../types'
const configured = import.meta.env.VITE_API_ORIGIN || 'http://localhost:8000'
const origin = new URL(configured)
if (
  !['http:', 'https:'].includes(origin.protocol) ||
  origin.username ||
  origin.password ||
  origin.pathname !== '/'
)
  throw new Error('VITE_API_ORIGIN must be an HTTP(S) origin without credentials or a path.')
export const transport = axios.create({
  baseURL: origin.origin,
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json' },
  timeout: 30000,
})
export const api = axios.create({
  baseURL: origin.origin + '/api/v1',
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json' },
  timeout: 30000,
})
let unauthorized: (() => void) | undefined
let forbidden: (() => void) | undefined
export function setAuthHandlers(a: () => void, b: () => void) {
  unauthorized = a
  forbidden = b
}
api.interceptors.response.use(
  (r) => r,
  (error) => {
    if (axios.isAxiosError(error)) {
      if (
        error.response?.status === 401 &&
        error.config?.url !== '/auth/login' &&
        error.config?.url !== '/auth/me'
      )
        unauthorized?.()
      if (error.response?.status === 403) forbidden?.()
    }
    return Promise.reject(error)
  },
)
export function message(error: unknown): string {
  if (axios.isAxiosError<Envelope<never>>(error)) {
    const status = error.response?.status
    if (status === 419)
      return 'Your session verification expired. Refresh the page before trying again.'
    if (status === 403) return 'Your current permissions do not allow this action.'
    if (status === 429)
      return 'Too many requests. Wait for the Retry-After interval before trying again.'
    const data = error.response?.data
    const details = Object.values(data?.errors ?? {})
      .flat()
      .join(' ')
    return details || data?.message || 'The service could not be reached. Check your connection.'
  }
  return error instanceof Error ? error.message : 'The request could not be completed.'
}

export async function exportMessage(error: unknown): Promise<string> {
  if (axios.isAxiosError(error) && error.response?.data instanceof Blob) {
    try {
      const payload = JSON.parse(await error.response.data.text()) as Envelope<never>
      return (
        Object.values(payload.errors ?? {})
          .flat()
          .join(' ') || payload.message
      )
    } catch {
      return 'The export could not be completed.'
    }
  }
  return message(error)
}
