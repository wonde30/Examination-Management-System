import { mount, flushPromises } from '@vue/test-utils'
import { beforeEach, describe, it, expect, vi } from 'vitest'
import QuestionEditor from './QuestionEditor.vue'
const { post } = vi.hoisted(() => ({ post: vi.fn() }))
vi.mock('../lib/http', () => ({
  api: { post },
  message: () => 'The question has a newer version. Reload before saving.',
}))
vi.mock('vue-router', () => ({ onBeforeRouteLeave: vi.fn() }))
beforeEach(() => vi.clearAllMocks())
describe('Question editor integration', () => {
  it('retains the draft on a version conflict and submits its original expected version', async () => {
    post.mockRejectedValue({ response: { status: 409 } })
    const w = mount(QuestionEditor, {
      props: {
        categoryId: 8,
        questionId: 7,
        version: {
          id: 10,
          question_id: 7,
          version_no: 2,
          type: 'essay',
          prompt: 'Original',
          created_at: '',
        },
      },
    })
    await w.get('#question-prompt').setValue('My unsaved revision')
    await w.get('form').trigger('submit')
    await flushPromises()
    expect(post).toHaveBeenCalledWith(
      '/questions/7/versions',
      expect.objectContaining({ expected_version_no: 2, prompt: 'My unsaved revision' }),
    )
    expect(w.get<HTMLTextAreaElement>('#question-prompt').element.value).toBe('My unsaved revision')
    expect(w.text()).toContain('newer version')
    expect(w.emitted('saved')).toBeUndefined()
    w.unmount()
  })
  it('escapes authored HTML in the preview', async () => {
    const w = mount(QuestionEditor, {
      props: {
        categoryId: 8,
        version: {
          id: 10,
          question_id: 7,
          version_no: 2,
          type: 'essay',
          prompt: '<img src=x onerror=alert(1)>',
          created_at: '',
        },
      },
    })
    await w
      .findAll('button')
      .find((b) => b.text() === 'Preview question')!
      .trigger('click')
    expect(w.find('img').exists()).toBe(false)
    expect(w.text()).toContain('<img src=x onerror=alert(1)>')
    w.unmount()
  })
})
