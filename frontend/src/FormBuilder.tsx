import { useRef, useState } from 'react'
import { t } from './i18n'

/* The blocks of a custom form: a palette of field types, the form drawn as the end user will see it, and a panel for the selected block.
   It edits the same rows the table did, so what is saved is unchanged. */
export type FRow = { id: number; label: string; type: string; name: string; sort: number; vis: string; can: boolean; typeLocked: boolean; nameLocked: boolean; config: boolean; remove?: boolean; deldata?: boolean }
export type NRow = { label: string; type: string; name: string; vis: string }
export type FType = { id: string; name: string; group: string; add: boolean }
type Mode = { id: string; name: string }

const Err = ({ e }: { e?: string }) => (e ? <small className="error" role="alert">{e}</small> : null)

// a quiet picture of the field, as it looks on the ticket form
function Sample({ type, label }: { type: string; label: string }) {
  if (type === 'memo' || type === 'thread') return <textarea disabled rows={2} aria-label={label} />
  if (type === 'bool') return <label className="fb-check"><input type="checkbox" disabled /> {label}</label>
  if (type === 'break') return <hr />
  if (type === 'info') return <p className="muted">{label}</p>
  if (type === 'files') return <div className="fb-drop">{t('Choose files or drop them here')}</div>
  if (type === 'datetime') return <input type="datetime-local" disabled aria-label={label} />
  if (type === 'choices' || type === 'priority' || type === 'state' || type.startsWith('list-') || type.startsWith('selection')) return <select disabled aria-label={label}><option>— {t('Select One')} —</option></select>
  return <input type="text" disabled aria-label={label} />
}

type Props = {
  res: string; id?: number; isList: boolean
  rows: FRow[]; news: NRow[]; types: FType[]; modes: Mode[]
  put: (id: number, p: Partial<FRow>) => void
  putNew: (i: number, p: Partial<NRow>) => void
  setOrder: (ids: number[]) => void
  setNews: (n: NRow[]) => void
  errors: Record<string, string>
}

