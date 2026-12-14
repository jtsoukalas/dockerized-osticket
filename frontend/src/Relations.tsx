import { useEffect, useState } from 'react'
import { AuthError, announceChange, changePeople, fetchRelations, findUsers, mergeTickets, type PeopleOp, type Relations as Rel, type Ticket, type TicketState } from './api'
import { Dialog } from './Actions'
import TaskDialog from './Tasks'
import { t } from './i18n'

type Hit = { id: number; name: string; email: string }
type Pick = 'owner' | 'addcc'

// find a known user by name or e-mail, then choose one
export function UserPicker({ title, onPick, onClose }: { title: string; onPick: (u: Hit) => Promise<void>; onClose: () => void }) {
  const [q, setQ] = useState('')
  const [hits, setHits] = useState<Hit[]>([])
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  useEffect(() => {
    if (q.trim().length < 2) { setHits([]); return }
    const id = setTimeout(() => findUsers(q.trim()).then(setHits).catch(() => {}), 250)
    return () => clearTimeout(id)
  }, [q])
  async function choose(u: Hit) {
    setBusy(true)
    setError('')
    try { await onPick(u) } catch (e) { setError(e instanceof Error ? e.message : t('Something went wrong')); setBusy(false) }
  }
  return (
    <Dialog title={title} onClose={onClose}>
      <label className="dfield">
        <span>{t('Name or e-mail address')}</span>
        <input type="text" autoFocus value={q} onChange={(e) => setQ(e.target.value)} />
      </label>
      {q.trim().length >= 2 && hits.length === 0 && <p className="muted">{t('No matching users')}</p>}
      <ul className="hits">
        {hits.map((h) => <li key={h.id}><button type="button" disabled={busy} onClick={() => choose(h)}>{h.name}<small>{h.email}</small></button></li>)}
      </ul>
      {error && <div className="state err" role="alert">{error}</div>}
      <div className="dfoot"><button type="button" className="btn" onClick={onClose}>{t('Cancel')}</button></div>
    </Dialog>
  )
}

function MergeDialog({ tk, link, onDone, onClose }: { tk: Ticket; link: boolean; onDone: (r: Rel) => void; onClose: () => void }) {
  const [nums, setNums] = useState('')
  const [mode, setMode] = useState<'combine' | 'separate'>('combine')
  const [all, setAll] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  async function go() {
    setBusy(true)
    setError('')
    try {
      const list = nums.split(/[\s,;]+/).map((n) => n.replace('#', '')).filter(Boolean)
      onDone(await mergeTickets(tk.csrf, tk.id, link ? 'link' : mode, list, all))
    } catch (e) {
      setError(e instanceof Error ? e.message : t('Something went wrong'))
      setBusy(false)
    }
  }
  return (
    <Dialog title={link ? t('Link tickets') : t('Merge tickets')} onClose={onClose}>
      <label className="dfield">
        <span>{t('Ticket numbers to add to #%s (separated by commas or spaces)', tk.number)}</span>
        <input type="text" autoFocus value={nums} onChange={(e) => setNums(e.target.value)} placeholder="123456, 654321" />
      </label>
      {!link && (
        <>
          <label className="dcheck"><input type="radio" checked={mode === 'combine'} onChange={() => setMode('combine')} /> {t('Combine the conversations into this ticket')}</label>
          <label className="dcheck"><input type="radio" checked={mode === 'separate'} onChange={() => setMode('separate')} /> {t('Keep the conversations separate')}</label>
          <label className="dcheck"><input type="checkbox" checked={all} onChange={(e) => setAll(e.target.checked)} /> {t('Add all participants of the merged tickets as collaborators')}</label>
        </>
      )}
      {error && <div className="state err" role="alert">{error}</div>}
      <div className="dfoot">
        <button type="button" className="btn" onClick={onClose}>{t('Cancel')}</button>
        <button type="button" className="send" disabled={busy || !nums.trim()} onClick={go}>{busy ? t('Working…') : link ? t('Link tickets') : t('Merge tickets')}</button>
      </div>
    </Dialog>
  )
}

