import { useRef } from 'react'
import { t } from './i18n'

// A small rich-text box: bold, italic, lists, quote, link. The browser does the editing; the server
// cleans the HTML with osTicket's own sanitiser before it is stored.
const tools = (): { cmd: string; label: string; icon: string; arg?: string }[] => [
  { cmd: 'bold', label: t('Bold'), icon: 'B' },
  { cmd: 'italic', label: t('Italic'), icon: 'I' },
  { cmd: 'underline', label: t('Underline'), icon: 'U' },
  { cmd: 'insertUnorderedList', label: t('Bulleted list'), icon: '•' },
  { cmd: 'insertOrderedList', label: t('Numbered list'), icon: '1.' },
  { cmd: 'formatBlock', label: t('Quote'), icon: '❝', arg: 'blockquote' },
]

export default function RichEditor({ initial, onChange, placeholder, disabled, label }: {
  initial: string
  onChange: (html: string) => void
  placeholder: string
  disabled?: boolean
  label: string
}) {
  const box = useRef<HTMLDivElement>(null)
  const run = (cmd: string, arg?: string) => {
    box.current?.focus()
    document.execCommand(cmd, false, arg)
    onChange(box.current?.innerHTML ?? '')
  }
  const link = () => {
    const url = prompt(t('Link address (https://…)'))
    if (url && /^(https?:|mailto:)/i.test(url)) run('createLink', url)
  }
  return (
    <div className="rich">
      <div className="rich-bar" role="toolbar" aria-label={t('Formatting')}>
        {tools().map((x) => (
          <button key={x.cmd + (x.arg ?? '')} type="button" title={x.label} aria-label={x.label} disabled={disabled}
            onMouseDown={(e) => e.preventDefault()} onClick={() => run(x.cmd, x.arg)}>{x.icon}</button>
        ))}
        <button type="button" title={t('Link')} aria-label={t('Link')} disabled={disabled} onMouseDown={(e) => e.preventDefault()} onClick={link}>🔗</button>
      </div>
      <div
        ref={(el) => { box.current = el; if (el && !el.dataset.ready) { el.innerHTML = initial; el.dataset.ready = '1' } }}
        className="rich-box"
        contentEditable={!disabled}
        suppressContentEditableWarning
        role="textbox"
        aria-multiline="true"
        aria-label={label}
        data-placeholder={placeholder}
        onInput={(e) => onChange(e.currentTarget.innerHTML)}
        onPaste={(e) => {
          // paste as plain text: no styles or markup from other pages
          e.preventDefault()
          document.execCommand('insertText', false, e.clipboardData.getData('text/plain'))
        }}
      />
    </div>
  )
}
