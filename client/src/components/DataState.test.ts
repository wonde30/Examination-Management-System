import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import DataState from './DataState.vue'
describe('resource states', () => {
  it('announces loading', () => {
    expect(
      mount(DataState, { props: { loading: true } })
        .find('[role="status"]')
        .text(),
    ).toContain('Loading records')
  })
  it('emits a retry without fabricating data', async () => {
    const w = mount(DataState, { props: { error: 'Unavailable' } })
    await w.get('button').trigger('click')
    expect(w.emitted('retry')).toHaveLength(1)
    expect(w.find('[role="alert"]').text()).toContain('Unavailable')
  })
  it('shows a meaningful empty state', () =>
    expect(mount(DataState, { props: { empty: true } }).text()).toContain('No records to show'))
  it('renders only the successful slot', () =>
    expect(mount(DataState, { slots: { default: 'Actual server records' } }).text()).toBe(
      'Actual server records',
    ))
})
