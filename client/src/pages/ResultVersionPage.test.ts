import { beforeEach, expect, it, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import ResultVersionPage from './ResultVersionPage.vue'
import { api } from '../lib/http'
import type { StaffResult } from '../lib/grading'
vi.mock('../lib/http', () => ({
  api: { get: vi.fn(), post: vi.fn() },
  message: () => 'Request rejected.',
}))
const guard = vi.hoisted(() => ({ dirty: false }))
vi.mock('../lib/draftGuard', async () => {
  const { ref } = await import('vue')
  const pendingLeave = ref(false)
  return {
    draftGuard: () => ({
      discard: () => {
        if (!guard.dirty) return true
        pendingLeave.value = true
        return false
      },
      pendingLeave,
      confirmLeave: () => {
        pendingLeave.value = false
      },
      cancelLeave: () => {
        pendingLeave.value = false
      },
    }),
  }
})
const detail: StaffResult = {
  id: 91,
  result_id: 4,
  attempt_id: 12,
  version_no: 1,
  status: 'in_review',
  calculated_by: 7,
  calculated_at: '2026-10-27 10:00:00',
  examination_code: 'QA',
  title: 'Assessment',
  attempt_no: 1,
  raw_score: '20.0000',
  total_possible: '50.0000',
  percentage: '40.00',
  percentage_unrounded: '40.00000000000000000000',
  weight_percent: '25.0000',
  weighted_score: '10.00',
  rounding_places: 2,
  grade_label: null,
  source_grades_current: true,
  is_latest: true,
  review_independent: true,
  publication: null,
  capabilities: {
    view_script: false,
    calculate: false,
    submit: false,
    review: true,
    publish: false,
    revoke: false,
  },
}
const setup = async (d = detail) => {
  vi.mocked(api.get).mockResolvedValueOnce({ data: { data: structuredClone(d) } })
  const w = mount(ResultVersionPage, {
    props: { versionId: 91 },
    global: { stubs: { RouterLink: { template: '<a><slot /></a>' } } },
  })
  await flushPromises()
  return w
}
beforeEach(() => {
  vi.mocked(api.get).mockReset()
  vi.mocked(api.post).mockReset()
  guard.dirty = false
})
it('hides unauthorized actions and explains independent review exclusion', async () => {
  const w = await setup({
    ...detail,
    review_independent: false,
    capabilities: { ...detail.capabilities, review: false },
  })
  expect(w.text()).toContain('different authorized reviewer')
  expect(w.findAll('button').some((b) => b.text() === 'Record independent review')).toBe(false)
  expect(api.post).not.toHaveBeenCalled()
  w.unmount()
})
it('retains the original expected status and review comments on a real conflict contract', async () => {
  const w = await setup()
  vi.mocked(api.post).mockRejectedValueOnce({ response: { status: 409 } })
  await w
    .findAll('button')
    .find((b) => b.text() === 'Record independent review')!
    .trigger('click')
  await w.get('#result-comments').setValue('Unsaved independent decision')
  await w.get('form').trigger('submit')
  await flushPromises()
  expect(api.post).toHaveBeenCalledWith('/result-versions/91/review', {
    expected_status: 'in_review',
    decision: 'approve',
    comments: 'Unsaved independent decision',
  })
  expect((w.get('#result-comments').element as HTMLTextAreaElement).value).toBe(
    'Unsaved independent decision',
  )
  await w.get('form').trigger('submit')
  expect(api.post).toHaveBeenCalledTimes(1)
  w.unmount()
})
it('requires comments for rejection before making a request', async () => {
  const w = await setup()
  await w
    .findAll('button')
    .find((b) => b.text() === 'Record independent review')!
    .trigger('click')
  await w.get('#result-decision').setValue('request_changes')
  await w.get('form').trigger('submit')
  expect(api.post).not.toHaveBeenCalled()
  expect(w.text()).toContain('Explain the rejection')
  w.unmount()
})
it('blocks a second workflow action behind the unsaved-change panel', async () => {
  const w = await setup({
    ...detail,
    capabilities: { ...detail.capabilities, publish: true },
  })
  await w
    .findAll('button')
    .find((b) => b.text() === 'Record independent review')!
    .trigger('click')
  await w.get('#result-comments').setValue('Draft decision')
  guard.dirty = true
  await w
    .findAll('button')
    .find((b) => b.text() === 'Publish approved result')!
    .trigger('click')
  expect(w.text()).toContain('Discard unsaved workflow action?')
  expect(w.get('[aria-label="Confirm result workflow action"]').text()).toContain(
    'Record independent review',
  )
  const dialog = w.get('[role="alertdialog"]')
  await dialog
    .findAll('button')
    .find((b) => b.text() === 'Cancel')!
    .trigger('click')
  expect(w.text()).not.toContain('Discard unsaved workflow action?')
  expect((w.get('#result-comments').element as HTMLTextAreaElement).value).toBe('Draft decision')
  w.unmount()
})
it('removes private review draft and result totals on a forbidden transition', async () => {
  const w = await setup()
  vi.mocked(api.post).mockRejectedValueOnce({ response: { status: 403 } })
  await w
    .findAll('button')
    .find((b) => b.text() === 'Record independent review')!
    .trigger('click')
  await w.get('#result-comments').setValue('Private review content')
  await w.get('form').trigger('submit')
  await flushPromises()
  expect(w.text()).not.toContain('Private review content')
  expect(w.find('[aria-label="Calculated result totals"]').exists()).toBe(false)
  w.unmount()
})
