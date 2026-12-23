# EcoSync API collection (SCRUM-42)

1. Load a fresh database (`database/schema.sql`, then `seed.sql`) and start the app: `php -S localhost:8090 -t public`.
2. Postman: **Import** → `tests/postman/EcoSync.postman_collection.json`. The variable `base` is `http://localhost:8090`; change it if your app runs elsewhere.
3. Collection → **Run** → Run EcoSync API, in the given order (requests pass the CSRF token, ids and the QR token on to the next ones).
4. Or from a terminal with Node.js: `npx newman@6.2.3 run tests/postman/EcoSync.postman_collection.json --env-var base=http://localhost:8090`
5. Reload the database before every run. A second run on the same one fails one check, because the first run leaves Lights-301 off, and repeated runs reach the sign-in and sign-up limits.

Last result: 282 requests, 654 checks, 0 failed, run with Newman 6.2.3 against a fresh local install on 23 December 2026.
It covers 41 of the 44 files under `public/api/` and signs in as every role: the Super Admin, the UIU account (the building
operator), an ordinary User and an Admin made during the run (folder 21). It has 200/201 checks and the error codes
400 (bad input; this app uses 400, not 422), 401, 403 (wrong role and missing CSRF token), 404, 405, 409, 413 and 429.
The three newest (`announcements.php`, `notifications.php`, `devices/room-off.php`) are tested over HTTP by
`tests/Integration/AnnouncementsAndToolsApiTest.php` instead.
The only passwords in it are the local demo ones from `docs/demo-script.md`.
