<?php

declare(strict_types=1);

return [
    'install' => [
        'profile_created' => 'Email Studio hat ein Standard-Versandprofil erstellt, das über den Mailer Ihrer Anwendung sendet und die Absenderadresse aus Ihren Mail-Einstellungen verwendet. Prüfen Sie Absender und Mailer unter „Versandprofile“.',
        'profile_exists' => 'Email Studio hat bereits ein Standard-Versandprofil für alle Websites. Es wurde nichts geändert.',
        'profile_needed' => 'Email Studio hat kein Standard-Versandprofil, daher können Willkommens-, Anmelde- und weitere Konto-E-Mails noch nicht versendet werden. Setzen Sie MAIL_FROM_ADDRESS auf eine echte Absenderadresse und führen Sie capell-email-studio:install erneut aus, oder erstellen Sie unter „Versandprofile“ ein Standardprofil für alle Websites.',
    ],
    'commands' => [
        'positive_integer' => 'Die Option :option muss eine positive ganze Zahl sein.',
        'reconcile_uncertain' => [
            'summary' => 'Anhand von Anbieterereignissen abgeschlossene Nachrichten: :reconciled. Als fehlgeschlagen markierte Nachrichten ohne Anbieternachweis: :failed.',
        ],
        'prune_bodies' => [
            'dry_run' => 'Nur Testlauf. Es wurden keine gerenderten E-Mail-Inhalte geändert.',
            'summary' => 'Die Inhaltsaufbewahrung von Email Studio hat :matched Nachrichten gefunden, die älter als :days Tage sind, und :pruned gerenderte Inhaltsschnappschüsse geleert.',
        ],
        'purge_tracked_emails' => [
            'dry_run' => 'Nur Testlauf. Es wurden keine Zeilen verfolgter E-Mails gelöscht.',
            'summary' => 'Die MailTracker-Aufbewahrung hat :matched E-Mails gefunden, die älter als :days Tage sind, und :clicks Klickzeilen sowie :emails E-Mail-Zeilen gelöscht.',
        ],
    ],
    'description' => 'Vorlagengesteuerte transaktionale E-Mails mit statischen Paketstandards, bearbeitbaren Überschreibungen, Ersatz der Authentifizierungs-E-Mails, Theme-Bearbeitung, Versandprüfung, Anbieteradaptern und Sperrlisten.',
    'health' => [
        'components' => [
            'address_normalizer' => 'EmailAddressNormalizer',
            'activate_variant_action' => 'ActivateEmailTemplateVariantAction',
            'capture_theme_screenshot_action' => 'CaptureEmailTemplateThemeScreenshotAction',
            'check_suppression_action' => 'CheckEmailSuppressionAction',
            'create_override_action' => 'CreateEmailTemplateOverrideAction',
            'deliver_action' => 'DeliverEmailMessageAction',
            'email_events_table' => 'Tabelle email_events',
            'email_messages_table' => 'Tabelle email_messages',
            'email_recipients_table' => 'Tabelle email_recipients',
            'email_replies_table' => 'Tabelle email_replies',
            'email_suppressions_table' => 'Tabelle email_suppressions',
            'email_template_themes_table' => 'Tabelle email_template_themes',
            'email_templates_table' => 'Tabelle email_templates',
            'provider_adapter' => 'mindestens ein registrierter Anbieteradapter',
            'provider_normalizer' => 'Webhook- und Antwort-Normalisierer für :provider',
            'render_definition_action' => 'RenderEmailTemplateDefinitionAction',
            'render_action' => 'RenderEmailTemplateAction',
            'send_test_action' => 'SendEmailTemplateTestAction',
            'send_job' => 'SendEmailJob',
            'suppress_email_action' => 'SuppressEmailAddressAction',
            'template_registry' => 'EmailTemplateRegistry',
            'variable_renderer' => 'EmailVariableRenderer',
        ],
        'delivery_profile' => [
            'label' => 'Ein Standard-Versandprofil für alle Websites ist vorhanden',
            'passed' => 'Ein Standard-Versandprofil ist festgelegt, sodass von Email Studio gesendete Konto-E-Mails ein Ziel haben.',
            'message' => 'Kein Standard-Versandprofil für alle Websites. Willkommens-, Anmelde-, Sperr- und weitere Konto-E-Mails von Email Studio schlagen fehl, bis eines vorhanden ist.',
            'remediation' => 'Erstellen Sie unter „Versandprofile“ ein Standard-Versandprofil für alle Websites oder führen Sie capell-email-studio:install aus.',
        ],
        'missing' => 'Fehlend: :components.',
        'provider_delivery' => [
            'label' => 'Der Versand von E-Mails aus der Warteschlange erfasst Anbieterergebnisse pro Empfänger',
            'passed' => 'Versandaktion, Sendejob sowie Nachrichten- und Empfängertabellen sind verfügbar. Verfügbare Anbieteradapter: :count.',
            'remediation' => 'Führen Sie die Migrationen von Email Studio aus und prüfen Sie, ob die Anbieteradapter in EmailProviderRegistry registriert sind.',
        ],
        'provider_events' => [
            'label' => 'Grundlagen für die Normalisierung von Anbieter-Webhooks und eingehenden Antworten sind vorhanden',
            'passed' => 'Registrierte Adapter normalisieren Webhook-Ereignisse und eingehende Antworten, und die Tabellen für Ereignisse und Antworten sind verfügbar.',
            'remediation' => 'Führen Sie die Migrationen von Email Studio aus und prüfen Sie, ob registrierte Anbieteradapter Webhook-Ereignisse und eingehende Antworten normalisieren können.',
        ],
        'suppressions' => [
            'label' => 'Sperrlisten werden vor der Übergabe an den Anbieter durchgesetzt',
            'passed' => 'Aktionen zur Sperrlistenprüfung und -erfassung, Adressnormalisierer und Sperrlistentabelle sind verfügbar.',
            'remediation' => 'Führen Sie die Migrationen von Email Studio aus und prüfen Sie, ob die Sperrlistenaktionen und der Normalisierer vorhanden sind.',
        ],
        'template_rendering' => [
            'label' => 'E-Mail-Vorlagen werden über Datenbankvarianten und statisch registrierte Definitionen gerendert',
            'passed' => 'Render-Aktionen für Vorlagen, Variablen-Renderer, Vorlagenregister und Vorlagentabelle sind verfügbar.',
            'remediation' => 'Führen Sie die Migrationen von Email Studio aus und prüfen Sie, ob Render-Aktionen, Register und Renderer vorhanden sind.',
        ],
        'template_authoring' => [
            'label' => 'Ressourcen zur Vorlagenerstellung, Themes und Testversand-Aktionen sind verfügbar',
            'passed' => 'Aktionen für Vorlagenüberschreibung, Aktivierung, Testversand und Screenshot-Erfassung sowie die Theme-Tabelle sind verfügbar.',
            'remediation' => 'Führen Sie die Authoring-Migrationen von Email Studio aus und prüfen Sie, ob die Authoring-Aktionen vorhanden sind.',
        ],
    ],
    'delivery' => [
        'all_suppressed' => 'Alle Empfänger stehen auf der Sperrliste, deshalb wurde nichts gesendet. Entfernen Sie eine Adresse unter Sperrlisten, wenn sie wieder E-Mails erhalten soll.',
        'inactive_recipient' => 'Der E-Mail-Anbieter meldet diesen Empfänger als inaktiv. Die Adresse wurde gesperrt und es wurde nichts gesendet.',
        'profile_missing' => 'Diese Nachricht hat kein Versandprofil und konnte nicht gesendet werden. Wählen Sie ein Versandprofil und senden Sie sie erneut.',
        'provider_failed' => 'Der E-Mail-Anbieter konnte diese Nachricht nicht senden. Prüfen Sie die Anbietereinstellungen und senden Sie sie erneut.',
        'reconciliation_failed_recipients' => 'Der Anbieter meldet, dass mindestens ein Empfänger diese Nachricht nicht erhalten hat. Prüfen Sie die Empfängerliste auf die Fehler.',
        'send_cancelled' => 'Der Versand wurde abgebrochen, bevor der Mail-Transport diese Nachricht angenommen hat. Sie wurde nicht gesendet.',
        'uncertain_interrupted' => 'Der Versand-Worker wurde unterbrochen, bevor die Antwort des Anbieters gespeichert wurde. Prüfen Sie das Aktivitätsprotokoll des Anbieters, bevor Sie die Nachricht erneut senden, damit der Empfänger sie nicht doppelt erhält.',
        'uncertain_reconcile' => 'Die Antwort des Anbieters ist unklar. Gleichen Sie diese Nachricht ab, bevor Sie sie erneut senden, damit der Empfänger sie nicht doppelt erhält.',
        'uncertain_expired' => 'Der Anbieter hat nie bestätigt, ob diese Nachricht gesendet wurde. Prüfen Sie das Aktivitätsprotokoll des Anbieters, bevor Sie sie erneut senden, damit der Empfänger sie nicht doppelt erhält.',
    ],
];
