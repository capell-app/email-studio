<?php

declare(strict_types=1);

return [
    'email_studio' => 'Email Studio',
    'events' => [
        'sent' => 'Sent',
        'delivered' => 'Delivered',
        'bounced' => 'Bounced',
        'complained' => 'Spam complaint',
        'opened' => 'Opened',
        'clicked' => 'Clicked',
        'replied' => 'Replied',
        'failed' => 'Failed',
        'deferred' => 'Delivery delayed',
        'unsubscribed' => 'Unsubscribed',
    ],
    'providers' => [
        'fake' => 'Fake',
        'smtp' => 'SMTP',
        'postmark' => 'Postmark',
        'mailgun' => 'Mailgun',
        'ses' => 'Amazon SES',
        'resend' => 'Resend',
    ],
    'suppression_reasons' => [
        'bounce' => 'Bounce',
        'complaint' => 'Spam complaint',
        'unsubscribe' => 'Unsubscribe',
        'manual' => 'Manual',
        'provider' => 'Provider',
    ],
    'statuses' => [
        'message' => [
            'requested' => 'Requested',
            'queued' => 'Queued',
            'sending' => 'Sending',
            'uncertain' => 'Delivery uncertain',
            'sent' => 'Sent',
            'failed' => 'Failed',
            'partially_failed' => 'Partially failed',
        ],
        'recipient' => [
            'queued' => 'Queued',
            'sent' => 'Sent',
            'delivered' => 'Delivered',
            'bounced' => 'Bounced',
            'complained' => 'Spam complaint',
            'opened' => 'Opened',
            'clicked' => 'Clicked',
            'replied' => 'Replied',
            'failed' => 'Failed',
            'suppressed' => 'Suppressed',
        ],
        'template' => [
            'approved' => 'Approved',
            'archived' => 'Archived',
            'draft' => 'Draft',
        ],
        'variant' => [
            'active' => 'Active',
            'draft' => 'Draft',
            'retired' => 'Retired',
        ],
    ],
];
