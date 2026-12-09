import { describe, it, expect, beforeEach, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'
import { routes } from './router'

// Mock the auth store
vi.mock('./stores/auth', () => ({
  useAuth: vi.fn(() => ({
    user: { id: 1, name: 'Test User' },
    can: vi.fn(() => true),
    ensure: vi.fn(() => Promise.resolve()),
  })),
}))

// Mock the academic resources
vi.mock('./academic', () => ({
  resources: [
    {
      key: 'academic-units',
      title: 'Academic units',
      group: 'academic',
      permission: 'academic_units',
    },
  ],
}))

describe('Router - Dynamic Page Titles', () => {
  let router: ReturnType<typeof createRouter>

  beforeEach(() => {
    router = createRouter({
      history: createMemoryHistory(),
      // @ts-expect-error - Route array structure is correct at runtime; TypeScript inference issue with spread routes
      routes,
    })
  })

  it('should set title metadata for authentication routes', () => {
    const loginRoute = router.getRoutes().find((r) => r.name === 'login')
    expect(loginRoute?.meta.title).toBe('Sign In')

    const forgotRoute = router.getRoutes().find((r) => r.name === 'forgot-password')
    expect(forgotRoute?.meta.title).toBe('Forgot Password')

    const resetRoute = router.getRoutes().find((r) => r.name === 'reset-password')
    expect(resetRoute?.meta.title).toBe('Reset Password')
  })

  it('should set title metadata for main workspace routes', () => {
    const dashboardRoute = router.getRoutes().find((r) => r.name === 'dashboard')
    expect(dashboardRoute?.meta.title).toBe('Dashboard')

    const auditRoute = router.getRoutes().find((r) => r.name === 'audit')
    expect(auditRoute?.meta.title).toBe('Audit History')

    const accessRoute = router.getRoutes().find((r) => r.name === 'access')
    expect(accessRoute?.meta.title).toBe('Access Management')
  })

  it('should set title metadata for examination routes', () => {
    const examinationsRoute = router.getRoutes().find((r) => r.name === 'examinations')
    expect(examinationsRoute?.meta.title).toBe('Examinations')

    const createRoute = router.getRoutes().find((r) => r.name === 'examination-create')
    expect(createRoute?.meta.title).toBe('Create Examination')

    const detailRoute = router.getRoutes().find((r) => r.name === 'examination-detail')
    expect(detailRoute?.meta.title).toBe('Examination Detail')

    const configRoute = router.getRoutes().find((r) => r.name === 'examination-configuration')
    expect(configRoute?.meta.title).toBe('Examination Configuration')
  })

  it('should set title metadata for grading routes', () => {
    const gradingRoute = router.getRoutes().find((r) => r.name === 'grading')
    expect(gradingRoute?.meta.title).toBe('Grading Workspace')

    const scriptRoute = router.getRoutes().find((r) => r.name === 'grading-script')
    expect(scriptRoute?.meta.title).toBe('Grading Script')

    const resultsRoute = router.getRoutes().find((r) => r.name === 'results')
    expect(resultsRoute?.meta.title).toBe('Result Workspace')
  })

  it('should set title metadata for student routes', () => {
    const resultsRoute = router.getRoutes().find((r) => r.name === 'student-results')
    expect(resultsRoute?.meta.title).toBe('My Published Results')

    const examsRoute = router.getRoutes().find((r) => r.name === 'student-examinations')
    expect(examsRoute?.meta.title).toBe('My Examinations')

    const attemptsRoute = router.getRoutes().find((r) => r.name === 'student-attempts')
    expect(attemptsRoute?.meta.title).toBe('My Attempt History')
  })

  it('should set title metadata for monitoring routes', () => {
    const monitoringRoute = router.getRoutes().find((r) => r.name === 'monitoring')
    expect(monitoringRoute?.meta.title).toBe('Attempt Monitoring')

    const examRoute = router.getRoutes().find((r) => r.name === 'monitoring-examination')
    expect(examRoute?.meta.title).toBe('Monitoring Detail')

    const attemptRoute = router.getRoutes().find((r) => r.name === 'monitoring-attempt')
    expect(attemptRoute?.meta.title).toBe('Attempt Detail')
  })

  it('should set title metadata for academic hub routes', () => {
    const academicRoute = router.getRoutes().find((r) => r.name === 'academic')
    expect(academicRoute?.meta.title).toBe('Academic Administration')

    const profilesRoute = router.getRoutes().find((r) => r.name === 'profiles')
    expect(profilesRoute?.meta.title).toBe('Accounts & Profiles')

    const enrollmentsRoute = router.getRoutes().find((r) => r.name === 'enrollments')
    expect(enrollmentsRoute?.meta.title).toBe('Admissions & Enrollments')
  })

  it('should set title metadata for academic resource routes', () => {
    const resourceRoute = router.getRoutes().find((r) => r.name === 'academic-academic-units')
    expect(resourceRoute?.meta.title).toBe('Academic units')
  })

  it('should set title metadata for utility routes', () => {
    const accountsRoute = router.getRoutes().find((r) => r.name === 'accounts')
    expect(accountsRoute?.meta.title).toBe('User Accounts')

    const questionsRoute = router.getRoutes().find((r) => r.name === 'questions')
    expect(questionsRoute?.meta.title).toBe('Question Bank')

    const notificationsRoute = router.getRoutes().find((r) => r.name === 'notifications')
    expect(notificationsRoute?.meta.title).toBe('Notifications')

    const reportsRoute = router.getRoutes().find((r) => r.name === 'reports')
    expect(reportsRoute?.meta.title).toBe('Reports & Exports')

    const backupsRoute = router.getRoutes().find((r) => r.name === 'backups')
    expect(backupsRoute?.meta.title).toBe('Recovery Records')
  })

  it('should set title metadata for error routes', () => {
    const forbiddenRoute = router.getRoutes().find((r) => r.name === 'forbidden')
    expect(forbiddenRoute?.meta.title).toBe('Access Restricted')

    const connectionRoute = router.getRoutes().find((r) => r.name === 'connection')
    expect(connectionRoute?.meta.title).toBe('Connection Error')

    const notFoundRoute = router.getRoutes().find((r) => r.name === 'not-found')
    expect(notFoundRoute?.meta.title).toBe('Page Not Found')
  })
})
