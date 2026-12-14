import { useEffect, useState } from 'react'
import { AuthError, announceChange, changeTicket, fetchOptions, fetchTicket, type Entry, type Options, type Ticket } from './api'
import Actions from './Actions'
import Composer, { size } from './Composer'
import { t } from './i18n'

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

// a round picture, or the initials when there is no picture (or it does not load)
function Avatar({ url, name, size = 28 }: { url: string | null; name: string; size?: number }) {
  const [bad, setBad] = useState(false)
  return url && !bad
    ? <img className="pic" src={url} width={size} height={size} alt="" onError={() => setBad(true)} />
    : <span className="pic ini" style={{ width: size, height: size, fontSize: size * 0.4 }} aria-hidden="true">{initials(name)}</span>
}

function EventLine({ e }: { e: Entry }) {
  return <div className="event"><Avatar url={e.avatar} name={e.poster || '?'} size={18} /><span dangerouslySetInnerHTML={{ __html: e.html }} /></div>
}

function EntryCard({ e, folded, onToggle }: { e: Entry; folded: boolean; onToggle: () => void }) {
  const snippet = e.html.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 140)
  return (
    <article className={`entry ${e.type}${folded ? ' folded' : ''}`}>
      <header onClick={onToggle} title={t('Show or hide this message')}>
        <span className="chev">{folded ? '▸' : '▾'}</span>
        <Avatar url={e.avatar} name={e.poster} />
        <strong>{e.poster}</strong>
        <span className="kind">{e.type === 'note' ? t('Internal note') : e.type === 'response' ? t('Reply') : e.type === 'message' ? t('Message') : ''}</span>
        {e.edited && <span className="kind">{t('Edited')}</span>}
        {e.files.length > 0 && <span className="kind">📎 {e.files.length}</span>}
        <span className="when">{e.created}</span>
        {folded && <span className="snippet">{snippet}</span>}
      </header>
      {!folded && <div className="body" dangerouslySetInnerHTML={{ __html: e.html }} />}
      {!folded && e.files.length > 0 && (
        <ul className="files">
          {e.files.map((f, i) => <li key={i}><a href={f.url} target="_blank" rel="noopener">📎 {f.name}</a> <small>({size(f.size)})</small></li>)}
        </ul>
      )}
    </article>
  )
}

