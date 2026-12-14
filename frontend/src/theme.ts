// The same appearance settings as the classic panel, kept in localStorage in this browser:
// st-theme (light | dark | system | contrast), st-preset, st-contrast (0 | 1), st-motion (full | reduce)
const get = (k: string, def: string) => { try { return localStorage.getItem(k) || def } catch { return def } }

export function applyAppearance() {
  const d = document.documentElement
  const pref = get('st-theme', 'system')
  const base = pref === 'contrast' ? 'light' : pref
  const dark = base === 'dark' || (base === 'system' && matchMedia('(prefers-color-scheme: dark)').matches)
  d.dataset.theme = dark ? 'dark' : 'light'
  d.dataset.themePref = pref
  d.dataset.preset = get('st-preset', 'blue')
  d.dataset.contrast = pref === 'contrast' || get('st-contrast', '0') === '1' ? '1' : '0'
  d.dataset.motion = get('st-motion', matchMedia('(prefers-reduced-motion: reduce)').matches ? 'reduce' : 'full')
}

export function setPref(key: string, value: string | null) {
  try { if (value === null) localStorage.removeItem(key); else localStorage.setItem(key, value) } catch { /* private mode */ }
  applyAppearance()
}

export const getPref = get

applyAppearance()
matchMedia('(prefers-color-scheme: dark)').addEventListener('change', applyAppearance)
window.addEventListener('storage', (e) => { if (/^st-/.test(e.key ?? '')) applyAppearance() })
