# Email Studio

<!-- prettier-ignore-start -->

## What This Plugin Adds

Email Studio is an **Available**, **Schema-owning** Capell package in the **Capell Marketing & Growth** product group. It ships as `capell-app/email-studio` and extends these surfaces: admin, frontend, console.

Email Studio provides registered transactional templates, site and locale variants, branded themes, provider delivery, suppression handling, and immutable send records.

Administrators customize, preview, activate, and test templates, then inspect sent messages and provider outcomes when delivery needs investigation.

Evidence: [`capell.json`](capell.json), [`src/Support/EmailTemplateRegistry.php`](src/Support/EmailTemplateRegistry.php), [`src/Support/EmailProviderRegistry.php`](src/Support/EmailProviderRegistry.php), [`src/Actions/SendEmailAction.php`](src/Actions/SendEmailAction.php), [`docs/overview.admin.md`](docs/overview.admin.md), [`docs/screenshots.json`](docs/screenshots.json), [`src/Filament/Resources/EmailTemplates/EmailTemplateResource.php`](src/Filament/Resources/EmailTemplates/EmailTemplateResource.php), [`src/Filament/Resources/SentEmails/SentEmailResource.php`](src/Filament/Resources/SentEmails/SentEmailResource.php).

Status details:

- Status: Available
- Tier: premium
- Bundle: marketing-growth
- Composer package: `capell-app/email-studio`
- Namespace: `Capell\EmailStudio`
- Theme key: not applicable

## Why It Matters

**For developers:** Template and provider registries give packages stable extension points, while Actions isolate rendering, suppression checks, delivery, and webhook event recording.

**For teams:** Teams can keep transactional email on brand, test changes before activation, and trace failed or suppressed delivery from the admin record.

Evidence: [`src/Actions/RenderResolvedEmailTemplateAction.php`](src/Actions/RenderResolvedEmailTemplateAction.php), [`src/Actions/CheckEmailSuppressionAction.php`](src/Actions/CheckEmailSuppressionAction.php), [`src/Actions/DeliverEmailMessageAction.php`](src/Actions/DeliverEmailMessageAction.php), [`tests/Integration/Actions/SendEmailActionTest.php`](tests/Integration/Actions/SendEmailActionTest.php), [`docs/admin-guide.md`](docs/admin-guide.md), [`src/Actions/BuildEmailTemplatePreviewAction.php`](src/Actions/BuildEmailTemplatePreviewAction.php), [`src/Actions/SendEmailTemplateTestAction.php`](src/Actions/SendEmailTemplateTestAction.php), [`tests/Feature/ProviderWebhookControllerTest.php`](tests/Feature/ProviderWebhookControllerTest.php).

## Screens And Workflow

Screenshot contract: `docs/screenshots.json`.

![Sent emails admin index](docs/screenshots/sent-emails-index.png)

![Sent email detail view](docs/screenshots/sent-email-view.png)

- Sent emails admin index (admin, required evidence).
- Sent email detail view (admin, required evidence).
- Registered email templates index (admin, supplementary evidence).
- Email template themes (admin, supplementary evidence).
- Email template variant editor (admin, supplementary evidence).
- Email template preview and send test action (admin, supplementary evidence).
- Email suppression and provider events (admin, supplementary evidence).
- Email Studio settings (admin, supplementary evidence).
- Sent emails admin index with admin sidebar menu open (admin, supplementary evidence).

## Technical Shape

### Service providers

- `Capell\EmailStudio\Providers\AuthEmailServiceProvider`
- `Capell\EmailStudio\Providers\EmailStudioServiceProvider`
- `Capell\EmailStudio\Providers\AdminServiceProvider`
- `Capell\EmailStudio\Providers\FrontendServiceProvider`

### Config files

- `packages/email-studio/config/capell-email-studio.php`

### Migrations

- `packages/email-studio/database/migrations/2026_05_10_190847_01_create_email_profiles_table.php`
- `packages/email-studio/database/migrations/2026_05_10_190847_02_create_email_templates_table.php`
- `packages/email-studio/database/migrations/2026_05_10_190847_03_create_email_template_variants_table.php`
- `packages/email-studio/database/migrations/2026_05_10_190847_04_create_email_messages_table.php`
- `packages/email-studio/database/migrations/2026_05_10_190847_05_create_email_recipients_table.php`
- `packages/email-studio/database/migrations/2026_05_10_190847_06_create_email_events_table.php`
- `packages/email-studio/database/migrations/2026_05_10_190847_07_create_email_replies_table.php`
- `packages/email-studio/database/migrations/2026_05_10_190847_08_create_email_suppressions_table.php`
- `packages/email-studio/database/migrations/2026_05_10_190847_09_create_email_template_registrations_table.php`
- `packages/email-studio/database/migrations/2026_05_10_190847_10_create_email_tracking_tokens_table.php`
- `packages/email-studio/database/migrations/2026_06_13_000001_add_email_template_authoring_tables.php`
- `packages/email-studio/database/migrations/2026_07_12_000001_encrypt_email_studio_sensitive_data.php`
- `packages/email-studio/database/migrations/2026_08_28_000002_change_encrypted_email_studio_columns_to_text.php`

