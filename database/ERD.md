# CaterEase database: entity-relationship diagram

Database `catering_management` (MySQL 8.0, InnoDB). Every table uses an
auto-numbered surrogate primary key. The diagram matches the database after
`schema.sql` plus all Laravel migrations.

```mermaid
erDiagram
    USERS ||--o| ADMINS : "is subtype"
    USERS ||--o| STAFF : "is subtype"
    USERS ||--o{ BOOKINGS : "places (customer)"
    PACKAGES ||--o{ BOOKINGS : "is booked in"
    BOOKINGS ||--o{ PAYMENTS : "is paid by"
    USERS ||--o{ FEEDBACK_REPORTS : "submits (customer)"
    BOOKINGS |o--o{ FEEDBACK_REPORTS : "is about"
    USERS |o--o{ FEEDBACK_REPORTS : "is assigned (staff)"
    FEEDBACK_REPORTS ||--o{ FEEDBACK_REPORT_ACTIONS : "has history"
    USERS ||--o{ FEEDBACK_REPORT_ACTIONS : "performs"
    USERS ||--o{ ACCOUNT_VIOLATIONS : "receives"
    USERS |o--o{ ACCOUNT_VIOLATIONS : "reviews / lifts / reviews appeal (admin)"
    USERS ||--o{ NOTIFICATIONS : "receives"

    USERS {
        bigint user_id PK
        varchar full_name
        varchar email UK
        varchar password_hash
        varchar role "customer | staff | admin"
        datetime created_at
    }
    ADMINS {
        bigint admin_id PK
        bigint user_id FK,UK
    }
    STAFF {
        bigint staff_id PK
        bigint user_id FK,UK
        varchar job_title
    }
    PACKAGES {
        bigint package_id PK
        varchar name UK
        text description
        decimal price_per_guest "> 0"
        int minimum_guests "> 0"
        int maximum_guests "null or >= minimum_guests"
        boolean is_active
        boolean is_featured
        timestamp featured_at
        datetime created_at
    }
    BOOKINGS {
        bigint booking_id PK
        bigint customer_id FK
        bigint package_id FK
        date event_date
        time event_time
        int guest_count "> 0"
        varchar venue
        varchar contact_number
        text special_requests
        decimal quoted_total "price when booked"
        varchar status "pending | confirmed | in_preparation | completed | cancelled"
        datetime created_at
        datetime updated_at
    }
    PAYMENTS {
        bigint payment_id PK
        bigint booking_id FK
        decimal amount "> 0"
        varchar payment_method "Cash | Online (older rows: Online (GCash/Card))"
        varchar status "pending | paid | failed | refunded"
        datetime paid_at
        datetime created_at
    }
    FEEDBACK_REPORTS {
        bigint report_id PK
        bigint customer_id FK
        bigint booking_id FK "optional"
        varchar category "feedback | complaint | booking_issue | suggestion"
        tinyint rating "null or 1-5"
        varchar subject
        text message
        varchar status "pending | under_review | in_progress | resolved | rejected"
        bigint assigned_to FK "staff, optional"
        text admin_response
        datetime responded_at
        timestamp created_at
        timestamp updated_at
    }
    FEEDBACK_REPORT_ACTIONS {
        bigint action_id PK
        bigint report_id FK
        bigint user_id FK
        varchar action
        varchar from_status
        varchar to_status
        text note
        boolean is_internal
        timestamp created_at
    }
    ACCOUNT_VIOLATIONS {
        bigint violation_id PK
        bigint user_id FK
        varchar category
        text description
        varchar severity "low | medium | high"
        tinyint level "1-4"
        varchar source "automated | admin"
        varchar status "suspected | confirmed | dismissed"
        varchar action "none | warning | restriction | suspension"
        text action_reason
        datetime restriction_expires_at
        datetime restriction_lifted_at
        text lift_reason
        bigint lifted_by FK
        bigint reviewed_by FK
        datetime reviewed_at
        char notification_id
        text appeal_message
        varchar appeal_status "null | pending | accepted | rejected"
        datetime appeal_submitted_at
        text appeal_response
        datetime appeal_reviewed_at
        bigint appeal_reviewed_by FK
        timestamp created_at
        timestamp updated_at
    }
    NOTIFICATIONS {
        char id PK "UUID"
        varchar type
        varchar notifiable_type
        bigint notifiable_id "user_id"
        text data "JSON message"
        timestamp read_at
        timestamp created_at
        timestamp updated_at
    }
```

## Supertype and subtypes

`USERS` is a supertype with two subtypes, `ADMINS` and `STAFF`.
`users.role` is the subtype discriminator:

- **Disjoint:** an account has one role, so it appears in at most one subtype table.
- **Partial:** customers have no subtype row.

Role changes keep the subtype tables in step automatically (`App\Services\RoleSubtypes`,
called whenever a user is created or their role changes). Each subtype row is
deleted along with its user.

## Integrity constraints

**Entity integrity.** Every table has a non-null primary key. `users.email`,
`packages.name`, `admins.user_id` and `staff.user_id` are also unique.

**Referential integrity.** Every foreign key points to an existing row. On delete:

| Foreign key | On delete | Reason |
|---|---|---|
| `admins.user_id`, `staff.user_id` | Cascade | A subtype row has no meaning without its user. |
| `feedback_report_actions.report_id` | Cascade | History belongs to its report. |
| All others (bookings, payments, reports, violations) | Restrict | Bookings, payments and reviews are business records and must be kept. The app refuses to delete a user who has any. |

**Domain constraints (CHECK).** Status, role, category, rating, level, payment method,
guest counts, prices and amounts are limited to the values shown in the diagram. The
database enforces them as well as the application, so a value entered any other way
(MySQL Workbench, a script) is still rejected.

## Design notes

- **3NF.** Package details are not copied into bookings, and a booking's payment
  status is read from `payments` rather than stored twice.
- **`bookings.quoted_total`** is the price agreed when the customer booked. It is
  not derived from the current package price, because package prices can change later.
- **`feedback_reports.customer_id`** is needed because `booking_id` is optional. When
  a booking is given, the application requires it to be one of the customer's own.
- **`notifications.data`** is Laravel's built-in notification table. It stores
  each message as JSON and is never searched by its contents.

## Framework tables (not shown)

Laravel also uses `personal_access_tokens` (login tokens), `cache` and
`cache_locks` (rate limits), `migrations`, and `sessions`, `jobs`, `job_batches`,
`failed_jobs` and `password_reset_tokens`. The last five are empty because the
app uses token logins and runs no background jobs.
