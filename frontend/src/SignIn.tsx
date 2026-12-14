import { useEffect, useRef, useState, type FormEvent } from 'react'
import { t } from './i18n'

/* The sign-in and password reset screens. Nobody is signed in yet, so they talk to signin-api.php. */
type Config = {
  message: string; banner: string; csrf: string; allowReset: boolean; company: string; logo: string; home: string
  signedIn: boolean; dest: string; twofa: { fields: { name: string; label: string; hint: string }[] } | null
  challenge: string; external: string[]
}
type Reply = { status?: string; redirect?: string; message?: string; showReset?: boolean; reload?: boolean }
const API = '/scp/signin-api.php'

async function call(route: string, csrf?: string, form?: HTMLFormElement | Record<string, string>): Promise<{ code: number; body: Reply & Partial<Config> }> {
  const init: RequestInit = { credentials: 'same-origin', headers: { Accept: 'application/json' }, cache: 'no-store' }
  if (form) {
    const data = form instanceof HTMLFormElement ? new URLSearchParams(new FormData(form) as unknown as Record<string, string>) : new URLSearchParams(form)
    init.method = 'POST'
    init.body = data
    init.headers = { ...init.headers, 'X-CSRFToken': csrf ?? '', 'Content-Type': 'application/x-www-form-urlencoded' }
  }
  const res = await fetch(`${API}?r=${route}`, init)
  let body = {}
  try { body = await res.json() } catch { /* not JSON */ }
  return { code: res.status, body }
}

// text the server drew itself (the banner, a bot check, single sign-on links): scripts in it must run too
function Html({ html, className }: { html: string; className?: string }) {
  const ref = useRef<HTMLDivElement>(null)
  useEffect(() => {
    const el = ref.current
    if (!el) return
    el.innerHTML = html
    el.querySelectorAll('script').forEach((old) => {
      const s = document.createElement('script')
      for (const a of Array.from(old.attributes)) s.setAttribute(a.name, a.value)
      s.text = old.text
      old.replaceWith(s)
    })
  }, [html])
  return <div ref={ref} className={className} />
}

function Shell({ cfg, children }: { cfg: Config | null; children: React.ReactNode }) {
  return (
    <div className="signin">
      <main className="signin-box">
        <a className="signin-back" href={cfg?.home ?? '/'} aria-label={t('Back to Main')}>←</a>
        {cfg && <a href="/scp/index.php" className="signin-logo"><img src={cfg.logo} alt={'osTicket :: ' + t('Staff Control Panel')} /></a>}
        {children}
        {cfg && <footer className="signin-foot">{t('Copyright')} © {cfg.company}</footer>}
      </main>
      <p className="signin-powered">{t('Powered by')} <a href="http://www.osticket.com" target="_blank" rel="noreferrer">osTicket</a></p>
    </div>
  )
}

function useConfig() {
  const [cfg, setCfg] = useState<Config | null>(null)
  const [err, setErr] = useState('')
  const load = () => call('config').then(({ body }) => {
    const c = body as Config
    if (c.signedIn) location.href = c.dest
    else setCfg(c)
  }).catch(() => setErr(t('Something went wrong')))
  useEffect(() => { load() }, [])
  return { cfg, err, load, setCfg }
}

function Login({ cfg, reload }: { cfg: Config; reload: () => void }) {
  const [msg, setMsg] = useState(cfg.message)
  const [bad, setBad] = useState(false)
  const [reset, setReset] = useState(false)
  const [busy, setBusy] = useState(false)
  const [csrf, setCsrf] = useState(cfg.csrf)
  useEffect(() => { setCsrf(cfg.csrf) }, [cfg.csrf])
  const second = !!cfg.twofa

  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    const form = e.currentTarget
    setBusy(true)
    try {
      const { body } = await call(second ? 'twofa' : 'login', csrf, form)
      if (body.status === 'ok' && body.redirect) { location.href = body.redirect; return }
      if (body.status === 'twofa' || body.reload) { reload(); return }
      setMsg(body.message || t('Invalid login')); setBad(true)
      if (body.showReset) setReset(true)
      const pw = form.elements.namedItem('passwd') as HTMLInputElement | null
      if (pw) { pw.value = ''; pw.focus() }
      // bot-check tokens are single use
      ;(window as unknown as { stTurnstileReset?: () => void }).stTurnstileReset?.()
    } catch { setMsg(t('Something went wrong')); setBad(true) }
    setBusy(false)
  }

  return (
    <>
      <h1 className="signin-msg" role={bad ? 'alert' : 'status'} data-bad={bad || undefined}>{msg}</h1>
      {cfg.banner && <Html html={cfg.banner} className="signin-banner" />}
      <form onSubmit={submit} autoComplete="on">
        {second ? (
          <>
            {cfg.twofa!.fields.map((f, i) => (
              <label key={f.name}>{f.label}
                <input type="text" name={f.name} inputMode="numeric" autoComplete="one-time-code" autoFocus={i === 0} autoCorrect="off" autoCapitalize="off" />
                {f.hint && <small>{f.hint}</small>}
              </label>))}
            <input type="hidden" name="do" value="2fa" />
            <button className="signin-btn" type="submit" disabled={busy}>{t('Verify')}</button>
          </>
        ) : (
          <>
            <input type="text" name="userid" placeholder={t('Email or Username')} aria-label={t('Email or Username')} autoComplete="username" autoFocus autoCorrect="off" autoCapitalize="off" required />
            <input type="password" name="passwd" maxLength={128} placeholder={t('Password')} aria-label={t('Password')} autoComplete="current-password" required />
            {cfg.challenge && <Html html={cfg.challenge} className="signin-challenge" />}
            <div className="signin-actions">
              {reset && cfg.allowReset ? <a href="#/reset">{t('Forgot My Password')}</a> : <span />}
              <button className="signin-btn" type="submit" disabled={busy}>{busy ? t('Verifying') : t('Log In')}</button>
            </div>
          </>
        )}
      </form>
      {!second && cfg.external.length > 0 && (
        <div className="signin-ext"><hr />{cfg.external.map((h, i) => <Html key={i} html={h} className="signin-extlink" />)}</div>
      )}
    </>
  )
}

