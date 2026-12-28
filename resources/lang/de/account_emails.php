<?php

declare(strict_types=1);

return [
    'plain' => [
        'title' => 'Eine Konto-E-Mail wurde ohne Ihre Vorlage gesendet: :email',
        'body' => 'Email Studio konnte sie nicht erstellen, daher hat die Person die schlichte Fassung erhalten, die funktioniert. :reason Prüfen Sie die Vorlage unter Email Studio.',
    ],
    'not_sent' => [
        'title' => 'Eine Konto-E-Mail wurde nicht gesendet: :email',
        'body' => ':reason Beheben Sie dies und bitten Sie die Person, es erneut zu versuchen.',
    ],
    'see_log' => 'Der vollständige Fehler steht im Anwendungsprotokoll.',
    'alert_group' => [
        'label' => 'Konto-E-Mails',
        'description' => 'E-Mails zum Zurücksetzen des Passworts, zur Bestätigung und weitere Konto-E-Mails, die Email Studio nicht erstellen konnte.',
    ],
];
