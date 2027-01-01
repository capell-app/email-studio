# Changelog

All notable changes to `capell-app/email-studio` will be documented in this file.

## Unreleased

- What you type on the screens for e-mail texts is kept for you until you save. Come back after a closed tab and you are asked whether to continue. Needs Capell Admin 1.0.101.
- An email names the language it is written in, so a screen reader reads a German email in German. Before, every email said it was English.
- An administrator who looks after every site sees and releases the blocks that count for all sites: choose all sites in the site switcher and open **Suppressions**. Run the new migration.
- When the mail server cannot be reached, a queued email is tried again after 1, 5 and 15 minutes. Before, the first refused connection ended it.
- The list of email templates opens with far fewer database queries.
- **Customise** starts from the version that people receive now and opens the new draft. Before, it started again from the text of the package.
- A version that is or was live is not changed in place. **New draft from this version** makes a copy to edit, test and activate.
- A password or verification email without its link cannot be activated.
- Lists, clean-ups and links between tables find their rows through an index. Run the new migration.
- The mail with a link that confirms an address is sent like the other account mails.
- Mail is sent again on a site where the package is downloaded and not installed. The mail tracker it brings in wrote to a table that was not there, so every message failed. It now records mail only while the extension is on; records that are past their retention are still deleted.
- The delivery webhook answers only while the extension is on. On a site that saves its routes with `route:cache` this follows the extension's state at each request, so turning it on needs no new deployment.

### Fixed

- "Forgot password" sent nothing in an application without a route named `password.reset`, and led to the application's page instead of the panel's when there was one. The email now uses the address of the panel that was asked. An application without a `verification.verify` route gets the panel's verification page in the same way, and the welcome email leads to the sign-in page of the panel someone registered on.
- "Make default" on an email theme now takes effect: account emails and new template drafts use the theme you made the default. Until now they always used the theme whose key is `default`.
- When a password reset or verification email cannot be built from its template, or its replacement is switched off, the person gets Laravel's own email with a working link. When an email cannot be built or sent, the "Account emails" notification group (super admins by default) is told why in the notification bell, at most once a day for each kind of email.
- A template version with an empty Language is now used for every language that has no version of its own. Until now it was never sent and people got the package's own text.
- Links in the password reset, verification and welcome emails are built from the site's own address: `APP_URL`, a panel's domain, an active site domain or the domain your routes give your own reset or verification page. An application that builds these links in its own callback keeps them as they are.
- The delivery profile chosen on a template version is now used for live mail. Until now only the draft test used it, and live mail went out through the default profile.

### Security

- Invitations and sign-in links are no longer rewritten or copied by Mail Tracker, and neither is the plain version of a password reset or verification email.
- A message whose worker stopped while sending no longer stays on "Sending" for ever: the scheduled check marks it uncertain, and then failed when the provider never confirms it. A message whose recipients are all suppressed is now marked failed with that reason instead of staying on "Queued".
- A message reclaimed after a delivery worker stopped mid-send stored its failure reason with `encrypt()`, which serialises the value, so the encrypted cast read it back as `s:65:"..."`. It is now encrypted the way the cast reads it, and a migration repairs reasons already stored that way.
- "Send test" and "Send draft test" now say what is wrong when there is no delivery profile or the template uses a variable that does not exist. Until now they ended in an error page.
- Email template themes are now scoped by site. Site administrators see, edit and set as default only their own sites' themes, and choose the site from a list of the sites they manage instead of typing a scope. Themes that belong to no site (global themes), and creating them, are limited to global administrators. No migration is needed.
- Saving an email theme with a key that the same site already uses shows a message at the field instead of an error page.

### Added

- `php artisan capell-email-studio:install` creates a default delivery profile for all sites when none exists, using your application's mailer and the sender address from `MAIL_FROM_ADDRESS` and `MAIL_FROM_NAME`, and leaves an existing profile alone. If the sender is still the Laravel placeholder it creates nothing and tells you what to set. `capell:doctor` gains a "default delivery profile" check that fails, with this command as the fix, while no default profile exists. Until now a fresh install had no profile, so welcome, sign-in and other account emails failed with a reported exception and nothing was delivered. The docs now state that password reset and verification emails use your default Laravel mailer and skip delivery profiles, queueing and suppressions.
- Delivery profiles now have an admin resource (Email Studio, Delivery profiles) with the permissions `ViewAny`, `View`, `Create` and `Update` on `EmailProfile`. It sets the sender, provider, tracking and default flags, and the provider's webhook credentials (Postmark username and password, Mailgun signing key, Resend or SMTP webhook secret, SES topic ARN). Profiles belong to a site or are global: site administrators see and manage only their own sites' profiles, and global profiles (and creating them) are limited to global administrators. Existing roles do not have the new `EmailProfile` permissions, so grant `ViewAny:EmailProfile`, `View:EmailProfile`, `Create:EmailProfile` and `Update:EmailProfile` to the roles that should manage delivery profiles. Credentials are encrypted at rest, never loaded back into the form and never serialised; leave a field blank to keep the stored value, or enter a new one to replace it. Changing the provider discards credentials the new provider does not use. Each stored credential has a confirmed Remove action. A Resend webhook secret must start with `whsec_`. Issuing a provider-event URL shows it once in a modal with a copy control and invalidates the previous one. No migration is needed.

