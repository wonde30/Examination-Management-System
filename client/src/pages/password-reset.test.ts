import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { mount } from '@vue/test-utils'
import { createRouter, createMemoryHistory } from 'vue-router'
import ForgotPasswordPage from './ForgotPasswordPage.vue'
import ResetPasswordPage from './ResetPasswordPage.vue'
import * as http from '../lib/http'

// Mock http module
vi.mock('../lib/http', () => ({
  api: {
    post: vi.fn(),
  },
  message: vi.fn((error: unknown) => {
    const err = error as { response?: { data?: { message?: string } } }
    return err?.response?.data?.message || 'An error occurred'
  }),
}))

// Mock Lucide icons to avoid rendering issues in tests
vi.mock('@lucide/vue', () => ({
  GraduationCap: { name: 'GraduationCap', template: '<div />' },
  ArrowLeft: { name: 'ArrowLeft', template: '<div />' },
  ArrowRight: { name: 'ArrowRight', template: '<div />' },
  Mail: { name: 'Mail', template: '<div />' },
  CheckCircle2: { name: 'CheckCircle2', template: '<div />' },
  AlertCircle: { name: 'AlertCircle', template: '<div />' },
}))

describe('ForgotPasswordPage', () => {
  let router: ReturnType<typeof createRouter>

  beforeEach(() => {
    router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/forgot-password', name: 'forgot-password', component: ForgotPasswordPage },
        { path: '/login', name: 'login', component: { template: '<div>Login</div>' } },
      ],
    })
    router.push('/forgot-password')
    vi.clearAllMocks()
  })

  it('renders email input and submit button', async () => {
    await router.isReady()
    const wrapper = mount(ForgotPasswordPage, {
      global: { plugins: [router] },
    })
    expect(wrapper.find('input[type="email"]').exists()).toBe(true)
    expect(wrapper.find('button.primary').exists()).toBe(true)
    expect(wrapper.text()).toContain('Forgot password')
  })

  it('submits email to backend API', async () => {
    vi.mocked(http.api.post).mockResolvedValueOnce({ data: { message: 'Email sent' } })
    
    await router.isReady()
    const wrapper = mount(ForgotPasswordPage, {
      global: { plugins: [router] },
    })

    const emailInput = wrapper.find('input[type="email"]')
    await emailInput.setValue('user@example.com')
    await wrapper.find('form').trigger('submit.prevent')

    expect(http.api.post).toHaveBeenCalledWith('/auth/forgot-password', {
      email: 'user@example.com',
    })
  })

  it('displays success message after submission', async () => {
    vi.mocked(http.api.post).mockResolvedValueOnce({ data: { message: 'Email sent' } })
    
    await router.isReady()
    const wrapper = mount(ForgotPasswordPage, {
      global: { plugins: [router] },
    })

    await wrapper.find('input[type="email"]').setValue('user@example.com')
    await wrapper.find('form').trigger('submit.prevent')
    await wrapper.vm.$nextTick()
    await new Promise(resolve => setTimeout(resolve, 0))

    expect(wrapper.text()).toContain('Check your email')
    expect(wrapper.text()).toContain('we have sent a password reset link')
  })

  it('handles rate limiting error', async () => {
    vi.mocked(http.api.post).mockRejectedValueOnce({
      response: {
        status: 429,
        data: { message: 'Too many requests' },
      },
    })
    vi.mocked(http.message).mockReturnValueOnce('Too many requests')
    
    await router.isReady()
    const wrapper = mount(ForgotPasswordPage, {
      global: { plugins: [router] },
    })

    await wrapper.find('input[type="email"]').setValue('user@example.com')
    await wrapper.find('form').trigger('submit.prevent')
    await wrapper.vm.$nextTick()
    await new Promise(resolve => setTimeout(resolve, 0))

    expect(wrapper.text()).toContain('Too many requests')
  })

  it('disables form during submission', async () => {
    let resolvePromise: ((value: { data: { message: string } }) => void) | undefined
    const promise = new Promise<{ data: { message: string } }>((resolve) => { 
      resolvePromise = resolve 
    })
    vi.mocked(http.api.post).mockReturnValueOnce(promise as never)
    
    await router.isReady()
    const wrapper = mount(ForgotPasswordPage, {
      global: { plugins: [router] },
    })

    await wrapper.find('input[type="email"]').setValue('user@example.com')
    await wrapper.find('form').trigger('submit.prevent')
    await wrapper.vm.$nextTick()

    expect(wrapper.find('input[type="email"]').attributes('disabled')).toBeDefined()
    expect(wrapper.find('button.primary').attributes('disabled')).toBeDefined()

    resolvePromise?.({ data: { message: 'Email sent' } })
    await wrapper.vm.$nextTick()
  })
})

