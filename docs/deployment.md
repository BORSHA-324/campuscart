# Deploying CampusCart to shared hosting

This guide puts CampusCart on a **budget shared hosting plan** (for example Hostinger or Namecheap) with
LiteSpeed or Apache, PHP 8.2+, MySQL/MariaDB, SSH, Composer, Git deployment, phpMyAdmin and free HTTPS.
Menu names differ between providers; the steps name what to look for.

> **Status (2026-12-10): not ready to deploy from GitHub.** GitHub `main` contains only part of the
> project (publishing Stage 2). The latest local code — the remaining stages and the uncommitted
> "Continue with Google" feature — must be committed and published first. Do not deploy the current
> GitHub version. See [What is left before going live](#what-is-left-before-going-live).

## Contents

1. [Hosting requirements](#1-hosting-requirements)
2. [How CampusCart is laid out on the server](#2-how-campuscart-is-laid-out-on-the-server)
3. [PHP settings](#3-php-settings)
4. [Create the database](#4-create-the-database)
5. [Get the code onto the server](#5-get-the-code-onto-the-server)
6. [Install Composer dependencies](#6-install-composer-dependencies)
7. [Production `.env`](#7-production-env)
8. [Folder permissions](#8-folder-permissions)
9. [Import the database](#9-import-the-database)
10. [HTTPS and the domain](#10-https-and-the-domain)
11. [Create the first administrator](#11-create-the-first-administrator)
12. [Google Sign-In in production](#12-google-sign-in-in-production)
13. [Gemini AI in production](#13-gemini-ai-in-production)
14. [Updating the live site and applying migrations](#14-updating-the-live-site-and-applying-migrations)
15. [Production security checklist](#15-production-security-checklist)
16. [Testing the live site](#16-testing-the-live-site)
17. [Troubleshooting](#17-troubleshooting)
18. [Step-by-step deployment checklist](#18-step-by-step-deployment-checklist)

## 1. Hosting requirements

| Need                     | Why                                                                                                    |
| ------------------------ | ------------------------------------------------------------------------------------------------------ |
| **LiteSpeed or Apache**  | CampusCart protects its private folders with `.htaccess`. An nginx-only server ignores it.             |
| PHP **8.2 or newer**     | `composer.json` requires `>=8.2` (tested on 8.2 and 8.5)                                               |
| MySQL 8 or MariaDB 10.4+ | InnoDB, `utf8mb4`, FULLTEXT search                                                                     |
| SSH access + Composer    | To run `composer install` and the admin script (both also possible without SSH, see below)             |
| Git deployment           | Optional, but makes updates a single pull                                                              |
| Free SSL (Let's Encrypt) | Google Sign-In requires HTTPS; secure session cookies                                                  |
| Outgoing HTTPS allowed   | The server calls Gemini (`generativelanguage.googleapis.com`) and Google's keys (`www.googleapis.com`) |

Avoid free hosting that blocks outgoing connections or adds a JavaScript "browser check" in front of the
site: it breaks the AI features, Google sign-in and the site's fetch requests.

## 2. How CampusCart is laid out on the server

CampusCart has no separate `public/` folder: **the project folder is the website root**. Put the whole
project directly in the domain's document root (usually `public_html/`, or `domains/<domain>/public_html/`).

- `.htaccess` (root) blocks every private path: `config/`, `core/`, `models/`, `views/`, `controllers/`,
  `includes/`, `classes/`, `sql/`, `tests/`, `vendor/`, `docs/`, `storage/`, `scripts/`, `.env`, `.git`,
  `composer.json`, `README.md` and other internal files return **403**.
- `uploads/listings/.htaccess` serves only images and switches PHP off in that folder.
- Running in a sub-folder also works (for example `https://example.com/campuscart`): every link is built
  from `APP_URL`, so only `.env` changes.

Not needed on the server (do not upload if you copy files by hand): `node_modules/`, `tests/`,
`playwright-report/`, `test-results/`, `.phpunit.cache/`, `docs/`, `AI_LOG.md`, `Dockerfile`,
`docker-compose.yml`, `.github/`, `storage/snapshots/`. With Git deployment they are present but blocked.

## 3. PHP settings

Choose the PHP version in the hosting panel (e.g. hPanel → **PHP Configuration**, cPanel → **Select PHP
Version** / **MultiPHP Manager**) and set the options there (or **MultiPHP INI Editor**). Do not add a
`php.ini` or `.user.ini` to the repository.

**Version:** PHP 8.2 or newer (8.3/8.4 are fine).

**Extensions** (most are on by default):

| Extension              | Used for                                   | Required    |
| ---------------------- | ------------------------------------------ | ----------- |
| `pdo_mysql`            | database                                   | yes         |
| `mbstring`             | names, validation, PDF                     | yes         |
| `fileinfo`             | detecting the real type of uploaded photos | yes         |
| `curl`                 | Gemini AI, Google's public keys            | yes         |
| `openssl`              | HTTPS calls, Google ID token signatures    | yes         |
| `dom`, `json`, `ctype` | Dompdf (PDF export), JSON APIs             | yes         |
| `gd`, `zlib`           | images and compression in PDF exports      | recommended |

**Settings:**

| Setting               | Value          | Why                                                    |
| --------------------- | -------------- | ------------------------------------------------------ |
| `upload_max_filesize` | `8M`           | one photo may be up to 5 MB (`UPLOAD_MAX_FILE_MB`)     |
| `post_max_size`       | `40M`          | up to 6 photos in one listing                          |
| `max_file_uploads`    | `20` (default) | at least 6                                             |
| `memory_limit`        | `256M`         | PDF export of the admin reports                        |
| `max_execution_time`  | `60`           | AI requests wait up to `GEMINI_TIMEOUT_SECONDS` (20 s) |
| `display_errors`      | `Off`          | CampusCart also turns it off when `APP_DEBUG=false`    |
| `expose_php`          | `Off`          | do not advertise the PHP version                       |

The timezone does not need a PHP or MySQL setting: CampusCart uses `APP_TIMEZONE` for both.

## 4. Create the database

In the hosting panel (**Databases → MySQL Databases** or **Management**):

1. Create a database, e.g. `campuscart`. The host adds a prefix: the real name becomes something like
   `u123456789_campuscart`.
2. Create a database user with a **long random password** (use the panel's generator; store it in a
   password manager, never in Git).
3. Give the user **all privileges** on that database only.
4. Note the **host** shown by the panel: usually `localhost`, sometimes an address such as
   `mysql.example.com`.

These four values go into `.env` as `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_HOST`.

## 5. Get the code onto the server

Only deploy code that has been committed and tested locally. Two ways:

### A. Git deployment (recommended, once GitHub `main` is complete)

1. In the panel open **Git** (hPanel: Advanced → **Git**; cPanel: **Git™ Version Control**).
2. Repository: `https://github.com/BORSHA-324/campuscart.git`, branch `main`, install path = the
   document root (the folder must be empty for the first clone). For a private repository add the
   panel's **deploy key** to GitHub (repository → Settings → Deploy keys, read-only).
3. Or with SSH:
   ```bash
   cd ~/public_html            # or domains/<domain>/public_html
   git clone https://github.com/BORSHA-324/campuscart.git .
   ```

`.env`, `vendor/`, uploaded photos and `storage/` contents are not in Git, so a later pull never
overwrites them.

### B. Uploading files (only if Git is not possible)

Create a ZIP of the committed project without the folders listed in section 2, upload it with the
panel's **File Manager** (or SFTP), and extract it in the document root. Never include `.env`.

## 6. Install Composer dependencies

`vendor/` is not in Git. Install only the production packages (Dompdf for PDF exports and
`firebase/php-jwt` for Google sign-in) — PHPUnit and PHP_CodeSniffer are development tools and are left out:

```bash
cd ~/public_html
composer install --no-dev --optimize-autoloader --no-interaction
```

- Some hosts call it `composer2`; check with `composer --version` (Composer 2 needed).
- `composer.json` pins the platform to PHP 8.2, so the same packages work on 8.2 and newer.
- Run `composer audit` afterwards: it should report no security advisories.
- **No SSH?** Run the same command on your own computer in a clean copy of the committed project and
  upload the resulting `vendor/` folder (it must be built with `--no-dev`).

Node.js is **not** needed on the server: the CSS/JS libraries are already in `assets/vendor/`.

## 7. Production `.env`

Create `.env` **on the server only**, in the project root (next to `index.php`), from
[`.env.production.example`](../.env.production.example):

```bash
cp .env.production.example .env
nano .env        # or edit it in the File Manager
chmod 600 .env
```

| Variable                 | Production value                                            | Notes                                                |
| ------------------------ | ----------------------------------------------------------- | ---------------------------------------------------- |
| `APP_NAME`               | `CampusCart`                                                | shown in titles                                      |
| `APP_ENV`                | `production`                                                | informational                                        |
| `APP_DEBUG`              | **`false`**                                                 | `true` would show error details to visitors          |
| `APP_URL`                | `https://your-domain.example` (no trailing slash)           | **must be https**; add the sub-folder if you use one |
| `APP_TIMEZONE`           | `Asia/Dhaka`                                                | PHP and MySQL both use it                            |
| `CURRENCY_SYMBOL`        | `৳`                                                         |                                                      |
| `DB_HOST`                | from section 4 (often `localhost`)                          |                                                      |
| `DB_PORT`                | `3306`                                                      |                                                      |
| `DB_NAME`                | prefixed name, e.g. `u123456789_campuscart`                 |                                                      |
| `DB_USER`                | prefixed user                                               |                                                      |
| `DB_PASS`                | the long random password                                    | secret                                               |
| `DB_CHARSET`             | `utf8mb4`                                                   |                                                      |
| `GEMINI_API_KEY`         | key from Google AI Studio                                   | secret; empty = AI buttons hidden, fallbacks used    |
| `GEMINI_MODEL`           | `gemini-3.5-flash-lite`                                     | check the model is still offered                     |
| `GEMINI_TIMEOUT_SECONDS` | `20`                                                        |                                                      |
| `GOOGLE_CLIENT_ID`       | OAuth Web Client ID (ends in `.apps.googleusercontent.com`) | public value; empty = Google button hidden           |
| `UPLOAD_MAX_FILE_MB`     | `5`                                                         | keep below `upload_max_filesize`                     |
| `UPLOAD_MAX_FILES`       | `6`                                                         |                                                      |
| `AI_MAX_REQUESTS`        | `20`                                                        | per user                                             |
| `AI_WINDOW_SECONDS`      | `600`                                                       |                                                      |
| `TRUSTED_PROXIES`        | empty                                                       | only for a proxy that ends HTTPS (section 10)        |

`DOCKER_DB_PASSWORD` is only for the Docker setup and is not needed on shared hosting. No Google client
secret is needed anywhere.

## 8. Folder permissions

On shared hosting PHP normally runs as your own account (LiteSpeed/suEXEC), so normal permissions are
enough:

| Path                | Permission | Notes                                                                |
| ------------------- | ---------- | -------------------------------------------------------------------- |
| folders             | `755`      |                                                                      |
| files               | `644`      |                                                                      |
| `.env`              | `600`      | readable only by your account (use `640` if the site cannot read it) |
| `uploads/listings/` | `755`      | PHP writes listing photos here                                       |
| `storage/`          | `755`      | PHP creates `storage/ratelimit/` and `storage/google/` itself        |

```bash
find . -type d -not -path './.git*' -exec chmod 755 {} +
find . -type f -not -path './.git*' -exec chmod 644 {} +
chmod 600 .env
```

If uploads fail with a permission error, try `775` on `uploads/listings/` and `storage/` only.
**Never use `777`.** Keep `uploads/listings/.htaccess` and `storage/.htaccess` in place.

## 9. Import the database

**For a new, empty production database only.** `sql/schema.sql` was written for XAMPP: it starts with
`CREATE DATABASE campuscart` / `USE campuscart` (not allowed on shared hosting, and the real name is
prefixed) and it **drops all CampusCart tables** before creating them. Never run it against a database
that already holds live data.

The schema already contains both migrations (`001`, `002`), all 10 tables, and the starting categories
and courses.

### With SSH (one command)

The `sed` part removes the `CREATE DATABASE … ;` statement and the `USE campuscart;` line, so the
tables are created in your prefixed database:

```bash
sed -e '/^CREATE DATABASE/,/;/d' -e '/^USE campuscart;/d' sql/schema.sql \
  | mysql -h localhost -u u123456789_campuscart -p u123456789_campuscart
```

(`-p` asks for the password; do not type it into the command line.)

### With phpMyAdmin (no SSH)

1. On your own computer, make a production copy of the schema **outside the project folder** (Git Bash):
   ```bash
   sed -e '/^CREATE DATABASE/,/;/d' -e '/^USE campuscart;/d' sql/schema.sql > ~/campuscart-production-schema.sql
   ```
   Or copy `sql/schema.sql` and delete those four lines (`CREATE DATABASE …` up to `COLLATE …;` and
   `USE campuscart;`) by hand.
2. phpMyAdmin → click your prefixed database on the left → **Import** → choose that file → **Go**.

### Check

```sql
SHOW TABLES;                          -- 10 tables
SELECT COUNT(*) FROM categories;      -- the starting categories
SELECT COUNT(*) FROM courses;         -- the starting courses
```

**Do not import `sql/sample_data.sql`.** It came from early test uploads: its users cannot log in and its
courses clash with the ones in `schema.sql`.

## 10. HTTPS and the domain

1. Point the domain at the host: either use the host's **nameservers**, or add an **A record** for `@`
   (and `www`) with the server's IP address. DNS changes can take up to 24 hours.
2. Turn on the free SSL certificate in the panel (**SSL** / **SSL/TLS Status** / **AutoSSL**) for both
   `your-domain` and `www.your-domain`.
3. CampusCart's `.htaccess` already redirects every `http://` request to `https://` (301), except on
   `localhost` and `127.0.0.1`. Leave the panel's own **Force HTTPS** option **off** — one redirect is
   enough, and two can loop on some setups.
4. Set `APP_URL=https://…` in `.env`. The session cookie becomes `Secure` automatically on HTTPS.
5. CampusCart sends `Strict-Transport-Security: max-age=31536000` on HTTPS responses. **Turn HTTPS on
   only when the certificate works for every address you use** (with and without `www`): once a browser
   has seen this header it refuses plain `http://` for the domain for one year.
6. If you put Cloudflare in front, use SSL mode **Full (strict)**, never "Flexible": with "Flexible" the
   server only sees plain HTTP and the redirect loops. Note: behind a proxy every visitor may appear to
   have the proxy's IP address, so the rate limits would be shared.

### How CampusCart knows a request is HTTPS

On shared hosting the web server (LiteSpeed or Apache) receives the HTTPS connection itself and sets
`HTTPS=on` for PHP and `%{HTTPS}` for `.htaccess`. Browsers cannot change those values, so CampusCart
trusts them: the redirect, the HSTS header and the `Secure` session cookie all use them
([core/Https.php](../core/Https.php)).

The `X-Forwarded-Proto` header is **not** trusted by default, because any client can send it. It is
only needed when a separate load balancer or proxy ends HTTPS and forwards plain HTTP to the server
(some VPS/cloud setups; not Hostinger, Namecheap shared hosting or Cloudflare "Full (strict)"). Then:

- **PHP:** set `TRUSTED_PROXIES` in `.env` to the proxy's IP addresses or CIDR ranges, comma-separated
  (e.g. `TRUSTED_PROXIES=10.0.0.0/8`). PHP believes `X-Forwarded-Proto` only when the request comes
  directly from one of them. Empty (the default) = never.
- **`.htaccess`:** the redirect only looks at `%{HTTPS}`. Ask the host to set `HTTPS=on` for proxied
  HTTPS requests (most do this for their own proxies), or the redirect will loop.

If you are unsure, test on the live site: `curl -sI https://your-domain/` must show
`Strict-Transport-Security` and no `Location` header, and `curl -sI http://your-domain/` must show
`301` with `Location: https://…`.

### Error log

When `APP_DEBUG=false`, PHP errors are written to `storage/logs/php-errors.log` (created
automatically; blocked from the web by `.htaccess`). Visitors only see a generic error page. The file
grows over time: download and empty it now and then (keep the file, delete its contents). Command-line
scripts still print their errors to the terminal.

## 11. Create the first administrator

Registration can never create an administrator. **Administrators must log in with an email and
password** — Google sign-in is refused for admin accounts by design.

1. Open `https://your-domain/signup.php` and create the account **with email and password** (not with
   Google).
2. Promote it:
   - **With SSH:**
     ```bash
     php scripts/make-admin.php you@example.com
     ```
     (`--remove` turns an admin back into a normal user.)
   - **Without SSH:** phpMyAdmin → your database → **SQL**:
     ```sql
     UPDATE users SET role = 'admin' WHERE email = 'you@example.com';
     ```
3. Log out and in again, then open `https://your-domain/admin/`.

## 12. Google Sign-In in production

Full background: [google-sign-in.md](google-sign-in.md). In Google Cloud Console (the same project and
OAuth client as for localhost, or a separate one for production):

1. **Authorized JavaScript origins:** add `https://your-domain` and, if used, `https://www.your-domain`.
   Exact scheme and host, no path, no trailing slash. Keep `http://localhost` only for local testing.
2. **Authorized redirect URIs:** leave empty (CampusCart uses the popup flow).
3. **Branding:** add the production domain to **Authorized domains**, a support email, and the app's home
   page link. Google also asks for a **privacy policy link** — CampusCart does not have a privacy page yet
   (see the list at the end).
4. **Audience:** while the app is in **Testing** only the listed test users can sign in. Choose
   **Publish app** to let all students sign in. With only the basic scopes (`openid`, `email`, `profile`)
   Google normally does not require a verification review.
5. Put the Client ID in the server's `.env` as `GOOGLE_CLIENT_ID`. Never use or store the client secret.
6. Run migration `002` if the database was created before Google sign-in (a fresh import already has it).

If the button shows an "origin not allowed" error, the origin in step 1 does not exactly match the
address in the browser (check `www`, `https`, and wait a few minutes after saving).

## 13. Gemini AI in production

1. Create a key at <https://aistudio.google.com/apikey> (preferably a separate key for production).
2. Restrict it in Google Cloud Console → **APIs & Services → Credentials** → the key:
   **API restrictions** → only the Generative Language API. If the host gives the site a fixed outgoing IP
   address, add it under **Application restrictions → IP addresses**.
3. Put it in the server's `.env` as `GEMINI_API_KEY`. The key is used only by PHP on the server and is
   never sent to the browser.
4. Check `GEMINI_MODEL` against the current list of models; a removed model makes AI requests fail
   (CampusCart then falls back to normal search and statistics).
5. Free tier: requests are limited, and Google may use free-tier prompts to improve its products — do not
   send private data. A billing account removes these limits. Users are additionally limited to
   `AI_MAX_REQUESTS` per `AI_WINDOW_SECONDS`.
6. Without a key the site still works: the AI buttons are hidden and fallbacks are used.

## 14. Updating the live site and applying migrations

**Before every update:** export a database backup (phpMyAdmin → Export → Quick → SQL) and keep a copy of
`uploads/listings/`.

```bash
cd ~/public_html
git pull origin main                                   # or the panel's "Deploy/Pull" button
composer install --no-dev --optimize-autoloader --no-interaction
```

**Migrations** are files in `sql/migrations/`, numbered in order. A **fresh import already contains all
of them** — run a migration only on a database that was created before it existed:

| Migration                      | Adds                                                                 | Needed if the live database was created before… |
| ------------------------------ | -------------------------------------------------------------------- | ----------------------------------------------- |
| `001-contact-and-messages.sql` | listing phone number, conversations, messages                        | the messaging feature                           |
| `002-google-sign-in.sql`       | `users.google_id`, `users.profile_picture`, nullable `password_hash` | Google sign-in                                  |

Both keep all data and are safe to run twice. Run them in number order, after the backup:

```bash
mysql -h localhost -u u123456789_campuscart -p u123456789_campuscart < sql/migrations/002-google-sign-in.sql
```

Without SSH: phpMyAdmin → database → **Import** → the migration file. There is no table that records
which migrations ran, so note the date and file in your own deployment notes.

**Never** re-import `sql/schema.sql` on the live database (it deletes everything).

## 15. Production security checklist

**Secrets**

- [ ] `.env` exists only on the server, permission `600`, and is not in Git (`git status` never shows it).
- [ ] `https://your-domain/.env` returns **403**.
- [ ] Database password is long and random; the database user has rights on this database only.
- [ ] Gemini key restricted to the Generative Language API; no Google client secret stored anywhere.
- [ ] No `client_secret*.json`, `*.pem` or database dumps in the document root.

**Configuration**

- [ ] `APP_DEBUG=false` (errors are logged, not shown).
- [ ] `APP_URL` starts with `https://`.
- [ ] PHP 8.2+, `display_errors=Off`, `expose_php=Off`.
- [ ] `sql/sample_data.sql` not imported; test accounts (`@e2e.test`, `@phpunit.test`) do not exist.

**HTTPS and cookies**

- [ ] Valid certificate for the domain (and `www`); `http://` redirects to `https://` (301).
- [ ] HTTPS responses include `Strict-Transport-Security`; `TRUSTED_PROXIES` empty unless a proxy needs it.
- [ ] The `campuscart_session` cookie shows `Secure`, `HttpOnly`, `SameSite=Lax` (browser dev tools →
      Application → Cookies).

**Blocked paths** (each must return **403**):

- [ ] `/.env`, `/.git/config`, `/composer.json`, `/README.md`
- [ ] `/config/database.php`, `/core/Auth.php`, `/models/User.php`, `/vendor/autoload.php`
- [ ] `/sql/schema.sql`, `/storage/`, `/tests/`, `/scripts/make-admin.php`, `/docs/`
- [ ] `/uploads/listings/` (no folder listing) and any non-image file in it

```bash
for p in .env .git/config composer.json config/database.php vendor/autoload.php sql/schema.sql storage/ scripts/make-admin.php; do
  printf '%-25s %s\n' "$p" "$(curl -s -o /dev/null -w '%{http_code}' "https://your-domain/$p")"
done
```

**Application security (already built in — verify it works)**

- [ ] Response headers include `Content-Security-Policy`, `X-Frame-Options: DENY`,
      `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`.
- [ ] Forms and POST APIs reject requests without the CSRF token: a POST to
      `/api/favorite.php` without it returns 403.
- [ ] Login: after 5 wrong passwords for one email from one network, further tries wait 15 minutes.
- [ ] Admin pages redirect guests to login and give students 403.
- [ ] Uploading a non-image (e.g. a `.php` file renamed `.jpg`) is refused.
- [ ] Google sign-in: an admin account is refused; an existing email asks for the password first.

**Operations**

- [ ] Regular database backups (host backups + your own exports) and a copy of `uploads/listings/`.
- [ ] `storage/logs/php-errors.log` checked after deployment (and `https://your-domain/storage/logs/php-errors.log` returns 403).
- [ ] `composer audit` clean after each update.

## 16. Testing the live site

Use two normal accounts (A, B) and the admin account:

1. Home, Browse, search, filters, pagination, a listing page.
2. Sign up (A), log out, log in, wrong password message.
3. Sell an item with photos (A); photos show; edit; mark sold; delete.
4. Favorites (B) on A's listing.
5. Message A about the listing (B); reply (A); unread badge.
6. Report a listing (B); admin sees it; admin dashboard, users, listings, categories, CSV and PDF export.
7. AI features: smart search, price suggestion, description generator (with a key) and the fallbacks.
8. Google sign-in: a new Google account, a Google account whose email already has a password account
   (asks for the password, then connects), connect/disconnect on the profile, an admin is refused.
9. Mobile phone: menu, forms, photo upload.
10. Blocked paths and headers from section 15.

## 17. Troubleshooting

| Problem                                                    | Likely cause and fix                                                                                                                                                 |
| ---------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **500 error / blank page**                                 | Read `storage/logs/php-errors.log` (or the panel's log if empty). Common: `vendor/` missing (run Composer), PHP < 8.2, missing extension                             |
| "Database connection failed" / site error page             | Wrong `DB_HOST`/`DB_NAME`/`DB_USER`/`DB_PASS` (remember the prefix); user not added to the database                                                                  |
| `#1044 Access denied … to database 'campuscart'` on import | The `CREATE DATABASE`/`USE` lines were not removed (section 9)                                                                                                       |
| `Table … already exists` on import                         | The database is not empty; never re-import over live data                                                                                                            |
| CSS/JS missing, links point to `/campuscart/…`             | `APP_URL` still the local value; set the production URL                                                                                                              |
| Redirect loop or logged out after every click              | `APP_URL` is `http` while the site is `https`; Cloudflare "Flexible"; the panel's Force HTTPS also on; or a proxy ends HTTPS without setting `HTTPS=on` (section 10) |
| Private folders are readable                               | The server is not reading `.htaccess` (nginx or `AllowOverride None`); use LiteSpeed/Apache hosting                                                                  |
| Photo upload fails                                         | `upload_max_filesize`/`post_max_size` too small, or `uploads/listings/` not writable (section 8)                                                                     |
| "Your session expired. Please reload the page."            | Session lost: cookies blocked, mixed `www`/non-`www` addresses (pick one and redirect the other)                                                                     |
| Google button missing                                      | `GOOGLE_CLIENT_ID` empty or not ending in `.apps.googleusercontent.com`                                                                                              |
| Google "origin not allowed" / popup error                  | JavaScript origin in Google Cloud does not exactly match the site address                                                                                            |
| Google: "Could not reach Google to check your sign-in"     | The host blocks outgoing HTTPS to `www.googleapis.com`; ask support to allow it                                                                                      |
| Only test users can use Google                             | Consent screen still in Testing; publish it                                                                                                                          |
| AI buttons missing                                         | `GEMINI_API_KEY` empty                                                                                                                                               |
| AI always uses the fallback                                | Key invalid or restricted wrongly, model name removed, quota exceeded, or outgoing HTTPS blocked (see the error log)                                                 |
| PDF export fails                                           | `memory_limit` too low or `dom`/`gd` extension missing                                                                                                               |
| Dates/times off by hours                                   | `APP_TIMEZONE` not set                                                                                                                                               |

## 18. Step-by-step deployment checklist

**Before deploying (on your computer)**

- [ ] All local work committed; tests pass (`vendor\bin\phpunit`, `npm run test:e2e`, PHPCS, ESLint, Prettier).
- [ ] GitHub `main` contains the complete project (all stages + Google sign-in) — or prepare the upload ZIP.
- [ ] Decide the domain (with or without `www`).

**Hosting account**

- [ ] Plan with LiteSpeed/Apache, PHP 8.2+, MySQL, SSH, free SSL.
- [ ] Enable SSH access; note host, user and port.
- [ ] Set the PHP version, extensions and settings (section 3).

**Domain and HTTPS**

- [ ] Nameservers or A records point to the host.
- [ ] SSL certificate active for the domain (and `www`); panel's Force HTTPS off (`.htaccess` redirects).

**Database**

- [ ] Database + user created; privileges granted (section 4).
- [ ] Schema imported without the `CREATE DATABASE`/`USE` lines; 10 tables present (section 9).

**Code**

- [ ] Code deployed by Git or upload into the document root (section 5).
- [ ] `composer install --no-dev --optimize-autoloader` done; `composer audit` clean (section 6).
- [ ] `.env` created from `.env.production.example`, `APP_DEBUG=false`, `APP_URL=https://…`, permission `600` (section 7).
- [ ] Permissions set; `uploads/listings/` and `storage/` writable (section 8).

**Services**

- [ ] Google: production origin, authorized domain, consent screen published, `GOOGLE_CLIENT_ID` set (section 12).
- [ ] Gemini: restricted production key in `GEMINI_API_KEY` (section 13).

**Go live**

- [ ] First admin created (section 11).
- [ ] Security checklist passed (section 15).
- [ ] Live tests passed (section 16); error log checked.
- [ ] First database backup taken.

## What is left before going live

1. **Complete code on GitHub.** Publish the remaining stages and commit the Google sign-in feature, then
   test that exact commit locally. (Not done yet; publishing stays your decision.)
2. **Privacy policy page** for Google's consent screen (not implemented yet).
3. **Hosting account, domain, Google Cloud production origin and production Gemini key** — set up by you.
