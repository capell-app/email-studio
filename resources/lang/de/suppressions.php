<?php

declare(strict_types=1);

return [
    'label' => 'Sperrung',
    'plural' => 'Sperrungen',
    'description' => 'Adressen, an die die ausgewählte Website keine E-Mails sendet. Wählen Sie im Website-Umschalter alle Websites, um die Sperrungen zu sehen, die für jede Website gelten: Eine zurückgekommene Anmelde- oder Willkommens-E-Mail löst eine solche aus.',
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
    'release_description' => 'Erlaubt E-Mails an diese Adresse wieder. Andere aktive Sperrungen der Adresse gelten weiterhin, zum Beispiel eine für jede Website. Prüfen Sie, ob die Person E-Mails empfangen kann, bevor Sie fortfahren.',
    'release_changed' => 'Diese Sperrung wurde geändert. Prüfen Sie sie und öffnen Sie die Bestätigung erneut.',
    'added' => 'Adresse gesperrt',
    'released' => 'Sperrung aufgehoben',
];
