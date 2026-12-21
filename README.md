<p align="center"><img src="logo.png" alt="Sacred Journey" width="180"></p>

# Sacred Journey

Official source of the Sacred Journey Telugu Bible Daily Verse and Prayer app backend.


PHP 8.1+ and MySQL or MariaDB only. No Node, no Composer, no external
dependencies: PHP core plus PDO. Built to run on Hostinger Cloud Pro Plus
(Apache). The Android app is `com.sacredjourney.telugubible`, offline first,
13 languages, premium Rs 99/month and Rs 799/year (billing is not wired in
this backend; there is no payment code here).

## What is blocked right now

Raj has not yet provided these, so they are config placeholders, never faked:

| Missing item | Effect until provided |
|---|---|
| Hostinger domain and access | Nothing can be deployed or tested live. The code is ready to upload. |
| Google OAuth client ID | `POST /api/auth/google` returns HTTP 501 with `{"error":"google_login_not_configured"}`. Email and password login works without it. |
| FCM server key | Push sending is disabled. Admin announcements are saved in `push_queue` with status `disabled_no_key` and nothing is sent. Device token registration still works. |

## Files

| File | Purpose |
|---|---|
| `config.example.php` | Template. Copy to `config.php` on the server and fill in real values. |
| `.gitignore` | Keeps the real `config.php` out of git. |
| `schema.sql` | All tables: users, auth_tokens, sync_items, content_items, push_tokens, push_queue, admin_users. |
| `seed-content.sql` | Three sample published items (daily_bread, article, quiz) for testing. Delete before launch. |
| `api/index.php` | Single front controller REST API, JSON in and out. |
| `api/.htaccess` | Rewrites all API routes to `index.php`. |
| `.htaccess` | Denies direct web access to `config.php`, `config.example.php`, `schema.sql`, `seed-content.sql`. |
| `admin/index.php` | Server rendered admin panel: dashboard, content CRUD, push queue, users list. |
| `admin/create-admin.php` | CLI only script to create the first admin. |

## Hostinger deployment steps

1. Pick the address. Either a subdomain (for example `api.yourdomain.com`)
   or a folder on the main domain (for example
   `yourdomain.com/sacred-journey/`). A subdomain is cleaner. In hPanel go
   to Websites, then Domains, then Subdomains, and create it. Note the
   document root folder hPanel shows for it.
2. Create the database. In hPanel go to Databases, then MySQL Databases.
   Create a database and a database user with a strong password, and add
   the user to the database with all privileges. Write down the exact
   database name, username and password: Hostinger prefixes them, for
   example `u123456789_sacred`. The host is normally `localhost`.
3. Import the schema. Open phpMyAdmin from hPanel for that database, select
   the database, open the Import tab, choose `schema.sql`, and run it.
   Optionally import `seed-content.sql` the same way to get the three
   sample items for testing.
4. Create the real config. Copy `config.example.php` to `config.php` and
   fill in `db_host`, `db_name`, `db_user`, `db_pass`. Set `jwt_secret` to
   a long random value. Leave `google_client_id` and `fcm_server_key`
   empty until Raj provides them (see the setup sections below).
5. Upload the files. In hPanel File Manager (or FTP), upload the whole
   `backend/` contents into the document root from step 1, so the layout is
   `public_html/<folder>/config.php`, `public_html/<folder>/api/index.php`,
   `public_html/<folder>/admin/index.php`, and so on. Make sure the hidden
   `.htaccess` files are uploaded too (File Manager has a show hidden
   files setting). Do not upload `config.example.php` values anywhere else,
   and never put real credentials in it.
6. Set the PHP version. In hPanel go to Websites, then Dashboard, then PHP
   Configuration, and select PHP 8.1 or newer. Confirm the `pdo_mysql`
   extension is enabled (it is on by default on Hostinger).
7. Force HTTPS. In hPanel go to Security, then SSL, install the free SSL
   certificate for the domain or subdomain, and turn on Force HTTPS. The
   app must only ever call the `https://` address.
8. Create the first admin. With SSH access (hPanel, Advanced, SSH Access),
   connect and run from the uploaded folder:
   `php admin/create-admin.php <username> <password>`
   The password must be at least 10 characters. Running it again with the
   same username resets that admin password.
   Temporary method if SSH is not available: in phpMyAdmin, run this SQL
   once with your own username and a bcrypt hash generated on your own
   machine with `php -r "echo password_hash('YOUR_PASSWORD', PASSWORD_DEFAULT), PHP_EOL;"`:
   `INSERT INTO admin_users (username, password_hash) VALUES ('admin', 'PASTE_HASH_HERE');`
   Never store a plain text password. There is no default admin account.
9. Test the health endpoint. Open
   `https://<your-address>/api/health` in a browser. Expected response:
   `{"ok":true,"service":"sacred-journey-bible-api","time":"...","database":"connected"}`.
   If `database` says `error`, recheck the `config.php` values and that
   `schema.sql` was imported into that database. If it says
   `not_configured`, `config.php` is missing or in the wrong folder.
10. Test the admin panel. Open `https://<your-address>/admin/` and log in
    with the admin from step 8. Check the dashboard counts, then open the
    content list: the three sample items should appear if you imported the
    seed file.
