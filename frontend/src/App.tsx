import { t } from './i18n'
import { useEffect, useState } from 'react'
import { AuthError, fetchQueues, fetchTickets, type QueueNode, type TicketList } from './api'
import TicketPage from './TicketPage'

// same theme choice as the classic panel (localStorage "st-theme": light | dark | system)
function applyTheme() {
  const pref = localStorage.getItem('st-theme') || 'system'
  const dark = pref === 'dark' || (pref === 'system' && matchMedia('(prefers-color-scheme: dark)').matches)
  document.documentElement.dataset.theme = dark ? 'dark' : 'light'
}
applyTheme()

const CLASSIC = '/scp/tickets.php'

function Views({ queues, current, onPick }: { queues: QueueNode[]; current?: number; onPick: (id: number) => void }) {
  const render = (nodes: QueueNode[]) => (
    <ul>
      {nodes.map((q) => (
        <li key={q.id}>
          <button className={'view' + (q.id === current ? ' on' : '')} onClick={() => onPick(q.id)}>{q.name}</button>
          {q.children.length > 0 && render(q.children)}
        </li>
      ))}
    </ul>
  )
  return (
    <aside className="views" aria-label={t('Views')}>
      <h2>{t('Views')}</h2>
      {render(queues)}
    </aside>
  )
}

function FiltersMenu({ sorts, onSort }: { sorts: TicketList['sorts']; onSort: (id: string) => void }) {
  const [open, setOpen] = useState(false)
  if (!sorts.length) return null
  return (
    <div className="menu">
      <button onClick={() => setOpen(!open)} aria-expanded={open}>▾ {t('Filters')}</button>
      {open && (
        <div className="pop">
          <div className="label">{t('Sort')}</div>
          {sorts.map((s) => (
            <button key={s.id} onClick={() => { setOpen(false); onSort(s.id) }}>{s.name}</button>
          ))}
        </div>
      )}
    </div>
  )
}

function TicketListPage({ initialQueue }: { initialQueue?: number }) {
  const [queues, setQueues] = useState<QueueNode[]>([])
  const [queue, setQueue] = useState<number | undefined>(initialQueue)
  const [page, setPage] = useState(1)
  const [sort, setSort] = useState<string | undefined>()
  const [data, setData] = useState<TicketList | null>(null)
  const [error, setError] = useState('')

  const fail = (e: unknown) => {
    if (e instanceof AuthError) location.href = '/scp/login.php'
    else setError(e instanceof Error ? e.message : t('Something went wrong'))
  }

  useEffect(() => { fetchQueues().then(setQueues).catch(fail) }, [])
  useEffect(() => {
    let live = true
    setError('')
    fetchTickets({ queue, page, sort }).then((d) => { if (live) { setData(d); setQueue(d.queue.id) } }).catch(fail)
    return () => { live = false }
  }, [queue, page, sort])

  const pages = data ? Math.max(1, Math.ceil(data.total / data.pageSize)) : 1
  const subjectCol = data?.columns.findIndex((c) => c.kind.includes('subject')) ?? -1
  const numberCol = data?.columns.findIndex((c) => c.kind === 'number') ?? -1

  return (
    <div className="app">
      <Views queues={queues} current={queue} onPick={(id) => { setPage(1); setQueue(id) }} />
      <main className="main">
        <div className="head">
          <h1>{data?.queue.name ?? '…'}{data && <span className="count">({data.total})</span>}</h1>
          <span className="spacer" />
          {data && <FiltersMenu sorts={data.sorts} onSort={(s) => { setPage(1); setSort(s) }} />}
          <a href={CLASSIC}>{t('Classic view')}</a>
        </div>
        {error && <div className="state err">{error}</div>}
        {!data && !error && <div className="state">{t('Loading…')}</div>}
        {data && !data.rows.length && <div className="state">{t('Query returned 0 results.')}</div>}
        {data && data.rows.length > 0 && (
          <table>
            <thead><tr>{data.columns.map((c) => <th key={c.id}>{c.heading}</th>)}</tr></thead>
            <tbody>
              {data.rows.map((r) => (
                <tr key={r.id}>
                  {r.cells.map((cell, i) => {
                    const href = `#/ticket/${r.id}`
                    if (i === numberCol) return <td key={i} className="num"><a href={href}>{cell}</a></td>
                    if (i === subjectCol) return (
                      <td key={i} className="subject">
                        {r.overdue && <span className="overdue" title={t('Overdue')}>●</span>}
                        <a href={href}>{r.subject}</a>
                        {r.threads > 1 && <span className="meta">💬 {r.threads}</span>}
                        {r.attachments > 0 && <span className="meta">📎 {r.attachments}</span>}
                      </td>
                    )
                    return <td key={i}>{cell}</td>
                  })}
                </tr>
              ))}
            </tbody>
          </table>
        )}
        {data && (
          <div className="foot">
            <span>{data.total ? t('%1$s–%2$s of %3$s', (data.page - 1) * data.pageSize + 1, Math.min(data.total, data.page * data.pageSize), data.total) : ''}</span>
            <span className="pager">
              <button disabled={page <= 1} onClick={() => setPage(page - 1)}>{t('Previous')}</button>
              <button disabled={page >= pages} onClick={() => setPage(page + 1)}>{t('Next')}</button>
            </span>
          </div>
        )}
      </main>
    </div>
  )
}

// tiny hash router: #/  (list)  ·  #/queue/3  ·  #/ticket/14
function useRoute() {
  const [hash, setHash] = useState(location.hash)
  useEffect(() => {
    const on = () => setHash(location.hash)
    addEventListener('hashchange', on)
    return () => removeEventListener('hashchange', on)
  }, [])
  return hash.replace(/^#\/?/, '').split('/')
}

export default function App() {
  const [kind, arg] = useRoute()
  if (kind === 'ticket' && Number(arg)) return <TicketPage id={Number(arg)} key={arg} />
  return <TicketListPage initialQueue={kind === 'queue' ? Number(arg) || undefined : undefined} />
}
