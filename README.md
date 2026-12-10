# CampusCart — Student Second-Hand Marketplace

CampusCart is a web marketplace where university students buy and sell second-hand study materials
and student essentials: textbooks, notes, calculators, lab equipment, electronics, dorm items and
more. Four optional AI helpers built on Google Gemini assist sellers, buyers and administrators.

## Features

- **Accounts**: sign up, log in/out, profile (name, password), session security, rate-limited login.
- **Listings**: create, edit, delete, mark as sold; up to 6 photos each; link listings to courses.
- **Marketplace**: AJAX search with category, price and condition filters, sorting and pagination;
  course matching; product details with gallery and related items.
- **Contact the seller**: Message Seller (private in-app chat), Email Seller and Call Seller (optional
  phone number per listing). Chats are linked to the listing, update live with Fetch, show unread
  badges, and only the buyer and seller can read them.
- **Favorites**: save/remove with one click; sold or hidden items cannot be saved.
- **Reports**: one report per user per listing; three distinct reports hide a listing automatically.
- **Admin**: dashboard with real KPIs and Chart.js charts; manage users, listings, categories and
  reports; CSV and PDF exports.
- **AI (Gemini)**: price advisor, description writer, smart search, suspicious-listing check (admin).
  Every AI answer is validated, and the site keeps working (with fallbacks) without AI.

## Technology stack

| Layer      | Technology                                                                  |
| ---------- | --------------------------------------------------------------------------- |
| Backend    | PHP 8.2+ (tested on 8.2 and 8.5; object-oriented, no framework), PDO        |
| Database   | MySQL / MariaDB (InnoDB, utf8mb4), 10 tables                                |
| Frontend   | HTML, CSS, JavaScript (Fetch API), Bootstrap 5, Bootstrap Icons, Inter font |
| Charts/PDF | Chart.js, Dompdf                                                            |
| AI         | Google Gemini API `gemini-3.5-flash-lite` (called from PHP only)            |
| Quality    | PHPUnit, Playwright, PHPCS (PSR-12), ESLint, Prettier, GitHub Actions       |
| Hosting    | XAMPP on Windows, or Docker                                                 |

Bootstrap, the icons, Chart.js and the font are served from `assets/vendor/` (no CDN), so the site
works offline and the Content Security Policy only allows this site's own scripts.

## Run it with XAMPP

1. Put the project in `C:\xampp\htdocs\campuscart` and start **Apache** and **MySQL** in XAMPP.
2. Create your settings file and edit it if needed (XAMPP default: user `root`, empty password):
   ```powershell
   Copy-Item .env.example .env
   ```
   Dates and times use `APP_TIMEZONE` (default `Asia/Dhaka`) in both PHP and MySQL, whatever
   timezone `php.ini` or Windows uses.
3. Install the PHP packages (Dompdf for PDF export, plus test tools):
   ```powershell
   composer install
   ```
