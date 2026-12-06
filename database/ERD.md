# CaterEase database design

Database `catering_management` (MySQL 8.0, InnoDB). The design is shown at the three
levels used in *Modern Database Management* (Hoffer, Ramesh & Topi): conceptual
(Ch. 2–3), logical/relational (Ch. 4) and physical (Ch. 5). All three match the
database after `schema.sql` plus all Laravel migrations.

## 1. Conceptual EER diagram

![CaterEase conceptual EER diagram](ERD.svg)

How the diagram follows the book's E-R rules:

- **Entities** are singular nouns in capitals (USER, BOOKING), each with a unique
  **identifier**, underlined.
- **Foreign keys are not drawn as attributes.** At the conceptual level an association
  is shown only as a relationship line, so `bookings.customer_id`, for example,
  appears as *USER places BOOKING*.
- **Relationships** are verb phrases, read from the "one" side to the "many" side,
  each with a **minimum and maximum cardinality** in crow's-foot notation. For
  example, a USER places zero or more BOOKINGs, and each BOOKING is placed by exactly
  one USER.
- **Optional participation** is shown with the circle. A FEEDBACK REPORT may be
  about one BOOKING or none, and may be assigned to one staff USER or none.
- **Supertype and subtypes (EER).** ADMIN and STAFF are **disjoint** ("d") subtypes
  of USER with **partial** specialization (single line: customers have no subtype).
  The subtype discriminator is `role`.
- **No multivalued or composite attributes remain.** Every attribute is single-valued,
  which is the condition for first normal form.

## 2. Relational schema (Ch. 4)

Primary key <ins>underlined</ins>; foreign keys in *italics*, followed by → and the relation they refer to.

- USER (<ins>user_id</ins>, full_name, email, password_hash, role, created_at)
- ADMIN (<ins>admin_id</ins>, *user_id* → USER)
- STAFF (<ins>staff_id</ins>, *user_id* → USER, job_title)
- PACKAGE (<ins>package_id</ins>, name, description, price_per_guest, minimum_guests, maximum_guests, is_active, is_featured, featured_at, created_at)
- BOOKING (<ins>booking_id</ins>, *customer_id* → USER, *package_id* → PACKAGE, event_date, event_time, guest_count, venue, contact_number, special_requests, quoted_total, status, created_at, updated_at)
- PAYMENT (<ins>payment_id</ins>, *booking_id* → BOOKING, amount, payment_method, status, paid_at, created_at)
- FEEDBACK_REPORT (<ins>report_id</ins>, *customer_id* → USER, *booking_id* → BOOKING, category, rating, subject, message, status, *assigned_to* → USER, admin_response, responded_at, created_at, updated_at)
- REPORT_ACTION (<ins>action_id</ins>, *report_id* → FEEDBACK_REPORT, *user_id* → USER, action, from_status, to_status, note, is_internal, created_at)
- ACCOUNT_VIOLATION (<ins>violation_id</ins>, *user_id* → USER, category, description, severity, level, source, status, action, action_reason, restriction_expires_at, restriction_lifted_at, lift_reason, *lifted_by* → USER, *reviewed_by* → USER, reviewed_at, notification_id, appeal_message, appeal_status, appeal_submitted_at, appeal_response, appeal_reviewed_at, *appeal_reviewed_by* → USER, created_at, updated_at)
- NOTIFICATION (<ins>id</ins>, type, notifiable_type, notifiable_id, data, read_at, created_at, updated_at)

Every relation is in **third normal form**. Each non-key attribute depends on the
whole key (there are no composite keys, so there are no partial dependencies) and
on nothing but the key (there are no transitive dependencies).

## 3. Physical tables (Ch. 5)

Table names are plural (`users`, `bookings`), following the Laravel convention.

```mermaid
erDiagram
    USERS ||--o| ADMINS : "is subtype"
    USERS ||--o| STAFF : "is subtype"
    USERS ||--o{ BOOKINGS : "places (customer)"
    PACKAGES ||--o{ BOOKINGS : "is chosen for"
    BOOKINGS ||--o{ PAYMENTS : "is paid by"
    USERS ||--o{ FEEDBACK_REPORTS : "submits (customer)"
    BOOKINGS |o--o{ FEEDBACK_REPORTS : "is subject of"
    USERS |o--o{ FEEDBACK_REPORTS : "is assigned (staff)"
    FEEDBACK_REPORTS ||--|{ FEEDBACK_REPORT_ACTIONS : "records"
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
