# Continue with Google — setup and how it works

CampusCart can let students log in or sign up with their Google account. The code is complete, but
**the button stays hidden until you create a Google OAuth Client ID and put it in `.env`**. Until then
the site works exactly as before (email and password only).

## How it works

```mermaid
sequenceDiagram
    participant S as Student's browser
    participant C as CampusCart (PHP)
    participant G as Google
    S->>C: Open login.php
    C-->>S: Page with Google button + one-time nonce (stored in the session)
    S->>G: Click "Continue with Google", choose an account (Google popup)
    G-->>S: ID token (signed by Google, contains the nonce)
    S->>C: POST api/google-login.php {credential} + X-CSRF-Token header
    C->>G: (cached) Google's public keys
    C->>C: Verify signature, issuer, audience = our Client ID, expiry, verified email, nonce (once only)
    C-->>S: Logged in (new session id) → redirect
```

- **Flow:** Google Identity Services in _popup_ mode. Google gives the browser an ID token; our JavaScript
  sends it to our own server with the usual CSRF token. No redirect URI and **no client secret** are
  needed — only the public Client ID.
- **Permissions:** only Google's basic sign-in data (`openid`, `email`, `profile`: Google id, name,
  email, profile photo). CampusCart never gets access to Gmail, Drive or anything else.
