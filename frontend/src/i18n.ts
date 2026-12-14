// Translations come from osTicket: every text passed to t() is listed in strings.json at build time
// (scripts/extract-strings.mjs), and the server returns each one in the agent's language (r=strings).
// A text with %s or %1$s placeholders is filled in by t() itself.
let dict: Record<string, string> = {}

// the sign-in screens run before anyone is signed in, so their texts come from the public endpoint
export const onSignIn = () => /^#\/(login|reset)(\/|$)/.test(location.hash)

export async function loadStrings(): Promise<void> {
  try {
    const res = await fetch(onSignIn() ? '/scp/signin-api.php?r=strings' : '/scp/app-api.php?r=strings', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
    if (res.ok) dict = ((await res.json()) as { strings: Record<string, string> }).strings
  } catch {
    // no translations: the English texts are used
  }
}

export function t(text: string, ...args: (string | number)[]): string {
  let out = dict[text] || text
  let next = 0
  out = out.replace(/%(?:(\d+)\$)?[sd]/g, (_m, n?: string) => String(args[n ? Number(n) - 1 : next++] ?? ''))
  return out
}
