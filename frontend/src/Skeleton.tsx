// Grey placeholder blocks shown while a screen loads, in the shape of what is coming (the dashboard has its own).
import { t } from './i18n'

const hidden = { position: 'absolute', width: 1, height: 1, overflow: 'hidden', clip: 'rect(0 0 0 0)', whiteSpace: 'nowrap' } as const
const widths = [92, 78, 86, 64, 80, 70]
const line = (i: number, extra = '') => <span className={'sk sk-line ' + extra} style={{ width: `${widths[i % widths.length]}%` }} key={i} />

// a generic page: a title and a couple of cards with lines of text
export function SkPage({ cards = 2 }: { cards?: number }) {
  return (
    <div className="sk-page" role="status" aria-busy="true" aria-label={t('Loading…')}>
      <span className="sk sk-title sk-h" />
      {Array.from({ length: cards }, (_, c) => <div className="dash-card" key={c}><span className="sk sk-line w30 sk-title" />{[0, 1, 2, 3].map((i) => line(i + c))}</div>)}
    </div>
  )
}

// rows of a table: one grey bar in each cell
export function SkRows({ cols, rows = 6 }: { cols: number; rows?: number }) {
  return <>{Array.from({ length: rows }, (_, r) => (
    <tr className="sk-row" key={r} aria-hidden={r > 0 ? true : undefined}>
      {Array.from({ length: cols }, (_, c) => <td key={c}>{r === 0 && c === 0 && <span style={hidden} role="status">{t('Loading…')}</span>}<span className="sk sk-line" style={{ width: `${widths[(r + c) % widths.length]}%`, margin: 0 }} /></td>)}
    </tr>
  ))}</>
}

// the ticket list: cards with a number, a subject and two facts
export function SkCards({ n = 6 }: { n?: number }) {
  return (
    <div className="cards sk-cards" role="status" aria-busy="true" aria-label={t('Loading…')}>
      {Array.from({ length: n }, (_, i) => (
        <div className="card sk-card" key={i}><span className="sk sk-line w40" /><span className="sk sk-line" style={{ width: `${widths[i % widths.length]}%` }} /><span className="sk sk-line w60" /></div>
      ))}
    </div>
  )
}

// one ticket: the header, the fields and the start of the conversation
export function SkTicket() {
  return (
    <div className="sk-page" role="status" aria-busy="true" aria-label={t('Loading…')}>
      <div className="dash-card"><span className="sk sk-title sk-h" /><span className="sk sk-line w60" /><span className="sk sk-line w30" /></div>
      <div className="dash-card">{[0, 1, 2, 3, 4].map((i) => <span className="sk sk-line" style={{ width: `${widths[i % widths.length]}%` }} key={i} />)}</div>
      <div className="dash-card"><span className="sk sk-line w40" /><span className="sk sk-chart" /></div>
    </div>
  )
}
