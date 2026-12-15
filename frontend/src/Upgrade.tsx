import { useEffect, useRef, useState } from 'react'
import { adminGet, adminSend, AuthError } from './api'
import { t } from './i18n'

/* The upgrade wizard. It stands on its own (no menus): while an upgrade is pending the rest of the panel is locked. */
type St = {
  state: 'prereq' | 'upgrade' | 'done' | 'aborted' | 'rename' | 'nothing' | 'unsupported'
  notice: string; errors: string[]; version: string; stream: string; action: string
  patches: { version: string; title: string }[]
  checks: { ok: boolean; label: string; have: string }[]
  csrf: string
}
type Step = { status: 'more' | 'done' | 'aborted'; action?: string; errors?: string[] }

const GUIDE = 'https://docs.osticket.com/en/latest/Getting%20Started/Upgrade%20and%20Migration.html'
const msg = (e: unknown) => (e instanceof Error ? e.message : t('Something went wrong'))

export function Upgrader() {
  const [st, setSt] = useState<St | null>(null)
  const [err, setErr] = useState('')
  const [busy, setBusy] = useState(false)
  const [run, setRun] = useState<{ action: string; n: number } | null>(null)
  const alive = useRef(true)
  useEffect(() => () => { alive.current = false }, [])

  const load = () => adminGet<St>('upgradestate').then((d) => { setSt(d); setErr('') }).catch((e) => { if (e instanceof AuthError) location.href = '/scp/login.php'; else setErr(msg(e)) })
  useEffect(() => { load() }, [])

  if (!st) return <Frame><p className={err ? 'error' : 'muted'}>{err || t('Loading…')}</p></Frame>

  async function begin() {
    setBusy(true); setErr('')
    try { await adminSend('upgradeprereq', st!.csrf, {}); await load() } catch (e) { setErr(msg(e)) }
    setBusy(false)
  }
  // the work is done in slices; keep asking for the next one until the server says it is finished
  async function start() {
    let n = 0
    setErr(''); setRun({ action: st!.action, n })
    try {
      for (;;) {
        const r = await adminSend<Step>('upgradestep', st!.csrf, {})
        if (!alive.current) return
        n += 1
        if (r.status === 'more') { setRun({ action: r.action ?? '', n }); await new Promise((ok) => setTimeout(ok, 200)); continue }
        break
      }
    } catch (e) { setErr(msg(e)) }
    setRun(null)
    await load()
  }

  const done = st.state === 'done'
  return (
    <Frame>
      <h1>{done ? t('Upgrade Completed!') : st.state === 'aborted' ? t('Upgrade Aborted!') : st.state === 'upgrade' ? t('Migrate to osTicket %s', st.version) : t('osTicket Upgrader')}</h1>
      {err && <p className="error" role="alert">{err}</p>}
      {st.notice && <p className="error">{st.notice}</p>}

      {run && (
        <div className="dfield" role="status" aria-live="polite">
          <strong>{run.action}</strong><br />
          <span className="muted">{t('Please wait... while we upgrade your osTicket installation!')} {t('Still busy... smile #')}{run.n + 1}</span>
        </div>)}

      {!run && st.state === 'prereq' && (
        <>
          <p>{t('Thank you for being a loyal osTicket user!')}</p>
          <p>{t("The upgrade wizard will guide you every step of the way in the upgrade process. While we try to ensure that the upgrade process is straightforward and painless, we can't guarantee it will be the case for every user.")}</p>
          <h2>{t('Getting ready!')}</h2>
          <p>{t("Before we begin, we'll check your server configuration to make sure you meet the minimum requirements to run the latest version of osTicket.")}</p>
          <h3>{t('Prerequisites')}</h3>
          <p className="muted">{t('These items are necessary in order to run the latest version of osTicket.')}</p>
          <ul className="plain">{st.checks.map((c, i) => <li key={i}><span className={c.ok ? 'ok' : 'err'} aria-label={c.ok ? t('Yes') : t('No')}>{c.ok ? '✓' : '⚠'}</span> {c.label} — <strong>{c.have}</strong></li>)}</ul>
          <h3>{t('Highly Recommended')}</h3>
          <ul><li>{t("Back up the current database if you haven't done so already.")}</li><li>{t('Be patient. The upgrade process will take a couple of seconds.')}</li></ul>
          <div className="dfoot"><button type="button" className="send" disabled={busy} onClick={begin}>{busy ? t('Working…') : t('Start Upgrade Now') + ' »'}</button></div>
          <Tips />
        </>)}

      {!run && st.state === 'rename' && (
        <>
          <h2>{t('Configuration file rename required!')}</h2>
          <p>{t('To avoid possible conflicts, please take a minute to rename configuration file as shown below.')}</p>
          <p>{t('Rename file include/settings.php to include/ost-config.php and click continue below.')}</p>
          <p><code>mv include/settings.php include/ost-config.php</code></p>
          <p><a href={GUIDE} target="_blank" rel="noreferrer">{t('Upgrade Guide')}</a></p>
          <div className="dfoot"><button type="button" className="send" disabled={busy} onClick={begin}>{t('Continue')} »</button></div>
        </>)}

      {!run && st.state === 'upgrade' && (
        <>
          <p>{t('Thank you for taking the time to upgrade your osTicket installation!')}</p>
          <p><strong>{t("Please don't cancel or close the browser. Any errors at this stage will be fatal.")}</strong></p>
          <h2>{t('Applying updates to database stream: %s', st.stream)}</h2>
          <p>{t('In order to upgrade to this version of osTicket, a database migration is required. This upgrader will automatically apply the database patches shipped with osTicket since your last upgrade.')}</p>
          <p>{t('The upgrade wizard will now attempt to upgrade your database and core settings!')} {t('Below is a summary of the database patches to be applied.')}</p>
          <ul className="plain">{st.patches.map((p) => <li key={p.version}><strong>{p.version}</strong>{p.title && <>: {p.title}</>}</li>)}</ul>
          <div className="dfoot"><button type="button" className="send" onClick={start}>{t('Upgrade Now')}</button></div>
          <Tips />
        </>)}

      {st.state === 'aborted' && (
        <>
          <p><strong>{t('Upgrade aborted due to errors. Any errors at this stage are fatal.')}</strong></p>
          {st.errors.length ? <ul className="error">{st.errors.map((e, i) => <li key={i}>{e}</li>)}</ul> : <p className="error"><strong>{t('Internal error occurred')} - {t('Get technical help!')}</strong></p>}
          <p>{t('For details - please view %s or check your email.', t('System Logs'))} <a href="#/admin/logs">{t('System Logs')}</a></p>
          <h3>{t('What to do?')}</h3>
          <p>{t('Restore your previous version from backup and try again or seek help.')} <a href={GUIDE} target="_blank" rel="noreferrer">{t('Upgrade Guide')}</a></p>
        </>)}

      {st.state === 'done' && (
        <>
          <p>{t('Congratulations! osTicket upgrade has been completed successfully.')}</p>
          <p>{t('Please refer to %s for more information about changes and/or new features.', t('Release Notes'))} <a href="https://github.com/osTicket/osTicket/releases" target="_blank" rel="noreferrer">{t('Release Notes')}</a></p>
          <p>{t('Once again, thank you for choosing osTicket.')}</p>
          <div className="dfoot"><a className="send" href="#/">{t('Open the admin panel')}</a></div>
        </>)}

      {(st.state === 'nothing' || st.state === 'unsupported') && <div className="dfoot"><a className="btn" href="#/">{t('Back to the tickets')}</a></div>}
    </Frame>
  )
}

function Tips() {
  return (
    <div className="dfield">
      <h3>{t('Upgrade Tips')}</h3>
      <p>1. {t('Remember to back up your osTicket database')}</p>
      <p>2. {t('Refer to the Upgrade Guide for the latest tips')}: <a href={GUIDE} target="_blank" rel="noreferrer">{t('Upgrade Guide')}</a></p>
      <p>3. {t('If you experience any problems, you can always restore your files/database backup.')}</p>
    </div>
  )
}

function Frame({ children }: { children: React.ReactNode }) {
  return <div className="users admin" style={{ maxWidth: '46rem', margin: '2rem auto', padding: '0 1rem' }}>{children}</div>
}
