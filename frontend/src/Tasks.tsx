import { useEffect, useState } from 'react'
import { actTask, AuthError, createTask, fetchOptions, fetchTask, postTask, type Options, type TaskPage, type Ticket } from './api'
import { Dialog } from './Actions'
import { t } from './i18n'

// a task of a ticket (id > 0), or the form for a new one (id 0): opened over the ticket page
export default function TaskDialog({ id, ticket, onClose, onChanged }: { id: number; ticket: Ticket; onClose: () => void; onChanged: () => void }) {
  return id ? <TaskView id={id} onClose={onClose} onChanged={onChanged} /> : <NewTask ticket={ticket} onClose={onClose} onChanged={onChanged} />
}

function useFail(setError: (m: string) => void) {
  return (e: unknown) => {
    if (e instanceof AuthError) location.href = '/scp/login.php'
    else setError(e instanceof Error ? e.message : t('Something went wrong'))
  }
}

function NewTask({ ticket, onClose, onChanged }: { ticket: Ticket; onClose: () => void; onChanged: () => void }) {
  const [title, setTitle] = useState('')
  const [text, setText] = useState('')
  const [assignee, setAssignee] = useState('')
  const [due, setDue] = useState('')
  const [opts, setOpts] = useState<Options | null>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const fail = useFail(setError)
  useEffect(() => { fetchOptions().then(setOpts).catch(() => {}) }, [])

  async function save() {
    setBusy(true); setError('')
    try {
      await createTask(ticket.csrf, { ticket: ticket.id, title: title.trim(), description: text.trim(), assignee: assignee || undefined, duedate: due ? due.replace('T', ' ') : undefined })
      onChanged(); onClose()
    } catch (e) { fail(e) } finally { setBusy(false) }
  }
  return (
    <Dialog title={t('Add New Task')} onClose={onClose}>
      <label className="dfield"><span>{t('Title')}</span><input type="text" autoFocus value={title} onChange={(e) => setTitle(e.target.value)} /></label>
      <label className="dfield"><span>{t('Description')}</span><textarea rows={5} value={text} onChange={(e) => setText(e.target.value)} /></label>
      <label className="dfield"><span>{t('Assignee')}</span>
        <select value={assignee} onChange={(e) => setAssignee(e.target.value)}>
          <option value="">— {t('Unassigned')} —</option>
          {opts && opts.agents.length > 0 && <optgroup label={t('Agents')}>{opts.agents.map((a) => <option key={a.key} value={a.key}>{a.name}</option>)}</optgroup>}
          {opts && opts.teams.length > 0 && <optgroup label={t('Teams')}>{opts.teams.map((a) => <option key={a.key} value={a.key}>{a.name}</option>)}</optgroup>}
        </select>
      </label>
      <label className="dfield"><span>{t('Due Date')}</span><input type="datetime-local" value={due} onChange={(e) => setDue(e.target.value)} /></label>
      {error && <p className="error" role="alert">{error}</p>}
      <div className="dfoot">
        <button type="button" className="btn" onClick={onClose}>{t('Cancel')}</button>
        <button type="button" className="send" disabled={busy || !title.trim() || !text.trim()} onClick={save}>{busy ? t('Working…') : t('Create Task')}</button>
      </div>
    </Dialog>
  )
}

