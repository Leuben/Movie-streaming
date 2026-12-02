# Subscription expiry task

Run the expiry task from cron every five minutes. It processes at most 100 expired subscriptions per transaction, then starts another transaction if a full batch was found. Repeated runs are safe: only rows still marked `active` with `expiry_date <= UTC_TIMESTAMP` are transitioned.

Install the job for a dedicated unprivileged service account that can read the RwandaFlix PHP configuration, execute the PHP CLI, and write to the configured application error log. The account needs only the database permissions already required by the app for `subscriptions` and `subscription_changes`, plus the audit insert permission used by `apiAudit`.

For example, after confirming the site’s PHP binary and service account, install this entry with that account’s crontab:

```cron
*/5 * * * * /usr/bin/php /var/www/RwandaFlix/scripts/expire_subscriptions.php >> /var/log/rwandaflix/subscription-expiry.log 2>&1
```

Create the log directory with ownership limited to the service account and the operations team. Do not place database credentials in the crontab; the task uses the application’s existing protected database configuration.

The API also treats an active row whose expiry timestamp has passed as expired in the user-facing subscription response. This prevents a delayed scheduler run from presenting elapsed access as current; the scheduled task persists the status and history transition.
