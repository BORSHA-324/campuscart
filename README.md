# CampusCart — Student Second-Hand Marketplace

CampusCart is a web marketplace where university students buy and sell second-hand
study materials and student essentials: textbooks, notes, calculators, lab equipment,
electronics, dorm items and more. It also includes four backend AI helpers built on
Google Gemini (price advisor, description generator, smart search and a suspicious
listing detector for admins).

> **Status:** Phase 1 (project setup) complete. The marketplace features are built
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
5. Open <http://localhost/campuscart/>.

Database import instructions are added in Phase 2 (`sql/schema.sql`).

## Project structure

```
campuscart/
├── .htaccess            Blocks access to internal folders and hidden files
├── .env.example         Configuration template (copy to .env)
├── index.php            Entry page
├── uploads/listings/    Uploaded listing images (PHP execution disabled)
├── README.md
└── AI_LOG.md            Record of AI-assisted development
```

Folders such as `config/`, `classes/`, `controllers/`, `includes/`, `api/`, `admin/`,
`assets/` and `sql/` are added in the phases that need them.

## Security notes (setup level)

- `.env` holds secrets and is listed in `.gitignore`; only `.env.example` is committed.
- The root `.htaccess` returns 403 for hidden files (`.env`, `.git`) and for internal
  folders (`config`, `classes`, `controllers`, `includes`, `sql`, `vendor`).
- `uploads/listings/.htaccess` turns off PHP and only serves image file types.

## Development phases

1. Setup ✅
2. Database schema
3. Database connection and OOP classes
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