- **Verification on the server** (`models/GoogleTokenVerifier.php`, using the maintained
  [firebase/php-jwt](https://github.com/googleapis/php-jwt) library): RS256 signature with Google's
  published keys (cached in `storage/google/certs.json`), issuer `accounts.google.com`, audience equal to
  `GOOGLE_CLIENT_ID`, not expired (60 s clock allowance), `email_verified` is `true`. Name, email and
  Google id are taken only from a verified token, never from what the browser sends.
- **Replay protection:** every page with the button gets a random one-time nonce stored in the session;
  Google signs it into the token and the server accepts each nonce once (15 minutes, at most 5 per session).
- **Accounts** (`models/GoogleAuthService.php`):

  | Situation                                        | What happens                                                                                                                   |
  | ------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------ |
  | Google account already connected                 | Logged in to that account                                                                                                      |
  | New email                                        | A normal student account is created (no password yet) and logged in                                                            |
  | Email already has a CampusCart account           | **Not connected automatically.** The login page asks for the CampusCart password; after a correct password Google is connected |
  | Email belongs to an account with another Google  | Refused ("connected to a different Google account")                                                                            |
  | Administrator account                            | Refused — administrators always use email and password, and Google can never give anyone the admin role                        |
  | Unverified Google email, wrong audience, expired | Refused with a clear message; nothing is saved                                                                                 |

- **Profile page:** connect Google, disconnect Google (only when the account has a password, so nobody
  locks themselves out), and "Set a password" for accounts created with Google.
- **Session:** the normal `Auth::login()` — new session id and new CSRF token after every login.
- **Rate limit:** 30 failed Google sign-ins per IP address in 15 minutes; new accounts share the sign-up
  limit (10 per IP per hour).
- **Content Security Policy:** Google's script, button frame and styles (`https://accounts.google.com/gsi/…`)
  are allowed **only when `GOOGLE_CLIENT_ID` is set**.

## Database change

Run once on an existing database (safe to run twice, keeps all data):

```powershell
cmd /c "C:\xampp\mysql\bin\mysql.exe -u root campuscart < sql\migrations\002-google-sign-in.sql"
```

| Column                  | Change                                                                  |
| ----------------------- | ----------------------------------------------------------------------- |
| `users.google_id`       | New, `VARCHAR(255)` NULL, **UNIQUE** — Google's permanent account id    |
| `users.profile_picture` | New, `VARCHAR(500)` NULL — Google profile photo URL                     |
| `users.password_hash`   | Now NULL-able — accounts created with Google have no password until set |

A fresh install from `sql/schema.sql` already contains these columns.

## Set it up in Google Cloud Console

Google renames menu items from time to time; the steps below use the names shown in the console at the
time of writing ("Google Auth Platform"). Older guides call the same pages "APIs & Services → OAuth
consent screen / Credentials".

1. **Create a project.** Go to <https://console.cloud.google.com/>, open the project picker at the top and
   choose **New project** (e.g. "CampusCart"). Select it.
2. **Configure the consent screen** (Google Auth Platform → **Branding** / **Audience** / **Data access**):
   - App name "CampusCart", a user support email, and a developer contact email.
   - **Audience: External.** While the app is in _Testing_, only the Google accounts you add as
     **test users** can sign in — add your own and your testers' accounts. Publish the app to let
     any Google account in.
   - **Scopes:** only `openid`, `.../auth/userinfo.email` and `.../auth/userinfo.profile` (all
     non-sensitive). Do not add any other scope.
   - **Authorized domains:** your production domain (e.g. `campuscart.example.edu`). `localhost` is not
     entered here.
3. **Create the Client ID** (Google Auth Platform → **Clients** → **Create client**):
   - Application type: **Web application**, name e.g. "CampusCart web".
4. **Authorized JavaScript origins** (scheme + host + port only, no path):
   - Local XAMPP: `http://localhost` (and `http://localhost:8080` if you use the Docker setup). Google's
     documentation asks for both `http://localhost` and `http://localhost:<port>` when a port is used.
   - Production: `https://your-domain` (must be HTTPS).
5. **Authorized redirect URIs:** **leave empty.** CampusCart uses the popup flow, where the token comes
   back to the page's JavaScript, not to a redirect URL.
6. **Copy the Client ID** (it ends in `.apps.googleusercontent.com`) into `.env`:
   ```
   GOOGLE_CLIENT_ID=1234567890-abc123.apps.googleusercontent.com
   ```
   Google also shows a **client secret** — CampusCart does not need it. Do not put it in `.env`, and do
   not download or commit the JSON file (`client_secret*.json` is in `.gitignore` anyway). If the
   Client ID is empty or still the placeholder, the Google button is simply not shown.
7. **Test locally with XAMPP:**
   1. Run the migration above.
   2. Start Apache and MySQL and open <http://localhost/campuscart/login.php> (use `localhost`, not
      `127.0.0.1` — the origin must match exactly).
   3. Click **Continue with Google**, choose a test-user account and confirm you land on the homepage
      logged in. Try the profile page (connect / disconnect / set a password) and an email that already
      has a CampusCart account.
   4. If the button says the origin is not allowed, check step 4; changes can take a few minutes to apply.
8. **Production:** add `https://your-domain` as a JavaScript origin and the domain as an authorized
   domain, set `APP_URL` and `GOOGLE_CLIENT_ID` in the server's `.env`, serve the site over HTTPS, run
   the migration, and publish the consent screen (Audience → **Publish app**) so all students can sign in.

## Button language

The button always says **Continue with Google** in English (login and sign-up pages), using Google's
own button. Google's documented way to choose the language needs both settings in
`assets/js/google-auth.js`:

- `?hl=en` on the script address (`https://accounts.google.com/gsi/client?hl=en`), and
- `locale: 'en'` in `renderButton()`.

With only `locale: 'en'`, a browser signed in to a Google account showed the text in Bangla; with both,
the button is English in Bangla (`bn-BD`) and English (`en-US`) browsers. Google may still show its
_personalized_ button ("Continue as …", with the student's name) when the student has already used
Google sign-in on CampusCart; that version is drawn entirely by Google.

## Error messages students can see

| Situation                                  | Message (shortened)                                                    |
| ------------------------------------------ | ---------------------------------------------------------------------- |
| Google script blocked / offline            | "Google sign-in could not be loaded. Check your internet connection…"  |
| CampusCart unreachable after choosing      | "Network problem: CampusCart could not be reached…"                    |
| Sign-in did not finish (no token returned) | "Google sign-in was cancelled or did not finish. Please try again."    |
| Invalid / tampered token                   | "Google sign-in failed: the sign-in could not be verified…"            |
| Expired token                              | "Your Google sign-in expired. Please try again."                       |
| Token for another app (wrong audience)     | "This Google sign-in was not issued for CampusCart…"                   |
| Unverified Google email                    | "Your Google email address is not verified…"                           |
| Reused / old page (nonce)                  | "This sign-in request has expired or was already used. Please reload…" |
| Email already registered                   | Login page: "Log in with your CampusCart password to connect…"         |
| Administrator                              | "Administrators must log in with their email and password."            |

Note: when a student simply **closes Google's popup**, Google does not tell the page, so the page just
stays as it was (no error) and the student can click the button again.

## Tests

No real Google account is used. `tests/Support/FakeGoogle.php` creates a throw-away RSA key pair when the
tests run and signs test ID tokens with it.

- `tests/Unit/GoogleTokenVerifierTest.php` — signature, issuer, audience, expiry, unverified email,
  tampered tokens, `alg: none` / HS256 attacks, key rotation.
- `tests/Unit/GoogleCertificatesTest.php` — key download, cache, fallback when Google is unreachable.
- `tests/Integration/GoogleAuthTest.php` — new account, existing Google account, duplicate email,
  linking after password login, unlinking, nonce replay, admins, rate limit, session regeneration,
  password login and registration still working.
- `tests/e2e/google.spec.js` — the real pages in Chromium with Google's script replaced by a stand-in
  (`fixtures.php google-setup` installs the test key; `cleanup` removes it). These browser tests run
  only when `GOOGLE_CLIENT_ID` is set in `.env` (any value ending in `.apps.googleusercontent.com`),
  otherwise they are skipped.
