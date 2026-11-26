# CampusCart — Student Second-Hand Marketplace

CampusCart is a web marketplace where university students buy and sell second-hand
study materials and student essentials: textbooks, notes, calculators, lab equipment,
electronics, dorm items and more. It also includes four backend AI helpers built on
Google Gemini (price advisor, description generator, smart search and a suspicious
listing detector for admins).

> **Status:** Phase 3 (database connection and OOP classes) complete. The marketplace features are built
> phase by phase. The current `index.php` is a temporary environment check page.

## Technology stack

| Layer      | Technology                                   |
|------------|----------------------------------------------|
| Backend    | PHP 8.2 (object-oriented, no framework), PDO |
| Database   | MySQL / MariaDB (InnoDB, utf8mb4)            |
| Frontend   | HTML, CSS, JavaScript (Fetch API), Bootstrap 5 |
| Charts     | Chart.js                                     |
| AI         | Google Gemini API (called from PHP only)     |
| Local host | XAMPP on Windows                             |

## Requirements

- XAMPP with PHP 8.2+ and MySQL/MariaDB
- PHP extensions: `pdo_mysql`, `fileinfo`, `curl`, `mbstring` (all enabled by default in XAMPP)
- Git
- Composer (only needed later if a PDF library is added)

## Local setup

1. Place the project in `C:\xampp\htdocs\campuscart`.
2. Copy the environment template:
   ```powershell
   Copy-Item .env.example .env
   ```
3. Edit `.env` and set your database credentials (XAMPP default: user `root`, empty password)
   and, later, your Gemini API key.
4. Start **Apache** and **MySQL** in the XAMPP Control Panel.
5. Create the database. Either use phpMyAdmin (**Import** → choose `sql/schema.sql` → **Go**)
   or run this from the project folder:
   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root -e "SOURCE sql/schema.sql"
   ```
   This creates the `campuscart` database with its eight tables, 16 categories and a
   sample course list. **Re-importing drops all existing CampusCart data.**
6. Optional: run the tests (MySQL must be running).
   ```powershell
   C:\xampp\php\php.exe tests\schema_test.php
   ```
   ```powershell
   C:\xampp\php\php.exe tests\classes_test.php
   ```
7. Open <http://localhost/campuscart/>.

The database design and ER diagram are in [docs/database.md](docs/database.md).

## Project structure

```
campuscart/
├── .htaccess            Blocks access to internal folders and hidden files
├── .env.example         Configuration template (copy to .env)
├── index.php            Entry page
├── classes/             Env, Database and one model class per table group
├── config/database.php  Database settings, read from .env
├── includes/bootstrap.php  Class autoloading, .env loading, safe error handling
├── docs/database.md     Table reference, ER diagram, design decisions
├── sql/schema.sql       Database schema and reference seed data
├── tests/               Command-line tests (schema and classes)
├── uploads/listings/    Uploaded listing images (PHP execution disabled)
├── README.md
└── AI_LOG.md            Record of AI-assisted development
```

Folders such as `controllers/`, `api/`, `admin/` and `assets/` are added in the phases that need them.

## Backend classes

| Class | Responsibility |
|---|---|
| `Env` | Reads `.env`; values stay inside the class (not copied to `$_ENV`) |
| `Database` | One shared PDO connection per request: exceptions, real prepared statements, strict SQL mode |
| `User` | Registration (always role `user`), login with `password_verify`, profile, password change, admin role changes |
| `Category` | List with counts, create/rename with duplicate check, delete only when unused |
| `Listing` | CRUD with ownership in every SQL `WHERE`, sold/hidden rules, image records |
| `Favorite` | Add only available listings, duplicate-safe, list for a user |
| `Report` | One report per user, no self-reports, auto-hide on the 3rd report using row locking |
| `Course` | Course search and course-listing links |
| `ValidationException` | Carries one error message per form field |

Each model receives the PDO connection in its constructor (`new Listing(Database::connection())`),
so connection code exists in exactly one place.

## Security notes (setup level)

- `.env` holds secrets and is listed in `.gitignore`; only `.env.example` is committed.
- The root `.htaccess` returns 403 for hidden files (`.env`, `.git`) and for internal
  folders (`config`, `classes`, `controllers`, `includes`, `sql`, `tests`, `docs`, `vendor`).
- `uploads/listings/.htaccess` turns off PHP and only serves image file types.

## Development phases

1. Setup ✅
2. Database schema ✅
3. Database connection and OOP classes ✅
4. Authentication and profile
5. Listings and image uploads
6. Search, filters, pagination, favorites, reports
7. Admin dashboard, charts, exports
8. AI features (Gemini)
9. UI polish and QA
10. Documentation

## AI assistance

This project is developed with help from an AI coding assistant. Every AI-assisted
feature is recorded in [AI_LOG.md](AI_LOG.md).
