# MediTurno Backend (Laravel + PostgreSQL)

REST API for **MediTurno** — medical appointment booking, schedule management, occupancy analytics, and in-app notifications.

- **Stack**: PHP 8.4, Laravel 13, Laravel Sanctum, PostgreSQL 16
- **Timezone**: `America/Guayaquil` (`UTC-05:00`)
- **API Contract**: [`docs/api.md`](../docs/api.md) (all endpoints prefixed with `/api/v1`)

## Requirements

- PHP 8.4+ with `pdo_pgsql`, `pgsql`, `mbstring`, `openssl`, `xml`, `curl`, `zip`
- Composer 2.x
- Docker & Docker Compose (for local PostgreSQL 16)

## Setup

### 1. Start PostgreSQL (Docker)

From the repository root:

```bash
docker compose up -d
```

This starts PostgreSQL 16 on port `55432` with databases `mediturno` and `mediturno_test`.

### 2. Install Dependencies & Configure `.env`

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```

Verify the PostgreSQL and MediTurno settings in `.env`:

```env
APP_TIMEZONE=America/Guayaquil

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=55432
DB_DATABASE=mediturno
DB_USERNAME=mediturno
DB_PASSWORD=mediturno

MEDITURNO_CANCELLATION_MIN_HOURS=2
MEDITURNO_BOOKING_MAX_DAYS_AHEAD=60
MEDITURNO_ALLOW_PATIENT_OVERLAP=false
```

### 3. Migrations & Seeders

Run fresh migrations and populate the multi-tenant demo dataset (1 central `super_admin` + 2 independent demo clinics: `clinica-norte` and `clinica-sur`):

```bash
php artisan migrate:fresh --seed
```

#### Demo Accounts (password: `password`)

- **Central Super Admin** (`/api/v1/central/*`, no `X-Tenant-Slug` header):
  - `superadmin@mediturno.test`
- **Clinic 1 — `clinica-norte`** (`X-Tenant-Slug: clinica-norte`, `cancellation_min_hours: 2`):
  - Admin: `admin@mediturno.test`
  - Doctor: `doctor@mediturno.test`
  - Patient: `patient@mediturno.test`
- **Clinic 2 — `clinica-sur`** (`X-Tenant-Slug: clinica-sur`, `cancellation_min_hours: 4`):
  - Admin: `admin@clinicasur.test`
  - Doctor: `doctor@clinicasur.test`
  - Patient: `patient@clinicasur.test`

### 4. Start the Development Server

```bash
php artisan serve
```

The API will be available at `http://127.0.0.1:8000/api/v1` (health check: `GET /api/v1/health`).
All clinic endpoints require either the `X-Tenant-Slug: <slug>` header or a matching subdomain (`{slug}.<domain>`).

## Running Tests (PHPUnit)

Tests run against the dedicated `mediturno_test` PostgreSQL database configured in `phpunit.xml`.

### Full Test Suite

```bash
php artisan test
```

### By Module / Test File

```bash
# Unit tests (Enums, SlotGenerator)
php artisan test --testsuite=Unit

# Authentication & Authorization
php artisan test tests/Feature/AuthTest.php tests/Feature/AuthorizationTest.php tests/Feature/AuthorizationMatrixTest.php

# Catalog (Specialties & Doctors)
php artisan test tests/Feature/SpecialtiesTest.php tests/Feature/DoctorsTest.php

# Schedules & Blocked Slots
php artisan test tests/Feature/SchedulesTest.php

# Availability, Appointments & Concurrency
php artisan test tests/Feature/AvailabilityTest.php tests/Feature/AppointmentsTest.php tests/Feature/AppointmentConcurrencyTest.php

# Admin Dashboard, Occupancy, Users & Notifications
php artisan test tests/Feature/AdminTest.php tests/Feature/NotificationsTest.php

# Multi-Tenancy (Resolution, Cross-Tenant Isolation, Central Admin & Per-Tenant Rules)
php artisan test tests/Feature/TenantResolutionTest.php tests/Feature/TenantIsolationTest.php tests/Feature/CentralTenantsTest.php tests/Feature/MultiTenantRulesAndConcurrencyTest.php

# End-to-End Flow & Query Budget (Zero N+1)
php artisan test tests/Feature/EndToEndAppointmentFlowTest.php tests/Feature/QueryBudgetTest.php
```

## Code Style (Laravel Pint)

```bash
# Check formatting
./vendor/bin/pint --test

# Auto-fix formatting
./vendor/bin/pint
```

## Architecture Overview

Domain modules live under `app/Modules/`:

- `Tenancy` — `TenantContext`, fail-closed `TenantScope` & `BelongsToTenant`, `TenantSettingsResolver`, `ResolveTenant` & `EnsureTenantMatch` middleware, `GET /api/v1/tenant`, central `super_admin` auth & `/api/v1/central/*` tenant management
- `Auth` — registration, login (`throttle:login`), logout, `/me`
- `Users` — shared `UserResource`
- `Specialties` — public catalog + admin CRUD/activation
- `Doctors` — public directory + admin creation + profile updates
- `Schedules` — weekly schedule blocks, blocked slots, and pure `SlotGenerator`
- `Appointments` — availability, transactional booking (`lockForUpdate` + PostgreSQL partial unique index), cancellation, atomic rescheduling, and status transitions
- `Admin` — aggregated dashboard metrics, doctor occupancy analytics, and user management
- `Notifications` — non-blocking appointment event notifications + read/unread endpoints
