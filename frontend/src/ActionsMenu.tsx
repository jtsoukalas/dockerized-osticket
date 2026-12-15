import { useEffect, useRef, useState } from 'react'
import { t } from './i18n'

/* The actions that act on the ticked rows of a table, behind a three-dots button in the heading. */
export type MenuItem = { id: string; label: string; danger?: boolean; disabled?: boolean; onClick?: () => void; href?: string }

export function ActionsMenu({ items, selected }: { items: MenuItem[]; selected: number }) {
  const [open, setOpen] = useState(false)
  const box = useRef<HTMLDivElement>(null)
  useEffect(() => {
    if (!open) return
    const away = (e: MouseEvent) => { if (box.current && !box.current.contains(e.target as Node)) setOpen(false) }
    const esc = (e: KeyboardEvent) => { if (e.key === 'Escape') setOpen(false) }
    document.addEventListener('mousedown', away); document.addEventListener('keydown', esc)
    return () => { document.removeEventListener('mousedown', away); document.removeEventListener('keydown', esc) }
  }, [open])
  if (!items.length) return null
  return (
    <div className="actmenu" ref={box}>
      <button type="button" className="btn actdots" aria-haspopup="menu" aria-expanded={open} aria-label={t('Actions')} onClick={() => setOpen(!open)}>
        <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="1.8" /><circle cx="12" cy="12" r="1.8" /><circle cx="12" cy="19" r="1.8" /></svg>
      </button>
      {open && (
        <div className="actlist" role="menu">
          <div className="acthead muted">{t('%d selected', selected)}</div>
          {items.map((i) => i.href
            ? <a key={i.id} role="menuitem" className="actitem" href={i.href} onClick={() => setOpen(false)}>{i.label}</a>
            : <button key={i.id} type="button" role="menuitem" className={'actitem' + (i.danger ? ' danger' : '')} disabled={i.disabled} onClick={() => { setOpen(false); i.onClick?.() }}>{i.label}</button>)}
        </div>)}
    </div>
  )
}