### Settings migrations

- `packages/email-studio/database/settings/2026_06_05_000001_create_email_studio_settings.php`
- `packages/email-studio/database/settings/2026_06_13_000001_add_email_template_authoring_settings.php`

### Settings classes

- `EmailStudioSettings`
- `EmailStudioSettingsMigrationProvider`

### Models

- `EmailEvent`
- `EmailMessage`
- `EmailProfile`
- `EmailRecipient`
- `EmailReply`
- `EmailSuppression`
- `EmailTemplate`
- `EmailTemplateRegistration`
- `EmailTemplateTheme`
- `EmailTemplateVariant`
- `EmailTrackingToken`
- `SentEmail`
- `SentEmailUrlClicked`

### Filament classes

- `EmailMessageResource`
- `ListEmailMessages`
- `ViewEmailMessage`
- `EmailMessageInfolist`
- `EmailTemplateThemeResource`
- `CreateEmailTemplateTheme`
- `EditEmailTemplateTheme`
- `ListEmailTemplateThemes`
- `EmailTemplateVariantResource`
- `EditEmailTemplateVariant`
- `ListEmailTemplateVariants`
- `EmailTemplateResource`
- `ListEmailTemplates`
- `ListSentEmails`
- `ViewSentEmail`
- `SentEmailInfolist`
- `SentEmailResource`
- `EmailStudioSettingsSchema`

### Route files

- `packages/email-studio/routes/web.php`

### Policies

- `AbstractEmailStudioResourcePolicy`
- `EmailMessagePolicy`
- `EmailTemplateRegistrationPolicy`
- `EmailTemplateThemePolicy`
- `EmailTemplateVariantPolicy`
- `SentEmailPolicy`

### Extension contracts

- `CapturesEmailTemplateThemeScreenshots`
- `EmailProviderAdapter`

### Actions

- `ActivateEmailTemplateVariantAction`
- `ApplyEmailTemplateThemeAction`
- `ApplyMailTrackerSettingsAction`
- `BuildAuthEmailMailMessageAction`
- `BuildEmailStudioPrivacyExportAction`
- `BuildEmailTemplatePreviewAction`
- `CaptureEmailTemplateThemeScreenshotAction`
- `CheckEmailSuppressionAction`
- `CreateDefaultEmailTemplateThemeAction`
- `CreateEmailTemplateOverrideAction`
- `DeliverEmailMessageAction`
- `EraseEmailStudioPrivacyDataAction`
- `MarkEmailMessageDeliveryFailedAction`
- `PruneEmailBodiesAction`
- `PurgeTrackedEmailsAction`
- `ReconcileUncertainEmailDeliveryAction`
- `RecordProviderEventAction`
- `RegisterAuthEmailTemplatesAction`
- `RegisterEmailTemplateAction`
- `RenderEmailTemplateAction`
- `RenderEmailTemplateDefinitionAction`
- `RenderResolvedEmailTemplateAction`
- `ResolveEmailStudioPrivacyRecordIdsAction`
- `ResolveEmailTemplateVariantAction`
- `ResolveProviderWebhookProfileAction`
- `SeedEmailStudioScreenshotFixtureAction`
- `SendEmailAction`
- `SendEmailTemplateTestAction`
- `SuppressEmailAddressAction`
- `ValidateProviderWebhookSignatureAction`

### Data objects

- `EmailAddressData`
- `EmailAttachmentData`
- `EmailBodyPruneResultData`
- `EmailContextData`
- `EmailHeaderData`
- `EmailStudioPrivacyRecordIdsData`
- `EmailTemplateDefinitionData`
- `EmailTemplatePreviewData`
- `EmailTemplateVariableData`
- `InboundEmailReplyData`
- `ProviderSendResultData`
- `ProviderWebhookEventData`
- `RenderedEmailData`
- `ResolvedEmailTemplateData`
- `SendEmailData`
- `TrackedEmailPurgeResultData`

### Jobs

- `SendEmailJob`

### Command signatures

- `Capell\EmailStudio\Console\Commands\PurgeTrackedEmailsCommand`
- `capell-email-studio:prune-bodies`

### Manifest action API

