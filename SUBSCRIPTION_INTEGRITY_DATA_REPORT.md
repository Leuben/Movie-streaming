# Subscription and billing data integrity report

Read-only report collected on **2026-12-02 07:16 UTC** from the database configured for the RwandaFlix application. The database connection was used only for `SELECT` queries. Database names, credentials, personal information, and transaction references are intentionally omitted.

| Check | Matching records |
|---|---:|
| Billing records with `pending` payment status | 0 |
| Subscriptions with `pending` status | 0 |
| Subscriptions stored as active whose expiry date has elapsed | 0 |
| Billing plan differs from associated subscription plan | 0 |
| Renewal billing plan differs from associated subscription plan | 0 |
| Billing user differs from associated subscription owner | 0 |
| Successful billing records without a matching successful payment audit event | 0 |
| Failed billing records without a matching failed payment audit event | 0 |
| Pending upgrade/downgrade with a prior cancelled subscription candidate | 0 |
| Successful billing associated with a still-pending subscription | 0 |
| Failed billing associated with a still-pending subscription | 0 |

The pending replacement check is a conservative candidate check based on same-user rows, `previous_plan_id`, creation order, and cancelled status. It cannot prove which historical row was the old entitlement because the current schema does not store a previous subscription ID on older replacement billing records. No historical row was repaired or changed.

These are point-in-time aggregate checks for the listed conditions. They do not establish that every historical transition has complete audit metadata, and they do not replace the isolated API integration suite. No database records, tables, or schema were modified to produce this report.
