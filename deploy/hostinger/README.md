# Hostinger Deployment Configuration

This directory stores the Hostinger production configuration matching:
- **Backend API:** `apigalaxytesting271126.trpl25.com` (Laravel 12 outside `public_html`)
- **Frontend Web:** `galaxytesting271126.trpl25.com` (Hostinger Node.js Web Apps, Root Directory: `frontend`)

## Frontend (`galaxytesting271126.trpl25.com`)
Connect the GitHub repository in Hostinger **Node.js Web Apps** with:
- **Root Directory:** `frontend`
- **Node.js Version:** `22`
- **Build Command:** `npm run build` (uses `frontend/scripts/next-build.mjs` to cap Rust/libuv threads for Hostinger's 64-core LVE limits)
- **Output Directory:** `.next`
- **Environment Variables:**
  - `NEXT_PUBLIC_API_URL=https://apigalaxytesting271126.trpl25.com`
  - `NEXT_PUBLIC_SITE_URL=https://galaxytesting271126.trpl25.com`
  - `REVALIDATE_SECRET=<shared-secret-matching-backend>`
  - `NODE_OPTIONS=--max-old-space-size=1536`

## Backend (`apigalaxytesting271126.trpl25.com`)
Update from `production/main` over SSH without overwriting `.env`, `storage/`, or the database:
```bash
bash /home/u169077025/domains/apigalaxytesting271126.trpl25.com/repo/deploy/hostinger/update-backend-from-git.sh
```
