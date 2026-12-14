import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'

// The app is served by osTicket at /scp/app/ (built into osTicket/upload/scp/app/).
// In development (npm run dev) requests to /scp/ go to a running osTicket.
const OSTICKET = process.env.OSTICKET_URL ?? 'http://localhost:8099'

export default defineConfig({
  base: '/scp/app/',
  plugins: [react()],
  build: {
    outDir: '../osTicket/upload/scp/app',
    emptyOutDir: true,
  },
  server: {
    proxy: { '/scp/app-api.php': { target: OSTICKET, changeOrigin: true } },
  },
})
