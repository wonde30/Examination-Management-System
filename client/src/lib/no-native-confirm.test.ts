import { expect, it } from 'vitest'

/** AUD-03: in-app confirmations use ConfirmDialog; no native blocking dialogs. */
const sources = import.meta.glob(['../**/*.{vue,ts}', '!../**/*.test.ts'], {
  query: '?raw',
  import: 'default',
  eager: true,
}) as Record<string, string>

it('contains no window.confirm calls outside comments', () => {
  const offenders = Object.entries(sources)
    .filter(([, text]) =>
      text
        .split('\n')
        .map((line) => line.replace(/\/\/.*$/, ''))
        .filter((line) => !line.trim().startsWith('*'))
        .some((line) => /window\.confirm\s*\(/.test(line)),
    )
    .map(([path]) => path)
  expect(offenders).toEqual([])
})
