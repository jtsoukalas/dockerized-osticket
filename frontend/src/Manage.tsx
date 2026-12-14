import { useEffect, useState } from 'react'
import { AdminList, Fe, FormPage, Loading, Tabs, useForm, useLoad, useNote, Notice } from './Admin'
import { adminGet } from './api'
import RichEditor from './RichEditor'
import { t } from './i18n'

/* The Manage menu: one list and one form that are drawn from what the server describes
   (columns, actions, fields), so a help topic, an SLA plan, an API key or a page differ only on the server. */
type Opt = { id: number | string; name: string; group?: string }
type Field = { k: string; label: string; type: 'text' | 'number' | 'textarea' | 'check' | 'select' | 'readonly' | 'rich'; tab?: string; options?: Opt[]; none?: string; num?: boolean; zero?: string; text?: string; help?: string; readonly?: boolean; when?: [string, unknown] }
type Item = { isNew: boolean; title: string; fields: Field[]; values: Record<string, unknown>; tabs?: [string, string][]; extra?: { forms: { id: number; title: string; type?: string; fields: { id: number; label: string; type: string; visibility: string; name: string }[] }[] }; csrf: string }
type Row = { id: number; locked?: boolean }

export function ManageList({ res }: { res: string }) {
  const note = useNote()
  return (
    <AdminList<Row> fromServer title="" route="managelist" mass={`managemass&res=${res}`} params={{ res }} cols={[]} acts={[]} newHref={`#/admin/manage/${res}/new`} newLabel="" rowHref={(r) => `#/admin/manage/${res}/${r.id}`} empty={t('Nothing here yet')}>
      {() => (note ? <Notice note={note} /> : null)}
    </AdminList>
  )
}

const html = (s: string) => s.replace(/<[^>]+>/g, (m) => (/^<\/?(strong|em|b|i)>$/i.test(m) ? m : ''))
const Label = ({ s }: { s: string }) => <span dangerouslySetInnerHTML={{ __html: html(s) }} />

export function ManageForm({ res, id }: { res: string; id?: number }) {
  const { data, error } = useLoad<Item>(() => adminGet<Item>('manageitem', { res, id }), [res, id])
  const [v, setV] = useState<Record<string, unknown> | null>(null)
  const [tab, setTab] = useState('')
  const f = useForm(`managesave&res=${res}`, data?.csrf, `#/admin/manage/${res}`)
  useEffect(() => { if (data) { setV(data.values); setTab(data.tabs?.[0]?.[0] ?? '') } }, [data])
  if (!data || !v) return <Loading error={error} />
  const d = data
  const set = (k: string, x: unknown) => setV((c) => (c ? { ...c, [k]: x } : c))
  const shown = (fl: Field) => (!fl.when || v[fl.when[0]] === fl.when[1]) && (!d.tabs || fl.tab === tab)
  const title = d.isNew ? d.title : String(v.name ?? v.topic ?? v.key ?? v.apikey ?? v.ipaddr ?? d.title)
  return (
    <FormPage title={title} back={`#/admin/manage/${res}`} err={f.err} busy={f.busy} onSave={() => f.save({ ...v, id })} saveLabel={d.isNew ? t('Create') : t('Save Changes')}>
      {d.tabs && <Tabs cur={tab} onPick={setTab} tabs={d.tabs} />}
      {d.fields.filter(shown).map((fl) => {
        const val = v[fl.k]
        const err = <Fe e={f.fe[fl.k]} />
        if (fl.type === 'check') return <div key={fl.k} className="dfield">{fl.label && <span>{fl.label}</span>}<label className="check"><input type="checkbox" checked={!!val} onChange={(e) => set(fl.k, e.target.checked)} /> <Label s={fl.text ?? fl.label} /></label>{fl.help && <small className="muted">{fl.help}</small>}{err}</div>
        if (fl.type === 'rich') return <div key={fl.k} className="dfield"><span>{fl.label}</span><RichEditor initial={String(val ?? '')} onChange={(h) => set(fl.k, h)} placeholder={fl.label} label={fl.label} />{err}</div>
        if (fl.type === 'textarea') return <label key={fl.k} className="dfield"><span>{fl.label}</span><textarea rows={4} value={String(val ?? '')} onChange={(e) => set(fl.k, e.target.value)} />{err}</label>
        if (fl.type === 'select') {
          const none = fl.none !== undefined
          const groups = [...new Set((fl.options ?? []).map((o) => o.group ?? ''))]
          return (
            <label key={fl.k} className="dfield"><span>{fl.label}</span>
              <select value={String(val ?? '')} onChange={(e) => set(fl.k, fl.num ? Number(e.target.value) : e.target.value)}>
                {none && <option value={fl.num ? 0 : fl.zero ?? ''}>— {fl.none} —</option>}
                {groups.map((g) => { const os = (fl.options ?? []).filter((o) => (o.group ?? '') === g); const list = os.map((o) => <option key={String(o.id)} value={String(o.id)}>{o.name}</option>); return g ? <optgroup key={g} label={g}>{list}</optgroup> : list })}
              </select>{err}</label>)
        }
        if (fl.type === 'readonly') return <label key={fl.k} className="dfield"><span>{fl.label}</span><input type="text" readOnly value={String(val ?? '')} onFocus={(e) => e.currentTarget.select()} /></label>
        return <label key={fl.k} className="dfield"><span>{fl.label}</span><input type={fl.type === 'number' ? 'number' : 'text'} step="any" readOnly={fl.readonly && !d.isNew} value={String(val ?? '')} onChange={(e) => set(fl.k, e.target.value)} />{fl.help && <small className="muted">{fl.help}</small>}{err}</label>
      })}
      {d.tabs && tab === 'forms' && d.extra && <TopicForms extra={d.extra} v={v} set={set} />}
    </FormPage>
  )
}

