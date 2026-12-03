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

Run fresh migrations and populate the demo dataset (1 admin, 10 specialties, 20 doctors with weekly schedules, 50 patients, 200 appointments across statuses, and notifications):

```bash
php artisan migrate:fresh --seed
```

### 4. Start the Development Server

```bash
php artisan serve
```

The API will be available at `http://127.0.0.1:8000/api/v1` (health check: `GET /api/v1/health`).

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

- `Auth` — registration, login (`throttle:login`), logout, `/me`
- `Users` — shared `UserResource`
- `Specialties` — public catalog + admin CRUD/activation
- `Doctors` — public directory + admin creation + profile updates
- `Schedules` — weekly schedule blocks, blocked slots, and pure `SlotGenerator`
- `Appointments` — availability, transactional booking (`lockForUpdate` + PostgreSQL partial unique index), cancellation, atomic rescheduling, and status transitions
- `Admin` — aggregated dashboard metrics, doctor occupancy analytics, and user management
- `Notifications` — non-blocking appointment event notifications + read/unread endpoints
