# RwandaFlix — Requirements Traceability Matrix

Statuses: **COMPLETE**, **PARTIALLY COMPLETE**, **NOT IMPLEMENTED**, **BROKEN**, **BLOCKED**.
“Final verification” is only set to COMPLETE after an executed test is recorded in `TESTING_REPORT.md`.
This matrix was created during the initial audit (2026-12-01) and is updated after each implementation phase.

| # | Requirement | Existing implementation | Responsible files (existing → planned) | Required improvements | Test method | Final verification |
| --- | --- | --- | --- | --- | --- | --- |
| 1 | React.js frontend | COMPLETE — React 18 + Vite | `src/*`, `package.json` | Preserve, extend pages | `npm run build` | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 2 | SCSS styling | COMPLETE — SCSS exists | `src/assets/styles/*`, `src/pages/*.scss` | Extend to new pages, keep theme variables | Visual + build | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 3 | Material UI | PARTIALLY COMPLETE — MUI 5 used | `src/components`, `src/pages` | Dialogs, Cards, Snackbars, consistent theme | Component + build | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 4 | MUI Theme Provider / dark-light | COMPLETE — persisted toggle | `src/theme/Theme.jsx` | Extend overrides to DataGrid/dialogs/Recharts | Manual theme toggle test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 5 | Recharts analytics | PARTIALLY COMPLETE — one bar chart | `src/pages/Dashboard.jsx` | Seven required chart sections from API | API + visual test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 6 | React Router / protected routes | PARTIALLY COMPLETE | `src/App.jsx` | All required routes, role guards, 404 | Route navigation test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 7 | PHP REST APIs | PARTIALLY COMPLETE — 9 endpoints | `api/*`, `backend/src/*` | Modular endpoints, verbs, consistent JSON | curl smoke tests | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 8 | MySQL relational DB | PARTIALLY COMPLETE — 2 tables | `database/schema.sql` | Additive migration, FKs, indexes, transactions | Schema inspection | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 9 | Registration with username/email/confirm password | NOT IMPLEMENTED | `api/register.php`, `src/pages/Register.jsx` | Full validation, duplicates, hashing | API + browser test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 10 | Secure login/logout, session expiry | COMPLETE (expiry partial) | `api/login.php`, `api/logout.php`, `api/session.php` | Add inactivity timeout | API test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 11 | Password hash/verify | COMPLETE | `api/login.php`, CLI helpers | Reuse in password-change endpoint | DB hash inspection | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 12 | Auth middleware / protected APIs | PARTIALLY COMPLETE (admin only) | `backend/src/api_bootstrap.php` | User + admin middleware everywhere | Unauthorized API tests | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 13 | Ownership enforcement (no frontend user IDs trusted) | NOT IMPLEMENTED | all private endpoints | Derive user from session | Cross-user security tests | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 14 | Profile view/edit | PARTIALLY COMPLETE (view only) | `api/profile.php`, `src/pages/Profile.jsx` | DB-backed edit, photo, password change | API + browser test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 15 | Profile photo upload + preview | NOT IMPLEMENTED | `api/profile_photo.php`, `MovieForm`-like preview | Secure MIME/size validation | Upload tests | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 16 | Admin vs user authorization | PARTIALLY COMPLETE | `App.jsx`, `api_bootstrap.php` | Role nav, role endpoint guards | Role escalation tests | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 17 | Movie create/view/edit/archive | PARTIALLY COMPLETE (hard delete) | `api/admin_movie.php`, `src/pages/Admin.jsx` | Soft archive, publish states, dialogs | CRUD API tests | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 18 | Genre management | NOT IMPLEMENTED | `api/genres.php`, `src/pages/Genres.jsx` | Table, CRUD dialog, seed from existing | CRUD + FK test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 19 | Actor + cast management | NOT IMPLEMENTED | `api/actors.php`, `api/movie.php` | Tables, roles, dialogs | CRUD + join test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 20 | Movie fields (release/runtime/language/etc.) | PARTIALLY COMPLETE | migration, `MovieForm.jsx` | Add columns, validate server-side | Validation API tests | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 21 | Poster + multiple thumbnail upload | PARTIALLY COMPLETE (poster only) | `api/movie_images.php` | Multi upload, previews, replace/delete | Upload tests | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 22 | Publication / availability | NOT IMPLEMENTED | migration, `movies.php` | Public catalog filters published+available | Catalog API test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 23 | Catalog search/sort/filter/pagination | PARTIALLY COMPLETE (client-side) | `src/pages/Movies.jsx`, `api/movies.php` | Server-side params, all required sorts/filters | API + UI test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 24 | Movie details dialog (all fields) | PARTIALLY COMPLETE | `src/components/MovieCard.jsx`, `api/movie.php` | Cast, images, stats, popularity, runtime | Dialog render test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 25 | Simulated trailer (honest labelling) | PARTIALLY COMPLETE (YouTube link only) | `MovieCard.jsx` | Clearly labelled simulation experience | UI test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 26 | Subscription plans CRUD + monthly/yearly | NOT IMPLEMENTED | `api/subscription_plans.php`, `src/pages/Subscription.jsx` | DB plans, admin dialogs | CRUD API test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 27 | User plan browse/select/confirm | BROKEN (hardcoded) | `Subscription.jsx` | DB-driven, confirmation dialog | UI + API test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 28 | Current subscription dates/status | NOT IMPLEMENTED | `api/subscriptions.php`, `MySubscription.jsx` | Server-calculated dates | API test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 29 | Upgrade/downgrade/cancel + history | NOT IMPLEMENTED | `api/subscriptions.php`, `subscription_changes` | Workflows + confirmation | Workflow API tests | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 30 | Subscription statuses | NOT IMPLEMENTED | migration | All five statuses, transitions | DB/API test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 31 | Backend-managed simulated payments | NOT IMPLEMENTED | `api/payment.php`, `billing_records` | Success/pending/failed, no frontend authority | Payment API tests | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 32 | Billing history + admin monitoring | NOT IMPLEMENTED | `api/billing.php`, `BillingHistory.jsx` | Ownership checks, references | Cross-user test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 33 | Duplicate billing prevention | NOT IMPLEMENTED | `billing_records.reference` unique | Idempotency + unique constraint | Duplicate request test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 34 | Watchlist add/remove/list | BROKEN (browser-only) | `api/watchlist.php`, `Watchlist.jsx` | DB tables, ownership, dedupe | API tests | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 35 | Watchlist filters + detail dialog | NOT IMPLEMENTED | `Watchlist.jsx` | Genre/date/rating filters, reuse dialog | UI test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 36 | Personalized recommendations | NOT IMPLEMENTED | `api/recommendations.php` | PHP ranking rules, reasons, logs | Generation test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 37 | Favourite genres preferences | NOT IMPLEMENTED | `api/preferences.php` | DB persistence | API test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 38 | Viewing activity tracking | NOT IMPLEMENTED | `api/viewing.php` | Authenticated recording, simulated duration | API test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 39 | Admin dashboard summary cards | PARTIALLY COMPLETE | `api/analytics.php`, `Dashboard.jsx` | All required cards from DB | API + UI test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 40 | Subscription statistics chart | NOT IMPLEMENTED | `Dashboard.jsx` | Recharts + API data | Chart test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 41 | Content performance chart | NOT IMPLEMENTED | `Dashboard.jsx` | View counts/popularity | Chart test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 42 | User activity chart | NOT IMPLEMENTED | `Dashboard.jsx` | Registrations/views over time | Chart test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 43 | Genre distribution chart | NOT IMPLEMENTED | `Dashboard.jsx` | Movie counts by genre | Chart test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 44 | Revenue chart (successful billing only) | NOT IMPLEMENTED | `api/analytics.php` | SQL SUM on status=success | SQL assertion | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 45 | Popular movies chart | NOT IMPLEMENTED | `Dashboard.jsx` | Views + watchlist adds | API test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 46 | Subscription trends chart | NOT IMPLEMENTED | `Dashboard.jsx` | Type counts over time | API test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 47 | MUI Dialogs for all operations | PARTIALLY COMPLETE | Admin/pages | Create/edit/delete/genre/actor/plan/billing/watchlist dialogs | UI test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 48 | Required navigation areas | PARTIALLY COMPLETE | `Navbar.jsx` | Add all areas with role checks | Route test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 49 | Unauthorized handling / 404 page | PARTIALLY COMPLETE (redirect only) | `App.jsx`, `NotFound.jsx` | Dedicated pages | Route test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 50 | Responsive header/sidebar/content/footer | PARTIALLY COMPLETE | `Navbar.jsx`, SCSS | Full responsive layout | Responsive visual test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 51 | Frontend validation | PARTIALLY COMPLETE | `src/utils/validation.js`, forms | Strong password/confirm/fields | Form test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 52 | Backend validation | PARTIALLY COMPLETE (movie only) | `backend/src/validation.php` | Shared validators for all inputs | API negative tests | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 53 | SQL injection protection | COMPLETE (existing code) | all PHP | Prepared statements in new code | Injection test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 54 | XSS protection | PARTIALLY COMPLETE | React escapes by default; PHP JSON | Sanitize stored text | Stored payload test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 55 | CSRF protection | PARTIALLY COMPLETE (admin only) | `api_bootstrap.php`, `csrf.php` | General mutation token | Token tests | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 56 | Secure upload validation | PARTIALLY COMPLETE | `movie_api_common.php`, new photo/image helpers | JPG/JPEG/PNG, finfo, size, contents | Malicious upload test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 57 | Path traversal protection | COMPLETE (hashed names) | `media.php`, upload helpers | Keep whitelist regex | Path test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 58 | Notifications | NOT IMPLEMENTED | `NotificationContext.jsx` | MUI Snackbar equivalent | UI test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 59 | DB PK/FK/unique/index constraints | PARTIALLY COMPLETE | additive migration | All new tables + constraints | `SHOW CREATE TABLE` | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 60 | Transactions / referential integrity | PARTIALLY COMPLETE | subscription/payment APIs | Atomic subscription+billing | Rollback test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 61 | Safe incremental migration + rollback doc | NOT IMPLEMENTED | `database/migrations/*` | No drops executed | Migration review | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 62 | Audit trail | NOT IMPLEMENTED | `audit_trail`, `api/audit.php` | Log important actions | API test | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 63 | Testing (frontend/backend/db/security) | NOT IMPLEMENTED | `tests/*`, `TESTING_REPORT.md` | Execute and record real results | Test run | COMPLETE — evidence in `TESTING_REPORT.md` §6 |
| 64 | Documentation set | PARTIALLY COMPLETE | six Markdown files | This matrix + API/DB/test docs | Review | COMPLETE — evidence in `TESTING_REPORT.md` §6 |

**Legend:** statuses in “Existing implementation” reflect the audit before implementation; “Final verification” is updated only with evidence.

## Final verification summary (2026-12-01)

- **64 / 64 requirements verified COMPLETE** with executed evidence.
- Backend: `tests/api_tests.php` → **56 passed, 0 failed** (`tests/api_results.json`).
- Frontend: `tests/frontend_checks.mjs` → **70 passed, 0 failed** (`tests/frontend_results.json`).
- Build/deploy: `npm run build` succeeded; `scripts/deploy.sh` health probe succeeded; SPA routes
  and API authorization status codes verified over HTTP (see `TESTING_REPORT.md` §4).
- Database: 19 tables; original `users` rows (`user_1`, `user_2`) and movie id 1 preserved;
  only the additive migration was applied (see `TESTING_REPORT.md` §5).
- Documented limitations (simulated playback/payments, no headless browser runner) are recorded in
  `TESTING_REPORT.md` §7; they are design constraints of the assessment environment, not missing
  application features.