/* the forms of a help topic: which ones are attached and which of their fields are switched on */
function TopicForms({ extra, v, set }: { extra: NonNullable<Item['extra']>; v: Record<string, unknown>; set: (k: string, x: unknown) => void }) {
  const attached = (v.forms as number[]) ?? []
  const enabled = (v.fields as number[]) ?? []
  const byId = new Map(extra.forms.map((x) => [x.id, x]))
  const addable = extra.forms.filter((x) => !attached.includes(x.id) && x.type !== 'T')
  const toggle = (fid: number, on: boolean) => set('fields', on ? [...enabled, fid] : enabled.filter((x) => x !== fid))
  return (
    <>
      <p className="muted">{t('Forms add their fields to the new ticket form for this help topic.')}</p>
      {attached.map((id) => {
        const F = byId.get(id)
        if (!F) return null
        return (
          <div key={id} className="dfield">
            <h3>{F.title}{F.type !== 'T' && <button type="button" className="btn danger" style={{ marginLeft: 12 }} onClick={() => { set('forms', attached.filter((x) => x !== id)); set('fields', enabled.filter((x) => !F.fields.some((y) => y.id === x))) }}>{t('Remove')}</button>}</h3>
            <table className="utable"><thead><tr><th>{t('Enable')}</th><th>{t('Label')}</th><th>{t('Type')}</th><th>{t('Visibility')}</th><th>{t('Variable')}</th></tr></thead>
              <tbody>{F.fields.map((x) => (
                <tr key={x.id}><td><input type="checkbox" checked={enabled.includes(x.id)} onChange={(e) => toggle(x.id, e.target.checked)} /></td><td>{x.label}</td><td>{x.type}</td><td>{x.visibility}</td><td>{x.name}</td></tr>))}</tbody></table>
          </div>)
      })}
      <select aria-label={t('Add a custom form')} value="" onChange={(e) => { const F = byId.get(Number(e.target.value)); if (F) { set('forms', [...attached, F.id]); set('fields', [...new Set([...enabled, ...F.fields.map((y) => y.id)])]) } }}>
        <option value="">— {t('Add a custom form')} —</option>{addable.map((x) => <option key={x.id} value={x.id}>{x.title}</option>)}
      </select>
    </>
  )
}