- `activateTemplateVariant: Capell\EmailStudio\Actions\ActivateEmailTemplateVariantAction`
- `applyMailTrackerSettings: Capell\EmailStudio\Actions\ApplyMailTrackerSettingsAction`
- `captureTemplateThemeScreenshot: Capell\EmailStudio\Actions\CaptureEmailTemplateThemeScreenshotAction`
- `createTemplateOverride: Capell\EmailStudio\Actions\CreateEmailTemplateOverrideAction`
- `purgeTrackedEmails: Capell\EmailStudio\Actions\PurgeTrackedEmailsAction`
- `recordProviderEvent: Capell\EmailStudio\Actions\RecordProviderEventAction`
- `renderStaticTemplateDefinition: Capell\EmailStudio\Actions\RenderEmailTemplateDefinitionAction`
- `sendTemplateTest: Capell\EmailStudio\Actions\SendEmailTemplateTestAction`
- `validateProviderWebhookSignature: Capell\EmailStudio\Actions\ValidateProviderWebhookSignatureAction`

### Scheduled commands

- `capell-email-studio:purge-tracked-emails (daily; package registered)`

### Console command classes

- `PruneEmailBodiesCommand`
- `PurgeTrackedEmailsCommand`
- `SeedEmailStudioScreenshotFixtureCommand`

### Manifest contributions

- `admin-resource: Capell\EmailStudio\Manifest\EmailMessageResourceContribution`
- `admin-resource: Capell\EmailStudio\Manifest\SentEmailResourceContribution`
- `admin-resource: Capell\EmailStudio\Manifest\TemplateAuthoringResourceContribution`
- `model: Capell\EmailStudio\Manifest\SentEmailModelContribution`
- `scheduled-job: Capell\EmailStudio\Manifest\TrackedEmailPurgeScheduleContribution`
- `setting: Capell\EmailStudio\Manifest\EmailStudioSettingsContribution`

### Health checks

- `Capell\EmailStudio\Health\EmailStudioHealthCheck`

### Blade views

- `packages/email-studio/resources/views/emails/auth-rendered.blade.php`
- `packages/email-studio/resources/views/emails/auth/lockout.blade.php`
- `packages/email-studio/resources/views/emails/auth/login.blade.php`
- `packages/email-studio/resources/views/emails/auth/password-reset-success.blade.php`
- `packages/email-studio/resources/views/emails/auth/reset-password.blade.php`
- `packages/email-studio/resources/views/emails/auth/verified.blade.php`
- `packages/email-studio/resources/views/emails/auth/verify-email.blade.php`
- `packages/email-studio/resources/views/emails/auth/welcome.blade.php`
- `packages/email-studio/resources/views/emails/themes/default.blade.php`
- `packages/email-studio/resources/views/filament/email-templates/preview.blade.php`
- `packages/email-studio/resources/views/filament/sent-emails/click-rows.blade.php`
- `packages/email-studio/resources/views/filament/sent-emails/content-preview.blade.php`

### Cache tags

- `email-studio`


## Data Model

- Required tables: `email_events`, `email_messages`, `email_profiles`, `email_recipients`, `email_replies`, `email_suppressions`, `email_template_registrations`, `email_template_themes`, `email_template_variants`, `email_templates`, `email_tracking_tokens`, `sent_emails`, `sent_emails_url_clicked`.
- Models: `EmailEvent`, `EmailMessage`, `EmailProfile`, `EmailRecipient`, `EmailReply`, `EmailSuppression`, `EmailTemplate`, `EmailTemplateRegistration`, `EmailTemplateTheme`, `EmailTemplateVariant`, `EmailTrackingToken`, `SentEmail`, `SentEmailUrlClicked`.
- Core record references in migrations: `sites via site_id`.
- Migration files: `2026_05_10_190847_01_create_email_profiles_table.php`, `2026_05_10_190847_02_create_email_templates_table.php`, `2026_05_10_190847_03_create_email_template_variants_table.php`, `2026_05_10_190847_04_create_email_messages_table.php`, `2026_05_10_190847_05_create_email_recipients_table.php`, `2026_05_10_190847_06_create_email_events_table.php`, `2026_05_10_190847_07_create_email_replies_table.php`, `2026_05_10_190847_08_create_email_suppressions_table.php`, `2026_05_10_190847_09_create_email_template_registrations_table.php`, `2026_05_10_190847_10_create_email_tracking_tokens_table.php`, `2026_06_13_000001_add_email_template_authoring_tables.php`, `2026_07_12_000001_encrypt_email_studio_sensitive_data.php`, `2026_08_28_000002_change_encrypted_email_studio_columns_to_text.php`.
- Migration impact: run host migrations through the package install flow before opening package surfaces.
- Deletion/retention behaviour: migrations declare cascade-on-delete relationships, null-on-delete relationships, and restricted-delete relationships; retention is scheduled through `capell-email-studio:purge-tracked-emails` (daily; registered by the package provider).

## Install Impact