export function FormBlocks({ res, id, isList, rows, news, types, modes, put, putNew, setOrder, setNews, errors }: Props) {
  const [sel, setSel] = useState<string>('')
  const drag = useRef<{ kind: 'r' | 'n'; i: number } | null>(null)
  const allGroups = [...new Set(types.map((x) => x.group))]
  const addGroups = [...new Set(types.filter((x) => x.add).map((x) => x.group))]
  const addOpts = addGroups.map((g) => <optgroup key={g} label={g}>{types.filter((x) => x.group === g && x.add).map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</optgroup>)
  const allOpts = allGroups.map((g) => <optgroup key={g} label={g}>{types.filter((x) => x.group === g).map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</optgroup>)

  const add = (type: string, name: string) => {
    setNews([...news, { label: name, type, name: '', vis: 'a' }])
    setSel('n' + news.length)
  }
  const reorder = (from: number, to: number) => {
    if (from === to || to < 0 || to >= rows.length) return
    const ids = rows.map((r) => r.id)
    const [m] = ids.splice(from, 1)
    ids.splice(to, 0, m)
    setOrder(ids)
  }
  const reorderNew = (from: number, to: number) => {
    if (from === to || to < 0 || to >= news.length) return
    const next = news.slice()
    const [m] = next.splice(from, 1)
    next.splice(to, 0, m)
    setNews(next)
    setSel('n' + to)
  }
  const onDrop = (kind: 'r' | 'n', i: number) => {
    const d = drag.current; drag.current = null
    if (!d || d.kind !== kind) return
    if (kind === 'r') reorder(d.i, i); else reorderNew(d.i, i)
  }
  const dnd = (kind: 'r' | 'n', i: number) => ({
    draggable: true,
    onDragStart: () => { drag.current = { kind, i } },
    onDragOver: (e: React.DragEvent) => { if (drag.current?.kind === kind) e.preventDefault() },
    onDrop: (e: React.DragEvent) => { e.preventDefault(); onDrop(kind, i) },
  })
  const Trash = ({ onClick }: { onClick: () => void }) => (
    <button type="button" className="fb-trash" aria-label={t('Delete')} title={t('Delete')} onClick={(e) => { e.stopPropagation(); onClick() }}>
      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 002 2h6a2 2 0 002-2l1-12M9 7V4h6v3" /></svg>
    </button>
  )

  return (
    <div className="fb">
      <aside className="fb-palette" aria-label={t('Field types')}>
        <h4>{t('Add a field')}</h4>
        {allGroups.map((g) => {
          const items = types.filter((x) => x.group === g && x.add)
          return items.length ? (
            <div key={g}>
              <small className="muted">{g}</small>
              <div className="fb-chips">{items.map((x) => <button type="button" key={x.id} className="btn" onClick={() => add(x.id, x.name)}>＋ {x.name}</button>)}</div>
            </div>
          ) : null
        })}
      </aside>
      <div className="fb-canvas">
        {rows.map((r, i) => {
          const key = 'r' + r.id
          const open = sel === key
          return (
            <div key={key} className={`fb-block${open ? ' sel' : ''}${r.remove ? ' gone' : ''}`} {...dnd('r', i)}>
              <div className="fb-body" onClick={() => setSel(open ? '' : key)} role="button" tabIndex={0} aria-expanded={open} onKeyDown={(e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); setSel(open ? '' : key) } }}>
                <div className="fb-head"><span className="fb-grip" aria-hidden="true" title={t('Drag to reorder')}>⋮⋮</span><span className="fb-label">{r.label || <em>{t('Label')}</em>} <small className="muted">{r.vis}</small></span></div>
                <Sample type={r.type} label={r.label} />
              </div>
              <Err e={errors['f' + r.id]} />
              {open && (
                <div className="fb-panel">
                  <label>{t('Label')}<input type="text" value={r.label} onChange={(e) => put(r.id, { label: e.target.value })} /></label>
                  <label>{t('Type')}<select value={r.type} disabled={r.typeLocked} onChange={(e) => put(r.id, { type: e.target.value })}>{allOpts}</select></label>
                  <label>{t('Variable')}<input type="text" value={r.name} disabled={r.nameLocked} onChange={(e) => put(r.id, { name: e.target.value })} /></label>
                  <div className="fb-actions">
                    {r.config && <a className="btn" href={`#/admin/manage/${res}/${id}/field/${r.id}`}>{t('Config')}</a>}
                    <label className="check"><input type="checkbox" disabled={!r.can} checked={!!r.remove} onChange={(e) => put(r.id, { remove: e.target.checked })} /> {t('Delete')}</label>
                  </div>
                  {!isList && r.remove && <label className="check"><input type="checkbox" checked={!!r.deldata} onChange={(e) => put(r.id, { deldata: e.target.checked })} /> {t('Also remove the data entered for this field')}</label>}
                </div>
              )}
            </div>
          )
        })}
        {news.map((r, i) => {
          const key = 'n' + i
          const open = sel === key
          return (
            <div key={key} className={`fb-block new${open ? ' sel' : ''}`} {...dnd('n', i)}>
              <div className="fb-body" onClick={() => setSel(open ? '' : key)} role="button" tabIndex={0} aria-expanded={open} onKeyDown={(e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); setSel(open ? '' : key) } }}>
                <div className="fb-head"><span className="fb-grip" aria-hidden="true" title={t('Drag to reorder')}>⋮⋮</span><span className="fb-label">{r.label || <em>{t('Label')}</em>} <small className="muted">{t('New')}</small></span><Trash onClick={() => { setNews(news.filter((_, k) => k !== i)); setSel('') }} /></div>
                <Sample type={r.type} label={r.label} />
              </div>
              <Err e={errors['n' + i]} />
              {open && (
                <div className="fb-panel">
                  <label>{t('Label')}<input type="text" value={r.label} autoFocus onChange={(e) => putNew(i, { label: e.target.value })} /></label>
                  <label>{t('Type')}<select value={r.type} onChange={(e) => putNew(i, { type: e.target.value })}>{addOpts}</select></label>
                  <label>{t('Variable')}<input type="text" value={r.name} onChange={(e) => putNew(i, { name: e.target.value })} /></label>
                  {!isList && <label>{t('Visibility')}<select value={r.vis} onChange={(e) => putNew(i, { vis: e.target.value })}>{modes.map((m) => <option key={m.id} value={m.id}>{m.name}</option>)}</select></label>}
                </div>
              )}
            </div>
          )
        })}
        {!rows.length && !news.length && <p className="muted">{t('Nothing here yet')}</p>}
      </div>
    </div>
  )
}
