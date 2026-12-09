import { mount, flushPromises } from '@vue/test-utils'
import { beforeEach, describe, it, expect, vi } from 'vitest'
import ExaminationConfigurationPage from './ExaminationConfigurationPage.vue'
const { get, post } = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }))
vi.mock('../lib/http', () => ({ api: { get, post }, message: () => 'Request failed' }))
vi.mock('../stores/auth', () => ({ useAuth: () => ({ can: () => true }) }))
vi.mock('vue-router', () => ({ onBeforeRouteLeave: vi.fn() }))
beforeEach(() => {
  vi.clearAllMocks()
  get.mockImplementation((url: string) =>
    Promise.resolve({
      data: {
        data:
          url === '/grading-scales/1'
            ? {
                scale: { id: 1, code: 'QA', name: 'QA scale', version_no: 1 },
                bands: [
                  {
                    id: 91,
                    grading_scale_id: 1,
                    label: 'Synthetic',
                    lower_percent: '0.0000',
                    upper_percent: '100.0000',
                  },
                ],
              }
            : url === '/grading-scales'
              ? [{ id: 1, code: 'QA', name: 'QA scale', version_no: 1 }]
              : [],
        meta: { pagination: { last_page: 1 } },
      },
    }),
  )
  post.mockResolvedValue({ data: { data: { id: 2, version_no: 2 } } })
})
describe('Grading-scale version continuation', () => {
  it('strips stored band IDs when preparing the next immutable scale version', async () => {
    const w = mount(ExaminationConfigurationPage, { global: { stubs: { RouterLink: true } } })
    await flushPromises()
    await w
      .findAll('button')
      .find((b) => b.text() === 'Scales')!
      .trigger('click')
    await flushPromises()
    await w
      .findAll('button')
      .find((b) => b.text() === 'View scale #1')!
      .trigger('click')
    await flushPromises()
    await w
      .findAll('button')
      .find((b) => b.text() === 'Prepare next scale version')!
      .trigger('click')
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(post).toHaveBeenCalledWith('/grading-scales', {
      code: 'QA',
      name: 'QA scale',
      bands: [{ label: 'Synthetic', lower_percent: '0.0000', upper_percent: '100.0000' }],
    })
    w.unmount()
  })
})
