# Teacher Requirements — Traceability

Status values: **Not Started · In Progress · Implemented · Tested · Verified**.
"Verified" means it was run and the result was checked on 2026-12-01. Details of every test are in
[tests/test-cases.md](../tests/test-cases.md).

| #   | Requirement              | Tool / technology                     | Where it lives                                                                          | How it is checked                                                                           | Status                                                     |
| --- | ------------------------ | ------------------------------------- | --------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------- | ---------------------------------------------------------- |
| 1   | PHP unit testing         | PHPUnit 11.5 (Composer)               | `phpunit.xml`, `tests/Unit/`, `tests/Integration/`                                      | `vendor\bin\phpunit` → 445 tests, 1618 assertions, all OK (re-run 2026-12-09 on PHP 8.5)    | Verified                                                   |
| 2   | Browser automation       | Playwright 1.65, Chromium             | `playwright.config.js`, `tests/e2e/*.spec.js`                                           | `npm run test:e2e` → 40 passed (2026-12-09, Google tests use a test Client ID); HTML report | Verified                                                   |
| 3   | End-to-end workflows 1–5 | Playwright                            | `auth` (W1), `listings` (W2), `favorites` (W3), `reports` (W4), `admin` (W5) `.spec.js` | All five workflow tests passed                                                              | Verified                                                   |
| 4   | Test case documentation  | Markdown                              | `tests/test-cases.md`                                                                   | 157 cases, actual results recorded, untested ones marked                                    | Verified                                                   |
| 5   | JavaScript linting       | ESLint 9 (flat config)                | `eslint.config.js`, `npm run lint:js`                                                   | 0 problems                                                                                  | Verified                                                   |
| 6   | Code formatting          | Prettier 3                            | `.prettierrc.json`, `.prettierignore`, `npm run format:check`                           | "All matched files use Prettier code style!"                                                | Verified                                                   |
| 7   | PHP coding standard      | PHP_CodeSniffer 3.13, PSR-12          | `phpcs.xml`, `vendor\bin\phpcs`                                                         | 0 errors, 0 warnings                                                                        | Verified                                                   |
| 8   | Docker                   | Docker, PHP 8.2-Apache, MariaDB 10.11 | `Dockerfile`, `docker-compose.yml`, `.dockerignore`                                     | Needs Docker Desktop, which is not installed                                                | Implemented (not tested)                                   |
| 9   | PageSpeed Insights       | pagespeed.web.dev                     | Whole site (alt text, titles, meta descriptions, local assets)                          | Needs a public URL                                                                          | Not Started (preparation done)                             |
| 10  | CI/CD pipeline           | GitHub Actions                        | `.github/workflows/ci.yml`                                                              | Runs on push / pull request once the repo is on GitHub                                      | Implemented (not run yet)                                  |
| 11  | Genuine Git history      | Git                                   | Commits made one feature at a time, with your approval                                  | `git log`                                                                                   | In Progress                                                |
| 12  | Testing throughout       | All of the above                      | Tests written with each feature                                                         | –                                                                                           | In Progress                                                |
| 13  | MVC architecture         | Plain PHP (no framework)              | `core/`, `models/`, `views/`, `controllers/`; [docs/architecture.md](architecture.md)   | `ArchitectureTest` (65 checks) + page snapshots identical to the old HTML                   | Verified                                                   |
| 14  | This traceability table  | Markdown                              | `docs/teacher-requirements.md`                                                          | –                                                                                           | Verified                                                   |
| 15  | Viva explanations        | –                                     | Section below                                                                           | –                                                                                           | Implemented                                                |
| 16  | JUnit                    | Not used (Java tool)                  | PHPUnit is the PHP equivalent                                                           | –                                                                                           | Not applicable unless the teacher asks for a Java exercise |

## Viva notes (short answers with CampusCart examples)

**PHPUnit** — a PHP testing framework. A test calls our code and checks the result with assertions,
e.g. `ListingValidatorTest` checks that a price of `12.345` is rejected and `0` is accepted.

