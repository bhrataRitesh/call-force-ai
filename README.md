# Call Force AI — Super-Admin Panel

A full-stack Super-Admin Panel for an AI Voice Calling SaaS Platform, built with **Laravel 12** (PHP 8.2+, Sanctum, Database/Redis Queues, **Razorpay Test Mode** via `PaymentGatewayInterface`) and **Next.js App Router** (React, TypeScript, Tailwind CSS).

- **Live Frontend (Vercel):** https://call-force-ai.vercel.app
- **Live Backend API (Railway):** https://call-force-ai-production.up.railway.app
- **GitHub Repository:** https://github.com/bhrataRitesh/call-force-ai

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

# 2. Start Laravel API + Queue Worker (in separate terminals)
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
| **`super_admin`** | `superadmin@callforce.local` | Full access: Organizations, Agents, Packages, Payment Keys, Finance, Campaigns, Audit Logs |
| **`finance`** | `finance@callforce.local` | Dashboard, Finance Ledger & Margins, Package Read/History, Payments Read-Only (no key edits, no campaigns/deletes) |
| **`support`** | `support@callforce.local` | Organizations (view/edit/toggle), Agents (CRUD), Campaigns (create/pause/resume/stop); blocked from Finance & Payment keys |

### Admin 2FA Verification
- Admins can toggle **2FA Login (`ON`/`OFF`)** from the bottom of the left sidebar (`POST /api/auth/toggle-2fa`).
- When enabled, `/login` prompts for a 6-digit verification code (`POST /api/auth/verify-2fa`).
- For deterministic reviewer testing in local/non-production (`APP_ENV=local` / `testing`), `AUTH_2FA_TEST_CODE=123456` (defined in `backend/.env.example`) is accepted.

---

## Auditor Verification Checklist

1. **RBAC Enforcement (API + UI):**
   - Sign in as `support@callforce.local` → Finance, Payments, and Audit Logs are hidden in the sidebar and return `403 Forbidden` on `/api/finance/ledger`, `/api/payments/settings`, and `/api/audit-logs`.
   - Sign in as `finance@callforce.local` → Campaigns and Audit Logs return `403 Forbidden`; `PUT /api/payments/settings` returns `403 Forbidden`.
2. **20,500+ Row Scale & Zero N+1:**
   - Seeder creates **55 Organizations**, **220 Agents**, **20,500 Call Transactions**, **4 Credit Packages**, **30 Package Purchases**, and **4 Campaigns**.
   - Visit `/dashboard`, `/organizations`, and `/finance` — all aggregations run in SQL with composite indexes (`(organization_id, created_at)`, `(agent_id, created_at)`), server-side pagination, and streaming CSV exports (`StreamedResponse`).
3. **Razorpay Test Mode & Webhook Idempotency:**
   - Visit `/payments` → keys are encrypted via `Crypt::encryptString()` and only masked values (e.g. `rzp_test••••XqGK`) are ever returned.
   - Visit `/organizations/44` → select a package → **Buy Credit Package (Razorpay Test)** → complete payment in Razorpay Test Mode (e.g. Netbanking → `Success`, or UPI `success@razorpay`) → `POST /api/webhooks/razorpay` verifies `X-Razorpay-Signature`, records the event ID in `processed_webhook_events` (`UNIQUE`), and credits the wallet once.
4. **Outbound Campaigns & Queued Fake Dialer:**
   - Visit `/campaigns` → launch a campaign with E.164 contacts (`+12025550101`, etc.).
   - Enforces E.164 validation, upload deduplication, `MAX_CAMPAIGN_CONTACTS=500`, **1 active campaign per agent**, and **cross-campaign active number conflict guard** per organization.
   - Live detail page (`/campaigns/[id]`) polls every 2.5s and supports **Pause**, **Resume**, **Stop** (cancels remaining `pending` contacts), and **Export Report CSV**.
5. **Bonus Features:**
   - **Audit Logs (`/audit-logs`):** Event-driven (`DomainAuditEvent` → `WriteAuditLogListener`) trail of mutations.
   - **Admin 2FA:** Per-admin toggle + `/api/auth/verify-2fa`.
   - **Queued Monthly Finance Email:** Trigger via **Queue Monthly Report** button on `/finance` (`SendMonthlyFinanceReportJob`).

