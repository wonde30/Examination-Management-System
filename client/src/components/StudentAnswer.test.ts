import { mount } from '@vue/test-utils'
import { describe, it, expect } from 'vitest'
import StudentAnswer from './StudentAnswer.vue'
import type { StudentQuestion } from '../lib/delivery'
const base = {
  attempt_question_id: 7,
  position: 1,
  type: 'true_false',
  prompt: 'Plain question',
  max_mark: '5',
  save_revision: 0,
  answer: null,
} as StudentQuestion
describe('Student answer controls', () => {
  it('emits a JSON boolean false rather than a false string or empty value', async () => {
    const w = mount(StudentAnswer, { props: { question: base, modelValue: null, disabled: false } })
    await w.get('select').setValue('false')
    expect(w.emitted('update:modelValue')![0]).toEqual([false])
    w.unmount()
  })
  it('preserves exact typed whitespace and renders text without HTML execution', async () => {
    const w = mount(StudentAnswer, {
      props: {
        question: { ...base, type: 'essay' },
        modelValue: '<img src=x onerror=alert(1)>',
        disabled: false,
      },
    })
    expect(w.find('img').exists()).toBe(false)
    await w.get('textarea').setValue('  exact\ntext  ')
    expect(w.emitted('update:modelValue')![0]).toEqual(['  exact\ntext  '])
    w.unmount()
  })
  it('emits only displayed matching item IDs and permits a partial answer', async () => {
    const w = mount(StudentAnswer, {
      props: {
        question: {
          ...base,
          type: 'matching',
          left: [{ id: 10, position: 1, body: 'Left' }],
          right: [{ id: 20, position: 1, body: 'Right' }],
        },
        modelValue: [],
        disabled: false,
      },
    })
    await w.get('select').setValue('20')
    expect(w.emitted('update:modelValue')![0]).toEqual([[{ left_item_id: 10, right_item_id: 20 }]])
    w.unmount()
  })
  it('uses single-option MCQ arrays and disables controls when editing is paused', async () => {
    const w = mount(StudentAnswer, {
      props: {
        question: {
          ...base,
          type: 'mcq',
          allow_multiple: false,
          options: [
            { id: 12, position: 1, body: 'First' },
            { id: 13, position: 2, body: 'Second' },
          ],
        },
        modelValue: [12],
        disabled: false,
      },
    })
    await w.get('#answer-7-option-13').setValue(true)
    expect(w.emitted('update:modelValue')![0]).toEqual([[13]])
    await w.setProps({ disabled: true })
    expect(w.get('fieldset').attributes('disabled')).toBeDefined()
    w.unmount()
  })
})
