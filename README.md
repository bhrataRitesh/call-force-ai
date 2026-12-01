# Call Force AI — Super-Admin Panel

A full-stack Super-Admin Panel for an AI Voice Calling SaaS Platform, built with **Laravel 12** (PHP 8.2+, Sanctum, Database/Redis Queues, Stripe PHP SDK) and **Next.js App Router** (React, TypeScript, Tailwind CSS).

---

## Quick Setup (< 10 Commands)

```bash
# 1. Backend setup
cd backend
cp .env.example .env
composer install
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed

# 2. Start Laravel API + Queue Worker (in separate terminals or background)
php artisan serve --port=8000
php artisan queue:work --tries=3

# 3. Frontend setup & start
cd ../frontend
cp .env.example .env.local
npm install && npm run dev
```

Open [http://localhost:3000](http://localhost:3000).

---

## Seeded Test Logins

All seeded admin accounts use the password **`Password123!`**:

| Role | Email | Capabilities |
| :--- | :--- | :--- |
| **`super_admin`** | `superadmin@callforce.local` | Full access: Organizations, Agents, Packages, Stripe Keys, Finance, Campaigns, Audit Logs |
| **`finance`** | `finance@callforce.local` | Dashboard, Finance Ledger & Margins, Package Read/History, Stripe Read-Only (no key edits, no campaigns/deletes) |
| **`support`** | `support@callforce.local` | Organizations (view/edit/toggle), Agents (CRUD), Campaigns (create/pause/resume/stop); blocked from Finance & Stripe keys |

- **Admin 2FA:** Optional per-admin toggle in the sidebar. When enabled, `AUTH_2FA_TEST_CODE=123456` (from `backend/.env.example`) is accepted in non-production environments for deterministic testing.

---

## Running Tests

```bash
cd backend && php artisan test
```

Covers:
1. **RBAC & 2FA (`RbacTest`)** — strict API enforcement across `super_admin`, `finance`, and `support` (200 vs 403) + 2FA OTP flow.
2. **Stripe Webhook Idempotency (`StripeWebhookIdempotencyTest`)** — signed `checkout.session.completed` delivered twice credits the wallet **only once**; secret keys are masked in API responses.
3. **Finance Totals & Margin Filtering (`FinanceTest`)** — exact SQL math for revenue, cost, net profit, margin %, and `profit-only` / `loss-only` filters.
4. **Campaign Guards & Transitions (`CampaignTest`)** — E.164 validation, upload deduplication, 1-active-campaign-per-agent guard, cross-campaign number conflict guard, and `pause`/`resume`/`stop` (`pending` -> `cancelled`).

---

## Architecture

- **`/backend`** — Laravel 12 REST API (`/api/*`) with Sanctum token auth, role middleware (`RequireRole`), `AuditLogService`, streaming CSV exports (`StreamedResponse`), and queued jobs (`ProcessCampaignJob`, `DialCampaignContactJob`, `SendMonthlyFinanceReportJob`).
- **`/frontend`** — Next.js App Router + TypeScript + Tailwind CSS following a high-density Linear/Stripe/GitHub aesthetic (`#0f172a` / `#1e293b` / `#334155`).

---

## Decisions

1. **Idempotent Stripe Webhooks via `UNIQUE` Constraint + Row Locking:**
   `processed_webhook_events.stripe_event_id` has a database-level `UNIQUE` index. Inside `DB::transaction()`, we check/insert the event ID and lock the organization row (`Organization::whereKey($id)->lockForUpdate()->first()`), guaranteeing duplicate deliveries return `200 OK` (`already_processed`) without double-crediting.
2. **Database-Portable SQL Aggregations & Composite Indexes:**
   `call_transactions` (seeded with 20,500+ rows) uses composite indexes on `(organization_id, created_at)`, `(agent_id, created_at)`, `status`, and `direction`. Monthly grouping uses a dialect helper (`strftime` on SQLite, `DATE_FORMAT` on MySQL, `DATE_TRUNC` on PostgreSQL) so the app runs zero-config on SQLite and scales directly to PostgreSQL/MySQL 8.
3. **Per-Organization Campaign Concurrency Guard:**
   `ProcessCampaignJob` counts active `dialing`/`in_progress` rows for the organization inside a transaction and dispatches at most `max_concurrent_calls - active_count` `DialCampaignContactJob`s, preventing an org from exceeding its concurrency cap.
4. **Prioritized vs. Skipped:**
   Prioritized strict API RBAC, webhook idempotency, 20k+ row query performance, audit logging, and PHPUnit coverage. Used `database` queue driver and SQLite defaults for zero-dependency local evaluation; Excel `.xlsx` binary parsing was kept to standard CSV upload/export (`fgetcsv` / `fputcsv`) to avoid heavy `ext-gd`/`ext-zip` PHP extension dependencies.