---

## Running Automated Tests

```bash
cd backend && php artisan test
```

Covers (**8 passed, 62 assertions**):
1. **RBAC & 2FA (`RbacTest`)** — strict API enforcement across `super_admin`, `finance`, and `support` (200 vs 403) + 2FA OTP flow.
2. **Webhook Idempotency (`RazorpayWebhookIdempotencyTest`)** — signed `payment_link.paid` delivered twice credits the wallet **only once**; secret keys are masked in API responses.
3. **Finance Totals & Margin Filtering (`FinanceTest`)** — exact SQL math for revenue, cost, net profit, margin %, and `profit-only` / `loss-only` filters.
4. **Campaign Guards & Transitions (`CampaignTest`)** — E.164 validation, upload deduplication, 1-active-campaign-per-agent guard, cross-campaign number conflict guard, and `pause`/`resume`/`stop` (`pending` → `cancelled`).

---

## Architecture (LLD)

- **`/backend`** — Laravel 12 REST API following layered LLD:
  - **Backed Enums** (`app/Enums/`): `UserRole`, `CampaignStatus` (state transitions), `ContactStatus`.
  - **Readonly DTOs** (`app/DTOs/`): `CreateCampaignDTO`, `CampaignContactDTO`, `FinanceFilterDTO`.
  - **Contracts & Repositories** (`app/Contracts/`, `app/Repositories/`): `FinanceRepositoryInterface` → `EloquentFinanceRepository`, `CampaignRepositoryInterface` → `EloquentCampaignRepository`, `PaymentGatewayInterface` → `RazorpayPaymentGatewayService` (bound in `AppServiceProvider`).
  - **Services & Events** (`app/Services/`, `app/Events/`, `app/Listeners/`): `DashboardService` (30s cache), `FinanceService`, `CampaignService`, `DomainAuditEvent` → `WriteAuditLogListener`.
  - **FormRequests, Resources & Thin Controllers** (`app/Http/Requests/`, `app/Http/Resources/`, `app/Http/Controllers/Api/`).
- **`/frontend`** — Next.js App Router + TypeScript + Tailwind CSS UI in a restrained Linear/Stripe/GitHub aesthetic (`#0f172a` / `#1e293b` / `#334155`).

---

## Decisions

1. **Idempotent Payment Webhooks via `UNIQUE` Constraint + Row Locking:**
   `processed_webhook_events.stripe_event_id` has a database-level `UNIQUE` index. Inside `DB::transaction()`, we check/insert the event ID and lock the organization row (`Organization::whereKey($id)->lockForUpdate()->first()`), guaranteeing duplicate deliveries return `200 OK` (`already_processed`) without double-crediting. `PaymentGatewayInterface` decouples `RazorpayPaymentGatewayService` from `StripePaymentGatewayService`.
2. **Database-Portable SQL Aggregations & Composite Indexes:**
   `call_transactions` (seeded with 20,500+ rows) uses composite indexes on `(organization_id, created_at)`, `(agent_id, created_at)`, `status`, and `direction`. Monthly grouping uses a dialect helper (`strftime` on SQLite, `DATE_FORMAT` on MySQL, `DATE_TRUNC` on PostgreSQL) so the app runs zero-config on SQLite and scales directly to PostgreSQL/MySQL 8.
3. **Per-Organization Campaign Concurrency Guard:**
   `ProcessCampaignJob` counts active `dialing`/`in_progress` rows for the organization inside a transaction and dispatches at most `max_concurrent_calls - active_count` `DialCampaignContactJob`s, preventing an org from exceeding its concurrency cap.
4. **Prioritized vs. Skipped:**
   Prioritized strict API RBAC, webhook idempotency, 20k+ row query performance, audit logging, and PHPUnit coverage. Used `database` queue driver and SQLite defaults for zero-dependency local evaluation; Excel `.xlsx` binary parsing was kept to standard CSV upload/export (`fgetcsv` / `fputcsv`) to avoid heavy `ext-gd`/`ext-zip` PHP extension dependencies.
