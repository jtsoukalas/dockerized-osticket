import { useEffect, useState } from 'react'
import { actTaskBulk, AuthError, fetchDepts, fetchOptions, fetchTaskList, taskListExportUrl, type Options, type TaskList as TaskListData } from './api'
import { Dialog } from './Actions'
import { NewTask, TaskView } from './Tasks'
import { t } from './i18n'

const QUEUES: { id: string; label: () => string; stat: 'open' | 'assigned' | 'overdue' | 'closed' }[] = [
  { id: 'open', label: () => t('Open'), stat: 'open' },
  { id: 'assigned', label: () => t('My Tasks'), stat: 'assigned' },
  { id: 'overdue', label: () => t('Overdue'), stat: 'overdue' },
  { id: 'closed', label: () => t('Completed'), stat: 'closed' },
]
const COLS: { key: string; label: () => string }[] = [
  { key: 'number', label: () => t('Number') },
  { key: 'title', label: () => t('Title') },
  { key: 'created', label: () => t('Date Created') },
  { key: 'dept', label: () => t('Department') },
]

// the task list: #/tasks  ·  #/tasks/assigned  ·  #/tasks/assigned/task/12 (the task opens over the list)
export default function TaskList({ queue, task }: { queue: string; task?: number }) {
  const [q, setQ] = useState('')
  const [applied, setApplied] = useState('')
  const [page, setPage] = useState(1)
  const [sort, setSort] = useState('created')
  const [dir, setDir] = useState<'asc' | 'desc'>('desc')
  const [data, setData] = useState<TaskListData | null>(null)
  const [error, setError] = useState('')
  const [note, setNote] = useState('')
  const [picked, setPicked] = useState<number[]>([])
  const [reload, setReload] = useState(0)
  const [dlg, setDlg] = useState<null | 'assign' | 'delete' | 'transfer' | 'new'>(null)

  useEffect(() => { setPage(1); setPicked([]) }, [queue, applied])
  useEffect(() => {
    let live = true
    fetchTaskList({ queue, q: applied, page, sort, dir })
      .then((d) => { if (live) { setData(d); setError('') } })
      .catch((e) => { if (e instanceof AuthError) location.href = '/scp/login.php'; else if (live) setError(e instanceof Error ? e.message : t('Something went wrong')) })
    return () => { live = false }
  }, [queue, applied, page, sort, dir, reload])

  const rows = data?.rows ?? []
  const pages = data ? Math.max(1, Math.ceil(data.total / data.pageSize)) : 1
  const allOn = rows.length > 0 && rows.every((r) => picked.includes(r.id))
  const sortBy = (key: string) => {
    if (key === sort) setDir(dir === 'asc' ? 'desc' : 'asc')
    else { setSort(key); setDir(key === 'created' ? 'desc' : 'asc') }
    setPage(1)
  }
  const base = '#/tasks' + (queue !== 'open' ? '/' + queue : '')

  async function run(action: 'assign' | 'delete' | 'transfer', assignee?: string, deptId?: number) {
    if (!data) return
    setDlg(null); setError('')
    try {
      const r = await actTaskBulk(data.csrf, { action, ids: picked, assignee, deptId })
      setNote(r.failed ? t('Not all selected items were updated') : action === 'delete' ? t('Successfully deleted selected tasks') : action === 'transfer' ? t('Successfully transferred selected tasks') : t('Successfully assigned selected tasks'))
      setPicked([]); setReload((n) => n + 1)
    } catch (e) {
      if (e instanceof AuthError) location.href = '/scp/login.php'
      else setError(e instanceof Error ? e.message : t('Something went wrong'))
    }
  }

  return (
    <div className="users">
      <form className="usersearch" role="search" onSubmit={(e) => { e.preventDefault(); setApplied(q.trim()) }}>
        <input type="text" value={q} onChange={(e) => setQ(e.target.value)} autoComplete="off" placeholder={t('Search tasks by number or title')} aria-label={t('Search')} />
        <button type="submit" className="send">{t('Search')}</button>
        {applied && <button type="button" className="btn" onClick={() => { setQ(''); setApplied('') }}>{t('Clear search')}</button>}
      </form>

      <div className="usershead">
        <h1>{applied ? t('Search Results') : QUEUES.find((x) => x.id === queue)?.label() ?? t('Tasks')}{data && <span className="count">({data.total})</span>}</h1>
        <div className="toolbar">
          {data?.can.create && <button className="btn" onClick={() => setDlg('new')}>＋ {t('New Task')}</button>}
          {data?.can.assign && <button className="btn" disabled={!picked.length} onClick={() => setDlg('assign')}>{t('Assign')}{picked.length > 0 && <span className="count"> {picked.length}</span>}…</button>}
          {data?.can.transfer && <button className="btn" disabled={!picked.length} onClick={() => setDlg('transfer')}>{t('Transfer')}…</button>}
          {data?.can.delete && <button className="btn danger" disabled={!picked.length} onClick={() => setDlg('delete')}>{t('Delete')}…</button>}
        </div>
      </div>

      <div className="row" role="tablist" aria-label={t('Tasks')}>
        {QUEUES.map((x) => (
          <a key={x.id} role="tab" aria-selected={!applied && queue === x.id} className={'btn' + (!applied && queue === x.id ? ' on' : '')} href={'#/tasks' + (x.id !== 'open' ? '/' + x.id : '')}>
            {x.label()}{data && <span className="count"> ({data.stats[x.stat]})</span>}
          </a>
        ))}
      </div>

      {note && <div className="state ok" role="status">{note} <button className="link-btn" onClick={() => setNote('')} aria-label={t('Close')}>✕</button></div>}
      {error && <div className="state err" role="alert">{error}</div>}

      <table className="utable">
        <thead>
          <tr>
            <th className="ck"><input type="checkbox" aria-label={t('Select all')} checked={allOn} onChange={() => setPicked(allOn ? [] : rows.map((r) => r.id))} /></th>
            {COLS.map((c) => (
              <th key={c.key} aria-sort={sort === c.key ? (dir === 'asc' ? 'ascending' : 'descending') : 'none'}>
                <button onClick={() => sortBy(c.key)}>{c.label()} <span aria-hidden="true">{sort === c.key ? (dir === 'asc' ? '▲' : '▼') : '↕'}</span></button>
              </th>
            ))}
            <th>{t('Ticket')}</th>
            <th>{t('Assignee')}</th>
          </tr>
        </thead>
        <tbody>
          {rows.map((r) => (
            <tr key={r.id} className={picked.includes(r.id) ? 'on' : ''}>
              <td className="ck"><input type="checkbox" aria-label={r.number} checked={picked.includes(r.id)} onChange={() => setPicked(picked.includes(r.id) ? picked.filter((i) => i !== r.id) : [...picked, r.id])} /></td>
              <td><a href={`${base}/task/${r.id}`}>{r.number}</a></td>
              <td>
                <a href={`${base}/task/${r.id}`}>{r.title}</a>
                {r.overdue && r.open && <span className="badge overdue"> {t('Overdue')}</span>}
                {!r.open && <span className="badge closed"> {t('Closed')}</span>}
              </td>
              <td>{r.created}</td>
              <td>{r.department}</td>
              <td>{r.ticket ? <a href={`#/ticket/${r.ticket.id}`}>{r.ticket.number}</a> : <span className="muted">—</span>}</td>
              <td>{r.assignee ?? <span className="muted">{t('Unassigned')}</span>}</td>
            </tr>
          ))}
          {data && rows.length === 0 && <tr><td colSpan={7} className="muted empty-row">{t('There are no tasks here.')}</td></tr>}
          {!data && !error && <tr><td colSpan={7} className="muted empty-row">{t('Loading…')}</td></tr>}
        </tbody>
      </table>

      {data && data.total > 0 && (
        <div className="foot">
          <span><a className="export" href={taskListExportUrl(queue, applied, sort, dir)}>{t('Export')}</a></span>
          <span className="pager">
            {t('%1$s–%2$s of %3$s', (data.page - 1) * data.pageSize + 1, Math.min(data.total, data.page * data.pageSize), data.total)}
            <button disabled={page <= 1} onClick={() => setPage(page - 1)}>{t('Previous')}</button>
            <button disabled={page >= pages} onClick={() => setPage(page + 1)}>{t('Next')}</button>
          </span>
        </div>
      )}

      {task && <TaskView id={task} onClose={() => { location.hash = base }} onChanged={() => setReload((n) => n + 1)} />}
      {dlg === 'new' && data && <NewTask ticket={null} csrf={data.csrf} onClose={() => setDlg(null)} onChanged={(id) => { setNote(t('Task created')); setReload((n) => n + 1); location.hash = `${base}/task/${id}` }} />}
      {dlg === 'transfer' && <TransferDialog count={picked.length} onClose={() => setDlg(null)} onGo={(d) => run('transfer', undefined, d)} />}
      {dlg === 'assign' && <AssignDialog count={picked.length} onClose={() => setDlg(null)} onGo={(a) => run('assign', a)} />}
      {dlg === 'delete' && (
        <Dialog title={t('Delete')} onClose={() => setDlg(null)}>
          <p>{t('Are you sure you want to DELETE the selected tasks? This cannot be undone.')} <small className="muted">({picked.length})</small></p>
          <div className="dfoot">
            <button type="button" className="btn" onClick={() => setDlg(null)}>{t('Cancel')}</button>
            <button type="button" className="send danger" onClick={() => run('delete')}>{t('Delete')}</button>
          </div>
        </Dialog>
      )}
    </div>
  )
}

