# Changelog

All notable changes to `capell-app/email-studio` will be documented in this file.

## Unreleased

### Upgrade notes

- The generic (SMTP and custom provider) webhook now needs a timestamp. Sign the string `timestamp.body` (the Unix timestamp, a full stop, then the raw request body) with HMAC-SHA256 and send the timestamp in `X-Capell-Email-Studio-Timestamp` and the signature in `X-Capell-Email-Studio-Signature`. Requests signed over the body alone, or sent without the timestamp header, now get a 401. Requests more than `webhook_tolerance_seconds` (300 by default) from the current time are rejected.
- Amazon SNS notifications are accepted for `sns_tolerance_seconds` (24 hours by default) because SNS redelivers with the original publish time.
- Replay protection for SES and Mailgun webhooks is kept in the application cache. Use a cache driver shared by every server (Redis, database or Memcached) so a replay is ignored whichever server receives it; with a per-server cache a replay is only ignored by the server that processed the original.

### Changed - 2026-06-07

- Added tokenized provider-event webhook ingestion that normalizes adapter payloads, writes `email_events`, updates matching recipient delivery status/timestamps idempotently, and automatically suppresses hard-bounced or complained recipients.

### Changed - 2026-06-03

- Reworded the marketplace summary, manifest description, and composer description to describe only the currently shipped functionality (site-scoped templates, safe placeholder rendering, delivery profiles and provider adapters, suppression enforcement, and the queued auditable send pipeline). Removed claims that inbound replies and provider-event ingestion already ship; these are now framed as roadmap.
- Implemented `EmailStudioHealthCheck` so it runs real diagnostics for the four declared checks (template rendering, provider delivery, suppression enforcement, and provider-event normalization) via `runDiagnostics()` / `passed()`, instead of asserting nothing.
- `DeliverEmailMessageAction` now resolves `CheckEmailSuppressionAction` through the container instead of instantiating it directly, so it can be faked in tests and stays consistent with the rest of the codebase.

### Other

- Prepared package metadata and documentation for ongoing Capell 0.0.x package work.
