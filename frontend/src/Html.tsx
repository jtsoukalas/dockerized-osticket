import { useEffect, useRef } from 'react'

// text the server drew itself (the banner, a bot check, single sign-on links): scripts in it must run too
export function Html({ html, className }: { html: string; className?: string }) {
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
