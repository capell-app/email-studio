<?php

declare(strict_types=1);

return [
    'actions' => [
        'remove_credential' => 'Remove saved credential',
        'remove_credential_description' => 'Provider events that rely on this credential are rejected until you save a new one.',
        'rotate_endpoint' => 'Issue new provider-event URL',
        'rotate_endpoint_description' => 'The current URL stops working immediately. Update the webhook URL in your email provider with the new one, which is shown once.',
    ],
    'fields' => [
        'from_email' => 'Sender email address',
        'global_site' => 'All sites (global)',
        'from_name' => 'Sender name',
        'is_default' => 'Default profile for this site',
        'mailer' => 'Laravel mailer',
        'name' => 'Name',
        'provider' => 'Provider',
        'reply_to_email' => 'Reply-to email address',
        'reply_to_name' => 'Reply-to name',
        'site' => 'Site',
        'sns_topic_arn' => 'Amazon SNS topic ARN',
        'track_clicks' => 'Track link clicks',
        'track_opens' => 'Track opens',
        'updated_at' => 'Updated',
        'webhook_endpoint' => 'Provider-event URL',
        'webhook_password' => 'Webhook password',
        'webhook_ready' => 'Provider events',
        'webhook_secret' => 'Webhook secret',
        'webhook_signing_key' => 'Webhook signing key',
        'webhook_username' => 'Webhook username',
    ],
    'helpers' => [
        'default' => 'Used for emails in this site that do not choose a profile. Without a default here, the global default is used. Saving a default clears the default from other profiles in the same site.',
        'mailer' => 'Leave blank to use the mailer named after the provider.',
        'secret_not_set' => 'Not set. Provider events are rejected until this is saved.',
        'secret_saved' => 'A value is saved and cannot be shown. Leave blank to keep it, or enter a new value to replace it.',
        'site' => 'A global profile serves every site and can be managed only by global administrators.',
        'sns_topic_arn' => 'Only notifications from this topic are accepted.',
    ],
    'messages' => [
        'credential_removed' => 'Credential removed',
        'endpoint_issued' => 'Provider-event URL issued',
        'endpoint_issued_body' => 'Copy this URL into your email provider now. It is not shown again: :url',
        'endpoint_modal_body' => 'Copy this URL into your email provider now. It is shown once and cannot be retrieved later.',
        'copy' => 'Copy URL',
        'copied' => 'Copied',
        'close' => 'Close',
        'resend_secret_prefix' => 'A Resend webhook secret starts with whsec_.',
    ],
    'navigation' => [
        'profiles' => 'Delivery profiles',
    ],
    'resources' => [
        'profile' => 'delivery profile',
        'profiles' => 'delivery profiles',
    ],
    'sections' => [
        'delivery' => 'Delivery',
        'identity' => 'Sender',
        'webhooks' => 'Provider events',
    ],
    'states' => [
        'needs_endpoint' => 'Needs URL',
        'needs_secret' => 'Needs credentials',
        'ready' => 'Ready',
        'unsupported' => 'Not used',
    ],
    'webhooks_description' => 'Credentials your provider uses to sign delivery and bounce events. They are encrypted, never shown again and never exported.',
];
