import { useEffect, useState } from 'react'
import { Dialog } from './Actions'
import {
  AuthError, deleteIssue, deleteIssueUpdate, editIssueUpdate, fetchIssue, fetchIssues, fetchIssueServices, issueMailTest, issueServiceAct, postIssueUpdate, saveIssue, setIssueVisibility,
  type IssueDetail, type IssueList, type IssueUpdate, type SvcList, type SvcRow,
} from './api'
import { t } from './i18n'

const msg = (e: unknown) => (e instanceof Error ? e.message : t('Something went wrong'))
const fail = (e: unknown, set: (m: string) => void) => { if (e instanceof AuthError) location.href = '/scp/login.php'; else set(msg(e)) }

function useLoad<T>(load: () => Promise<T>, deps: unknown[]) {
  const [data, setData] = useState<T | null>(null)
  const [error, setError] = useState('')
  const [n, setN] = useState(0)
  useEffect(() => {
    let live = true
    load().then((d) => { if (live) { setData(d); setError('') } }).catch((e) => { if (live) fail(e, setError) })
    return () => { live = false }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [...deps, n])
  return { data, error, reload: () => setN((x) => x + 1) }
}

const Sev = ({ k, label }: { k: string; label: string }) => <span className={'issue-badge sev-' + k}>{label}</span>
const Stage = ({ k, label }: { k: string; label: string }) => <span className={'issue-badge stage-' + k}>{label}</span>
const Notice = ({ err, note }: { err: string; note?: string }) => <>{err && <div className="state err" role="alert">{err}</div>}{note && <div className="state ok" role="status">{note}</div>}</>

/* ---- the list, with the admin cards ---- */
export function IssueListPage() {
  const { data, error, reload } = useLoad<IssueList>(fetchIssues, [])
  const [err, setErr] = useState('')
  const [note, setNote] = useState('')
  if (!data) return <div className="users"><Notice err={error} />{!error && <div className="state">{t('Loading…')}</div>}</div>
  const d = data
  async function vis(on: boolean) { try { await setIssueVisibility(d.csrf, on); reload() } catch (e) { fail(e, setErr) } }
  async function test() {
    setErr(''); setNote('')
    try { setNote((await issueMailTest(d.csrf)).message) } catch (e) { fail(e, setErr) }
  }
  return (
    <div className="users issues">
      <div className="usershead"><h1>{t('Issues & System Status')}</h1><a className="btn" href="#/issues/new">＋ {t('New issue')}</a></div>
      <Notice err={err} note={note} />
      {d.admin && d.public !== undefined && (
        <div className="issue-card">
          <label className="check"><input type="checkbox" checked={d.public} onChange={(e) => vis(e.target.checked)} /> <strong>{t('Show the System Status page to end users')}</strong></label>
          <p className="muted">{d.public ? t('Visible on the portal, in the menu and by link.') : t('Hidden: the menu link is removed and the page returns "not found". Heartbeat checks and unsubscribe links keep working.')}</p>
        </div>
      )}
      {d.admin && d.subscribers && (
        <div className="issue-card">
          <strong>{t('Email notifications')}</strong>
          <p className="muted">
            {t('%1$d confirmed subscriptions (%2$d addresses), %3$d waiting for confirmation.', d.subscribers.confirmed, d.subscribers.addresses, d.subscribers.pending)}{' '}
            {d.lastMail ? (d.lastMail.ok ? t('Last email sent %s.', d.lastMail.time) : <span className="error">{t('Last email failed %s: %s', d.lastMail.time, d.lastMail.error)}</span>) : t('No email has been sent yet.')}
          </p>
          <button type="button" className="btn" onClick={test}>{t('Send a test email to me')}</button>
          <p className="muted">{t('Uses the same mail settings as the notifications. If it fails, try Admin Panel › Emails › Diagnostic.')}</p>
        </div>
      )}
      <div className={'issue-banner state-' + d.overall}>{d.overall === 'operational' ? t('All systems operational') : d.overall === 'degraded' ? t('Some systems are degraded') : t('Some systems are down')}</div>
      <table className="utable">
        <thead><tr><th>{t('Issue')}</th><th>{t('Affected system')}</th><th>{t('Severity')}</th><th>{t('Stage')}</th><th>{t('Updated')}</th></tr></thead>
        <tbody>
          {d.rows.map((i) => (
            <tr key={i.id}>
              <td><a href={`#/issues/${i.id}`}><strong>{i.title}</strong></a></td>
              <td>{i.services.length ? i.services.map((s) => <span className="issue-chip" key={s.id}>{s.name}</span>) : '—'}</td>
              <td><Sev k={i.severity} label={i.severityLabel} /></td>
              <td><Stage k={i.stage} label={i.stageLabel} /></td>
              <td className="muted">{i.updated}</td>
            </tr>))}
          {!d.rows.length && <tr><td colSpan={5} className="muted">{t('No issues have been reported.')}</td></tr>}
        </tbody>
      </table>
    </div>
  )
}

/* ---- new or edit ---- */
export function IssueForm({ id }: { id?: number }) {
  const list = useLoad<IssueList>(fetchIssues, [])
  const one = useLoad<IssueDetail | null>(() => (id ? fetchIssue(id) : Promise.resolve(null)), [id])
  const [title, setTitle] = useState('')
  const [desc, setDesc] = useState('')
  const [sev, setSev] = useState('minor')
  const [svcs, setSvcs] = useState<number[]>([])
  const [ready, setReady] = useState(false)
  const [err, setErr] = useState('')
  const [busy, setBusy] = useState(false)
  const [del, setDel] = useState(false)
  useEffect(() => {
    if (!list.data || (id && !one.data)) return
    if (one.data) { setTitle(one.data.issue.title); setSev(one.data.issue.severity); setSvcs(one.data.issue.services.map((s) => s.id)) }
    setReady(true)
  }, [list.data, one.data, id])
  const l = list.data
  if (!l || !ready) return <div className="users"><Notice err={list.error || one.error} />{!(list.error || one.error) && <div className="state">{t('Loading…')}</div>}</div>
  async function save() {
    if (!l) return
    setBusy(true); setErr('')
    try { const r = await saveIssue(l.csrf, { id, title, description: desc, severity: sev, services: svcs }); location.hash = `#/issues/${r.id}` } catch (e) { fail(e, setErr); setBusy(false) }
  }
  async function remove() {
    if (!l || !id) return
    try { await deleteIssue(l.csrf, id); location.hash = '#/issues' } catch (e) { fail(e, setErr); setDel(false) }
  }
  return (
    <div className="users issues">
      <div className="usershead"><h1>{id ? t('Edit issue') : t('New issue')}</h1></div>
      <Notice err={err} />
      <div className="kbform">
        <label className="dfield"><span>{t('Title')}</span><input type="text" maxLength={200} value={title} autoFocus placeholder={t('e.g. Email delivery is delayed')} onChange={(e) => setTitle(e.target.value)} /></label>
        {!id && <label className="dfield"><span>{t('What is happening?')}</span><textarea rows={5} value={desc} placeholder={t('Shown to customers as the first update')} onChange={(e) => setDesc(e.target.value)} /></label>}
        <label className="dfield"><span>{t('Severity')}</span><select value={sev} onChange={(e) => setSev(e.target.value)}>{l.severities.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}</select></label>
        <fieldset className="dfield"><legend>{t('Affected services')}</legend>
          {!l.services.length && <p className="muted">{t('No services yet.')} <a href="#/issues/services">{t('Add services')}</a></p>}
          {l.services.map((s) => <label className="check" key={s.id}><input type="checkbox" checked={svcs.includes(s.id)} onChange={(e) => setSvcs(e.target.checked ? [...svcs, s.id] : svcs.filter((x) => x !== s.id))} /> {s.name}</label>)}
        </fieldset>
        <div className="dfoot">
          {id && l.admin && <button type="button" className="btn danger" onClick={() => setDel(true)}>{t('Delete issue')}</button>}
          <a className="btn" href={id ? `#/issues/${id}` : '#/issues'}>{t('Cancel')}</a>
          <button type="button" className="send" disabled={busy || !title.trim()} onClick={save}>{busy ? t('Working…') : id ? t('Save changes') : t('Create issue')}</button>
        </div>
      </div>
      {del && (
        <Dialog title={t('Delete issue')} onClose={() => setDel(false)}>
          <p>{t('Delete this issue and all of its updates? This cannot be undone.')}</p>
          <p className="muted">{t('Removes the issue, its updates and any subscriptions to it. Use this for issues created by mistake.')}</p>
          <div className="dfoot"><button type="button" className="btn" onClick={() => setDel(false)}>{t('Cancel')}</button><button type="button" className="send danger" onClick={remove}>{t('Delete issue')}</button></div>
        </Dialog>
      )}
    </div>
  )
}

/* ---- one issue: post an update and the timeline ---- */
function UpdateDialog({ u, csrf, onClose, onDone }: { u: IssueUpdate; csrf: string; onClose: () => void; onDone: () => void }) {
  const [body, setBody] = useState(u.body)
  const [pub, setPub] = useState(u.public)
  const [err, setErr] = useState('')
  async function save() { try { await editIssueUpdate(csrf, { uid: u.id, body, is_public: pub }); onDone() } catch (e) { fail(e, setErr) } }
  return (
    <Dialog title={t('Edit update')} onClose={onClose}>
      {err && <p className="error" role="alert">{err}</p>}
      <textarea rows={5} value={body} onChange={(e) => setBody(e.target.value)} />
      <p className="muted">{t('Editing does not email subscribers again.')}</p>
      <label className="check"><input type="checkbox" checked={pub} onChange={(e) => setPub(e.target.checked)} /> {t('Public update (shown on the status page)')}</label>
      <div className="dfoot"><button type="button" className="btn" onClick={onClose}>{t('Cancel')}</button><button type="button" className="send" disabled={!body.trim()} onClick={save}>{t('Save changes')}</button></div>
    </Dialog>
  )
}

export function IssuePage({ id }: { id: number }) {
  const { data, error, reload } = useLoad<IssueDetail>(() => fetchIssue(id), [id])
  const stages = useLoad<IssueList>(fetchIssues, [])
  const [body, setBody] = useState('')
  const [stage, setStage] = useState('')
  const [pub, setPub] = useState(true)
  const [err, setErr] = useState('')
  const [edit, setEdit] = useState<IssueUpdate | null>(null)
  const [del, setDel] = useState<IssueUpdate | null>(null)
  useEffect(() => { if (data) setStage(data.issue.stage) }, [data])
  if (!data) return <div className="users"><Notice err={error} />{!error && <div className="state">{t('Loading…')}</div>}</div>
  const { issue, updates, csrf } = data
  async function post() {
    setErr('')
    try { await postIssueUpdate(csrf, { id, body, stage, is_public: pub }); setBody(''); reload() } catch (e) { fail(e, setErr) }
  }
  async function remove(u: IssueUpdate) { try { await deleteIssueUpdate(csrf, u.id); setDel(null); reload() } catch (e) { fail(e, setErr); setDel(null) } }
  return (
    <div className="users issues">
      <nav className="kbcrumbs"><a href="#/issues">{t('Issues')}</a> <i aria-hidden="true">›</i> {issue.title}</nav>
      <div className="issue-card">
        <div className="usershead"><h1>{issue.title}</h1><span><Sev k={issue.severity} label={issue.severityLabel} /> <Stage k={issue.stage} label={issue.stageLabel} /> <a className="btn" href={`#/issues/${id}/edit`}>{t('Edit')}</a></span></div>
        <div className="muted">{t('Opened %s by %s', issue.created, issue.by)}{issue.resolved && ' · ' + t('Resolved %s', issue.resolved)}</div>
        {issue.services.length > 0 && <div>{t('Affects')}: {issue.services.map((s) => <span className="issue-chip" key={s.id}>{s.name}</span>)}</div>}
      </div>
      <Notice err={err} />
      <div className="issue-card">
        <h3>{t('Post an update')}</h3>
        <textarea rows={4} value={body} placeholder={t('What changed, what you are doing, any workaround…')} onChange={(e) => setBody(e.target.value)} />
        <div className="row">
          <label>{t('Stage')} <select value={stage} onChange={(e) => setStage(e.target.value)}>{(stages.data?.stages ?? []).map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}</select></label>
          <label className="check"><input type="checkbox" checked={pub} onChange={(e) => setPub(e.target.checked)} /> {t('Public update (shown on the status page)')}</label>
          <button type="button" className="send" disabled={!body.trim() && stage === issue.stage} onClick={post}>{t('Post update')}</button>
        </div>
      </div>
      <div className="issue-card">
        <h3>{t('Timeline')}</h3>
        {!updates.length && <p className="muted">{t('No updates yet.')}</p>}
        <ol className="issue-timeline">
          {updates.map((u) => (
            <li key={u.id} className={u.public ? 'public' : 'internal'}>
              <div className="muted"><strong>{u.staff}</strong> · {u.created} {u.stage && <Stage k={u.stage} label={u.stageLabel} />} {!u.public && <span className="issue-badge internal">{t('Internal')}</span>}</div>
              <div className="issue-body">{u.body}</div>
              {u.canTouch && <div className="issue-update-actions"><button type="button" className="link-btn" onClick={() => setEdit(u)}>{t('Edit')}</button> <button type="button" className="link-btn" onClick={() => setDel(u)}>{t('Delete')}</button></div>}
            </li>))}
        </ol>
      </div>
      {edit && <UpdateDialog u={edit} csrf={csrf} onClose={() => setEdit(null)} onDone={() => { setEdit(null); reload() }} />}
      {del && (
        <Dialog title={t('Delete')} onClose={() => setDel(null)}>
          <p>{t('Delete this update?')}</p>
          <div className="dfoot"><button type="button" className="btn" onClick={() => setDel(null)}>{t('Cancel')}</button><button type="button" className="send danger" onClick={() => remove(del)}>{t('Delete')}</button></div>
        </Dialog>
      )}
    </div>
  )
}

/* ---- services ---- */
function CheckForm({ s, csrf, types, onDone }: { s: SvcRow; csrf: string; types: { value: string; label: string }[]; onDone: () => void }) {
  const [type, setType] = useState(s.check.type)
  const [target, setTarget] = useState(s.check.target)
  const [expect, setExpect] = useState(s.check.expect)
  const [auto, setAuto] = useState(s.check.auto)
  const [err, setErr] = useState('')
  async function save() { try { await issueServiceAct(csrf, { action: 'check-save', id: s.id, type, target, expect, auto }); onDone() } catch (e) { fail(e, setErr) } }
  return (
    <details className="check-config">
      <summary>{t('Configure check')}</summary>
      {err && <p className="error" role="alert">{err}</p>}
      <label className="dfield"><span>{t('How is it checked?')}</span><select value={type} onChange={(e) => setType(e.target.value)}>{types.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</select></label>
      <label className="dfield"><span>{t('Address')}</span><input type="text" maxLength={255} value={target} placeholder="https://portal.example.com/health   or   mail.example.com:993" onChange={(e) => setTarget(e.target.value)} /></label>
      <label className="dfield"><span>{t('Expected HTTP code, or minutes allowed between heartbeats')}</span><input type="text" maxLength={16} value={expect} placeholder="200" onChange={(e) => setExpect(e.target.value)} /></label>
      <label className="check"><input type="checkbox" checked={auto} onChange={(e) => setAuto(e.target.checked)} /> {t('Mark the service as down after two failed checks, and back to operational when it passes again')}</label>
      {s.check.beatUrl && <p className="muted">{t('Have the monitored system request this address regularly (for example from cron with curl):')}<br /><code>{s.check.beatUrl}</code></p>}
      <button type="button" className="btn" onClick={save}>{t('Save check')}</button>
    </details>
  )
}

export function Services() {
  const { data, error, reload } = useLoad<SvcList>(fetchIssueServices, [])
  const [name, setName] = useState('')
  const [desc, setDesc] = useState('')
  const [err, setErr] = useState('')
  const [del, setDel] = useState<SvcRow | null>(null)
  if (!data) return <div className="users"><Notice err={error} />{!error && <div className="state">{t('Loading…')}</div>}</div>
  const d = data
  async function act(p: Record<string, unknown>) { setErr(''); try { await issueServiceAct(d.csrf, p); reload() } catch (e) { fail(e, setErr) } }
  return (
    <div className="users issues">
      <div className="usershead"><h1>{t('Services')}</h1></div>
      <p className="muted">{t('The systems customers depend on. Set a service to degraded or outage while an issue affects it.')}</p>
      <Notice err={err} />
      <table className="utable">
        <thead><tr><th>{t('Service')}</th><th>{t('Status')}</th><th>{t('Check')}</th><th /></tr></thead>
        <tbody>
          {d.rows.map((s, n) => (
            <tr key={s.id}>
              <td>
                {d.admin && d.rows.length > 1 && <span className="svc-order">
                  <button type="button" className="link-btn" disabled={n === 0} aria-label={t('Move up')} onClick={() => act({ action: 'move', id: s.id, dir: 'up' })}>▲</button>
                  <button type="button" className="link-btn" disabled={n === d.rows.length - 1} aria-label={t('Move down')} onClick={() => act({ action: 'move', id: s.id, dir: 'down' })}>▼</button>
                </span>} <strong>{s.name}</strong>
                {s.description && <div className="muted">{s.description}</div>}
                {d.admin && <CheckForm s={s} csrf={d.csrf} types={d.checkTypes} onDone={reload} key={s.id + s.check.type + s.check.target} />}
              </td>
              <td>{d.admin
                ? <select className={'state-' + s.state} value={s.state} onChange={(e) => act({ action: 'state', id: s.id, state: e.target.value })}>{d.states.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}</select>
                : <span className={'issue-badge state-' + s.state}>{s.stateLabel}</span>}</td>
              <td>
                {s.check.type ? (
                  <>
                    <span className={'check-dot ' + (s.check.ok === null ? 'unknown' : s.check.ok ? 'ok' : 'fail')} />{' '}
                    <span className="muted">{s.check.last ? `${s.check.msg} · ${s.check.last}` : t('Not run yet')}</span>
                    {s.check.autoDown && <div className="issue-badge state-outage">{t('Marked down by check')}</div>}
                    <div><button type="button" className="link-btn" onClick={() => act({ action: 'check-run', id: s.id })}>⟳ {t('Check now')}</button></div>
                  </>
                ) : <span className="muted">{t('Not checked')}</span>}
              </td>
              <td>{d.admin && <button type="button" className="link-btn" aria-label={t('Remove')} onClick={() => setDel(s)}>🗑</button>}</td>
            </tr>))}
          {!d.rows.length && <tr><td colSpan={4} className="muted">{t('No services yet.')}</td></tr>}
        </tbody>
      </table>
      {d.admin ? (
        <form className="row" onSubmit={async (e) => { e.preventDefault(); await act({ action: 'add', name, description: desc }); setName(''); setDesc('') }}>
          <input type="text" maxLength={120} required value={name} placeholder={t('Service name, e.g. Email fetching')} onChange={(e) => setName(e.target.value)} />
          <input type="text" maxLength={255} value={desc} placeholder={t('Short description (optional)')} onChange={(e) => setDesc(e.target.value)} />
          <button type="submit" className="send">{t('Add service')}</button>
        </form>
      ) : <p className="muted">{t('Only administrators can add or change services.')}</p>}
      {del && (
        <Dialog title={t('Remove')} onClose={() => setDel(null)}>
          <p>{t('Remove this service?')}</p>
          <div className="dfoot"><button type="button" className="btn" onClick={() => setDel(null)}>{t('Cancel')}</button><button type="button" className="send danger" onClick={() => { act({ action: 'delete', id: del.id }); setDel(null) }}>{t('Remove')}</button></div>
        </Dialog>
      )}
    </div>
  )
}
