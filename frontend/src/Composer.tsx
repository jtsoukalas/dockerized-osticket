import { t } from './i18n'
import { useState } from 'react'
import { postEntry, AuthError, type Entry, type Ticket } from './api'

type Kind = 'reply' | 'note'
type ReplyTo = 'all' | 'user' | 'none'

export default function Composer({ ticket, onPosted }: { ticket: Ticket; onPosted: (e: Entry) => void }) {
  const [kind, setKind] = useState<Kind>(ticket.can.reply ? 'reply' : 'note')
  const [text, setText] = useState('')
  const [replyTo, setReplyTo] = useState<ReplyTo>('all')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  async function send() {
    if (!text.trim() || busy) return
    setBusy(true)
    setError('')
    try {
      const entry = await postEntry(ticket.csrf, { id: ticket.id, kind, text, replyTo: kind === 'reply' ? replyTo : undefined })
      onPosted(entry)
      setText('')
    } catch (e) {
      if (e instanceof AuthError) location.href = '/scp/login.php'
      else setError(e instanceof Error ? e.message : t('Something went wrong'))
    } finally {
      setBusy(false)
    }
  }

  const who = ticket.requester.name || ticket.requester.email
  return (
    <section className={`composer ${kind}`}>
      <div className="tabs" role="tablist">
        {ticket.can.reply && (
          <button role="tab" aria-selected={kind === 'reply'} className={kind === 'reply' ? 'on' : ''} onClick={() => setKind('reply')}>{t('Post reply')}</button>
        )}
        <button role="tab" aria-selected={kind === 'note'} className={kind === 'note' ? 'on' : ''} onClick={() => setKind('note')}>{t('Internal note')}</button>
      </div>
      <textarea
        value={text}
        onChange={(e) => setText(e.target.value)}
        onKeyDown={(e) => { if ((e.metaKey || e.ctrlKey) && e.key === 'Enter') send() }}
        placeholder={kind === 'reply' ? t('Write a reply to %s…', who) : t('Write a note only agents can see…')}
        rows={6}
        disabled={busy}
        aria-label={kind === 'reply' ? t('Reply') : t('Internal note')}
      />
      {error && <div className="state err" role="alert">{error}</div>}
      <div className="composer-foot">
        {kind === 'reply' ? (
          <label>
            {t('Send to')}{' '}
            <select value={replyTo} onChange={(e) => setReplyTo(e.target.value as ReplyTo)}>
              <option value="all">{t('Requester and collaborators')}</option>
              <option value="user">{t('Requester only')}</option>
              <option value="none">{t('Nobody (no email)')}</option>
            </select>
          </label>
        ) : (
          <span className="hint">{t('Notes are never emailed to the requester.')}</span>
        )}
        <span className="spacer" />
        <span className="hint">{t('Ctrl/⌘ + Enter')}</span>
        <button className="send" onClick={send} disabled={busy || !text.trim()}>
          {busy ? t('Posting…') : kind === 'reply' ? t('Post reply') : t('Post note')}
        </button>
      </div>
    </section>
  )
}