function Controls({ tk, onChange }: { tk: Ticket; onChange: (patch: Partial<Ticket>) => void }) {
  const [opts, setOpts] = useState<Options | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  useEffect(() => {
    let live = true
    fetchOptions(tk.id).then((o) => live && setOpts(o)).catch(() => {})
    return () => { live = false }
  }, [tk.id])

  async function apply(field: 'status' | 'assignee', value: string) {
    setBusy(true)
    setError('')
    try {
      onChange(await changeTicket(tk.csrf, tk.id, field, value))
      announceChange()
    } catch (e) {
      if (e instanceof AuthError) location.href = '/scp/login.php'
      else setError(e instanceof Error ? e.message : t('Something went wrong'))
    } finally {
      setBusy(false)
    }
  }

  if (!opts) return null
  const statuses = opts.statuses.filter((s) => tk.can.close || s.state !== 'closed')
  return (
    <div className="controls">
      <label>
        <span>{t('Status')}</span>
        <select value={tk.statusId ?? ''} disabled={busy || !tk.can.status} onChange={(e) => apply('status', e.target.value)}>
          {statuses.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
        </select>
      </label>
      <label>
        <span>{t('Assigned to')}</span>
        <select value={tk.assigneeKey} disabled={busy || !tk.can.assign} onChange={(e) => apply('assignee', e.target.value)}>
          <option value="">{t('Unassigned')}</option>
          {tk.assigneeKey && ![...opts.agents, ...opts.teams].some((o) => o.key === tk.assigneeKey) && (
            <option value={tk.assigneeKey}>{tk.assignee}</option>
          )}
          {opts.agents.length > 0 && <optgroup label={t('Agents')}>{opts.agents.map((a) => <option key={a.key} value={a.key}>{a.name}</option>)}</optgroup>}
          {opts.teams.length > 0 && <optgroup label={t('Teams')}>{opts.teams.map((a) => <option key={a.key} value={a.key}>{a.name}</option>)}</optgroup>}
        </select>
      </label>
      {error && <div className="state err" role="alert">{error}</div>}
    </div>
  )
}

export default function TicketPage({ id, embedded = false }: { id: number; embedded?: boolean }) {
  const [tk, setT] = useState<Ticket | null>(null)
  const [error, setError] = useState('')
  const [open, setOpen] = useState<Record<number, boolean>>({})

  const entries = (d: Ticket) => d.thread.filter((e) => e.type !== 'event')

  useEffect(() => {
    let live = true
    const fail = (e: unknown) => {
      if (e instanceof AuthError) location.href = '/scp/login.php'
      else setError(e instanceof Error ? e.message : t('Something went wrong'))
    }
    fetchTicket(id)
      .then((d) => {
        if (!live) return
        setT(d)
        // long conversations: older messages fold, the newest two stay open
        const list = entries(d)
        const keep = list.slice(-2).map((e) => e.id)
        setOpen(Object.fromEntries(list.map((e) => [e.id, list.length < 4 || keep.includes(e.id)])))
      })
      .catch(fail)

    // live refresh: new messages and changes made by others appear on their own
    const refresh = () => {
      fetchTicket(id)
        .then((d) => {
          if (!live) return
          setT((old) => {
            if (!old) return d
            const known = new Set(old.thread.map((e) => e.id))
            const fresh = entries(d).filter((e) => !known.has(e.id))
            if (fresh.length) setOpen((o) => ({ ...o, ...Object.fromEntries(fresh.map((e) => [e.id, true])) }))
            return d
          })
        })
        .catch(() => {})
    }
    const timer = setInterval(() => { if (!document.hidden) refresh() }, 30000)
    // after a change made here (status, assignee, transfer) the conversation shows the new event line
    window.addEventListener('st-changed', refresh)
    return () => { live = false; clearInterval(timer); window.removeEventListener('st-changed', refresh) }
  }, [id])

  return (
    <div className={"ticketpage" + (embedded ? " embedded" : "")}>
      {!embedded && <div className="crumbs"><a href="#/">← {t('Tickets')}</a>{tk && <span> › #{tk.number}</span>}</div>}
      {error && <div className="state err">{error}</div>}
      {!tk && !error && <div className="state">{t('Loading…')}</div>}
      {tk && (
        <>
          <section className="tix-head">
            <div className="titles">
              <h1><span className="num">#{tk.number}</span> {tk.subject}</h1>
              <div className="people">
                <span className="chip"><span className="av a">{initials(tk.requester.name ?? '?')}</span>{tk.requester.name}<small>{tk.requester.email}</small></span>
                <span className="sep">|</span>
                <span className="chip"><span className="av b">{tk.assignee ? initials(tk.assignee) : '–'}</span>{tk.assignee ?? t('Unassigned')}</span>
              </div>
            </div>
            <div className="actions">
              {tk.status && <span className={`badge ${tk.state ?? ''}`}>{tk.status}</span>}
              {tk.overdue && <span className="badge overdue">{t('Overdue')}</span>}
              <Actions tk={tk} onChange={(patch) => setT({ ...tk, ...patch })} />
              <a className="btn" href={`${CLASSIC}?id=${tk.id}`}>{t('Open in classic view')}</a>
            </div>
          </section>

          <aside className="details">
            <Controls tk={tk} onChange={(patch) => setT({ ...tk, ...patch })} />
            <dl>
              <Field label={t('Priority')}>{tk.priority}</Field>
              <Field label={t('Department')}>{tk.department}</Field>
              <Field label={t('Help topic')}>{tk.helpTopic}</Field>
              <Field label={t('Source')}>{tk.source}</Field>
              <Field label={t('Created')}>{tk.created}</Field>
              <Field label={t('Last updated')}>{tk.updated}</Field>
              <Field label={t('Due')}>{tk.due}</Field>
            </dl>
          </aside>

          <section className="thread">
            <div className="foldbar">
              <button onClick={() => setOpen(Object.fromEntries(entries(tk).map((e) => [e.id, false])))}>{t('Collapse all')}</button>
              <button onClick={() => setOpen(Object.fromEntries(entries(tk).map((e) => [e.id, true])))}>{t('Expand all')}</button>
            </div>
            {tk.thread.map((e) =>
              e.type === 'event'
                ? <EventLine key={e.id} e={e} />
                : <EntryCard key={e.id} e={e} folded={!open[e.id]} onToggle={() => setOpen({ ...open, [e.id]: !open[e.id] })} />
            )}
            <Composer
              ticket={tk}
              onPosted={(e) => {
                setT({ ...tk, thread: [...tk.thread, e] })
                setOpen({ ...open, [e.id]: true })
              }}
            />
            <div className="replynote"><a href={`${CLASSIC}?id=${tk.id}`}>{t('Other ticket actions are in the classic view')}</a></div>
          </section>
        </>
      )}
    </div>
  )
}
