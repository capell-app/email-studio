<?php

declare(strict_types=1);

return [
    'empty' => [
        'description' => 'Nach dem Erstellen einer Nachricht durch Email Studio erscheinen hier die eingereihten Einträge und die Zustellungsdatensätze des Anbieters.',
        'heading' => 'Keine Zustellnachrichten',
    ],
    'fields' => [
        'created_at' => 'Erstellt',
        'failed_at' => 'Fehlgeschlagen am',
        'failure_reason' => 'Fehlergrund',
        'queued_at' => 'Eingereiht am',
        'recipients' => 'Empfänger',
        'recipient' => 'E-Mail-Adresse des Empfängers',
        'sent_at' => 'Gesendet am',
        'status' => 'Status',
        'subject' => 'Betreff',
        'template' => 'Vorlage',
        'triggered_by' => 'Ausgelöst durch',
        'triggered_by_id' => 'Auslösender Datensatz',
    ],
    'filters' => [
        'recipient' => 'E-Mail-Adresse des Empfängers',
        'status' => 'Status',
        'triggered_by' => 'Ausgelöst durch',
    ],
    'navigation' => [
        'delivery_messages' => 'Zustellnachrichten',
    ],
    'placeholders' => [
        'empty' => '-',
    ],
    'resources' => [
        'delivery_message' => 'Zustellnachricht',
        'delivery_messages' => 'Zustellnachrichten',
    ],
    'sections' => [
        'overview' => 'Zustellübersicht',
        'recipients' => 'Empfänger',
    ],
    'subheading' => [
        'delivery_messages' => 'Verfolgen Sie eingereihte, gesendete, fehlgeschlagene und ungeklärte Zustellungen von Email Studio, ohne Nachrichtentexte oder Zugangsdaten offenzulegen. E-Mails zum Zurücksetzen des Passworts und zur Bestätigung werden über Ihren normalen Mailer versendet und hier nicht aufgeführt.',
    ],
    'tabs' => [
        'all' => 'Alle',
    ],
    'triggered_by' => [
        'auth' => 'Authentifizierung',
    ],
];
