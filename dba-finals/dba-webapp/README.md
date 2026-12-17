# Buffet Desk

Staff-facing PHP app for a buffet reservation database. It is a class DBA project: CRUD on six MySQL tables, plus a dashboard and reports. Every screen has a **Show SQL** panel so you can see the queries, not only the UI.

**Stack:** PHP 8 + PDO + MySQL 8. No login.

## Database schema

The full schema and seed data live in [`sql/buffet_reservation.sql`](sql/buffet_reservation.sql). Import that file to create `buffet_reservation` on your own machine.

| Table | Role |
|---|---|
| `customer` | Guests who book |
| `dining_table` | Physical tables and seat counts |
| `buffet_package` | Buffet packages and price per head |
| `reservation` | Customer + table + date/time + guests + status |
| `purchase` | Package lines on a reservation |
| `payment` | Payments against a reservation (partial OK) |

Seed includes 39 customers, 20 dining tables (8×4, 6×6, 4×10, 2×14), two packages, and 45 reservations with purchases and payments.

Re-running the SQL script **drops and recreates** all tables.

## Setup

1. Clone the repo.

2. Create the database (MySQL 8 CLI or phpMyAdmin):

   ```bash
   mysql -h 127.0.0.1 -u root -p < sql/buffet_reservation.sql
   ```

   Or in the MySQL client:

   ```sql
   SOURCE sql/buffet_reservation.sql;
   ```

3. Copy the local credentials example and set your MySQL password:

   ```bash
   copy config\db.local.php.example config\db.local.php
   # macOS/Linux: cp config/db.local.php.example config/db.local.php
   ```

   Defaults in [`config/db.php`](config/db.php) are `127.0.0.1`, port `3306`, database `buffet_reservation`, user `root`, empty password. `config/db.local.php` is gitignored so passwords stay off GitHub.

4. From the project folder:

   ```bash
   php -S localhost:8080
   ```

5. Open [http://localhost:8080](http://localhost:8080).

## Pages

| Page | File |
|---|---|
| Dashboard | `index.php` |
| Customers | `customers.php`, `customer_form.php` |
| Dining tables | `tables.php`, `table_form.php` |
| Packages | `packages.php`, `package_form.php` |
| Reservations | `reservations.php`, `reservation_form.php`, `reservation_view.php` |
| Reports | `reports.php` |

More assignment notes: [`docs/BUFFET_WEBAPP_PLAN.md`](docs/BUFFET_WEBAPP_PLAN.md).
