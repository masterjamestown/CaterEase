# CaterEase — Catering Management System

A **React + Laravel (PHP) + MySQL** full-stack application for an Information Management project: a single-page React frontend talking to a Laravel REST API. It uses no external services (no email, payment gateway or social login APIs); notifications are stored in the database and shown in the app.

## What you can do

- **Customer:** register and log in; browse packages (featured, top picks, most popular); book an event in Zamboanga City (barangay, street and landmark) and choose dishes where the package allows; edit a pending, unpaid booking; cancel within the policy; pay online (simulated, no real money moves); send feedback, ratings, complaints and booking problems; see notifications; manage the account name and password; view warnings and appeal them.
- **Staff:** review bookings, move them through their statuses, record cash payments and refunds, see the customer's contact number, work on reports assigned to them, and view booking analytics (without financial figures).
- **Admin:** everything staff can do, plus manage packages (prices, minimum and maximum guests, menus, visibility, featured), manage user roles, deactivate and reactivate user accounts, allow a customer more than one booking on the same date (for example a company booking a catering per department), reset a user's password with a temporary one, review feedback and reports, handle account violations and appeals, and view full analytics including revenue.

## Booking rules

These defaults live in `laravel-backend/config/caterease.php` and can be changed in `.env` (see `.env.example`). All days are Philippine time (Asia/Manila).

| Rule | Default |
|---|---|
| Notice needed for a new booking or a date change | 3 days |
| How far ahead bookings can be made | 365 days |
| Event start time | 06:00 to 22:00 |
| Guests per booking | up to 2,000 (a package may set a lower maximum) |
| New bookings per customer per day | 3 (cancelled bookings still count) |
| Pending bookings per customer at a time | 3 |
| Bookings per customer per event date | 1 (an admin can allow up to 10 for a customer who asks; that customer's daily and pending limits rise to match) |
| Editing a pending, unpaid booking | until the day before the event |
| Cancelling a confirmed booking online | up to 3 days before the event |
| Weekend surcharge | 15% |

**Second accounts.** The per-date limit applies per account. If a new booking has the same event date **and** the same contact number or street address (in the same barangay) as another customer's active booking, the booking still goes through, but the system records a *suspected* violation so an admin can review it under Violations and confirm or dismiss it.

## What to install

1. **PHP 8.3+**
2. **Composer** (PHP package manager)
3. **Node.js 20+** (comes with npm)
4. **MySQL Server 8.0.16+**
5. **MySQL Workbench**
6. **VS Code** and a web browser

## Step 1: Create the database

1. Open MySQL Workbench and connect to your **MySQL Server** instance.
2. Select **File → Open SQL Script…**, open `database/schema.sql`, and run it with the lightning ⚡ button. This creates the `catering_management` database and its base tables.

## Step 2: Set up the backend (Laravel)

Open a terminal in the `laravel-backend` folder:

```powershell
composer install
```
```powershell
Copy-Item .env.example .env
```

Open `.env` and set `DB_PASSWORD` to your MySQL password (and `DB_USERNAME` if it is not `root`). Then:

```powershell
php artisan key:generate
```
```powershell
php artisan migrate
```

**Do not skip `php artisan migrate`.** It adds everything `schema.sql` does not have: login tokens, booking contact numbers, featured packages, package guest limits and package menus, Zamboanga City barangays and booking addresses, notifications, account violations, feedback and reports, user account status (active or deactivated), and each customer's bookings-per-date limit. Migrations only add tables and columns; they never delete your data.

Optionally, add the sample packages, tiered by guest capacity from 10 to 2,000 guests, each with a sample menu, plus three halal packages. Either run `database/seed.sql` in MySQL Workbench, or run `php artisan db:seed --class=PackageSeeder`.

Start the API (keep this terminal open):

```powershell
php artisan serve
```

The API runs at `http://127.0.0.1:8000`.

## Step 3: Set up the frontend (React)

Open a second terminal in the `frontend` folder:

```powershell
npm install
```
```powershell
npm run dev
```

Open `http://127.0.0.1:5173`. The frontend forwards `/api` requests to the Laravel server from Step 2, so both must be running.

## Step 4: Create the first administrator

New accounts are always customers. Register one at `/register`, then make it an administrator in MySQL Workbench (use your own email):

```sql
USE catering_management;
UPDATE users SET role = 'admin' WHERE email = 'you@example.com';
INSERT IGNORE INTO admins (user_id) SELECT user_id FROM users WHERE email = 'you@example.com';
```

The second line adds the matching row to the `admins` subtype table. Role changes made in the app keep `admins` and `staff` in step automatically.

Log in again. From **User Accounts**, the admin can now promote other accounts to staff or admin.

## Step 5: Give the app its own MySQL account (recommended)

Steps 1–4 use `root`, which can do anything to every database. The running app only needs to read and change rows, so give it an account that can do nothing else (least privilege). In MySQL Workbench, logged in as root, run this with a strong password of your own:

```sql
CREATE USER 'caterease_app'@'127.0.0.1' IDENTIFIED BY 'ChooseAStrongPassword';
GRANT SELECT, INSERT, UPDATE, DELETE ON catering_management.* TO 'caterease_app'@'127.0.0.1';
FLUSH PRIVILEGES;
```

Then, in `laravel-backend/.env`:

```
DB_USERNAME=caterease_app
DB_PASSWORD=ChooseAStrongPassword
```

From the `laravel-backend` folder, run `php artisan config:clear` and restart `php artisan serve`.

This account cannot create, change or drop tables, so `php artisan migrate` will fail with it. To run migrations later, switch `DB_USERNAME` and `DB_PASSWORD` back to root, run `php artisan config:clear`, migrate, then switch back and run `php artisan config:clear` again.

## Running the automated tests

From the `laravel-backend` folder:

```powershell
php artisan test
```

The tests use a temporary in-memory SQLite database and never touch MySQL. If you ever ran `php artisan config:cache`, run `php artisan config:clear` first: the tests refuse to start while a cached configuration points them at a real database.

## Database tables

| Table | Purpose |
|---|---|
| `users` | Customers, staff and admins (the `role` column) |
| `admins`, `staff` | One row per admin or staff account (subtypes of `users`, kept in sync with `role`) |
| `packages` | Catering packages, prices, guest limits, visibility, featured flag and halal flag |
| `package_menu_items` | The dishes each package includes, grouped by course; some can be options the customer picks |
| `package_course_choices` | How many options the customer picks per course ("choose 2 main courses") |
| `barangays` | The 98 barangays of Zamboanga City (the service area) |
| `bookings` | Event bookings, their address and status |
| `booking_dishes` | The dishes each booking will be served (included dishes plus the customer's picks) |
| `payments` | Online and cash payments, and refunds |
| `notifications` | In-app notifications |
| `account_violations` | Warnings, restrictions, suspensions and appeals |
| `feedback_reports`, `feedback_report_actions` | Feedback, complaints, booking problems, and their history |
| `personal_access_tokens` | Login sessions (Laravel Sanctum) |

Laravel also creates its own `migrations`, `sessions`, `cache` and `jobs` tables. See [`database/ERD.md`](database/ERD.md) for the full diagram, keys and constraints.

## Project structure

- `frontend/` — React (Vite) single-page app
- `laravel-backend/` — Laravel REST API (`routes/api.php`, `app/Http/Controllers`, `app/Services`)
- `laravel-backend/database/migrations/` — the source of truth for the database structure
- `database/` — `schema.sql` (base tables), `seed.sql` (sample packages), `ERD.md`
