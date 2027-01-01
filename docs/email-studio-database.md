# Email Studio Database

Email Studio owns its own schema. The tables are designed for auditability first: the package stores the template, rendered content, recipients, provider result, and suppression state needed to explain a send later.

## Tables

| Table                          | Purpose                                                                                                 |
| ------------------------------ | ------------------------------------------------------------------------------------------------------- |
| `email_profiles`               | Sender identity, reply-to settings, provider type, tracking defaults, and provider settings.            |
| `email_templates`              | Template identity, status, declared variables, name, and description.                                   |
| `email_template_variants`      | Sendable template content by site scope, locale, profile, status, and version.                          |
| `email_messages`               | One send request, including rendered subject/body snapshots and trigger context.                        |
| `email_recipients`             | Per-recipient lifecycle state, provider message IDs, failure reasons, and event timestamps.             |
| `email_events`                 | Provider lifecycle events such as delivered, bounced, complained, opened, clicked, replied, and failed. |
| `email_replies`                | Inbound reply records linked to messages and recipients.                                                |
| `email_suppressions`           | Active or released suppressions by normalised email hash and site scope.                                |
| `email_template_registrations` | Package-owned template definitions and variable contracts.                                              |
| `email_tracking_tokens`        | Opaque public tokens for open and click tracking.                                                       |

## Scope Columns

Privacy-sensitive and site-owned records store:

- `site_id`, nullable for global records;
- `site_scope_key`, always set to a value such as `global` or `site:12`.

Use `site_scope_key` for uniqueness and lookup logic. Do not rely on nullable `site_id` to distinguish global records.

## Template Versioning

`email_templates` stores the stable key and declared variables. `email_template_variants` stores the subject, preview text, HTML body, plain text body, locale, status, and version.

Only approved templates and active variants should be used for production sends. Retired variants stay available for audit history because old messages reference the variant used at send time.

## Message Snapshots

`email_messages` stores rendered subject, preview text, HTML, plain text, headers, and context snapshot.

This is intentional duplication. If an editor changes a template tomorrow, yesterday's sent message still needs to show what was rendered yesterday.

The `capell-email-studio:prune-bodies` command clears rendered HTML and plain-text bodies after the configured retention window while preserving delivery metadata and the context snapshot. Use its `--dry-run` option to review the affected messages before pruning.

## Recipient State

`email_recipients` stores one row per recipient. The current send pipeline writes:

- `queued` when the recipient can be sent;
- `suppressed` when an active suppression blocks delivery;
- `sent` when the provider accepts the send;
- `failed` when provider delivery fails.

The provider-event webhook can subsequently move a matching recipient into `delivered`, `bounced`, `complained`, `opened`, `clicked`, or `replied`. Events are matched by provider message ID and the recipient's address first (one provider message can reach several recipients), then by the recipient's normalised email within the delivery profile.

## Suppressions

Suppressions store the original email, normalised email, and a SHA-256 hash of the normalised email.

The unique key is:

```text
site_scope_key + email_hash + reason + source
```

That lets Email Studio keep separate provider, complaint, bounce, unsubscribe, and manual suppressions without creating duplicate active rows for the same source.

Released suppressions keep their history by setting `released_at`. Suppression checks ignore released rows.

A privacy erasure removes the address from a suppression but keeps its hash, reason and scope, so mail to an address that bounced or complained stays blocked.

## Provider Events And Replies

The provider-event webhook is a shipped ingestion path. Core's inbound webhook receiver stores each verified delivery once in `capell_inbound_webhook_events` (encrypted, pruned 30 days after processing) and queues it; Email Studio's handler then normalises a payload into `ProviderWebhookEventData`, stores it idempotently per email profile and event key, updates a matched recipient, and creates a suppression for permanent bounces and complaints, all in one transaction. The unique (profile, idempotency key) on `email_events` keeps a replay harmless after Core has pruned its copy. An unsubscribe is recorded as an event only. Soft bounces are recorded as delayed delivery and never suppress.

A message whose provider outcome is unknown (`uncertain`) is not retried, because the provider may already have sent it. A message whose provider could not be reached goes back to `queued` and is tried again. Every fifteen minutes `capell-email-studio:reconcile-uncertain` settles it from provider events; one with no evidence after `uncertain_resolution_minutes` is marked failed so an administrator can check the provider before sending again.

## Tracking And Stored Copies

Mail Tracker's open pixel, link rewriting and stored copies are off by default. Email Studio messages are tracked only when their profile's `track_opens` or `track_clicks` is on, and auth mail (verification, password reset and other account emails) is never tracked or stored, because its links are credentials. Stored copies in `sent_emails` keep the recipient, subject, headers and body encrypted, with an address hash for privacy requests; search in the admin matches a whole recipient address.

`email_replies` is ready for provider integrations to persist normalised inbound replies, but Email Studio does not currently expose an inbound-reply ingestion route or action. Do not assume a `replied` event payload creates an `email_replies` row; it records the recipient event state only.

## Tracking Tokens

Tracking tokens must remain opaque. Public open and click routes should resolve by token only and return generic responses for invalid or expired tokens.

Do not expose message IDs, recipient IDs, template keys, package names, or admin state in public tracking URLs.

## ERD

```mermaid
erDiagram
    EMAIL_PROFILES ||--o{ EMAIL_MESSAGES : sends
    EMAIL_TEMPLATES ||--o{ EMAIL_TEMPLATE_VARIANTS : versions
    EMAIL_TEMPLATES ||--o{ EMAIL_MESSAGES : used_by
    EMAIL_TEMPLATE_VARIANTS ||--o{ EMAIL_MESSAGES : rendered_from
    EMAIL_MESSAGES ||--o{ EMAIL_RECIPIENTS : contains
    EMAIL_MESSAGES ||--o{ EMAIL_EVENTS : records
    EMAIL_MESSAGES ||--o{ EMAIL_REPLIES : receives
    EMAIL_RECIPIENTS ||--o{ EMAIL_EVENTS : records
    EMAIL_RECIPIENTS ||--o{ EMAIL_REPLIES : receives
    EMAIL_RECIPIENTS ||--o{ EMAIL_TRACKING_TOKENS : owns

    EMAIL_PROFILES {
        bigint id PK
        bigint site_id
        string site_scope_key
        string provider
        string from_email
    }

    EMAIL_TEMPLATES {
        bigint id PK
        bigint site_id
        string site_scope_key
        string key
        string status
    }

    EMAIL_MESSAGES {
        bigint id PK
        bigint email_profile_id FK
        bigint email_template_id FK
        bigint email_template_variant_id FK
        string status
        string subject
    }

    EMAIL_RECIPIENTS {
        bigint id PK
        bigint email_message_id FK
        string email_hash
        string status
        string provider_message_id
    }
```
