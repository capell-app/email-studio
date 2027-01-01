<?php

declare(strict_types=1);

return [
    'actions' => [
        'remove_credential' => 'Gespeicherte Zugangsdaten entfernen',
        'remove_credential_description' => 'Anbieterereignisse, die auf diese Zugangsdaten angewiesen sind, werden abgelehnt, bis Sie neue gespeichert haben.',
        'rotate_endpoint' => 'Neue URL für Anbieterereignisse ausstellen',
        'rotate_endpoint_description' => 'Die aktuelle URL funktioniert sofort nicht mehr. Aktualisieren Sie die Webhook-URL bei Ihrem E-Mail-Anbieter mit der neuen URL, die nur einmal angezeigt wird.',
    ],
    'fields' => [
        'from_email' => 'Absender-E-Mail-Adresse',
        'global_site' => 'Alle Websites (global)',
        'from_name' => 'Absendername',
        'is_default' => 'Standardprofil für diese Website',
        'mailer' => 'Laravel-Mailer',
        'name' => 'Name',
        'provider' => 'Anbieter',
        'reply_to_email' => 'Antwortadresse (E-Mail)',
        'reply_to_name' => 'Name für Antworten',
        'site' => 'Website',
        'sns_topic_arn' => 'Amazon-SNS-Topic-ARN',
        'track_clicks' => 'Linkklicks nachverfolgen',
        'track_opens' => 'Öffnungen nachverfolgen',
        'updated_at' => 'Aktualisiert',
        'webhook_endpoint' => 'URL für Anbieterereignisse',
        'webhook_password' => 'Webhook-Passwort',
        'webhook_ready' => 'Anbieterereignisse',
        'webhook_secret' => 'Webhook-Secret',
        'webhook_signing_key' => 'Webhook-Signaturschlüssel',
        'webhook_username' => 'Webhook-Benutzername',
    ],
    'helpers' => [
        'default' => 'Wird für E-Mails dieser Website verwendet, die kein Profil auswählen. Ohne Standard hier gilt der globale Standard. Wenn Sie einen Standard speichern, wird er bei den anderen Profilen derselben Website entfernt.',
        'mailer' => 'Leer lassen, um den nach dem Anbieter benannten Mailer zu verwenden.',
        'secret_not_set' => 'Nicht festgelegt. Anbieterereignisse werden abgelehnt, bis dieser Wert gespeichert ist.',
        'secret_saved' => 'Ein Wert ist gespeichert und kann nicht angezeigt werden. Lassen Sie das Feld leer, um ihn zu behalten, oder geben Sie einen neuen Wert ein, um ihn zu ersetzen.',
        'site' => 'Ein globales Profil gilt für alle Websites und kann nur von globalen Administratoren verwaltet werden.',
        'sns_topic_arn' => 'Es werden nur Benachrichtigungen von diesem Topic akzeptiert.',
    ],
    'messages' => [
        'credential_removed' => 'Zugangsdaten entfernt',
        'endpoint_issued' => 'URL für Anbieterereignisse ausgestellt',
        'endpoint_issued_body' => 'Kopieren Sie diese URL jetzt in Ihren E-Mail-Anbieter. Sie wird nicht erneut angezeigt: :url',
        'endpoint_modal_body' => 'Kopieren Sie diese URL jetzt in Ihren E-Mail-Anbieter. Sie wird nur einmal angezeigt und kann später nicht abgerufen werden.',
        'copy' => 'URL kopieren',
        'copied' => 'Kopiert',
        'close' => 'Schließen',
        'resend_secret_prefix' => 'Ein Resend-Webhook-Secret beginnt mit whsec_.',
    ],
    'navigation' => [
        'profiles' => 'Versandprofile',
    ],
    'resources' => [
        'profile' => 'Versandprofil',
        'profiles' => 'Versandprofile',
    ],
    'sections' => [
        'delivery' => 'Versand',
        'identity' => 'Absender',
        'webhooks' => 'Anbieterereignisse',
    ],
    'states' => [
        'needs_endpoint' => 'URL erforderlich',
        'needs_secret' => 'Zugangsdaten erforderlich',
        'ready' => 'Bereit',
        'unsupported' => 'Nicht verwendet',
    ],
    'webhooks_description' => 'Zugangsdaten, mit denen Ihr Anbieter Zustellungs- und Bounce-Ereignisse signiert. Sie werden verschlüsselt, nie wieder angezeigt und nie exportiert.',
];
