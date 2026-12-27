# BugTrail

Database-driven defect lifecycle, QA and release tracker (PHP 8 + MySQL/MariaDB, runs on XAMPP, no internet needed after setup).
Design: minimal green/blue identity with colourful status and metric widgets.

## Setup (XAMPP, Windows/macOS/Linux)
1. Install XAMPP with PHP 8.x and MariaDB 10.4+ (CHECK constraints must be enforced). Start **Apache** and **MySQL**.
2. Copy this folder to `htdocs/bugtrail`.
3. Create the database, either way:
   - **phpMyAdmin:** Import `database/schema.sql`, then `database/seed.sql`; or
   - **Installer:** open `http://localhost/bugtrail/install.php` (localhost only, refuses to run if users exist).
4. Open `http://localhost/bugtrail/` and sign in.
5. DB credentials live only in `config/config.php` (default XAMPP `root` / empty password). For least privilege see `database/grants_demo.sql`.

## Demo accounts (all use password `Demo@1234`, DEMO DATA)
| Role | Email |
|---|---|
| Administrator | admin@bugtrail.local |
| Project Manager | manager@bugtrail.local |
| Developer | omar@bugtrail.local |
| QA Tester / Reporter / other developer | see Admin > Users or `database/seed.sql` |

## Reset
Admin > reset demo data re-runs `database/seed.sql`. **Warning: this empties every BugTrail table.**

## Layout
- `database/schema.sql` the single authoritative schema (tables, constraints, indexes, immutable-history triggers, 4 views)
- `database/seed.sql` labelled demo data; `database/grants_demo.sql` GRANT/REVOKE demo
- `includes/workflow.php` lifecycle rules; `includes/sql_queries.php` SQL library; in-app page **SQL library**
- `docs/` workflow guide, test cases, demo script

## Troubleshooting
- *Database connection failed*: start MySQL, check `config/config.php`, import the SQL files.
- *CHECK constraint ignored*: use MariaDB 10.2+/MySQL 8.0.16+.
- Blank page: see `logs/` and PHP's error log.

## Execution status (2026-11-01)
Executed on XAMPP (PHP 8.2.12, MariaDB 10.4.32) against a disposable copy of the database: DB suite 42/42, HTTP suite 54/54, showcase probes 54/54, 21/21 SQL-library queries reconciled and 146/146 page/role checks passed. See `docs/sql-audit/` for the inventory, query test report, fixes and evidence. File uploads (the `attachments` table exists) are still not exposed in the UI.