4. Create the database (phpMyAdmin → Import → `sql/schema.sql`, or):
   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root -e "SOURCE sql/schema.sql"
   ```
   **Re-importing deletes all CampusCart data.** If your database was created before the
   messaging feature, run the migration instead (it keeps your data and is safe to run twice):
   ```powershell
   cmd /c "C:\xampp\mysql\bin\mysql.exe -u root campuscart < sql\migrations\001-contact-and-messages.sql"
   ```
5. Open <http://localhost/campuscart/> and create an account.
6. Make that account an administrator (registration can never create admins):
   ```powershell
   C:\xampp\php\php.exe scripts\make-admin.php you@example.com
   ```
7. Optional: add a Gemini key from <https://aistudio.google.com/apikey> to `GEMINI_API_KEY` in
   `.env`. Without it, AI buttons are hidden and fallbacks are used.
8. Optional: **Continue with Google.** Run the migration
   `cmd /c "C:\xampp\mysql\bin\mysql.exe -u root campuscart < sql\migrations\002-google-sign-in.sql"`
   (existing databases only), create an OAuth Web Client ID in Google Cloud Console and put it in
   `GOOGLE_CLIENT_ID` in `.env`. Step-by-step guide: [docs/google-sign-in.md](docs/google-sign-in.md).
   Without a Client ID the Google button is hidden.

## Run it with Docker (optional)

Requires Docker Desktop. Add `DOCKER_DB_PASSWORD=<your password>` to `.env`, then:

```powershell
docker compose up -d --build
```

Open <http://localhost:8080>. The schema is imported automatically the first time. Data is kept in
the `db_data` and `uploads` volumes. Stop with `docker compose down`, or delete all data with
`docker compose down -v`. _(The Docker setup has not been tested yet.)_

## Deploy to a public website

CampusCart runs on budget shared hosting with LiteSpeed or Apache, PHP 8.2+ and MySQL (GitHub Pages
cannot run PHP). Step-by-step guide, production `.env`, database import, Google and Gemini setup and the
security checklist: [docs/deployment.md](docs/deployment.md). Production settings template:
`.env.production.example`.

## Tests and quality checks

Apache and MySQL must be running.

| What                          | Command                                                                                                 |
| ----------------------------- | ------------------------------------------------------------------------------------------------------- |
| PHP unit + integration tests  | `vendor\bin\phpunit`                                                                                    |
| Only unit tests (no database) | `vendor\bin\phpunit --testsuite Unit`                                                                   |
| PHP coding standard (PSR-12)  | `vendor\bin\phpcs` (auto-fix: `vendor\bin\phpcbf`)                                                      |
| JavaScript lint               | `npm run lint:js`                                                                                       |
| Formatting                    | `npm run format:check` (fix: `npm run format`)                                                          |
| Browser end-to-end tests      | `npm run test:e2e` (report: `npm run test:e2e:report`)                                                  |
| Page snapshots (MVC refactor) | `php scripts\page-snapshots.php save baseline`, later `php scripts\page-snapshots.php compare baseline` |

Install the Node tools once with `npm install` and the browser with `npx playwright install chromium`.
The E2E tests create accounts ending in `@e2e.test` and delete them (and their photos) afterwards.
Test cases and results: [tests/test-cases.md](tests/test-cases.md). Teacher requirements:
[docs/teacher-requirements.md](docs/teacher-requirements.md).

## Project structure (MVC)

CampusCart follows the Model–View–Controller pattern in plain PHP. Every URL file only hands the
request to a controller; see [docs/architecture.md](docs/architecture.md) for the diagram, the job
of each folder and the request flow.

```
campuscart/
├── index.php, browse.php, categories.php, ai-search.php, listing.php   public pages  ┐
├── signup.php, login.php, logout.php, profile.php                       account pages │ entry files:
├── sell.php, edit-listing.php, my-listings.php, listing-action.php      seller pages  │ 3 lines each,
├── favorites.php, messages.php                                          saved, chats  │ call one
├── admin/            dashboard, users, listings, categories, reports, exports         │ controller
├── api/              JSON endpoints: search, favorite, report, courses, messages, AI  ┘ action
├── controllers/      request handlers: Auth, Profile, Home, Category, Listing, Favorite, Search,
│                     Report, Message, AI, and Admin{Dashboard,User,Listing,Category,Report,Export}
├── models/           data and business rules: User, Listing, Category, Course, Favorite, Report,
│                     Conversation, validators, SearchFilters, ImageUploader, AIService, Exporter,
│                     services AuthService, ProfileService, ListingService, Moderation,
│                     DashboardStats, AIAssistant
├── views/            HTML templates: layouts/ (main, admin, navbar), one folder per feature,
│                     partials/ (card, form, results, pagination, chat list), errors/
├── core/             framework parts: Database, Env, Auth, Csrf, Flash, RateLimiter, View,
│                     Controller (base class), Layout (data for the layouts)
├── includes/         bootstrap (autoloader, .env, timezone, errors), app.php, api.php, helpers
├── assets/           css/app.css, js/*.js, images/, vendor/ (Bootstrap, icons, Chart.js, font)
├── config/           database settings (read from .env)
├── sql/              schema.sql (10 tables + seed data), migrations/ for existing databases
├── scripts/          make-admin.php, page-snapshots.php, copy-vendor-assets.js
├── tests/            Unit/, Integration/ (PHPUnit), e2e/ (Playwright), fixtures/, test-cases.md
├── docs/             architecture.md (MVC), database.md (ER diagram), teacher-requirements.md
├── uploads/listings/ uploaded photos (PHP disabled, images only)
├── Dockerfile, docker-compose.yml, .github/workflows/ci.yml
└── AI_LOG.md         record of AI-assisted development
```

## Security

- Passwords: `password_hash()` / `password_verify()`; same error and timing for unknown emails.
- Google sign-in: every ID token is verified on the server (signature, issuer, audience = our Client ID,
  expiry, verified email) with a one-time nonce against replays; an existing account is connected only
  after its password is entered; administrators cannot use Google. See [docs/google-sign-in.md](docs/google-sign-in.md).
- Sessions: HttpOnly + SameSite cookies, strict mode, new id on login and password change, 2 h idle timeout.
- CSRF token on every form and every POST API call; logout is POST-only.
- SQL: PDO prepared statements only; strict SQL mode; ownership checked inside every SQL `WHERE`.
- Output escaped with `htmlspecialchars()`; Content Security Policy without inline scripts; no framing.
- Uploads: real type checked from file content, image extensions only, random names, code
  detection, PHP disabled in `uploads/`, all-or-nothing saving.
- Rate limits: login, registration, Google sign-in, reports, AI usage, new chats and sent messages.
- Messages: only the conversation's buyer and seller can read or write (checked in SQL; anyone
  else gets 404); sellers cannot message themselves; text is validated (1–2000 characters,
  invisible control characters removed) and always shown as plain text.
- `.env`, `config/`, `core/`, `models/`, `views/`, `controllers/`, `tests/`, `sql/` and other internal files return
  403 over HTTP.
- Admin pages and APIs check the role on the server for every request.

## Listing rules

- **Sold** is final: a sold listing disappears from search, cannot be favorited, contacted or edited.
- **Hidden** listings (by an admin, or after 3 reports) are visible only to their seller and admins;
  the seller cannot delete them while under review. The admin decides: restore, keep hidden or delete.
- Seller email and phone number are shown only to logged-in users, only on available listings.
- New chats can start only on available listings. After a sale the existing chat stays readable;
  while a listing is hidden for review, replies are paused.

## AI assistance

This project was developed with help from an AI coding assistant (Claude Code). Every AI-assisted
part is recorded in [AI_LOG.md](AI_LOG.md).
