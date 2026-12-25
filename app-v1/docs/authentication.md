# TramStats authentication preparation

TramStats main backend/auth.php and database/schema.sql define the account and session contract.
SessionLookup is a read-only interface; TramStatsSessionLookup uses a prepared SELECT against existing users and user_sessions, checking active and expiry on each lookup. SessionAuthenticator validates token format, hashes it and maps viewer/admin to user/admin. Unknown sessions and roles are guests; database failures propagate for a future HTTP 503 response. No password handling, account writes, cookie issuance, login endpoint or production connection is introduced. Test doubles exist only in tests.

The token transport between subdomains is not implemented. Existing TramStats host-only cookie cannot be read by Vozaky. A future central handoff must be approved and implemented separately; never put reusable session tokens in URLs. No changes to TramStats code or database in this stage. Real MariaDB integration and least-privilege credentials remain VZ-02G.