**MVC (Model–View–Controller)** — the code is split by job. _Models_ (`models/`) hold the data and
the rules, e.g. `Listing::isVisibleTo()` or `Report` hiding a listing after 3 reports. _Views_
(`views/`) are only HTML templates. _Controllers_ (`controllers/`) read the request, check login and
CSRF, call the models and choose the answer (page, redirect or JSON). `core/` holds the shared parts
(`Database`, `Auth`, `Csrf`, `View`, base `Controller`). Every URL stayed the same: `listing.php` is now 3
lines that call `ListingController::show()`. See [architecture.md](architecture.md).

**How did you prove the MVC change broke nothing?** Before the change the HTML of every page was saved
as a guest, a student, a seller and an admin. After each of the 10 phases the pages were compared with
that copy (identical, apart from whitespace on the error page), and all PHPUnit and Playwright tests had
to pass before the next phase. Playwright once caught a template that still loaded a moved file.

**Why unit testing?** It catches mistakes early and proves rules still hold after changes. When the
validation was moved into `ListingValidator`, the tests proved nothing broke.

**Unit vs integration vs end-to-end.** _Unit_: one class alone, no database (`UserValidatorTest`).
_Integration_: classes with the real MySQL database (`ReportTest` checks the three-report rule).
_End-to-end_: the whole app in a real browser, like a user (`reports.spec.js` logs in as three users,
reports, then logs in as admin and restores the listing).

**Playwright / automation testing** — a tool that controls a real browser from code: it clicks,
types, uploads photos and checks what appears. Automation repeats the same 25 checks in about
3 minutes, every time, without mistakes.

**Manual vs automated testing** — manual: a person clicks through (good for look and feel, e.g. the
navbar wrapping bug). Automated: code repeats checks exactly (good for regressions and security
rules).

**ESLint** — reads JavaScript and finds likely bugs such as undefined or unused variables. It found
`console` used in a Node script that was configured as browser code.

**Prettier** — formats code the same way everywhere (indentation, quotes, line length), so
diffs show real changes only.

**PHPCS** — checks PHP against the PSR-12 coding standard (brace placement, spacing, one class
per file). `phpcbf` fixes most issues automatically.

**Docker** — packages the app with its exact PHP, Apache and MariaDB versions, so it runs the same
on any computer with `docker compose up`, without installing XAMPP.

**CI/CD, GitHub Actions, workflow** — CI = every push is automatically checked. GitHub Actions
runs our `ci.yml` _workflow_: syntax check, PHPCS, PHPUnit with a fresh database, ESLint and
Prettier. A red cross on GitHub shows exactly which step failed.

**PageSpeed Insights** — Google's tool that loads a public website and scores performance,
accessibility, best practices and SEO. It cannot reach `localhost`, so it is run after deployment.

### Likely viva questions

1. _How do you stop a user editing someone else's listing?_ — The seller id is part of the SQL
   `WHERE` (`WHERE id = ? AND seller_id = ?`), so a changed id in the URL finds nothing (404).
2. _How do you prevent SQL injection?_ — Only prepared statements with bound parameters; TC-38 searches
   for `' OR 1=1 --` and gets no extra results.
3. _What happens if three students report at the same moment?_ — The listing row is locked with
   `SELECT … FOR UPDATE`; the concurrency test showed that without it 5 reports were accepted and the
   listing was never hidden.
4. _Why is the AI not trusted?_ — Every answer is validated (`AIAssistant::validate…`), only real
   categories/courses are used, results are always real listings, and the user or admin decides.
5. _What if Gemini is down?_ — Price advisor falls back to statistics of real listings, smart search to
   keyword search; the rest of the site never depends on AI.
6. _How did you change the colours without breaking anything?_ — All colours are CSS variables in
   one place (`:root` in `app.css`), shared by the user and admin panels; even the charts read them.
   The PHPUnit and Playwright tests still pass, and the page snapshots show that the HTML of all 49
   pages is the same except for the intended colour classes (TC-108 to TC-113).