describe('ResetPasswordPage', () => {
  let router: ReturnType<typeof createRouter>

  beforeEach(() => {
    router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/reset-password', name: 'reset-password', component: ResetPasswordPage },
        { path: '/login', name: 'login', component: { template: '<div>Login</div>' } },
      ],
    })
    router.push('/reset-password?token=test-token&email=user@example.com')
    vi.clearAllMocks()
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('renders password inputs and submit button', async () => {
    await router.isReady()
    const wrapper = mount(ResetPasswordPage, {
      global: { plugins: [router] },
    })
    await wrapper.vm.$nextTick()

    expect(wrapper.findAll('input[type="password"]')).toHaveLength(2)
    expect(wrapper.find('button.primary').exists()).toBe(true)
    expect(wrapper.text()).toContain('Create new password')
  })

  it('validates password requirements', async () => {
    await router.isReady()
    const wrapper = mount(ResetPasswordPage, {
      global: { plugins: [router] },
    })
    await wrapper.vm.$nextTick()

    const passwordInput = wrapper.findAll('input[type="password"]')[0]
    await passwordInput.setValue('short')
    await wrapper.vm.$nextTick()

    expect(wrapper.text()).toContain('At least 12 characters')
  })

  it('validates password confirmation match', async () => {
    await router.isReady()
    const wrapper = mount(ResetPasswordPage, {
      global: { plugins: [router] },
    })
    await wrapper.vm.$nextTick()

    const inputs = wrapper.findAll('input[type="password"]')
    await inputs[0].setValue('ValidPassword123!')
    await inputs[1].setValue('DifferentPassword123!')
    await wrapper.vm.$nextTick()

    expect(wrapper.text()).toContain('Passwords do not match')
  })

  it('submits reset request to backend', async () => {
    vi.mocked(http.api.post).mockResolvedValueOnce({ data: { message: 'Password reset' } })
    
    await router.isReady()
    const wrapper = mount(ResetPasswordPage, {
      global: { plugins: [router] },
    })
    await wrapper.vm.$nextTick()

    const inputs = wrapper.findAll('input[type="password"]')
    await inputs[0].setValue('NewPassword123!')
    await inputs[1].setValue('NewPassword123!')
    await wrapper.find('form').trigger('submit.prevent')

    expect(http.api.post).toHaveBeenCalledWith('/auth/reset-password', {
      token: 'test-token',
      email: 'user@example.com',
      password: 'NewPassword123!',
      password_confirmation: 'NewPassword123!',
    })
  })

  it('displays success message and schedules redirect', async () => {
    vi.mocked(http.api.post).mockResolvedValueOnce({ data: { message: 'Password reset' } })
    vi.useFakeTimers()
    
    await router.isReady()
    const wrapper = mount(ResetPasswordPage, {
      global: { plugins: [router] },
    })
    await wrapper.vm.$nextTick()

    const pushSpy = vi.spyOn(router, 'push')
    const inputs = wrapper.findAll('input[type="password"]')
    await inputs[0].setValue('NewPassword123!')
    await inputs[1].setValue('NewPassword123!')
    await wrapper.find('form').trigger('submit.prevent')
    
    // Wait for promise resolution
    await vi.runAllTimersAsync()
    await wrapper.vm.$nextTick()

    expect(wrapper.text()).toContain('Password reset successful')
    expect(wrapper.text()).toContain('Redirecting to sign in')
    
    // Verify redirect was scheduled
    expect(pushSpy).toHaveBeenCalledWith('/login')
  })

  it('handles invalid or expired token error', async () => {
    vi.mocked(http.api.post).mockRejectedValueOnce({
      response: {
        status: 422,
        data: {
          message: 'Invalid token',
          errors: { token: ['Token is invalid or expired'] },
        },
      },
    })
    vi.mocked(http.message).mockReturnValueOnce('Invalid token')
    
    await router.isReady()
    const wrapper = mount(ResetPasswordPage, {
      global: { plugins: [router] },
    })
    await wrapper.vm.$nextTick()

    const inputs = wrapper.findAll('input[type="password"]')
    await inputs[0].setValue('NewPassword123!')
    await inputs[1].setValue('NewPassword123!')
    await wrapper.find('form').trigger('submit.prevent')
    await wrapper.vm.$nextTick()
    await new Promise(resolve => setTimeout(resolve, 0))

    expect(wrapper.text()).toContain('Invalid token')
  })

  it('shows error when token is missing from URL', async () => {
    const noTokenRouter = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/reset-password', name: 'reset-password', component: ResetPasswordPage },
        { path: '/login', name: 'login', component: { template: '<div>Login</div>' } },
      ],
    })
    await noTokenRouter.push('/reset-password')
    await noTokenRouter.isReady()
    
    const wrapper = mount(ResetPasswordPage, {
      global: { plugins: [noTokenRouter] },
    })
    await wrapper.vm.$nextTick()
    await new Promise(resolve => setTimeout(resolve, 0))

    expect(wrapper.text()).toContain('Invalid password reset link')
  })
})
