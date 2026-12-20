# EcoSync API collection (SCRUM-42)

1. Load a fresh database (`database/schema.sql`, then `seed.sql`) and start the app: `php -S localhost:8090 -t public`.
2. Postman: **Import** → `tests/postman/EcoSync.postman_collection.json`. The variable `base` is `http://localhost:8090`; change it if your app runs elsewhere.
3. Collection → **Run** → Run EcoSync API, in the given order (requests pass the CSRF token, ids and the QR token on to the next ones).
4. Or from a terminal with Node.js: `npx newman@6.2.3 run tests/postman/EcoSync.postman_collection.json --env-var base=http://localhost:8090`
5. A second run on the same database within 15 minutes also passes, but each run adds 6 failed logins: after four runs, clear them with `DELETE FROM login_attempts;`.

Last result: 229 requests, 529 checks, 0 failed (100%), run with Newman 6.2.3 against a fresh local install on
21 December 2026 (main with the platform features: places, the set-up wizard, schedules, after-hours alerts, rooftop solar,
the monthly and yearly reports and room climate). It covers every file under `public/api/`; folder 20 adds the 11 platform
endpoints (`sites`, `floors`, `units`, `setup`, `appliances`, `schedules`, `after-hours`, `solar`, `solar-readings`,
`reports/monthly`, `reports/yearly`), with 200/201 checks and the error codes 400 (bad input; this app uses 400, not 422),
401, 403 (wrong role and missing CSRF token), 404, 405, 409, 413 and 429.
The only passwords in it are the demo ones from `docs/demo-script.md`.