11. Point the app at the backend. Set the app API base URL constant to
    `https://<your-address>/api` (no trailing slash needed; the client
    appends paths like `/health`, `/auth/login`, `/sync`). Because the
    client base URL is configurable, this can change later without code
    changes in the backend.
12. Verify config protection. Open `https://<your-address>/config.php` in
    a browser: it must return 403 Forbidden, never the file contents. Same
    for `/schema.sql`. If either downloads or displays, stop and fix the
    `.htaccess` upload before going further.

## API routes

Base URL example: `https://example.com/sacred-journey/api`
Auth is a Bearer token: `Authorization: Bearer <token>`. Tokens are random,
only their sha256 hash is stored, and they expire after 90 days. Errors are
JSON: `{"error":"code"}` with a matching HTTP status.

| Method and path | Auth | Body / query | Returns |
|---|---|---|---|
| `GET /health` | Public | none | `{ok, service, time, database}` |
| `POST /auth/register` | Public | `{email, password, display_name?, language?}` | `201 {token, user}`; `409` if email exists |
| `POST /auth/login` | Public | `{email, password}` | `{token, user}`; `401` on bad credentials |
| `POST /auth/google` | Public | `{id_token}` | `{token, user}`; `501 google_login_not_configured` until the client ID is set |
| `POST /auth/logout` | Bearer | none | `{ok:true}`, token revoked |
| `GET /me` | Bearer | none | `{user}` |
| `DELETE /me` | Bearer | none | `{deleted:true}`; deletes the user and all cascaded data (Play account deletion policy) |
| `GET /sync` | Bearer | none | `{items:[...], server_time}` including deleted tombstones |
| `POST /sync` | Bearer | `{items:[{item_type, item_key, payload, updated_at, deleted}]}` | `{applied, server_time}`; last write wins by `updated_at` (UTC) |
| `GET /content` | Public | `?kind=article&language=en&limit=100&offset=0` | `{items:[...]}` published only, ordered by sort_order |
| `GET /content/{slug}` | Public | none | `{item}` published only; `404` otherwise |
| `POST /push/register` | Optional Bearer | `{token, platform}` | `{ok:true}`; upserts the device token |

Sync `item_type` values: `bookmark`, `note`, `journal`, `prayer_journal`,
`church_note`, `streak`, `points`, `saved_article`. Content `kind` values:
`article`, `daily_bread`, `quiz`, `wallpaper`. Sync `updated_at` accepts an
ISO 8601 string or a Unix timestamp (seconds or milliseconds); the server
stores and compares in UTC.

## Google OAuth client ID setup (when Raj is ready)

1. Go to Google Cloud Console, create or select the project for the app.
2. Configure the OAuth consent screen (app name, support email, scopes:
   email and profile only).
3. Create an Android OAuth client: package name
   `com.sacredjourney.telugubible` plus the SHA-1 fingerprint of the
   signing key (debug SHA-1 for testing, Play App Signing SHA-1 for
   release; add both if needed).
4. Create a Web application OAuth client. This Web client ID is the
   audience: the Android app requests the ID token for this client ID, and
   the backend checks that the token `aud` matches it exactly.
5. Put the Web client ID in `config.php` as `google_client_id`. No code
   change is needed. Test `POST /api/auth/google` with a real ID token
   from the app.

## FCM setup (when Raj is ready)

1. Go to Firebase Console, create or select the project, and add the
   Android app with package name `com.sacredjourney.telugubible`.
2. Download `google-services.json` for the Android app build (app side
   step, not part of this backend).
3. In Firebase Project Settings, Cloud Messaging tab, note the server key
   (or the service account credentials if moving to the HTTP v1 API later).
4. Put the key in `config.php` as `fcm_server_key`. From then on, admin
   announcements are queued with status `queued` instead of
   `disabled_no_key`.
5. Note: this backend only queues announcements. Actually sending to FCM
   needs a small sender step (a cron script that reads `push_queue` rows
   with status `queued`, posts to FCM for the tokens in `push_tokens`, and
   marks rows `sent` or `failed`). That sender is intentionally not built
   yet because there is no FCM key to test against; build it when Raj
   provides the key so it can be verified end to end instead of guessed.

## Security notes

- Force HTTPS (step 7) and only use the `https://` base URL in the app.
- `config.php` holds all secrets: it is gitignored, blocked from direct
  web access by `.htaccess`, and must never be shared or committed. Verify
  the 403 check in step 12 after every redeploy.
- Passwords use `password_hash` and `password_verify`. Auth tokens are
  stored only as sha256 hashes. All SQL uses prepared statements. Admin
  output is escaped with `htmlspecialchars`, forms carry a CSRF token, and
  the session cookie is HttpOnly with SameSite=Lax (Secure on HTTPS).
- Admin panel: use a long unique password, and consider Hostinger password
  protection on the `admin/` folder (hPanel, Security, Password Protect
  Directories) as a second layer.
- Backups: turn on Hostinger automatic backups, and also export the
  database from phpMyAdmin before any schema change. Test a restore once
  before launch.
- Delete the three sample seed items in the admin panel before launch.
- Keep PHP updated in hPanel and remove `seed-content.sql` and
  `schema.sql` from the server after import if you prefer; the API and
  admin panel do not need them at runtime.
