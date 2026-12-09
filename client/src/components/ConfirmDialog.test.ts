import { afterEach, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import ConfirmDialog from './ConfirmDialog.vue'

afterEach(() => document.body.replaceChildren())

it('moves focus to the dialog heading and names it for assistive technology', () => {
  const w = mount(ConfirmDialog, { attachTo: document.body, props: { title: 'Submit this attempt?', message: 'Final.' } })
  const heading = w.find('h3')
  expect(document.activeElement).toBe(heading.element)
  const dialog = w.find('[role="alertdialog"]')
  expect(dialog.attributes('aria-labelledby')).toBe(heading.attributes('id'))
  expect(dialog.attributes('aria-describedby')).toBe(w.find('p').attributes('id'))
  w.unmount()
})

it('cancels with Escape and restores focus to the opening control', async () => {
  const trigger = document.createElement('button')
  trigger.textContent = 'Finish examination'
  document.body.appendChild(trigger)
  trigger.focus()

  const w = mount(ConfirmDialog, { attachTo: document.body, props: { title: 'Submit this attempt?' } })
  expect(document.activeElement).not.toBe(trigger)

  window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
  expect(w.emitted('cancel')).toHaveLength(1)

  w.unmount()
  expect(document.activeElement).toBe(trigger)
})

it('keeps cancel available while the confirm action is disabled', () => {
  const w = mount(ConfirmDialog, {
    props: { title: 'Submit this attempt?', confirmDisabled: true, busy: false },
  })
  const buttons = w.findAll('button')
  expect(buttons[0]!.attributes('disabled')).toBeUndefined()
  expect(buttons[1]!.attributes('disabled')).toBeDefined()
  w.unmount()
})

it('disables both controls while a confirmation is in flight', async () => {
  const w = mount(ConfirmDialog, { attachTo: document.body, props: { title: 'Archive question #4?', busy: true } })
  expect(w.findAll('button').every((b) => b.attributes('disabled') !== undefined)).toBe(true)
  window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }))
  expect(w.emitted('cancel')).toBeUndefined()
  w.unmount()
})

it('emits confirm once per activation', async () => {
  const w = mount(ConfirmDialog, { attachTo: document.body, props: { title: 'Submit this attempt?' } })
  await w.findAll('button')[1]!.trigger('click')
  expect(w.emitted('confirm')).toHaveLength(1)
  w.unmount()
})

it('does not leak its key listener after unmount', () => {
  const spy = vi.spyOn(window, 'removeEventListener')
  const w = mount(ConfirmDialog, { attachTo: document.body, props: { title: 'Submit this attempt?' } })
  w.unmount()
  expect(spy).toHaveBeenCalledWith('keydown', expect.any(Function))
  spy.mockRestore()
})
