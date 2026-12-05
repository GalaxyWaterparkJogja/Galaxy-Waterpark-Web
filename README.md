# Galaxy Waterpark Web

Official web application and content management dashboard for **Galaxy Waterpark Yogyakarta**.

> [!NOTE]
> **Repository History:** This repository contains a squashed baseline snapshot of the production-ready Hostinger build plus subsequent commits (`6ebb363` onward), rather than the full prior development commit history.

## Architecture

- **`frontend/`** — Next.js 16 (App Router, React 19, TypeScript) public site & admin dashboard.
  - Public routes (`/`, `/katalog`, `/promo`, `/event`, `/galeri`, `/ulasan`, `/sitemap.xml`, `/llms.txt`) use on-demand ISR (with a 1-hour safety-net TTL) invalidated automatically via a secret-authenticated server-to-server webhook (`/api/revalidate`) from Laravel whenever content is created, edited, deleted, or deployed (`php artisan public-cache:revalidate`).
  - Client-side image optimization converts uploaded images to WebP before upload.
- **`backend/`** — Laravel 12 REST API (PHP 8.2+, Sanctum authentication, MySQL/SQLite).
  - Public content endpoints (`/public/*`) and authenticated admin CRUD/moderation endpoints (`/admin/*`).
- **`deploy/hostinger/`** — Production Hostinger deployment configuration and update scripts for both the Next.js Node.js app and the Laravel backend.

## Local Development

### Backend (`backend/`)

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan storage:link
php artisan serve
```

Run backend tests:

```bash
cd backend
php artisan test
```

### Frontend (`frontend/`)

Requires Node.js `>= 20.9.0` (tested with Node 22).

```bash
cd frontend
npm install
npm run dev
```

Set `NEXT_PUBLIC_API_URL` (e.g. `http://127.0.0.1:8000`) and `NEXT_PUBLIC_SITE_URL` in `frontend/.env.local`.

Run frontend checks:

```bash
cd frontend
npm run typecheck
npm test
npm run lint
npm run build
```

## Deployment

See [deploy/hostinger/README.md](deploy/hostinger/README.md) for Hostinger Node.js Web Apps build settings and the non-destructive backend update script (`deploy/hostinger/update-backend-from-git.sh`).
