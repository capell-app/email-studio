# Email Studio reference

<!-- prettier-ignore-start -->

Developer reference for `capell-app/email-studio`. Start with the [README](../README.md) for what the extension does and how to install it.

## Package Details

Email Studio is an **Available** Capell package in the **Capell Marketing & Growth** product group. It ships as `capell-app/email-studio` and extends these surfaces: admin, frontend, console.

- Status: Available
- Tier: free
- Bundle: marketing-growth
- Composer package: `capell-app/email-studio`
- Namespace: `Capell\EmailStudio`
- Theme key: not applicable

## Technical Shape

### Service providers

- `Capell\EmailStudio\Providers\MigrationMetadataServiceProvider`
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
- `packages/email-studio/database/migrations/2026_11_03_000001_encrypt_tracked_email_copies.php`
- `packages/email-studio/database/migrations/2026_11_03_000002_allow_erased_email_suppressions.php`
- `packages/email-studio/database/migrations/2026_11_19_000001_add_revision_to_email_suppressions.php`
- `packages/email-studio/database/migrations/2026_11_19_000002_create_email_suppression_releases_table.php`
- `packages/email-studio/database/migrations/2026_11_23_000001_unwrap_serialised_email_failure_reasons.php`
- `packages/email-studio/database/migrations/2026_12_30_000010_index_the_columns_email_studio_looks_up.php`
- `packages/email-studio/database/migrations/2026_12_30_000020_keep_the_release_of_a_block_for_every_site.php`

### Settings migrations

- `packages/email-studio/database/settings/2026_06_05_000001_create_email_studio_settings.php`
- `packages/email-studio/database/settings/2026_06_13_000001_add_email_template_authoring_settings.php`
- `packages/email-studio/database/settings/2026_12_10_000001_delete_email_studio_single_value_settings.php`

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

- `EmailStudioCluster`
- `EmailMessageResource`
- `ListEmailMessages`
- `ViewEmailMessage`
- `EmailMessageInfolist`
- `EmailProfileResource`
- `CreateEmailProfile`
- `EditEmailProfile`
- `ListEmailProfiles`
- `EmailProfileFormState`
- `EmailSuppressionResource`
- `ListEmailSuppressions`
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
- `EmailTemplateTestActionFactory`

### Route files

- `packages/email-studio/routes/web.php`

### Policies

- `AbstractEmailStudioResourcePolicy`
- `EmailMessagePolicy`
- `EmailProfilePolicy`
- `EmailSuppressionPolicy`
- `EmailTemplateRegistrationPolicy`
- `EmailTemplateThemePolicy`
- `EmailTemplateVariantPolicy`
- `SentEmailPolicy`

### Extension contracts

- `CapturesEmailTemplateThemeScreenshots`
- `EmailProviderAdapter`
- `NormalizesProviderWebhookBatches`
- `TracksProcessedProviderWebhooks`
- `VerifiesProviderWebhooks`

### Listeners

- `KeepAccountLinksPrivateListener`

### Actions

- `ActivateEmailTemplateVariantAction`
- `AddEmailSuppressionAction`
- `AlertOwnerOfAccountEmailProblemAction`
- `ApplyEmailTemplateThemeAction`
- `ApplyMailTrackerSettingsAction`
- `AuthorizeEmailProfileSiteAction`
- `BuildAuthEmailMailMessageAction`
- `BuildEmailStudioPrivacyExportAction`
- `BuildEmailTemplatePreviewAction`
- `BuildEmailTemplateTestResultAction`
- `CaptureEmailTemplateThemeScreenshotAction`
- `CheckEmailSuppressionAction`
- `CopyEmailTemplateVariantAction`
- `CreateDefaultEmailTemplateThemeAction`
- `CreateEmailTemplateOverrideAction`
- `DeliverEmailMessageAction`
- `EnsureDefaultEmailProfileAction`
- `EnsureDefaultEmailTemplateThemeAction`
- `EnsureEmailTemplateRegistrationsAction`
- `EraseEmailStudioPrivacyDataAction`
- `InstallEmailStudioPackageAction`
- `MarkEmailMessageDeliveryFailedAction`
- `MarkEmailMessageDeliveryInterruptedAction`
- `PruneEmailBodiesAction`
- `PurgeTrackedEmailsAction`
- `ReconcileUncertainEmailDeliveriesAction`
- `ReconcileUncertainEmailDeliveryAction`
- `RecordProviderEventAction`
- `RegisterAuthEmailTemplatesAction`
- `RegisterEmailTemplateAction`
- `ReleaseEmailSuppressionAction`
- `RemoveEmailProfileWebhookCredentialAction`
- `RenderEmailTemplateAction`
- `RenderEmailTemplateDefinitionAction`
- `RenderResolvedEmailTemplateAction`
- `ResolveEmailStudioPrivacyRecordIdsAction`
- `ResolveEmailTemplateTestVariantAction`
- `ResolveEmailTemplateVariantAction`
- `ResolveProviderWebhookProfileAction`
- `RotateEmailProfileWebhookEndpointAction`
- `SaveEmailProfileAction`
- `SeedEmailStudioScreenshotFixtureAction`
- `SendEmailAction`
- `SendEmailTemplateTestAction`
- `SuppressEmailAddressAction`

