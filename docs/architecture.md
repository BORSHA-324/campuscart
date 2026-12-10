# CampusCart architecture (MVC)

CampusCart uses the **Model–View–Controller** pattern in plain PHP, without a framework. Every
page and API keeps its old address (for example `listing.php?id=5` or `api/search.php`): the file
behind that address is now only 3 lines long and hands the request to a controller.

## The idea in one picture

```mermaid
flowchart LR
    B([Browser / fetch]) -->|"GET or POST listing.php?id=5"| E["Entry file<br/>listing.php"]
    E -->|"includes/app.php<br/>(autoloader, .env, session,<br/>security headers)"| C["Controller<br/>ListingController::show()"]
    C -->|"check login, CSRF,<br/>read the request"| CORE["core/<br/>Auth, Csrf, Flash,<br/>RateLimiter"]
    C -->|"ask for data /<br/>run a rule"| M["Models<br/>Listing, Favorite, Report,<br/>ListingService, ..."]
    M -->|"PDO prepared<br/>statements"| DB[(MySQL)]
    M -.->|"AIService<br/>(server side only)"| G[[Gemini API]]
    C -->|"data"| V["View<br/>views/listings/show.php"]
    V --> L["Layout<br/>views/layouts/main.php<br/>(data from core/Layout)"]
    L -->|HTML| B
    C -->|"JSON (APIs) or<br/>303 redirect"| B
```

The same flow as text, for printing:

```
Browser ──► listing.php ──► ListingController::show()
                               │   1. checks: login, CSRF, admin role, rate limit   (core/)
                               │   2. reads $_GET / $_POST
                               │   3. asks the models for data or to apply a rule   (models/ ──► MySQL)
                               ▼
                         View::render('listings/show', [...])   (views/, HTML only)
                               ▼
                         layouts/main  (head, navbar, footer)  ──► HTML to the browser
                    APIs answer with $this->json([...]) instead; forms end with a 303 redirect.
```

## Folders and their jobs

| Folder                              | Layer                 | Job                                                                                                                                                                                                                   | Must not                                                          |
| ----------------------------------- | --------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------- |
| `core/`                             | Framework parts       | `Database` (one PDO connection), `Env` (.env), `Auth` (session login), `Csrf`, `Flash` (one-time messages), `RateLimiter`, `View` (renders templates), `Controller` (base class), `Layout` (data for the two layouts) | know about listings, chats or any other feature                   |
| `models/`                           | Model                 | Database queries, validation and business rules: `User`, `Listing`, `Category`, `Course`, `Favorite`, `Report`, `Conversation`, the validators, and the services below                                                | read `$_GET`/`$_POST` or print HTML                               |
| `controllers/`                      | Controller            | Read the request, check access (login, admin, CSRF, rate limits), call the models, answer with a view, a redirect or JSON                                                                                             | contain SQL or HTML                                               |
| `views/`                            | View                  | HTML templates: `layouts/` (main site, admin, navbar), one folder per feature, `partials/` (card, form, results, pagination, chat list), `errors/`                                                                    | read the request, use the database, create models, change session |
| `*.php`, `admin/*.php`, `api/*.php` | Entry files (URLs)    | Load `includes/app.php` (pages) or `includes/api.php` (JSON) and call **one** controller action                                                                                                                       | contain anything else                                             |
| `includes/`                         | Bootstrap and helpers | `bootstrap.php` (autoloader, .env, timezone, error handling), `app.php` (session, security headers), `api.php` (JSON headers), `functions.php` (small helpers such as `e()`, `url()`, `csrf_field()`)                 |                                                                   |

`tests/Unit/ArchitectureTest.php` checks these rules automatically: every entry file only calls
one existing controller action, and no template reads request data, uses the database or creates a
model.

### Services in `models/`

Some business rules need several tables or other services, so they live in service classes:

