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

Screens: ticket list and ticket page (reply, notes, actions, relations, tasks), new ticket, advanced and saved searches, user directory and user page, organizations, the task list and task dialog, and the knowledgebase (FAQs, categories, canned responses), the dashboard, the agent directory and my profile.
