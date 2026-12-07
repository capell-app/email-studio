<?php

declare(strict_types=1);

return [
    'empty' => [
        'description' => 'Queued and provider delivery records will appear here after Email Studio creates a message.',
        'heading' => 'No delivery messages',
    ],
    'fields' => [
        'created_at' => 'Created',
        'failed_at' => 'Failed at',
        'failure_reason' => 'Failure reason',
        'queued_at' => 'Queued at',
        'recipients' => 'Recipients',
        'recipient' => 'Recipient email',
        'sent_at' => 'Sent at',
        'status' => 'Status',
        'subject' => 'Subject',
        'template' => 'Template',
        'triggered_by' => 'Triggered by',
        'triggered_by_id' => 'Trigger record',
    ],
    'filters' => [
        'recipient' => 'Recipient email',
        'status' => 'Status',
        'triggered_by' => 'Triggered by',
    ],
    'navigation' => [
        'delivery_messages' => 'Delivery messages',
    ],
    'placeholders' => [
        'empty' => '-',
    ],
    'resources' => [
        'delivery_message' => 'delivery message',
        'delivery_messages' => 'delivery messages',
    ],
    'sections' => [
        'overview' => 'Delivery overview',
        'recipients' => 'Recipients',
    ],
    'subheading' => [
        'delivery_messages' => 'Trace queued, sent, failed, and uncertain Email Studio deliveries without exposing message bodies or credentials. Password reset and verification emails go out through your normal mailer and are not listed here.',
    ],
    'tabs' => [
        'all' => 'All',
    ],
    'triggered_by' => [
        'auth' => 'Authentication',
    ],
];
