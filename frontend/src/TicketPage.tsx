import { useEffect, useState } from 'react'
import { AuthError, changeTicket, fetchOptions, fetchTicket, type Entry, type Options, type Ticket } from './api'
import Composer from './Composer'

const CLASSIC = '/scp/tickets.php'

function Field({ label, children }: { label: string; children: React.ReactNode }) {
  if (children === null || children === undefined || children === '') return null
  return (
    <div className="field">
      <dt>{label}</dt>
      <dd>{children}</dd>
    </div>
  )
}

function initials(name: string) {
  return name.split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0]!.toUpperCase()).join('') || '?'
}

function EntryCard({ e, folded, onToggle }: { e: Entry; folded: boolean; onToggle: () => void }) {
  const snippet = e.html.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 140)
  return (
    <article className={`entry ${e.type}${folded ? ' folded' : ''}`}>
      <header onClick={onToggle} title="Show or hide this message">
        <span className="chev">{folded ? '▸' : '▾'}</span>
        <strong>{e.poster}</strong>
        <span className="kind">{e.type === 'note' ? 'Internal note' : e.type === 'response' ? 'Reply' : e.type === 'message' ? 'Message' : ''}</span>
        {e.edited && <span className="kind">Edited</span>}
        {e.attachments > 0 && <span className="kind">📎 {e.attachments}</span>}
        <span className="when">{e.created}</span>
        {folded && <span className="snippet">{snippet}</span>}
      </header>
      {!folded && <div className="body" dangerouslySetInnerHTML={{ __html: e.html }} />}
    </article>
  )
}

function Controls({ t, onChange }: { t: Ticket; onChange: (patch: Partial<Ticket>) => void }) {
  const [opts, setOpts] = useState<Options | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  useEffect(() => {
    let live = true
    fetchOptions(t.id).then((o) => live && setOpts(o)).catch(() => {})
    return () => { live = false }
  }, [t.id])

  async function apply(field: 'status' | 'assignee', value: string) {
    setBusy(true)
    setError('')
    try {
      onChange(await changeTicket(t.csrf, t.id, field, value))
    } catch (e) {
      if (e instanceof AuthError) location.href = '/scp/login.php'
      else setError(e instanceof Error ? e.message : 'Something went wrong')
    } finally {
      setBusy(false)
    }
  }

  if (!opts) return null
  const statuses = opts.statuses.filter((s) => t.can.close || s.state !== 'closed')
  return (
    <div className="controls">
      <label>
        <span>Status</span>
        <select value={t.statusId ?? ''} disabled={busy || !t.can.status} onChange={(e) => apply('status', e.target.value)}>
          {statuses.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
        </select>
      </label>
      <label>
        <span>Assigned to</span>
        <select value={t.assigneeKey} disabled={busy || !t.can.assign} onChange={(e) => apply('assignee', e.target.value)}>
          <option value="">Unassigned</option>
          {t.assigneeKey && ![...opts.agents, ...opts.teams].some((o) => o.key === t.assigneeKey) && (
            <option value={t.assigneeKey}>{t.assignee}</option>
          )}
          {opts.agents.length > 0 && <optgroup label="Agents">{opts.agents.map((a) => <option key={a.key} value={a.key}>{a.name}</option>)}</optgroup>}
          {opts.teams.length > 0 && <optgroup label="Teams">{opts.teams.map((a) => <option key={a.key} value={a.key}>{a.name}</option>)}</optgroup>}
        </select>
      </label>
      {error && <div className="state err" role="alert">{error}</div>}
    </div>
  )
}

export default function TicketPage({ id }: { id: number }) {
  const [t, setT] = useState<Ticket | null>(null)
  const [error, setError] = useState('')
  const [open, setOpen] = useState<Record<number, boolean>>({})

  useEffect(() => {
    let live = true
    fetchTicket(id)
      .then((d) => {
        if (!live) return
        setT(d)
        // long conversations: older messages fold, the newest two stay open
        const keep = d.thread.slice(-2).map((e) => e.id)
        setOpen(Object.fromEntries(d.thread.map((e) => [e.id, d.thread.length < 4 || keep.includes(e.id)])))
      })
      .catch((e) => {
        if (e instanceof AuthError) location.href = '/scp/login.php'
        else setError(e instanceof Error ? e.message : 'Something went wrong')
      })
    return () => { live = false }
  }, [id])

  return (
    <div className="ticketpage">
      <div className="crumbs"><a href="#/">← Tickets</a>{t && <span> › #{t.number}</span>}</div>
      {error && <div className="state err">{error}</div>}
      {!t && !error && <div className="state">Loading…</div>}
      {t && (
        <>
          <section className="tix-head">
            <div className="titles">
              <h1><span className="num">#{t.number}</span> {t.subject}</h1>
              <div className="people">
                <span className="chip"><span className="av a">{initials(t.requester.name ?? '?')}</span>{t.requester.name}<small>{t.requester.email}</small></span>
                <span className="sep">|</span>
                <span className="chip"><span className="av b">{t.assignee ? initials(t.assignee) : '–'}</span>{t.assignee ?? 'Unassigned'}</span>
              </div>
            </div>
            <div className="actions">
              {t.status && <span className={`badge ${t.state ?? ''}`}>{t.status}</span>}
              {t.overdue && <span className="badge overdue">Overdue</span>}
              <a className="btn" href={`${CLASSIC}?id=${t.id}`}>Open in classic view</a>
            </div>
          </section>

          <div className="cols">
            <section className="thread">
              <div className="foldbar">
                <button onClick={() => setOpen(Object.fromEntries(t.thread.map((e) => [e.id, false])))}>Collapse all</button>
                <button onClick={() => setOpen(Object.fromEntries(t.thread.map((e) => [e.id, true])))}>Expand all</button>
              </div>
              {t.thread.map((e) => (
                <EntryCard key={e.id} e={e} folded={!open[e.id]} onToggle={() => setOpen({ ...open, [e.id]: !open[e.id] })} />
              ))}
              <Composer
                ticket={t}
                onPosted={(e) => {
                  setT({ ...t, thread: [...t.thread, e] })
                  setOpen({ ...open, [e.id]: true })
                }}
              />
              <div className="replynote">Attachments, status changes and assigning are still in the <a href={`${CLASSIC}?id=${t.id}`}>classic view</a>.</div>
            </section>

            <aside className="details">
              <h2>Details</h2>
              <Controls t={t} onChange={(patch) => setT({ ...t, ...patch })} />
              <dl>
                <Field label="Priority">{t.priority}</Field>
                <Field label="Department">{t.department}</Field>
                <Field label="Help topic">{t.helpTopic}</Field>
                <Field label="Source">{t.source}</Field>
                <Field label="Created">{t.created}</Field>
                <Field label="Last updated">{t.updated}</Field>
                <Field label="Due">{t.due}</Field>
              </dl>
            </aside>
          </div>
        </>
      )}
    </div>
  )
}
