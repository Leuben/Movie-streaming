# Migration rollback — RwandaFlix

**Do not execute this unless the project owner explicitly approves it.**
Dropping tables permanently removes data. The forward migration (`002_platform_extension.sql`) is additive and reversible in structure only; the rollback below is destructive and is provided for completeness/assessment documentation.

## Before any rollback

1. Take a full logical backup:
   ```bash
   mariadb-dump RWANDAFLIX > /var/www/RwandaFlix/backups/manual_before_rollback_$(date +%F).sql
   ```
2. Stop writes to the application (maintenance mode) and confirm no active sessions are mutating data.
3. Confirm the owner has approved the specific tables to be removed.

## Reverse order (manual, approval required)

```sql
-- Only after approval and backup:
-- DROP TABLE IF EXISTS audit_trail;
-- DROP TABLE IF EXISTS billing_records;
-- DROP TABLE IF EXISTS subscription_changes;
-- DROP TABLE IF EXISTS subscriptions;
-- DROP TABLE IF EXISTS subscription_plans;
-- DROP TABLE IF EXISTS recommendation_logs;
-- DROP TABLE IF EXISTS recommendation_runs;
-- DROP TABLE IF EXISTS user_preferences;
-- DROP TABLE IF EXISTS viewing_history;
-- DROP TABLE IF EXISTS watchlist_items;
-- DROP TABLE IF EXISTS watchlists;
-- DROP TABLE IF EXISTS movie_images;
-- DROP TABLE IF EXISTS movie_cast;
-- DROP TABLE IF EXISTS actors;
-- DROP TABLE IF EXISTS genres;
-- DROP TABLE IF EXISTS user_profiles;
-- DROP TABLE IF EXISTS schema_migrations;
```

Columns added to `users` and `movies` can be removed with `ALTER TABLE ... DROP COLUMN` only after any application code referencing them is rolled back. **Never drop `users` or `movies`** — they contain the original project data.

## Preferred recovery path

Because the forward migration never modifies original values or files, the safest recovery is to deploy the previous application code while leaving the additive tables in place (they are inert when unused). This avoids irreversible data loss.