### Data objects

- `EmailAddressData`
- `EmailAttachmentData`
- `EmailBodyPruneResultData`
- `EmailContextData`
- `EmailHeaderData`
- `EmailProfileData`
- `EmailProfileWebhookEndpointData`
- `EmailStudioPrivacyRecordIdsData`
- `EmailTemplateDefinitionData`
- `EmailTemplatePreviewData`
- `EmailTemplateTestResultData`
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

- `capell-email-studio:install`
- `capell-email-studio:prune-bodies`
- `capell-email-studio:purge-tracked-emails`
- `capell-email-studio:reconcile-uncertain`

### Manifest action API

- `activateTemplateVariant: Capell\EmailStudio\Actions\ActivateEmailTemplateVariantAction`
- `applyMailTrackerSettings: Capell\EmailStudio\Actions\ApplyMailTrackerSettingsAction`
- `captureTemplateThemeScreenshot: Capell\EmailStudio\Actions\CaptureEmailTemplateThemeScreenshotAction`
- `createTemplateOverride: Capell\EmailStudio\Actions\CreateEmailTemplateOverrideAction`
- `install: Capell\EmailStudio\Actions\InstallEmailStudioPackageAction`
- `purgeTrackedEmails: Capell\EmailStudio\Actions\PurgeTrackedEmailsAction`
- `recordProviderEvent: Capell\EmailStudio\Actions\RecordProviderEventAction`
- `renderStaticTemplateDefinition: Capell\EmailStudio\Actions\RenderEmailTemplateDefinitionAction`
- `sendTemplateTest: Capell\EmailStudio\Actions\SendEmailTemplateTestAction`

### Scheduled commands

- `capell-email-studio:purge-tracked-emails (daily; package registered)`

### Console command classes

- `InstallEmailStudioCommand`
- `PruneEmailBodiesCommand`
- `PurgeTrackedEmailsCommand`
- `ReconcileUncertainEmailDeliveriesCommand`
- `SeedEmailStudioScreenshotFixtureCommand`

### Manifest contributions

- `admin-page: Capell\EmailStudio\Manifest\EmailStudioClusterContribution`
- `admin-resource: Capell\EmailStudio\Manifest\EmailMessageResourceContribution`
- `admin-resource: Capell\EmailStudio\Manifest\EmailProfileResourceContribution`
- `admin-resource: Capell\EmailStudio\Manifest\EmailSuppressionResourceContribution`
- `admin-resource: Capell\EmailStudio\Manifest\SentEmailResourceContribution`
- `admin-resource: Capell\EmailStudio\Manifest\TemplateAuthoringResourceContribution`
- `model: Capell\EmailStudio\Manifest\SentEmailModelContribution`
- `scheduled-job: Capell\EmailStudio\Manifest\TrackedEmailPurgeScheduleContribution`
- `setting: Capell\EmailStudio\Manifest\EmailStudioSettingsContribution`

### Health checks

- `Capell\EmailStudio\Health\EmailStudioHealthCheck`

### Blade views

