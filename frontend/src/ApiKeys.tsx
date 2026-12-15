import { useState } from 'react'
import { adminSend } from './api'
import { t } from './i18n'

/* The full key is shown once, when it is made or replaced; afterwards only its start is kept. */
export function KeyReveal({ secret, note, onDone }: { secret: string; note?: string; onDone: () => void }) {
  const [copied, setCopied] = useState(false)
  const copy = async () => { try { await navigator.clipboard.writeText(secret); setCopied(true) } catch { /* the field can still be selected by hand */ } }
  return (
    <div className="issue-card" role="status">
      <h3>{t('Your new API key')}</h3>
      <p className="muted">{t('Copy it now. It is shown only once; afterwards only the start of the key can be seen.')}</p>
      {note && <p className="muted">{note}</p>}
      <div className="row">
        <input type="text" readOnly aria-label={t('API Key')} value={secret} onFocus={(e) => e.currentTarget.select()} style={{ fontFamily: 'ui-monospace, monospace', flex: 1, minWidth: 0 }} />
        <button type="button" className="btn" onClick={copy}>{copied ? t('Copied') : t('Copy')}</button>
      </div>
      <button type="button" className="btn" onClick={onDone}>{t('Done')}</button>
    </div>
  )
}

/* Replace the key of an existing record; the old one can keep working for a while so integrations can be switched. */
export function RotateKey({ id, csrf }: { id: number; csrf: string }) {
  const [grace, setGrace] = useState('0')
  const [out, setOut] = useState<{ secret: string; until: string } | null>(null)
  const [err, setErr] = useState('')
  const [busy, setBusy] = useState(false)
  const run = async () => {
    if (!confirm(t('Make a new key? Integrations that use the current key stop working when it is replaced.'))) return
    setBusy(true); setErr('')
    try { setOut(await adminSend<{ secret: string; until: string }>('manageapikeyrotate&res=apikey', csrf, { id, grace })) } catch (e) { setErr(e instanceof Error ? e.message : t('Something went wrong')) }
    setBusy(false)
  }
  if (out) return <KeyReveal secret={out.secret} note={out.until ? t('The previous key still works until %s', out.until) : undefined} onDone={() => location.reload()} />
  return (
    <div className="dfield">
      <span>{t('Replace the key')}</span>
      <div className="row">
        <select aria-label={t('The previous key keeps working')} value={grace} onChange={(e) => setGrace(e.target.value)}>
          <option value="0">{t('Stop the previous key now')}</option>
          <option value="1h">{t('Keep the previous key for 1 hour')}</option>
          <option value="24h">{t('Keep the previous key for 24 hours')}</option>
          <option value="7d">{t('Keep the previous key for 7 days')}</option>
        </select>
        <button type="button" className="btn danger" disabled={busy} onClick={run}>{t('Make a new key')}</button>
      </div>
      {err && <small className="error" role="alert">{err}</small>}
    </div>
  )
}