export function TaskView({ id, onClose, onChanged }: { id: number; onClose: () => void; onChanged: () => void }) {
  const [task, setTask] = useState<TaskPage | null>(null)
  const [opts, setOpts] = useState<Options | null>(null)
  const [kind, setKind] = useState<'reply' | 'note'>('note')
  const [text, setText] = useState('')
  const [close, setClose] = useState(false)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')
  const fail = useFail(setError)

  useEffect(() => {
    fetchTask(id).then(setTask).catch(fail)
    fetchOptions().then(setOpts).catch(() => {})
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [id])

  async function run(p: () => Promise<TaskPage>) {
    setBusy(true); setError('')
    try { setTask(await p()); onChanged(); return true } catch (e) { fail(e); return false } finally { setBusy(false) }
  }
  async function send() {
    if (!task) return
    const ok = await run(() => postTask(task.csrf, { id: task.id, kind, text, status: close ? (task.open ? 'closed' : undefined) : undefined }))
    if (ok) { setText(''); setClose(false) }
  }

  return (
    <Dialog title={task ? `${t('Task')} #${task.number}` : t('Task')} onClose={onClose}>
      {!task && !error && <p className="muted">{t('Loading…')}</p>}
      {error && <p className="error" role="alert">{error}</p>}
      {task && (
        <div className="taskview">
          <h3>{task.title} <span className={`badge ${task.open ? 'open' : 'closed'}`}>{task.status}</span>{task.overdue && <span className="badge overdue">{t('Overdue')}</span>}</h3>
          <dl className="taskmeta">
            <dt>{t('Department')}</dt><dd>{task.department}</dd>
            <dt>{t('Assignee')}</dt><dd>{task.assignee ?? t('Unassigned')}</dd>
            <dt>{t('Created')}</dt><dd>{task.created}</dd>
            {task.due && <><dt>{t('Due Date')}</dt><dd>{task.due}</dd></>}
            {task.closed && <><dt>{t('Closed')}</dt><dd>{task.closed}</dd></>}
          </dl>
          <div className="row">
            {task.can.assign && opts && task.open && (
              <select aria-label={t('Assign')} value="" disabled={busy} onChange={(e) => e.target.value && run(() => actTask(task.csrf, { id: task.id, action: 'assign', assignee: e.target.value }))}>
                <option value="">{t('Assign to…')}</option>
                <optgroup label={t('Agents')}>{opts.agents.map((a) => <option key={a.key} value={a.key}>{a.name}</option>)}</optgroup>
                {opts.teams.length > 0 && <optgroup label={t('Teams')}>{opts.teams.map((a) => <option key={a.key} value={a.key}>{a.name}</option>)}</optgroup>}
              </select>
            )}
            {task.open && task.can.close && <button className="btn" disabled={busy} onClick={() => run(() => actTask(task.csrf, { id: task.id, action: 'close' }))}>{t('Close')}</button>}
            {!task.open && task.can.reopen && <button className="btn" disabled={busy} onClick={() => run(() => actTask(task.csrf, { id: task.id, action: 'reopen' }))}>{t('Reopen')}</button>}
          </div>
          <div className="taskthread">
            {task.thread.map((e) => (
              <article key={e.id} className={`entry ${e.type}`}>
                <header><strong>{e.poster}</strong><span className="kind">{e.type === 'note' ? t('Internal note') : e.type === 'response' ? t('Reply') : ''}</span><span className="when">{e.created}</span></header>
                <div className="body" dangerouslySetInnerHTML={{ __html: e.html }} />
                {e.files.length > 0 && <ul className="files">{e.files.map((f, i) => <li key={i}><a href={f.url} target="_blank" rel="noopener">📎 {f.name}</a></li>)}</ul>}
              </article>
            ))}
          </div>
          <div className="taskcomposer">
            <div className="row">
              <label><input type="radio" checked={kind === 'note'} onChange={() => setKind('note')} /> {t('Internal note')}</label>
              {task.can.reply && <label><input type="radio" checked={kind === 'reply'} onChange={() => setKind('reply')} /> {t('Reply')}</label>}
            </div>
            <textarea rows={4} value={text} onChange={(e) => setText(e.target.value)} aria-label={t('Message')} />
            <div className="row">
              {task.open && task.can.close && <label><input type="checkbox" checked={close} onChange={(e) => setClose(e.target.checked)} /> {t('Close the task')}</label>}
              <span className="spacer" />
              <button type="button" className="send" disabled={busy || !text.trim()} onClick={send}>{busy ? t('Working…') : kind === 'reply' ? t('Post Reply') : t('Post Internal Note')}</button>
            </div>
          </div>
        </div>
      )}
    </Dialog>
  )
}