- Required packages: `capell-app/admin`, `capell-app/core`, `capell-app/frontend`.
- Admin navigation: declares `admin-resource: EmailMessageResourceContribution`, `admin-resource: SentEmailResourceContribution`, `admin-resource: TemplateAuthoringResourceContribution`; each Filament page or resource controls its own navigation visibility.
- Admin/editor extensions: none declared.
- Permissions: `ViewAny:SentEmail`, `View:SentEmail`, `ViewAny:EmailMessage`, `View:EmailMessage`, `ViewAny:EmailTemplateRegistration`, `View:EmailTemplateRegistration`, `ViewAny:EmailTemplateVariant`, `View:EmailTemplateVariant`, `Update:EmailTemplateVariant`, `ViewAny:EmailTemplateTheme`, `View:EmailTemplateTheme`, `Create:EmailTemplateTheme`, `Update:EmailTemplateTheme`; access also governed by package policies: `AbstractEmailStudioResourcePolicy`, `EmailMessagePolicy`, `EmailTemplateRegistrationPolicy`, `EmailTemplateThemePolicy`, `EmailTemplateVariantPolicy`, `SentEmailPolicy`.
- Public routes: loads `routes/web.php`.
- Database changes: package migrations are declared.
- Config: `config/capell-email-studio.php`.
- Settings: `Capell\EmailStudio\Settings\EmailStudioSettings`, `Capell\EmailStudio\Manifest\EmailStudioSettingsContribution`.
- Queues or schedules: scheduled commands `capell-email-studio:purge-tracked-emails (daily; package registered)`; queue jobs `SendEmailJob`.
- Cache tags: `email-studio`.
- Commands: `Capell\EmailStudio\Console\Commands\PurgeTrackedEmailsCommand`, `capell-email-studio:prune-bodies`.

## Common Pitfalls

- Keep required Capell packages on compatible v4 releases: `capell-app/admin`, `capell-app/core`, `capell-app/frontend`.
- Run migrations before opening package resources or public routes.
- Review package configuration before production-like verification: `config/capell-email-studio.php`, `Capell\EmailStudio\Settings\EmailStudioSettings`, `Capell\EmailStudio\Manifest\EmailStudioSettingsContribution`.
- Review middleware, throttling, signatures, and public-output safety in `routes/web.php` before exposing routes.
- Keep the host Laravel scheduler running so package-registered schedules can execute: `capell-email-studio:purge-tracked-emails (daily; package registered)`.
- Keep public Blade and cached HTML free of authoring markers, model IDs, permissions, signed editor URLs, and lazy database queries.
- Custom write integrations must preserve invalidation for `email-studio` cache tags.

## Troubleshooting

| Symptom | Likely cause | Check | Fix |
| --- | --- | --- | --- |
| Package surface is missing after install | Provider or manifest is not loaded | Confirm `capell.json`, package `composer.json`, and provider registration | Reinstall the package, refresh Composer autoload, and clear host caches |
| Admin screen or command fails on missing table | Package migrations have not run | Check the tables listed in `Data Model` | Run host migrations and rerun the focused package test |
| Route returns unexpected output | Route cache, middleware, or signed URL setup does not match the package route file | Check the route files listed in `Technical Shape` | Clear route cache and verify middleware before exposing public routes |
| Background work does not run | Queue worker or declared schedule is not active | Check the jobs and scheduled commands listed in `Technical Shape` | Start the queue worker or host scheduler, then run the focused command or package test |
| Public output leaks unexpected state | Render data, cache variation, or authoring boundary has regressed | Check public Blade, cache tags, and public-output safety tests | Move data loading out of Blade and rerun the package public-output tests |

## Quick Start

1. Install the package: `composer require capell-app/email-studio`.
2. Open the package admin surface at `/email-studio/sent-emails` and confirm Email Studio is available.

## Next Steps

- [Package docs](docs/README.md)
- [Overview](docs/overview.md)
- [Admin guide](docs/admin-guide.md)
- [API and extension points](docs/email-studio-api.md)
- [Database and schema reference](docs/email-studio-database.md)
- Configuration files: [`config/capell-email-studio.php`](config/capell-email-studio.php).
- [Troubleshooting](#troubleshooting)
- [Screenshot contract](docs/screenshots.json)
- [Marketplace assets](docs/assets/marketplace/)
- [Capell content language plan](../../docs/CONTENT_LANGUAGE_PLAN.md)
- [Capell documentation design system](../../docs/DESIGN_SYSTEM.md)
- [Capell and package ERD notes](../../docs/erd/capell-and-package-erds.md)
- Related packages: [Campaign Studio](../campaign-studio/README.md), [Form Builder](../form-builder/README.md), [Insights](../insights/README.md).
- Focused tests: `vendor/bin/pest packages/email-studio/tests --configuration=phpunit.xml`.

<!-- prettier-ignore-end -->
