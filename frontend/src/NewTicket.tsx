import { useEffect, useState } from 'react'
import { AuthError, createTicket, fetchCreateOptions, fetchOptions, findUsers, type CreateOptions, type Options } from './api'
import RichEditor from './RichEditor'
import { t } from './i18n'

type Hit = { id: number; name: string; email: string }
const visible = (html: string) => html.replace(/<[^>]+>/g, '').replace(/&nbsp;/g, ' ').trim()

export default function NewTicket() {
  const [co, setCo] = useState<CreateOptions | null>(null)
  const [who, setWho] = useState<Options | null>(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [email, setEmail] = useState('')
  const [name, setName] = useState('')
  const [user, setUser] = useState<Hit | null>(null)
  const [hits, setHits] = useState<Hit[]>([])
  const [topicId, setTopicId] = useState(0)
  const [deptId, setDeptId] = useState(0)
  const [priority, setPriority] = useState(0)
  const [source, setSource] = useState('Phone')
  const [subject, setSubject] = useState('')
  const [body, setBody] = useState('')
  const [assignee, setAssignee] = useState('')
  const [notify, setNotify] = useState(true)
  const [note, setNote] = useState('')

  useEffect(() => {
    const fail = (e: unknown) => {
      if (e instanceof AuthError) location.href = '/scp/login.php'
      else setError(e instanceof Error ? e.message : t('Something went wrong'))
    }
    fetchCreateOptions().then((o) => {
      setCo(o)
      setTopicId(o.defaults.topicId)
      setPriority(o.defaults.priority)
      setSource(o.sources.some((s) => s.key === o.defaults.source) ? o.defaults.source : o.sources[0]?.key ?? '')
      if (o.canAssign) fetchOptions().then(setWho).catch(() => {})
    }).catch(fail)
  }, [])

  // known requesters appear while typing an address or a name
  useEffect(() => {
    if (user || email.trim().length < 2) { setHits([]); return }
    const id = setTimeout(() => findUsers(email.trim()).then(setHits).catch(() => {}), 250)
    return () => clearTimeout(id)
  }, [email, user])

  const rich = !!co?.richText
  const empty = rich ? !visible(body) : !body.trim()

  async function submit(e: React.FormEvent) {
    e.preventDefault()
    if (!co || busy) return
    setBusy(true)
    setError('')
    try {
      const r = await createTicket(co.csrf, {
        uid: user?.id, email, name, topicId, deptId: deptId || undefined, priority, source, subject,
        text: rich ? visible(body) : body, html: rich ? body : undefined,
        assignee: assignee || undefined, notify, note: note.trim() || undefined,
      })
      window.dispatchEvent(new Event('st-changed'))
      location.hash = `#/ticket/${r.id}`
    } catch (err) {
      if (err instanceof AuthError) location.href = '/scp/login.php'
      else setError(err instanceof Error ? err.message : t('Something went wrong'))
    } finally {
      setBusy(false)
    }
  }

  if (!co) return <section className="newticket">{error ? <div className="state err">{error}</div> : <div className="state">{t('Loading…')}</div>}</section>
  return (
    <section className="newticket" aria-label={t('Open a New Ticket')}>
      <h1>{t('Open a New Ticket')}</h1>
      <form onSubmit={submit}>
        <fieldset>
          <legend>{t('User Information')}</legend>
          {user ? (
            <div className="chosen">
              <span><strong>{user.name}</strong> &lt;{user.email}&gt;</span>
              <button type="button" className="link" onClick={() => { setUser(null); setEmail(''); setName('') }}>{t('Change')}</button>
            </div>
          ) : (
            <>
              <label className="dfield">
                <span>{t('Email Address')}</span>
                <input type="text" value={email} autoComplete="off" onChange={(e) => setEmail(e.target.value)} />
              </label>
              {hits.length > 0 && (
                <ul className="hits" role="listbox">
                  {hits.map((h) => (
                    <li key={h.id}><button type="button" role="option" onClick={() => { setUser(h); setHits([]) }}>{h.name} <small>{h.email}</small></button></li>
                  ))}
                </ul>
              )}
              <label className="dfield">
                <span>{t('Full Name')}</span>
                <input type="text" value={name} onChange={(e) => setName(e.target.value)} />
              </label>
            </>
          )}
        </fieldset>

        <fieldset>
          <legend>{t('Ticket Information and Options')}</legend>
          <div className="grid2">
            <label className="dfield">
              <span>{t('Help Topic')}</span>
              <select value={topicId} onChange={(e) => setTopicId(Number(e.target.value))}>
                <option value={0}>— {t('Select Help Topic')} —</option>
                {co.topics.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}
              </select>
            </label>
            <label className="dfield">
              <span>{t('Department')}</span>
              <select value={deptId} onChange={(e) => setDeptId(Number(e.target.value))}>
                <option value={0}>— {t('System Default')} —</option>
                {co.depts.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}
              </select>
            </label>
            <label className="dfield">
              <span>{t('Priority')}</span>
              <select value={priority} onChange={(e) => setPriority(Number(e.target.value))}>
                {co.priorities.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}
              </select>
            </label>
            <label className="dfield">
              <span>{t('Ticket Source')}</span>
              <select value={source} onChange={(e) => setSource(e.target.value)}>
                {co.sources.map((x) => <option key={x.key} value={x.key}>{x.name}</option>)}
              </select>
            </label>
            {co.canAssign && who && (
              <label className="dfield">
                <span>{t('Assign To')}</span>
                <select value={assignee} onChange={(e) => setAssignee(e.target.value)}>
                  <option value="">— {t('Select an Agent OR a Team')} —</option>
                  {who.agents.length > 0 && <optgroup label={t('Agents')}>{who.agents.map((a) => <option key={a.key} value={a.key}>{a.name}</option>)}</optgroup>}
                  {who.teams.length > 0 && <optgroup label={t('Teams')}>{who.teams.map((a) => <option key={a.key} value={a.key}>{a.name}</option>)}</optgroup>}
                </select>
              </label>
            )}
          </div>
          <label className="dfield">
            <span>{t('Issue Summary')}</span>
            <input type="text" value={subject} onChange={(e) => setSubject(e.target.value)} />
          </label>
          <div className="dfield">
            <span>{t('Issue Details')}</span>
            <div className="composer">
              {rich
                ? <RichEditor initial="" onChange={setBody} placeholder="" label={t('Issue Details')} />
                : <textarea rows={8} value={body} onChange={(e) => setBody(e.target.value)} aria-label={t('Issue Details')} />}
            </div>
          </div>
          <label className="dfield">
            <span>{t('Internal Note')}</span>
            <textarea rows={3} value={note} onChange={(e) => setNote(e.target.value)} placeholder={t('Notes are never emailed to the requester.')} />
          </label>
          <label className="dcheck"><input type="checkbox" checked={notify} onChange={(e) => setNotify(e.target.checked)} /> {t('Send alert to user')}</label>
        </fieldset>

        {error && <div className="state err" role="alert">{error}</div>}
        <div className="dfoot">
          <a className="btn" href="#/">{t('Cancel')}</a>
          <button type="submit" className="send" disabled={busy || !email.trim() && !user || !subject.trim() || empty}>{busy ? t('Working…') : t('Create Ticket')}</button>
        </div>
      </form>
    </section>
  )
}
