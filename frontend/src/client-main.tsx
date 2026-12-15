import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import './portal.css'
import { loadStrings } from './i18n'
import Portal from './Portal'

loadStrings().then(() =>
  createRoot(document.getElementById('root')!).render(
    <StrictMode>
      <Portal />
    </StrictMode>,
  ),
)