function AssignDialog({ count, onGo, onClose }: { count: number; onGo: (assignee: string) => void; onClose: () => void }) {
  const [opts, setOpts] = useState<Options | null>(null)
  const [who, setWho] = useState('')
  useEffect(() => { fetchOptions().then(setOpts).catch(() => {}) }, [])
  return (
    <Dialog title={t('Assign Tasks')} onClose={onClose}>
      <label className="dfield"><span>{t('Assignee')} <small className="muted">({count})</small></span>
        <select value={who} onChange={(e) => setWho(e.target.value)} autoFocus>
          <option value="">— {t('Select')} —</option>
          {opts && <optgroup label={t('Agents')}>{opts.agents.map((a) => <option key={a.key} value={a.key}>{a.name}</option>)}</optgroup>}
          {opts && opts.teams.length > 0 && <optgroup label={t('Teams')}>{opts.teams.map((a) => <option key={a.key} value={a.key}>{a.name}</option>)}</optgroup>}
        </select>
      </label>
      <div className="dfoot">
        <button type="button" className="btn" onClick={onClose}>{t('Cancel')}</button>
        <button type="button" className="send" disabled={!who} onClick={() => onGo(who)}>{t('Assign')}</button>
      </div>
    </Dialog>
  )
}

function TransferDialog({ count, onGo, onClose }: { count: number; onGo: (deptId: number) => void; onClose: () => void }) {
  const [depts, setDepts] = useState<{ id: number; name: string }[]>([])
  const [dept, setDept] = useState(0)
  useEffect(() => { fetchDepts().then((d) => { setDepts(d); setDept(d[0]?.id ?? 0) }).catch(() => {}) }, [])
  return (
    <Dialog title={t('Transfer Tasks')} onClose={onClose}>
      <label className="dfield"><span>{t('Department')} <small className="muted">({count})</small></span>
        <select value={dept} onChange={(e) => setDept(Number(e.target.value))} autoFocus>{depts.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}</select>
      </label>
      <div className="dfoot">
        <button type="button" className="btn" onClick={onClose}>{t('Cancel')}</button>
        <button type="button" className="send" disabled={!dept} onClick={() => onGo(dept)}>{t('Transfer')}</button>
      </div>
    </Dialog>
  )
}