- `packages/email-studio/resources/views/emails/auth-rendered.blade.php`
- `packages/email-studio/resources/views/emails/auth/de/lockout.blade.php`
- `packages/email-studio/resources/views/emails/auth/de/login.blade.php`
- `packages/email-studio/resources/views/emails/auth/de/password-reset-success.blade.php`
- `packages/email-studio/resources/views/emails/auth/de/reset-password.blade.php`
- `packages/email-studio/resources/views/emails/auth/de/verified.blade.php`
- `packages/email-studio/resources/views/emails/auth/de/verify-email.blade.php`
- `packages/email-studio/resources/views/emails/auth/de/welcome.blade.php`
- `packages/email-studio/resources/views/emails/auth/lockout.blade.php`
- `packages/email-studio/resources/views/emails/auth/login.blade.php`
- `packages/email-studio/resources/views/emails/auth/password-reset-success.blade.php`
- `packages/email-studio/resources/views/emails/auth/reset-password.blade.php`
- `packages/email-studio/resources/views/emails/auth/verified.blade.php`
- `packages/email-studio/resources/views/emails/auth/verify-email.blade.php`
- `packages/email-studio/resources/views/emails/auth/welcome.blade.php`
- `packages/email-studio/resources/views/emails/themes/default.blade.php`
- `packages/email-studio/resources/views/filament/email-profiles/endpoint-url.blade.php`
- `packages/email-studio/resources/views/filament/email-templates/preview.blade.php`
- `packages/email-studio/resources/views/filament/sent-emails/click-rows.blade.php`
- `packages/email-studio/resources/views/filament/sent-emails/content-preview.blade.php`

### Cache tags

- `email-studio`


## Data Model

- Required tables: `email_events`, `email_messages`, `email_profiles`, `email_recipients`, `email_replies`, `email_suppression_releases`, `email_suppressions`, `email_template_registrations`, `email_template_themes`, `email_template_variants`, `email_templates`, `email_tracking_tokens`, `sent_emails`, `sent_emails_url_clicked`.
- Models: `EmailEvent`, `EmailMessage`, `EmailProfile`, `EmailRecipient`, `EmailReply`, `EmailSuppression`, `EmailTemplate`, `EmailTemplateRegistration`, `EmailTemplateTheme`, `EmailTemplateVariant`, `EmailTrackingToken`, `SentEmail`, `SentEmailUrlClicked`.
- Core record references in migrations: `sites via site_id`.
- Migration files: `2026_05_10_190847_01_create_email_profiles_table.php`, `2026_05_10_190847_02_create_email_templates_table.php`, `2026_05_10_190847_03_create_email_template_variants_table.php`, `2026_05_10_190847_04_create_email_messages_table.php`, `2026_05_10_190847_05_create_email_recipients_table.php`, `2026_05_10_190847_06_create_email_events_table.php`, `2026_05_10_190847_07_create_email_replies_table.php`, `2026_05_10_190847_08_create_email_suppressions_table.php`, `2026_05_10_190847_09_create_email_template_registrations_table.php`, `2026_05_10_190847_10_create_email_tracking_tokens_table.php`, `2026_06_13_000001_add_email_template_authoring_tables.php`, `2026_07_12_000001_encrypt_email_studio_sensitive_data.php`, `2026_08_28_000002_change_encrypted_email_studio_columns_to_text.php`, `2026_11_03_000001_encrypt_tracked_email_copies.php`, `2026_11_03_000002_allow_erased_email_suppressions.php`, `2026_11_19_000001_add_revision_to_email_suppressions.php`, `2026_11_19_000002_create_email_suppression_releases_table.php`, `2026_11_23_000001_unwrap_serialised_email_failure_reasons.php`, `2026_12_30_000010_index_the_columns_email_studio_looks_up.php`, `2026_12_30_000020_keep_the_release_of_a_block_for_every_site.php`.
- Migration impact: run host migrations through the package install flow before opening package surfaces.
- Deletion/retention behaviour: migrations declare cascade-on-delete relationships, null-on-delete relationships, and restricted-delete relationships; retention is scheduled through `capell-email-studio:purge-tracked-emails` (daily; registered by the package provider).

<!-- prettier-ignore-end -->
