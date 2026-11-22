<?php

declare(strict_types=1);

return [
    'empty' => [
        'description' => 'Nachverfolgte Nachrichten erscheinen hier, nachdem Laravel E-Mails über MailTracker versendet hat.',
        'heading' => 'Keine nachverfolgten E-Mails',
    ],
    'fields' => [
        'clicked_at' => 'Erster Klick',
        'clicks' => 'Klicks',
        'content_stored' => 'Inhalt gespeichert',
        'created_at' => 'Gesendet am',
        'headers' => 'Header',
        'message_id' => 'Nachrichten-ID',
        'opened_at' => 'Erstmals geöffnet',
        'opens' => 'Öffnungen',
        'recipient' => 'Empfänger',
        'sender' => 'Absender',
        'subject' => 'Betreff',
        'tracked_urls' => 'Nachverfolgte URLs',
        'updated_at' => 'Aktualisiert',
        'url' => 'URL',
    ],
    'filters' => [
        'clicked' => 'Angeklickt',
        'content_stored' => 'Inhalt gespeichert',
        'created_at' => 'Sendedatum',
        'from' => 'Von',
        'opened' => 'Geöffnet',
        'until' => 'Bis',
    ],
    'navigation' => [
        'sent_emails' => 'Gesendete E-Mails',
    ],
    'no_click_rows' => 'Für diese E-Mail wurden keine Klicks auf nachverfolgte URLs aufgezeichnet.',
    'preview_title' => 'Vorschau des gespeicherten E-Mail-HTML',
    'placeholders' => [
        'empty' => '-',
    ],
    'resources' => [
        'sent_email' => 'gesendete E-Mail',
        'sent_emails' => 'gesendete E-Mails',
    ],
    'sections' => [
        'clicks' => 'Klicks auf nachverfolgte URLs',
        'headers' => 'Header',
        'overview' => 'Nachrichtenübersicht',
        'preview' => 'Gespeicherte HTML-Vorschau',
    ],
    'subheading' => [
        'sent_emails' => 'Zeigen Sie die von MailTracker erfassten Datensätze gesendeter E-Mails, Öffnungen, Klicks, Header und gespeicherte HTML-Snapshots an.',
    ],
];
