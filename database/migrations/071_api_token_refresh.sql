-- Splits the conductor API's single flat-expiry token into a short-lived
-- access token (the existing `token`/`expires_at` columns, now 24h instead
-- of 30 days) plus a long-lived refresh token, so the app can silently renew
-- its access token without forcing the conductor to log in again every time
-- it expires.
ALTER TABLE api_tokens
    ADD COLUMN refresh_token CHAR(64) NULL UNIQUE AFTER token,
    ADD COLUMN refresh_expires_at DATETIME NULL AFTER expires_at;