| Service                                                          | Rules                                                                                                                                                                |
| ---------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `AuthService`                                                    | Sign-up and login with rate limits, same error for unknown email and wrong password, logout                                                                          |
| `GoogleAuthService`, `GoogleTokenVerifier`, `GoogleCertificates` | "Continue with Google": verifies Google ID tokens with Google's public keys, one-time nonces, creates/connects accounts (see [google-sign-in.md](google-sign-in.md)) |
| `ProfileService`                                                 | Change name, change password (checks the current password)                                                                                                           |
| `ListingService`                                                 | Create or update a listing **and** its photos all-or-nothing (transaction + file clean-up)                                                                           |
| `Moderation`                                                     | Admin decisions: roles (not your own), delete users/listings, resolve reported listings                                                                              |
| `DashboardStats`                                                 | Real numbers for the admin dashboard cards and charts                                                                                                                |
| `AIAssistant`                                                    | The four AI features: prompts, checking every AI answer, fallbacks without AI                                                                                        |
| `AIService`                                                      | The Gemini HTTP call (the API key never leaves the server)                                                                                                           |
| `Exporter`                                                       | CSV and PDF exports (never exports password hashes)                                                                                                                  |

## Each feature

| Feature        | URL (entry file)                                                                                                           | Controller → action                                                                                                                                                                                 | Models                                                                                               | Views                                                                                       |
| -------------- | -------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------- |
| Authentication | `login.php`, `signup.php`, `logout.php`, `profile.php`, `api/google-login.php`, `api/google-link.php`                      | `AuthController` → `login`, `signup`, `logout`, `googleLogin`; `ProfileController` → `index`, `linkGoogle`                                                                                          | `User`, `UserValidator`, `AuthService`, `ProfileService`, `GoogleAuthService`, `GoogleTokenVerifier` | `auth/login`, `auth/signup`, `account/profile`, `partials/google-button`                    |
| Home           | `index.php`                                                                                                                | `HomeController` → `index`                                                                                                                                                                          | `Category` (`pickForHomepage`)                                                                       | `home/index`                                                                                |
| Categories     | `categories.php`                                                                                                           | `CategoryController` → `index`                                                                                                                                                                      | `Category`                                                                                           | `categories/index`                                                                          |
| Listings       | `listing.php`, `sell.php`, `edit-listing.php`, `my-listings.php`, `listing-action.php`, `api/courses.php`                  | `ListingController` → `show`, `create`, `edit`, `mine`, `action`, `courses`                                                                                                                         | `Listing`, `ListingValidator`, `ListingService`, `ImageUploader`, `Course`                           | `listings/show`, `create`, `edit`, `mine`, `partials/listing-form`, `partials/listing-card` |
| Favorites      | `favorites.php`, `api/favorite.php`                                                                                        | `FavoriteController` → `index`, `toggle`                                                                                                                                                            | `Favorite`                                                                                           | `favorites/index`                                                                           |
| Search         | `browse.php`, `api/search.php`                                                                                             | `SearchController` → `browse`, `results`                                                                                                                                                            | `SearchFilters`, `Listing::search`                                                                   | `search/browse`, `partials/search-results`, `partials/pagination`                           |
| Reports        | `api/report.php`                                                                                                           | `ReportController` → `store`                                                                                                                                                                        | `Report` (3 reports hide a listing)                                                                  | report pop-up in `listings/show`                                                            |
| Messaging      | `messages.php`, `api/conversation-start.php`, `api/conversations.php`, `api/messages.php`                                  | `MessageController` → `index`, `start`, `conversations`, `messages`                                                                                                                                 | `Conversation`, `MessageValidator`                                                                   | `messages/index`, `partials/conversation-list`                                              |
| AI features    | `ai-search.php`, `api/smart-search.php`, `api/suggest-price.php`, `api/generate-description.php`, `api/check-listing.php`  | `AIController` → `searchPage`, `smartSearch`, `suggestPrice`, `generateDescription`, `checkListing`                                                                                                 | `AIAssistant`, `AIService`, `AIException`                                                            | `ai/search`, `partials/ai-search-results`                                                   |
| Admin panel    | `admin/`, `admin/dashboard.php`, `users.php`, `listings.php`, `categories.php`, `reports.php`, `exports.php`, `export.php` | `AdminDashboardController` → `index`, `show`; `AdminUserController`, `AdminListingController`, `AdminCategoryController`, `AdminReportController`, `AdminExportController` → `index` (+ `download`) | `Moderation`, `DashboardStats`, `Exporter` and the models above                                      | `admin/*`, `layouts/admin`                                                                  |

