import { createRouter, createWebHistory } from 'vue-router'
import { useAuth } from './stores/auth'
import { safeRedirect, routeAllowed, landingName } from './lib/access'
import { resources } from './academic'

declare module 'vue-router' {
  interface RouteMeta {
    permissions?: string[]
    scope?: 'self'
    guest?: boolean
    global?: boolean
    all?: boolean
    title?: string
  }
}

export const navigation = [
  { name: 'audit', label: 'Audit history', permission: ['audit.view'] },
  {
    name: 'student-results',
    label: 'My published results',
    permission: ['student_results.view'],
    scope: 'self',
  },
  { name: 'grading', label: 'Grading workspace', permission: ['grading.view'] },
  { name: 'results', label: 'Result workspace', permission: ['results.view'] },
  {
    name: 'student-examinations',
    label: 'My examinations',
    permission: ['delivery.view'],
    scope: 'self',
  },
  {
    name: 'student-attempts',
    label: 'My attempt history',
    permission: ['delivery.view'],
    scope: 'self',
  },
  { name: 'monitoring', label: 'Attempt monitoring', permission: ['attempts.view'] },
  { name: 'dashboard', label: 'Overview', permission: ['dashboard.view'] },
  { name: 'notifications', label: 'Notifications', permission: ['notifications.view'] },
  { name: 'announcements', label: 'Announcements', permission: ['notifications.view'] },
  {
    name: 'reports',
    label: 'Reports & exports',
    permission: ['reports.view', 'reports.answers', 'reports.results'],
  },
  { name: 'access', label: 'Access management', permission: ['access.view'] },
  { name: 'backups', label: 'Recovery records', permission: ['backups.view'] },
  {
    name: 'academic',
    label: 'Academic administration',
    permission: resources.filter((r) => r.group === 'academic').map((r) => r.permission + '.view'),
  },
  {
    name: 'profiles',
    label: 'Accounts & profiles',
    permission: [
      'users.view',
      ...resources.filter((r) => r.group === 'profiles').map((r) => r.permission + '.view'),
    ],
  },
  {
    name: 'enrollments',
    label: 'Admissions & enrollments',
    permission: resources
      .filter((r) => r.group === 'enrollments')
      .map((r) => r.permission + '.view'),
  },
  { name: 'questions', label: 'Question bank', permission: ['question_bank.view'] },
  { name: 'examinations', label: 'Examinations', permission: ['examinations.view'] },
  {
    name: 'examination-configuration',
    label: 'Exam configuration',
    permission: ['exam_configuration.view'],
  },
] as const
export const routes = [
  {
    path: '/audit',
    name: 'audit',
    component: () => import('./pages/AuditPage.vue'),
    meta: { permissions: ['audit.view'], title: 'Audit History' },
  },
  {
    path: '/grading',
    name: 'grading',
    component: () => import('./pages/GradingQueuePage.vue'),
    props: { mode: 'grading' },
    meta: { permissions: ['grading.view'], title: 'Grading Workspace' },
  },
  {
    path: '/grading/attempts/:id(\\d+)',
    name: 'grading-script',
    component: () => import('./pages/GradingScriptPage.vue'),
    props: (r: { params: Record<string, unknown> }) => ({ attemptId: Number(r.params.id) }),
    meta: { permissions: ['grading.view'], title: 'Grading Script' },
  },
  {
    path: '/results',
    name: 'results',
    component: () => import('./pages/GradingQueuePage.vue'),
    props: { mode: 'results' },
    meta: { permissions: ['results.view'], title: 'Result Workspace' },
  },
  {
    path: '/results/attempts/:id(\\d+)',
    name: 'attempt-results',
    component: () => import('./pages/AttemptResultsPage.vue'),
    props: (r: { params: Record<string, unknown> }) => ({ attemptId: Number(r.params.id) }),
    meta: { permissions: ['results.view'], title: 'Attempt Results' },
  },
  {
    path: '/result-versions/:id(\\d+)',
    name: 'result-version',
    component: () => import('./pages/ResultVersionPage.vue'),
    props: (r: { params: Record<string, unknown> }) => ({ versionId: Number(r.params.id) }),
    meta: { permissions: ['results.view'], title: 'Result Version' },
  },
  {
    path: '/student/results',
    name: 'student-results',
    component: () => import('./pages/StudentResultsPage.vue'),
    meta: { permissions: ['student_results.view'], scope: 'self', title: 'My Published Results' },
  },
  {
    path: '/student/results/:id(\\d+)',
    name: 'student-result',
    component: () => import('./pages/StudentResultPage.vue'),
    props: (r: { params: Record<string, unknown> }) => ({ resultId: Number(r.params.id) }),
    meta: { permissions: ['student_results.view'], scope: 'self', title: 'My Result' },
  },

  {
    path: '/student/examinations',
    name: 'student-examinations',
    component: () => import('./pages/StudentExaminationsPage.vue'),
    meta: { permissions: ['delivery.view'], scope: 'self', title: 'My Examinations' },
  },
  {
    path: '/student/attempts',
    name: 'student-attempts',
    component: () => import('./pages/StudentAttemptsPage.vue'),
    meta: { permissions: ['delivery.view'], scope: 'self', title: 'My Attempt History' },
  },
  {
    path: '/student/attempts/:id(\\d+)',
    name: 'student-attempt',
    component: () => import('./pages/StudentAttemptPage.vue'),
    props: (r: { params: Record<string, unknown> }) => ({ attemptId: Number(r.params.id) }),
    meta: { permissions: ['delivery.view'], scope: 'self', title: 'My Attempt' },
  },
  {
    path: '/monitoring',
    name: 'monitoring',
    component: () => import('./pages/AttemptMonitoringPage.vue'),
    meta: { permissions: ['attempts.view'], title: 'Attempt Monitoring' },
  },
  {
    path: '/monitoring/examinations/:id(\\d+)',
    name: 'monitoring-examination',
    component: () => import('./pages/AttemptMonitorDetailPage.vue'),
    props: (r: { params: Record<string, unknown> }) => ({ examId: Number(r.params.id) }),
    meta: { permissions: ['attempts.view'], title: 'Monitoring Detail' },
  },
  {
    path: '/monitoring/attempts/:id(\\d+)',
    name: 'monitoring-attempt',
    component: () => import('./pages/StaffAttemptPage.vue'),
    props: (r: { params: Record<string, unknown> }) => ({ attemptId: Number(r.params.id) }),
    meta: { permissions: ['attempts.view'], title: 'Attempt Detail' },
  },
  {
    path: '/examinations',
    name: 'examinations',
    component: () => import('./pages/ExaminationsPage.vue'),
    meta: { permissions: ['examinations.view'], title: 'Examinations' },
  },
  {
    path: '/examinations/create',
    name: 'examination-create',
    component: () => import('./pages/ExaminationCreatePage.vue'),
    meta: { permissions: ['examinations.view', 'examinations.manage'], all: true, title: 'Create Examination' },
  },
  {
    path: '/examinations/:id(\\d+)',
    name: 'examination-detail',
    component: () => import('./pages/ExaminationDetailPage.vue'),
    props: (route: { params: Record<string, unknown> }) => ({ examId: Number(route.params.id) }),
    meta: { permissions: ['examinations.view'], title: 'Examination Detail' },
  },
  {
    path: '/examination-configuration',
    name: 'examination-configuration',
    component: () => import('./pages/ExaminationConfigurationPage.vue'),
    meta: { permissions: ['exam_configuration.view'], title: 'Examination Configuration' },
  },
  ...(['academic', 'profiles', 'enrollments'] as const).map((group) => ({
    path: '/' + group,
    name: group,
    component: () => import('./pages/AcademicHubPage.vue'),
    props: { group },
    meta: {
      permissions:
        group === 'profiles'
          ? [
              'users.view',
              ...resources.filter((r) => r.group === group).map((r) => r.permission + '.view'),
            ]
          : resources.filter((r) => r.group === group).map((r) => r.permission + '.view'),
      title: group === 'academic' ? 'Academic Administration' : group === 'profiles' ? 'Accounts & Profiles' : 'Admissions & Enrollments',
    },
  })),
  ...resources.map((r) => ({
    path: '/academic/' + r.key,
    name: 'academic-' + r.key,
    component: () => import('./pages/AcademicResourcePage.vue'),
    props: { resourceKey: r.key },
    meta: { permissions: [r.permission + '.view'], title: r.title },
  })),
  {
    path: '/accounts',
    name: 'accounts',
    component: () => import('./pages/AccountsPage.vue'),
    meta: { permissions: ['users.view'], global: true, title: 'User Accounts' },
  },
  {
    path: '/questions',
    name: 'questions',
    component: () => import('./pages/QuestionBankPage.vue'),
    meta: { permissions: ['question_bank.view'], title: 'Question Bank' },
  },
  {
    path: '/login',
    name: 'login',
    component: () => import('./pages/LoginPage.vue'),
    meta: { guest: true, title: 'Sign In' },
  },
  {
    path: '/forgot-password',
    name: 'forgot-password',
    component: () => import('./pages/ForgotPasswordPage.vue'),
    meta: { guest: true, title: 'Forgot Password' },
  },
  {
    path: '/reset-password',
    name: 'reset-password',
    component: () => import('./pages/ResetPasswordPage.vue'),
    meta: { guest: true, title: 'Reset Password' },
  },
  {
    path: '/',
    name: 'dashboard',
    component: () => import('./pages/DashboardPage.vue'),
    meta: { permissions: ['dashboard.view'], title: 'Dashboard' },
  },
  {
    path: '/notifications',
    name: 'notifications',
    component: () => import('./pages/NotificationsPage.vue'),
    meta: { permissions: ['notifications.view'], title: 'Notifications' },
  },
  {
    path: '/announcements',
    name: 'announcements',
    component: () => import('./pages/AnnouncementsPage.vue'),
    meta: { permissions: ['notifications.view'], title: 'Announcements' },
  },
  {
    path: '/reports',
    name: 'reports',
    component: () => import('./pages/ReportsPage.vue'),
    meta: { permissions: ['reports.view', 'reports.answers', 'reports.results'], title: 'Reports & Exports' },
  },
  {
    path: '/access',
    name: 'access',
    component: () => import('./pages/AccessPage.vue'),
    meta: { permissions: ['access.view'], title: 'Access Management' },
  },
  {
    path: '/backups',
    name: 'backups',
    component: () => import('./pages/BackupsPage.vue'),
    meta: { permissions: ['backups.view'], title: 'Recovery Records' },
  },
  {
    path: '/forbidden',
    name: 'forbidden',
    component: () => import('./pages/StatusPage.vue'),
    props: {
      code: '403',
      title: 'Access is restricted',
      body: 'Your current permissions do not allow this page.',
    },
    meta: { title: 'Access Restricted' },
  },
  {
    path: '/connection',
    name: 'connection',
    component: () => import('./pages/StatusPage.vue'),
    props: {
      code: 'Connection',
      title: 'The service is unavailable',
      body: 'Check the API connection, then retry from the navigation.',
    },
    meta: { guest: true, title: 'Connection Error' },
  },
  {
    path: '/:pathMatch(.*)*',
    name: 'not-found',
    component: () => import('./pages/StatusPage.vue'),
    props: {
      code: '404',
      title: 'Page not found',
      body: 'This address does not match a workspace page.',
    },
    meta: { title: 'Page Not Found' },
  },
]
export const router = createRouter({
  history: createWebHistory(),
  // @ts-expect-error - Route array structure is correct at runtime; TypeScript inference issue with spread routes
  routes,
  scrollBehavior: () => ({ top: 0 }),
})
router.beforeEach(async (to) => {
  const auth = useAuth()
  try {
    await auth.ensure()
  } catch {
    return { name: 'connection' }
  }
  if (to.meta.guest && auth.user) return safeRedirect(to.query.redirect)
  if (!to.meta.guest && !auth.user)
    return { name: 'login', query: { redirect: safeRedirect(to.fullPath) } }
  if (!routeAllowed(auth.can, to.meta))
    return { name: to.name === 'dashboard' ? landingName(auth.can, navigation) : 'forbidden' }
  return true
})
router.afterEach((to) => {
  const title = (to.meta.title as string | undefined) ?? 'Workspace'
  document.title = `${title} | Wollo University`
  window.requestAnimationFrame(() => document.querySelector<HTMLElement>('main h1')?.focus())
})
