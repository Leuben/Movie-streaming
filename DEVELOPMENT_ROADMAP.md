# RwandaFlix — Development Roadmap

Phases follow the assessment workflow. Each phase lists concrete deliverables and the evidence required to close it.

| Phase | Deliverables | Evidence / exit criteria | Status |
| --- | --- | --- | --- |
| 1 — Project audit | `PROJECT_AUDIT.md`, initial traceability matrix, DB/API inspection | Audit document written; no destructive operation performed | COMPLETE |
| 2 — Architecture & database | Shared PHP bootstrap, additive SQL migration, DB design doc, API design doc | Migration applies to live DB without dropping data; new tables verified | COMPLETE — 19 tables, originals preserved (`TESTING_REPORT.md` §5) |
| 3 — Auth & users | `register.php`, profile APIs, photo/password endpoints, Register/Profile pages, general CSRF | Registration/login/logout/profile tests pass; passwords hashed | COMPLETE — API tests 7–15 |
| 4 — Movie management | Genres, actors, cast, thumbnails, publication/availability, extended admin dialogs | Movie/genre/actor CRUD tests pass; existing movie preserved | COMPLETE — API tests 40–54 |
| 5 — Catalog | Server-side search/sort/filter/pagination, full details dialog, simulated trailer | Catalog API + browser render verified | COMPLETE — API tests 2–6, 43–48; frontend checks |
| 6 — Watchlist & recommendations | Watchlist tables/API/page, viewing history, preferences, PHP ranking engine | Ownership + dedupe + recommendation tests pass | COMPLETE — API tests 16–24, 48 |
| 7 — Subscriptions | Plans, subscribe/upgrade/downgrade/renew/cancel, billing, simulated payments | Transactional workflow tests, revenue assertions, duplicate prevention | COMPLETE — API tests 25–36, 49–50 |
| 8 — Analytics | Single DB-backed analytics endpoint, seven Recharts sections | Chart data matches SQL queries; no hardcoded analytics | COMPLETE — API tests 37–38; 4 chart types in Dashboard/Reports |
| 9 — Navigation/dialogs/themes | Full route set, role-aware sidebar/nav, dialogs, Snackbar notifications, theme consistency | Route + responsive + notification checks | COMPLETE — frontend checks 19 route + notification assertions |
| 10 — Security & validation | Shared validators, CSRF on mutations, ownership checks, upload hardening | Security test matrix executed | COMPLETE — API tests 4, 6, 14, 16, 34, 36, 39, 45, 55–56 |
| 11 — Testing & debugging | `tests/*`, `TESTING_REPORT.md`, fix discovered defects | All executed tests recorded with real results | COMPLETE — 56 API + 70 frontend checks; 5 defects fixed |
| 12 — Final verification | Updated traceability, acceptance checklist, known limitations | No requirement marked COMPLETE without evidence | COMPLETE — 64/64 requirements evidenced |

## Design principles for this upgrade

1. **Additive only:** no `DROP TABLE`, no truncation, no overwriting of existing user/movie rows or uploaded files.
2. **Preserve working code:** existing login/session/logout/media logic is retained and reused through a shared bootstrap.
3. **One source of truth:** MySQL for all films, plans, subscriptions, analytics, and audit data; React renders API responses only.
4. **Server authority:** prices, dates, payment outcomes, ownership, and roles are decided in PHP.
5. **Reversible:** migration rollback instructions are documented (execution requires explicit owner approval).
6. **No unnecessary dependencies:** notifications use MUI `Snackbar`/`Alert` instead of adding a new package.

## Deployment sequence (repeatable)

1. `php -l` all changed PHP files.
2. Apply additive migration (once, reviewed) and verify table list.
3. `npm run build`.
4. Copy `dist/` into `/var/www/html/RwandaFlix/` without touching `api/`, `posters/`, or private storage.
5. Run `php tests/api_tests.php` and `node tests/frontend_checks.mjs`; record output in `TESTING_REPORT.md`.
6. Verify SPA routes over HTTP (Apache fallback) and confirm API paths return JSON/status codes.

## Completion status

All 12 phases are COMPLETE. Final evidence is consolidated in `TESTING_REPORT.md`, with the
per-requirement acceptance matrix in `REQUIREMENTS_TRACEABILITY.md`. Rollback instructions exist
in `database/migrations/ROLLBACK.md` but were intentionally not executed — no destructive change
was made to the live database or uploaded media.
