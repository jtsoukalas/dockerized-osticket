// Talks to osTicket's scp/app-api.php with the agent's own session cookie.

export type QueueNode = { id: number; name: string; children: QueueNode[] }
export type Column = { id: number; heading: string; kind: string }
export type Row = {
  id: number
  number: string
  subject: string
  source: string
  overdue: boolean
  threads: number
  attachments: number
  locked: boolean
  cells: string[]
}
export type TicketList = {
  queue: { id: number; name: string }
  total: number
  page: number
  pageSize: number
  columns: Column[]
  rows: Row[]
  sorts: { id: string; name: string }[]
  canManage: boolean
}

export class AuthError extends Error {}

const API = '/scp/app-api.php'

async function get<T>(params: Record<string, string | number | undefined>): Promise<T> {
  const q = new URLSearchParams()
  for (const [k, v] of Object.entries(params)) if (v !== undefined && v !== '') q.set(k, String(v))
  const res = await fetch(`${API}?${q}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
  if (res.status === 401) throw new AuthError('Session expired')
  if (!res.ok) {
    const body = (await res.json().catch(() => null)) as { message?: string } | null
    throw new Error(body?.message || `Request failed (${res.status})`)
  }
  return res.json() as Promise<T>
}

export const fetchQueues = () => get<{ queues: QueueNode[] }>({ r: 'queues' }).then((d) => d.queues)
export const fetchTickets = (p: { queue?: number; page?: number; sort?: string; dir?: number }) =>
  get<TicketList>({ r: 'tickets', queue: p.queue, p: p.page, sort: p.sort, dir: p.dir })

export type Entry = {
  id: number
  type: 'message' | 'response' | 'note' | 'system'
  poster: string
  title: string
  created: string
  edited: boolean
  attachments: number
  html: string
}
export type Ticket = {
  id: number
  number: string
  subject: string
  status: string | null
  state: string | null
  priority: string | null
  department: string | null
  helpTopic: string | null
  source: string
  overdue: boolean
  requester: { name: string | null; email: string }
  assignee: string | null
  created: string
  updated: string
  due: string | null
  thread: Entry[]
}
export const fetchTicket = (id: number) => get<Ticket>({ r: 'ticket', id })
