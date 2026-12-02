# RwandaFlix — REST API Documentation

Base path: `/RwandaFlix/api/`. All responses are JSON (`application/json; charset=utf-8`) with
`Cache-Control: no-store`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY` and
`Referrer-Policy: same-origin` headers. Source endpoints live in `/var/www/RwandaFlix/api/` and
are deployed by `scripts/deploy.sh` into the web root; shared helpers stay **outside** the
DocumentRoot in `/var/www/RwandaFlix/backend/src/`.

---

## 1. Conventions

### Authentication
- Cookie-based PHP session named `RWANDAFLIXSESSID`.
- 30-minute inactivity limit (`RF_SESSION_LIFETIME = 1800`); `last_activity` is refreshed on each
  authenticated request. Expired sessions return `401 {"error":"Session expired..."}`.
- Roles: `user` and `admin`. The role is always re-read from MySQL on each request — it is never
  trusted from the browser or frozen in the session for authorization decisions.
- `GET session.php` returns `{"authenticated":bool,"user":{...}}`.

### CSRF
- `GET csrf.php` (any authenticated user) or `GET admin_csrf.php` (admin) returns
  `{"csrfToken":"<64 hex chars>"}`.
- Mutations accept the token either as the `X-CSRF-Token` header or as a `csrf_token` field in
  JSON or multipart bodies.
- Cross-origin requests are rejected (`Origin` must equal the current scheme+host and
  `Sec-Fetch-Site` must be `same-origin`/`none`). Missing origin metadata is rejected on logout.
- Invalid/missing token → `403 {"error":"Invalid or missing CSRF token"}`.

### Request bodies
- `application/json` for normal mutations (max 1 MB), `multipart/form-data` for file uploads.
- Query pagination: `page` (≥1) and `limit` (capped per endpoint).
- Validation failures return `422 {"error":"..."}`, duplicates `409`, not found `404`,
  authorization failures `403`, unauthenticated `401`, wrong method `405`.

### Error envelope
```json
{ "error": "Human-readable message" }
```

---

## 2. Public / unauthenticated endpoints

| Endpoint | Method | Description | Success response |
| --- | --- | --- | --- |
| `health.php` | GET | Liveness probe | `{"status":"success","application":"RwandaFlix","message":"PHP API is running"}` |
| `register.php` | POST | Create account, start session | `201 {"status":"success","user":{"id","username","name","email","role"}}` |
| `login.php` | POST | Verify password, start session | `200 {"status":"success","user":{...same fields...}}` |
| `logout.php` | POST | Destroy session and cookie | `200 {"status":"success","message":"Logged out successfully"}` |
| `session.php` | GET | Current authentication state | `{"authenticated":false}` or `{"authenticated":true,"user":{...}}` |
| `movies.php` | GET | Published + available catalogue | `{"movies":[...],"total","page","limit","pages"}` |
| `movie.php?id=` | GET | Movie details (draft allowed only for admin) | `{"movie":{...},"cast":[...],"images":[...],"stats":{...}}` |
| `media.php?id=&type=poster\|movie` | GET | Range-capable private media stream | binary with correct MIME; `404`/`416` on error |
| `image.php?file=&kind=profiles\|images` | GET | Profile/cast/image file proxy (whitelist only) | binary image or `404` |
| `avatar.php?user=<hashed filename>` | GET | Public profile photo proxy | binary image or `404` |

### `register.php` body
| Field | Rules |
| --- | --- |
| `username` | 3–50 chars, `A-Z a-z 0-9 _ . -`; unique |
| `name` | Required, ≤100 chars |
| `email` | Valid format, unique |
| `password` | 8–200 chars, at least one letter and one number |
| `confirmPassword` | Must equal `password` |

Password is hashed with `password_hash()`; no plaintext is stored or returned.

### `movies.php` filters
`q`, `genre`, `minRating`, `maxRating`, `year`, `sort` (`title`,`releaseDate`,`rating`,`popularity`,`newest`),
`order` (`asc`,`desc`), `page`, `limit`. `availability` is accepted only with admin `scope=all`.
All values are validated server-side and applied through prepared statements.

---

## 3. Authenticated user endpoints

All endpoints below require an active session and derive the user id from it — no client-supplied
user id is honoured.

| Endpoint | Method | CSRF | Description | Key response fields |
| --- | --- | --- | --- | --- |
| `csrf.php` | GET | — | Issue token | `csrfToken` |
| `profile.php` | GET | — | Profile, counts, preferences | `user{id,name,username,email,role,status,photoUrl,bio,dateOfBirth,favouriteGenres}`, `counts` |
| `profile.php` | PUT | yes | Update name/username/email/phone/bio/DOB/genres | `success`,`message` |
| `profile_photo.php` | POST | yes | Upload profile photo (`photo` file) | `photoUrl` |
| `password.php` | POST | yes | Verify current password, set new one | `success`,`message` |
| `preferences.php` | PUT | yes | Save `favouriteGenres` (must exist in `genres`) | `favouriteGenres` |
| `watchlist.php` | GET | — | List own watchlist; filters `genre`,`minRating`,`fromDate`,`toDate` | `watchlist`,`count` |
| `watchlist.php` | POST | yes | Add `movieId`; idempotent (`201` added / `200` already saved) | `added`,`message` |
| `watchlist.php` | DELETE | yes | Remove `movieId` | `success`,`message` |
| `viewing.php` | GET | — | Own activity (last 200) | `activity[]` with `simulated:true` |
| `viewing.php` | POST | yes | Record `movieId`,`simulatedDurationSeconds`,`completed`,`device` | `simulated:true`,`201` |
| `recommendations.php` | GET | — | Current recommendations (auto-generated if none) | `recommendations[]`,`generatedAt`,`autoGenerated` |
| `recommendations.php` | POST | yes | Generate and log a new run | `runId`,`items[{id,title,score,reason,...}]` |
| `subscription_plans.php` | GET | — | Active plans only | `plans[]` (features decoded, numeric types) |
| `subscriptions.php` | GET | — | Current plan, history, change log | `current`,`history[]`,`changes[]` |
| `subscriptions.php` | POST | yes | `action`: subscribe / upgrade / downgrade / renew / cancel | `subscription`,`billing`,`message` |
| `payment.php` | POST | yes | Finalise a pending billing reference | `reference`,`paymentStatus`,`simulated:true` |
| `billing.php` | GET | — | Own billing records; filters `status`,`q`,`page`,`limit` | `billing[]`,`total`,`page`,`pages` |

### Subscription workflow notes
- `subscriptions.php` creates a **pending** subscription and billing record inside a transaction
  with a `FOR UPDATE` row lock. Dates and amounts are calculated in PHP from MySQL plan values.
- `payment.php` is the only component that can finalise a payment. It accepts `reference` plus
  `outcome` (`success` or `failed`), enforces ownership (`user_id` from session), and activates or
  cancels the subscription. It never trusts a frontend "paid" flag.
- `idempotencyKey` on `subscriptions.php`/`payment.php` prevents duplicate submissions; a repeat
  returns `200 {"duplicate":true}` instead of creating another charge.
- Upgrade/downgrade records a `subscription_changes` row with the server-computed
  `billing_adjustment`; cancellation is non-destructive.
- `billing.php?scope=all` is admin-only (`403` for ordinary users).

### Upload validation (all file endpoints)
`finfo` MIME detection, extension + MIME allow-list, size limits (5 MB images, 1 GB video),
random hashed storage names, files written under private `storage/` directories outside the web
root, and DB metadata only. Path traversal and arbitrary filenames return `404`.

---

## 4. Administrator endpoints

All require role `admin` **and** CSRF for mutations.

| Endpoint | Method | CSRF | Description | Key response fields |
| --- | --- | --- | --- | --- |
| `admin_csrf.php` | GET | — | CSRF token for admin forms | `csrfToken` |
| `admin_stats.php` | GET | — | Legacy summary for compatibility | `stats` |
| `analytics.php` | GET | — | Full DB-derived analytics | `summary`,`subscriptionStats`,`contentPerformance`,`userActivity`,`genreDistribution`,`revenue`,`popularMovies`,`subscriptionTrends`,`generatedAt` |
| `admin_movie.php` | GET | — | All movies incl. drafts/archived + counts | `movies[]` |
| `admin_movie.php` | POST | yes | `action`: create / update / archive / restore / status | `movie`,`message` |
| `genres.php` | GET | — | All genres with movie counts | `genres[]` |
| `genres.php` | POST/PUT/DELETE | yes | Create / rename / delete (blocked if in use) | `success`,`genre`,`message` |
| `actors.php` | GET | — | Actors, optional `q` search | `actors[]` |
| `actors.php` | POST/PUT/DELETE | yes | Actor CRUD with optional photo | `success`,`actor`,`message` |
| `movie_images.php` | POST | yes | `movie_id` + `thumbnails[0..n]` (max 10) | `images[]` |
| `movie_images.php` | DELETE | yes | Remove one thumbnail by `id` | `success` |
| `subscription_plans.php` | POST/PUT/DELETE | yes | Create / update / archive plan | `success`,`plan`,`message` |
| `admin_users.php` | GET | — | Users with subscription/view counts (max 500) | `users[]` |
| `admin_users.php` | PUT | yes | Change `role` or `status`; cannot edit own account | `success`,`message` |
| `audit.php` | GET | — | Audit trail; filters `action`,`q`,`page`,`limit` | `entries[]`,`total`,`page`,`pages` |
| `billing.php?scope=all` | GET | — | All users' billing records | `billing[]`,`total`,`pages` |
| `recommendations.php?scope=admin` | GET | — | All recommendation runs | `runs[]` |

### `analytics.php` response shape (excerpt)
```json
{
  "summary": {
    "totalUsers": 0, "activeUsers": 0, "activeSubscribers": 0,
    "availableMovies": 0, "activeSubscriptions": 0, "expiredSubscriptions": 0,
    "popularGenre": "Drama", "totalRevenue": 0, "totalViews": 0
  },
  "subscriptionStats": {"active":0,"expired":0,"cancelled":0,"pending":0,"suspended":0},
  "contentPerformance": [{"id":1,"title":"...","genre":"...","rating":8,"views":0,"average_duration":0}],
  "userActivity": [{"month":"2026-01","registrations":0,"views":0}],
  "genreDistribution": [{"name":"Action","count":1}],
  "revenue": [{"month":"2026-01","revenue":0}],
  "popularMovies": [{"id":1,"title":"...","poster":"...","views":0,"watchlist_adds":0}],
  "subscriptionTrends": {"months":[],"initial":[],"renewal":[],"upgrade":[],"downgrade":[],"cancel":[],"planTypes":{"monthly":0,"yearly":0}},
  "generatedAt": "2026-12-01T00:00:00+00:00"
}
```
`totalRevenue` and the revenue series sum **only** `billing_records` with
`payment_status='success'`.

### Soft-delete policy
`admin_movie.php` `archive` sets `publication_status='archived'` and `archived_at`; it does **not**
delete rows or files. `restore` reverses it. `subscription_plans.php` `DELETE` archives a plan so
historical subscriptions and billing rows remain valid.

---

## 5. Audit trail

`apiAudit($pdo, $actorId, $action, $entityType, $entityId, $details)` writes to `audit_trail` with
actor id, IP, JSON details and timestamp. Recorded actions include login, registration, profile
updates, password changes, movie create/update/archive/restore/status, genre/actor/plan changes,
subscription changes, payment outcomes, and user role/status changes. The trail is readable only
through `GET audit.php` by administrators.

---

## 6. Example requests

```bash
# Register (session cookie stored)
curl -c cookies.txt -H 'Content-Type: application/json' \
  -d '{"username":"alice","name":"Alice","email":"alice@example.com","password":"Secret123","confirmPassword":"Secret123"}' \
  http://localhost/RwandaFlix/api/register.php

# Obtain CSRF token and add to watchlist
TOKEN=$(curl -b cookies.txt -c cookies.txt http://localhost/RwandaFlix/api/csrf.php | jq -r .csrfToken)
curl -b cookies.txt -c cookies.txt -H 'Content-Type: application/json' \
  -d "{\"csrf_token\":\"$TOKEN\",\"movieId\":1}" \
  http://localhost/RwandaFlix/api/watchlist.php

# Simulate a payment for a pending billing reference
curl -b cookies.txt -c cookies.txt -H 'Content-Type: application/json' \
  -d "{\"csrf_token\":\"$TOKEN\",\"reference\":\"RF-20261201-ABCDEF1234\",\"outcome\":\"success\"}" \
  http://localhost/RwandaFlix/api/payment.php
```

The automated equivalents are in `tests/api_tests.php`; executed results are recorded in
`TESTING_REPORT.md` and `tests/api_results.json`.
