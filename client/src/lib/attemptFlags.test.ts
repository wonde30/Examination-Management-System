import { beforeEach, describe, expect, it } from 'vitest'
import { isFlagged, loadFlags, toggleFlag } from './attemptFlags'
beforeEach(() => sessionStorage.clear())
describe('Local attempt question flags', () => {
  it('toggles and persists flags per attempt across reloads', () => {
    let flags = toggleFlag(31, 5)
    expect(isFlagged(flags, 5)).toBe(true)
    flags = toggleFlag(31, 9)
    expect(loadFlags(31)).toEqual([5, 9])
    expect(isFlagged(loadFlags(31), 9)).toBe(true)
    toggleFlag(31, 5)
    expect(loadFlags(31)).toEqual([9])
    expect(isFlagged(loadFlags(31), 5)).toBe(false)
  })
  it('keeps flags isolated per attempt id', () => {
    toggleFlag(31, 5)
    toggleFlag(32, 5)
    expect(loadFlags(31)).toEqual([5])
    expect(loadFlags(32)).toEqual([5])
    toggleFlag(32, 5)
    expect(loadFlags(32)).toEqual([])
    expect(loadFlags(31)).toEqual([5])
  })
})
