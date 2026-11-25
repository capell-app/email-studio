<?php

declare(strict_types=1);

return [
    'install' => [
        'profile_created' => 'Email Studio created a default delivery profile that sends through your application mailer, using the sender address in your mail settings. Check the sender and mailer under Delivery profiles.',
        'profile_exists' => 'Email Studio already has a default delivery profile for all sites. No change made.',
        'profile_needed' => 'Email Studio has no default delivery profile, so welcome, sign-in and other account emails cannot send yet. Set MAIL_FROM_ADDRESS to a real sender address and run capell-email-studio:install again, or create a default profile for all sites under Delivery profiles.',
    ],
    'commands' => [
        'positive_integer' => 'The :option option must be a positive integer.',
        'reconcile_uncertain' => [
            'summary' => 'Messages settled from provider events: :reconciled. Messages marked as failed because they have no provider evidence: :failed.',
        ],
        'prune_bodies' => [
            'dry_run' => 'Dry run only. No rendered email bodies were changed.',
            'summary' => 'Email Studio body retention matched :matched messages older than :days days and cleared :pruned rendered body snapshots.',
        ],
        'purge_tracked_emails' => [
            'dry_run' => 'Dry run only. No tracked email rows were deleted.',
            'summary' => 'MailTracker retention matched :matched emails older than :days days, deleted :clicks click rows and deleted :emails email rows.',
        ],
    ],
    'description' => 'Template-driven transactional email with static package defaults, editable overrides, auth email replacement, theme editing, delivery auditing, provider adapters, and suppressions.',
    'health' => [
        'components' => [
            'address_normalizer' => 'EmailAddressNormalizer',
            'activate_variant_action' => 'ActivateEmailTemplateVariantAction',
            'capture_theme_screenshot_action' => 'CaptureEmailTemplateThemeScreenshotAction',
            'check_suppression_action' => 'CheckEmailSuppressionAction',
            'create_override_action' => 'CreateEmailTemplateOverrideAction',
            'deliver_action' => 'DeliverEmailMessageAction',
            'email_events_table' => 'email_events table',
            'email_messages_table' => 'email_messages table',
            'email_recipients_table' => 'email_recipients table',
            'email_replies_table' => 'email_replies table',
            'email_suppressions_table' => 'email_suppressions table',
            'email_template_themes_table' => 'email_template_themes table',
            'email_templates_table' => 'email_templates table',
            'provider_adapter' => 'at least one registered provider adapter',
            'provider_normalizer' => ':provider provider webhook and reply normalisers',
            'render_definition_action' => 'RenderEmailTemplateDefinitionAction',
            'render_action' => 'RenderEmailTemplateAction',
            'send_test_action' => 'SendEmailTemplateTestAction',
            'send_job' => 'SendEmailJob',
            'suppress_email_action' => 'SuppressEmailAddressAction',
            'template_registry' => 'EmailTemplateRegistry',
            'variable_renderer' => 'EmailVariableRenderer',
        ],
        'delivery_profile' => [
            'label' => 'A default delivery profile exists for all sites',
            'passed' => 'A default delivery profile is set, so account emails sent by Email Studio have somewhere to go.',
            'message' => 'No default delivery profile for all sites. Welcome, sign-in, lockout and other account emails sent by Email Studio fail until one exists.',
            'remediation' => 'Create a default delivery profile for all sites under Delivery profiles, or run capell-email-studio:install.',
        ],
        'missing' => 'Missing: :components.',
        'provider_delivery' => [
            'label' => 'Queued email delivery records provider results per recipient',
            'passed' => 'Delivery action, send job, message and recipient tables are available. Provider adapters available: :count.',
            'remediation' => 'Run Email Studio migrations and confirm provider adapters are registered in EmailProviderRegistry.',
        ],
        'provider_events' => [
            'label' => 'Provider webhook and inbound reply normalisation foundations are present',
            'passed' => 'Registered adapters normalise webhook events and inbound replies, and the events and replies tables are available.',
            'remediation' => 'Run Email Studio migrations and confirm registered provider adapters can normalise webhook events and inbound replies.',
        ],
        'suppressions' => [
            'label' => 'Suppressions are enforced before provider handoff',
            'passed' => 'Suppression check and capture actions, address normaliser, and suppressions table are available.',
            'remediation' => 'Run Email Studio migrations and confirm the suppression actions and normaliser are present.',
        ],
        'template_rendering' => [
            'label' => 'Email templates render through database variants and static registered definitions',
            'passed' => 'Template render actions, variable renderer, template registry, and templates table are available.',
            'remediation' => 'Run Email Studio migrations and confirm render actions, registry, and renderer are present.',
        ],
        'template_authoring' => [
            'label' => 'Template authoring resources, themes, and test-send actions are available',
            'passed' => 'Template override, activation, test-send, screenshot capture actions, and theme table are available.',
            'remediation' => 'Run Email Studio authoring migrations and confirm authoring actions are present.',
        ],
    ],
    'delivery' => [
        'all_suppressed' => 'Every recipient is on the suppression list, so nothing was sent. Remove an address from Suppressions if it should receive email again.',
        'inactive_recipient' => 'The email provider reports this recipient as inactive, so the address has been suppressed and nothing was sent.',
        'profile_missing' => 'This message has no delivery profile, so it could not be sent. Choose a delivery profile and send it again.',
        'provider_failed' => 'The email provider failed to send this message. Check the provider settings and send it again.',
        'reconciliation_failed_recipients' => 'The provider reported that one or more recipients did not receive this message. Check the recipient list for the failures.',
        'send_cancelled' => 'Sending was cancelled before the mail transport accepted this message, so it was not sent.',
        'uncertain_interrupted' => "The delivery worker was interrupted before the provider's answer was recorded. Check the provider's activity log before sending this message again, so the recipient does not get it twice.",
        'uncertain_reconcile' => "The provider's answer is uncertain. Reconcile this message before sending it again, so the recipient does not get it twice.",
        'uncertain_expired' => "The provider never confirmed whether this message was sent. Check the provider's activity log before sending it again, so the recipient does not get it twice.",
    ],
];