The admin controllers start with `Admin` because the project uses plain class names without PHP
namespaces (the autoloader loads `ClassName.php` from `core/`, `models/` or `controllers/`).

## How a request works, step by step

Example: a student opens `listing.php?id=5`.

1. Apache runs `listing.php`. It loads `includes/app.php` and calls `(new ListingController())->show()`.
2. `includes/app.php` starts the session, sends the security headers (CSP, no framing) and loads
   `bootstrap.php`, whose autoloader finds `controllers/ListingController.php` the first time the class
   is used.
3. `show()` reads the id with `intParam()`, asks `Listing` for the row and `Listing::isVisibleTo()` whether
   this user may see it (hidden listings: only the seller and admins, everyone else gets 404).
4. It collects the images, related items, favourite status and report status from the models.
5. It calls `$this->page('listings/show', [...data...], ['pageTitle' => ...])`. `View` runs the template
   with **only** that data (a template cannot see or overwrite the controller's variables), and
   `Layout::renderSite()` wraps it in `views/layouts/main.php`. The layout's data (logged-in user,
   unread-message badge, flash messages) comes from `core/Layout`, not from the template.

APIs work the same way but answer with `$this->json([...])`. Forms that change data (POST) check the
CSRF token first and end with a 303 redirect plus a flash message.

## Security stays in one place

| Protection                  | Where                                                                                                                  |
| --------------------------- | ---------------------------------------------------------------------------------------------------------------------- |
| Login required / admin only | `Controller::requireLogin()`, `requireAdmin()`, `requireApiLogin()`, `requireApiAdmin()` → `core/Auth`                 |
| CSRF                        | `Controller::requireCsrf()` (forms), `requireApiPost()` (APIs) → `core/Csrf`                                           |
| Rate limits                 | `core/RateLimiter`, used by `AuthService`, `GoogleAuthService`, `ReportController`, `MessageController`, `AIAssistant` |
| SQL injection               | Only models talk to MySQL, always with prepared statements                                                             |
| XSS                         | Views escape every value with `e()`; Content Security Policy without inline scripts                                    |
| Private folders             | `.htaccess` returns 403 for `core/`, `models/`, `views/`, `controllers/`, `includes/`, `config/`, ...                  |

## Adding a new page

1. Put the data and rules in a model in `models/` (with a PHPUnit test).
2. Add an action to a controller in `controllers/` that checks access, calls the model and ends with
   `$this->page(...)`, `$this->redirect(...)` or `$this->json(...)`.
3. Write the HTML in `views/<feature>/<name>.php`, using only the variables the controller passes.
4. Create the 3-line entry file, for example `new-page.php`:
   ```php
   require __DIR__ . '/includes/app.php';
   (new SomeController())->action();
   ```
5. Run `vendor\bin\phpunit` (the architecture test checks steps 2–4) and the browser tests.

## How the migration was checked

The move to MVC happened in phases (one feature at a time, see `AI_LOG.md` Entries 15 and 16). After
every phase PHPUnit, Playwright, PHPCS, ESLint and Prettier had to pass, and
`scripts/page-snapshots.php` compared the HTML of every page (as guest, student, seller and admin)
with the output of the code before the migration. The final HTML is identical, except that the
error page body lost some leading spaces.
