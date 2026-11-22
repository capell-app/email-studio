<?php

declare(strict_types=1);

return [
    'events' => [
        'sent' => 'Gesendet',
        'delivered' => 'Zugestellt',
        'bounced' => 'Zurückgewiesen',
        'complained' => 'Spam-Beschwerde',
        'opened' => 'Geöffnet',
        'clicked' => 'Angeklickt',
        'replied' => 'Beantwortet',
        'failed' => 'Fehlgeschlagen',
        'deferred' => 'Zustellung verzögert',
        'unsubscribed' => 'Abgemeldet',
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
        'bounce' => 'Zurückweisung',
        'complaint' => 'Spam-Beschwerde',
        'unsubscribe' => 'Abmeldung',
        'manual' => 'Manuell',
        'provider' => 'Anbieter',
    ],
    'statuses' => [
        'message' => [
            'requested' => 'Angefordert',
            'queued' => 'In der Warteschlange',
            'sending' => 'Wird gesendet',
            'uncertain' => 'Zustellung ungewiss',
            'sent' => 'Gesendet',
            'failed' => 'Fehlgeschlagen',
            'partially_failed' => 'Teilweise fehlgeschlagen',
        ],
        'recipient' => [
            'queued' => 'In der Warteschlange',
            'sent' => 'Gesendet',
            'delivered' => 'Zugestellt',
            'bounced' => 'Zurückgewiesen',
            'complained' => 'Spam-Beschwerde',
            'opened' => 'Geöffnet',
            'clicked' => 'Angeklickt',
            'replied' => 'Beantwortet',
            'failed' => 'Fehlgeschlagen',
            'suppressed' => 'Unterdrückt',
        ],
        'template' => [
            'approved' => 'Freigegeben',
            'archived' => 'Archiviert',
            'draft' => 'Entwurf',
        ],
        'variant' => [
            'active' => 'Aktiv',
            'draft' => 'Entwurf',
            'retired' => 'Ausgemustert',
        ],
    ],
];
