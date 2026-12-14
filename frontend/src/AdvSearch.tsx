import { useEffect, useState } from 'react'
import { AuthError, fetchSearchChoices, type Adv, type Choice, type SearchChoices } from './api'
import { Dialog } from './Actions'
import { t } from './i18n'

function Multi({ label, items, value, onChange }: { label: string; items: Choice[]; value: string[]; onChange: (v: string[]) => void }) {
  if (!items.length) return null
  return (
    <fieldset className="dfield multi"><legend>{label}</legend>
      <div className="chips">
        {items.map((c) => (
          <label key={c.id} className={'chipbox' + (value.includes(c.id) ? ' on' : '')}>
            <input type="checkbox" checked={value.includes(c.id)} onChange={() => onChange(value.includes(c.id) ? value.filter((x) => x !== c.id) : [...value, c.id])} /> {c.name}
          </label>
        ))}
      </div>
    </fieldset>
  )
}

const Tri = ({ label, value, onChange, yes, no }: { label: string; value?: string; onChange: (v: string) => void; yes: string; no: string }) => (
  <label className="dfield"><span>{label}</span>
    <select value={value ?? ''} onChange={(e) => onChange(e.target.value)}>
      <option value="">—</option><option value="set">{yes}</option><option value="nset">{no}</option>
    </select>
  </label>
)

export default function AdvSearch({ initial, onSearch, onClose }: { initial: Adv; onSearch: (a: Adv) => void; onClose: () => void }) {
  const [ch, setCh] = useState<SearchChoices | null>(null)
  const [a, setA] = useState<Adv>(initial)
  const [error, setError] = useState('')
  useEffect(() => { fetchSearchChoices().then(setCh).catch((e) => (e instanceof AuthError ? (location.href = '/scp/login.php') : setError(e instanceof Error ? e.message : t('Something went wrong')))) }, [])
  const set = (patch: Adv) => setA({ ...a, ...patch })
  const period = (label: string, key: 'created' | 'updated' | 'closed' | 'due') => (
    <label className="dfield"><span>{label}</span>
      <select value={a[key] ?? ''} onChange={(e) => set({ [key]: e.target.value })}>
        <option value="">—</option>{ch?.periods.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
      </select>
    </label>
  )
  const go = () => {
    const clean: Adv = {}
    for (const [k, v] of Object.entries(a)) if (Array.isArray(v) ? v.length : v) (clean as Record<string, unknown>)[k] = v
    if (!Object.keys(clean).length) { setError(t('Choose at least one criterion')); return }
    onSearch(clean)
  }
  return (
    <Dialog title={t('Advanced Search')} onClose={onClose}>
      <div className="dscroll">
        {!ch && !error && <p className="muted">{t('Loading…')}</p>}
        {ch && (
          <>
            <label className="dfield"><span>{t('Keywords')}</span><input type="text" value={a.keywords ?? ''} onChange={(e) => set({ keywords: e.target.value })} /></label>
            <label className="dfield"><span>{t('Status')}</span>
              <select value={a.state ?? ''} onChange={(e) => set({ state: e.target.value })}>
                <option value="">—</option><option value="open">{t('Open')}</option><option value="closed">{t('Closed')}</option>
              </select>
            </label>
            <Multi label={t('Department')} items={ch.depts} value={a.dept ?? []} onChange={(v) => set({ dept: v })} />
            <Multi label={t('Help Topic')} items={ch.topics} value={a.topic ?? []} onChange={(v) => set({ topic: v })} />
            <Multi label={t('Priority')} items={ch.priorities} value={a.priority ?? []} onChange={(v) => set({ priority: v })} />
            <Multi label={t('Ticket Source')} items={ch.sources} value={a.source ?? []} onChange={(v) => set({ source: v })} />
            <Multi label={t('Assigned Staff')} items={ch.agents} value={a.agent ?? []} onChange={(v) => set({ agent: v })} />
            <Multi label={t('Assigned Team')} items={ch.teams} value={a.team ?? []} onChange={(v) => set({ team: v })} />
            <Tri label={t('Overdue')} value={a.overdue} onChange={(v) => set({ overdue: v })} yes={t('Yes')} no={t('No')} />
            <Tri label={t('Answered')} value={a.answered} onChange={(v) => set({ answered: v })} yes={t('Yes')} no={t('No')} />
            <Tri label={t('Assigned')} value={a.assigned} onChange={(v) => set({ assigned: v })} yes={t('Yes')} no={t('No')} />
            {period(t('Create Date'), 'created')}
            {period(t('Last Update'), 'updated')}
            {period(t('Close Date'), 'closed')}
            {period(t('Due Date'), 'due')}
          </>
        )}
      </div>
      {error && <p className="error" role="alert">{error}</p>}
      <div className="dfoot">
        <button type="button" className="btn" onClick={() => setA({})}>{t('Reset')}</button>
        <button type="button" className="btn" onClick={onClose}>{t('Cancel')}</button>
        <button type="button" className="send" disabled={!ch} onClick={go}>{t('Search')}</button>
      </div>
    </Dialog>
  )
}
