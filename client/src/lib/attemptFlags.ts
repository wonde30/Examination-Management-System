/** Local-only "flag for review" state, preserved per attempt across reloads without backend changes. */
const storageKey = (attemptId: number): string => `wu_attempt_flags_${attemptId}`
export function loadFlags(attemptId: number): number[] {
  try {
    const raw = sessionStorage.getItem(storageKey(attemptId))
    const parsed = raw ? (JSON.parse(raw) as unknown) : []
    return Array.isArray(parsed) ? parsed.filter((id): id is number => Number.isInteger(id)) : []
  } catch {
    return []
  }
}
export function toggleFlag(attemptId: number, questionId: number): number[] {
  const current = loadFlags(attemptId)
  const next = current.includes(questionId)
    ? current.filter((id) => id !== questionId)
    : [...current, questionId]
  try {
    sessionStorage.setItem(storageKey(attemptId), JSON.stringify(next))
  } catch {
    // Private-browsing storage failures must never interrupt an examination attempt.
  }
  return next
}
export function isFlagged(flags: number[], questionId: number): boolean {
  return flags.includes(questionId)
}
