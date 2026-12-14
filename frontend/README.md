# React staff screens (experimental, branch `react`)

A React + TypeScript app that talks to osTicket through `scp/app-api.php`, using the agent's own
staff session (same permissions as the classic panel). The classic panel stays; this is built
screen by screen next to it, at `/scp/app/`.

```bash
cd frontend
npm install
npm run dev        # http://localhost:5173/scp/app/ ; /scp/app-api.php is proxied to OSTICKET_URL (default http://localhost:8099)
npm run build      # writes osTicket/upload/scp/app/ (not committed; the release workflow builds it)
```

Screens so far: ticket list (views, sort, paging) and a read-only ticket page (details + thread). Next: reply box, notes, assign/close.
