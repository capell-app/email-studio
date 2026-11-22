<?php

declare(strict_types=1);

return [
    'label' => 'Sperrung',
    'plural' => 'Sperrungen',
    'description' => 'Verwalten Sie Adressen, an die auf der ausgewählten Website keine E-Mails zugestellt werden dürfen. Wählen Sie im Website-Umschalter der Administration eine Website aus, um fortzufahren.',
    'fields' => [
        'email' => 'E-Mail-Adresse',
        'reason' => 'Grund',
        'source' => 'Quelle',
        'notes' => 'Notizen',
        'suppressed_at' => 'Gesperrt am',
        'released_at' => 'Freigegeben am',
    ],
    'erased' => 'Adresse gelöscht',
    'active' => 'Aktiv',
    'add' => 'Adresse sperren',
    'add_heading' => 'Adresse auf :site sperren',
    'add_description' => 'Blockiert E-Mails an diese Adresse auf der ausgewählten Website. E-Mails an die Adresse auf anderen Websites sind davon nicht betroffen.',
    'site_changed' => 'Die ausgewählte Website hat sich geändert. Laden Sie diese Seite neu, bevor Sie eine Adresse sperren.',
    'release' => 'Sperrung aufheben',
    'release_description' => 'Erlaubt E-Mails an diese Adresse auf der ausgewählten Website wieder. Andere aktive Sperrungen, einschließlich globaler Sperren, gelten weiterhin. Bestätigen Sie, dass der Empfänger E-Mails empfangen kann, bevor Sie fortfahren.',
    'release_changed' => 'Diese Sperrung wurde geändert. Prüfen Sie sie und öffnen Sie die Bestätigung erneut.',
    'added' => 'Adresse gesperrt',
    'released' => 'Sperrung aufgehoben',
];