function ResetRequest({ cfg }: { cfg: Config }) {
  const [sent, setSent] = useState(false)
  const [msg, setMsg] = useState(t('Enter your username or email address below'))
  const [bad, setBad] = useState(false)
  const [busy, setBusy] = useState(false)
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    setBusy(true)
    try {
      const { body } = await call('resetmail', cfg.csrf, e.currentTarget)
      if (body.status === 'sent') setSent(true)
      else { setMsg(body.message || t('Something went wrong')); setBad(true) }
    } catch { setMsg(t('Something went wrong')); setBad(true) }
    setBusy(false)
  }
  if (!cfg.allowReset) return <><h1 className="signin-msg" role="alert">{t('Password resets are disabled')}</h1><a className="signin-btn" href="#/login">{t('Log In')}</a></>
  if (sent) return (
    <>
      <h1 className="signin-msg">{t('A confirmation email has been sent')}</h1>
      <p className="signin-note">{t('If the information provided is valid a password reset email will be sent to the email address you have on file. Follow the link in the email to reset your password.')}</p>
      <a className="signin-btn" href="#/login">{t('Log In')}</a>
    </>
  )
  return (
    <>
      <h1 className="signin-msg" role={bad ? 'alert' : 'status'} data-bad={bad || undefined}>{msg}</h1>
      <form onSubmit={submit}>
        <input type="text" name="userid" placeholder={t('Email or Username')} aria-label={t('Email or Username')} autoFocus autoCorrect="off" autoCapitalize="off" required />
        <div className="signin-actions"><a href="#/login">{t('Back to Log In')}</a><button className="signin-btn" type="submit" disabled={busy}>{t('Send Email')}</button></div>
      </form>
    </>
  )
}

// the link in the reset email: confirm who you are and you are signed in
function ResetSet({ cfg, token }: { cfg: Config; token: string }) {
  const [msg, setMsg] = useState(t('Please enter your username or email'))
  const [bad, setBad] = useState(false)
  const [busy, setBusy] = useState(false)
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    setBusy(true)
    try {
      const { body } = await call('resetpass', cfg.csrf, e.currentTarget)
      if (body.status === 'ok' && body.redirect) { location.href = body.redirect; return }
      setMsg(body.message || t('Invalid login')); setBad(true)
    } catch { setMsg(t('Something went wrong')); setBad(true) }
    setBusy(false)
  }
  return (
    <>
      <h1 className="signin-msg" role={bad ? 'alert' : 'status'} data-bad={bad || undefined}>{msg}</h1>
      <form onSubmit={submit}>
        <input type="hidden" name="token" value={token} />
        <input type="text" name="userid" placeholder={t('Email or Username')} aria-label={t('Email or Username')} autoFocus autoCorrect="off" autoCapitalize="off" required />
        <div className="signin-actions"><span /><button className="signin-btn" type="submit" disabled={busy}>{t('Log In')}</button></div>
      </form>
    </>
  )
}

export default function SignIn() {
  const { cfg, err, load } = useConfig()
  const [hash, setHash] = useState(location.hash)
  useEffect(() => {
    const on = () => setHash(location.hash)
    addEventListener('hashchange', on)
    return () => removeEventListener('hashchange', on)
  }, [])
  const p = hash.replace(/^#\//, '').split('/')
  if (!cfg) return <Shell cfg={null}>{err ? <h1 className="signin-msg" role="alert">{err}</h1> : <p className="signin-note">{t('Loading…')}</p>}</Shell>
  return (
    <Shell cfg={cfg}>
      {p[0] === 'reset' ? (p[1] ? <ResetSet cfg={cfg} token={decodeURIComponent(p[1])} /> : <ResetRequest cfg={cfg} />) : <Login cfg={cfg} reload={() => load()} key={cfg.csrf + (cfg.twofa ? '2' : '1')} />}
    </Shell>
  )
}