### Changed

- The "Tracker filesystem folder" setting is removed. MailTracker now always stores filesystem copies in the `mail-tracker` folder of the chosen disk. A site that had set another folder keeps its earlier copies where they are; new copies go to `mail-tracker`. The rarely changed tracking settings (content storage strategy, disk, queue, maximum stored content size, search window and retention) now sit in a collapsed Advanced section.
- Provider events are now received by Core's inbound webhook receiver. The URL (`/mail/provider-events/{token}`) and route name are unchanged, and each profile's provider signature is checked as before. Each delivery is stored once in Core's `capell_inbound_webhook_events` table, keyed by the profile and the provider's own event id (the SNS message id, Resend's `svix-id`, Mailgun's event id, or a hash of a Postmark body), and handled on the queue, so a provider retry or replay has no second effect. Failed events can be retried from Developer > Webhook Events or with `php artisan capell:webhooks:replay {event}`. Amazon SNS posts are accepted with their `text/plain` content type. A subscription confirmation is now confirmed on the queue, and a failed confirmation is retried. Privacy exports include a person's stored provider events, and erasure deletes those that have been processed; events still waiting for or retrying their handler are kept until they are processed.
- A provider event, the recipient's status change and any suppression it causes are now saved together, so a failure part-way leaves nothing behind and the retry applies all of it.
- The built-in password reset, verification, welcome and other account emails now come in German as well as English. Until now installing Email Studio turned these emails into English on a German site.
- One SES notification about several recipients now updates each recipient, matched by the provider message id and address, instead of the first recipient of that message.
- A delivery message now lists each recipient with its status and failure reason. Until now it showed only how many there were, so nobody could see who had not received a partially failed message.

### Upgrade notes

- Run Core's migrations so `capell_inbound_webhook_events` exists, and run a queue worker: provider events are now applied by a queued job.
- A provider event with a missing or wrong signature now gets 400 instead of 401; an unknown endpoint token still gets 404. Accepted events get 202, and a redelivery of a stored event gets 200.
- `webhook_rate_limit` now applies per sending address across every profile, instead of per profile and address.
- `ValidateProviderWebhookSignatureAction` and `ProviderWebhookController` are removed. `TracksProcessedProviderWebhooks` is deprecated and no longer consulted; Core deduplicates every delivery.
- Postmark signs nothing and sends no timestamp, so its webhooks have no replay window. A replay is stopped by Core's dedupe on a hash of the body and, after Core prunes an event 30 days after processing, by the unique idempotency key on each email event.
- The generic (SMTP and custom provider) webhook now needs a timestamp. Sign the string `timestamp.body` (the Unix timestamp, a full stop, then the raw request body) with HMAC-SHA256 and send the timestamp in `X-Capell-Email-Studio-Timestamp` and the signature in `X-Capell-Email-Studio-Signature`. Requests signed over the body alone, or sent without the timestamp header, are rejected. Requests more than `webhook_tolerance_seconds` (300 by default) from the current time are rejected.
- Amazon SNS notifications are accepted for `sns_tolerance_seconds` (24 hours by default) because SNS redelivers with the original publish time.

### Changed - 2026-06-07

- Added tokenized provider-event webhook ingestion that normalizes adapter payloads, writes `email_events`, updates matching recipient delivery status/timestamps idempotently, and automatically suppresses hard-bounced or complained recipients.

### Changed - 2026-06-03

- Reworded the marketplace summary, manifest description, and composer description to describe only the currently shipped functionality (site-scoped templates, safe placeholder rendering, delivery profiles and provider adapters, suppression enforcement, and the queued auditable send pipeline). Removed claims that inbound replies and provider-event ingestion already ship; these are now framed as roadmap.
- Implemented `EmailStudioHealthCheck` so it runs real diagnostics for the four declared checks (template rendering, provider delivery, suppression enforcement, and provider-event normalization) via `runDiagnostics()` / `passed()`, instead of asserting nothing.
- `DeliverEmailMessageAction` now resolves `CheckEmailSuppressionAction` through the container instead of instantiating it directly, so it can be faked in tests and stays consistent with the rest of the codebase.

### Other

- Prepared package metadata and documentation for ongoing Capell 0.0.x package work.