// requester, collaborators, linked tickets, tasks and the less common ticket actions
export default function Relations({ tk, tick, onTicket, onChanged }: { tk: Ticket; tick: number; onTicket: (patch: Partial<TicketState> & { requester?: Ticket['requester'] }) => void; onChanged: () => void }) {
  const [rel, setRel] = useState<Rel | null>(null)
  const [pick, setPick] = useState<Pick | null>(null)
  const [dlg, setDlg] = useState<'merge' | 'link' | null>(null)
  const [error, setError] = useState('')
  const [open, setOpen] = useState(false)
  const [task, setTask] = useState<number | null>(null)

  useEffect(() => {
    let live = true
    fetchRelations(tk.id).then((r) => live && setRel(r)).catch(() => {})
    return () => { live = false }
  }, [tk.id, tick])

  async function run(op: PeopleOp, extra: { userId?: number; collabId?: number } = {}, hit?: Hit) {
    setError('')
    try {
      const r = await changePeople(tk.csrf, tk.id, op, extra)
      setRel(r)
      onTicket({ ...r.ticket, ...(op === 'owner' && hit ? { requester: { name: hit.name, email: hit.email } } : {}) })
      announceChange()
      onChanged()
    } catch (e) {
      if (e instanceof AuthError) location.href = '/scp/login.php'
      else setError(e instanceof Error ? e.message : t('Something went wrong'))
      throw e
    }
  }

  async function unlink() {
    setError('')
    try {
      setRel(await mergeTickets(tk.csrf, tk.id, 'unlink'))
      announceChange()
      onChanged()
    } catch (e) { setError(e instanceof Error ? e.message : t('Something went wrong')) }
  }

  if (!rel) return null
  const c = rel.can
  const fam = rel.family
  const count = rel.collaborators.length + rel.tasks.length + fam.children.length + (fam.parent ? 1 : 0)
  return (
    <section className="relations">
      <button className="relhead" aria-expanded={open} onClick={() => setOpen(!open)}>
        {open ? '▾' : '▸'} {t('People and related items')}{count > 0 && <span className="count">{count}</span>}
        {rel.banned && <span className="badge overdue">{t('E-mail banned')}</span>}
      </button>
      {open && (
        <div className="relbody">
          {error && <div className="state err" role="alert">{error}</div>}

          <h3>{t('Requester')}</h3>
          <p>{tk.requester.name} <small>{tk.requester.email}</small> {c.edit && <button className="link-btn" onClick={() => setPick('owner')}>{t('Change requester')}</button>}</p>

          <h3>{t('Collaborators')}</h3>
          <ul className="rellist">
            {rel.collaborators.map((p) => (
              <li key={p.id}>{p.name} <small>{p.email}</small>{!p.active && <small> ({t('disabled')})</small>}
                {c.edit && <button className="link-btn" aria-label={`${t('Remove')}: ${p.name}`} title={t('Remove')} onClick={() => run('delcc', { collabId: p.id })}>✕</button>}
              </li>
            ))}
            {rel.collaborators.length === 0 && <li className="muted">{t('No collaborators')}</li>}
          </ul>
          {c.edit && <button className="btn" onClick={() => setPick('addcc')}>{t('Add collaborator')}</button>}

          <h3>{t('Related tickets')}</h3>
          <ul className="rellist">
            {fam.parent && <li>{t('Parent')}: <a href={`#/ticket/${fam.parent.id}`}>#{fam.parent.number}</a> {fam.parent.subject} <small>({fam.parent.type === 'visual' ? t('Linked') : t('Merged')})</small></li>}
            {fam.children.map((ch) => <li key={ch.id}><a href={`#/ticket/${ch.id}`}>#{ch.number}</a> {ch.subject} <small>({ch.user})</small></li>)}
            {!fam.parent && fam.children.length === 0 && <li className="muted">{t('No related tickets')}</li>}
          </ul>
          <div className="row">
            {c.merge && <button className="btn" onClick={() => setDlg('merge')}>{t('Merge tickets')}…</button>}
            {c.link && <button className="btn" onClick={() => setDlg('link')}>{t('Link tickets')}…</button>}
            {c.link && fam.type === 'visual' && (fam.parent || fam.children.length > 0) && <button className="btn" onClick={unlink}>{t('Remove links')}</button>}
          </div>

          <h3>{t('Tasks')}</h3>
          <ul className="rellist">
            {rel.tasks.map((k) => <li key={k.id}><button className="link-btn" onClick={() => setTask(k.id)}>#{k.number}</button> {k.title} <small>({k.open ? t('Open') : t('Closed')}{k.assignee ? ', ' + k.assignee : ''}{k.due ? ', ' + k.due : ''})</small></li>)}
            {rel.tasks.length === 0 && <li className="muted">{t('No tasks')}</li>}
          </ul>
          {c.task && <button className="btn" onClick={() => setTask(0)}>{t('Add New Task')}…</button>}

          {(c.ban || c.overdue) && (
            <div className="row">
              {c.overdue && !tk.overdue && tk.state === 'open' && <button className="btn" onClick={() => run('overdue').catch(() => {})}>{t('Mark as overdue')}</button>}
              {c.ban && (rel.banned
                ? <button className="btn" onClick={() => run('unban').catch(() => {})}>{t('Remove %s from the ban list', tk.requester.email)}</button>
                : <button className="btn" onClick={() => run('ban').catch(() => {})}>{t('Ban %s', tk.requester.email)}</button>)}
            </div>
          )}
        </div>
      )}

      {pick && (
        <UserPicker
          title={pick === 'owner' ? t('Change requester') : t('Add collaborator')}
          onClose={() => setPick(null)}
          onPick={async (u) => { await run(pick === 'owner' ? 'owner' : 'addcc', { userId: u.id }, u); setPick(null) }}
        />
      )}
      {task !== null && <TaskDialog id={task} ticket={tk} onClose={() => setTask(null)} onChanged={() => { fetchRelations(tk.id).then(setRel).catch(() => {}); announceChange() }} />}
      {dlg && <MergeDialog tk={tk} link={dlg === 'link'} onClose={() => setDlg(null)} onDone={(r) => { setRel(r); setDlg(null); announceChange(); onChanged() }} />}
    </section>
  )
}
