<?php

declare(strict_types=1);

return [
    'label' => 'Suppression',
    'plural' => 'Suppressions',
    'description' => 'Manage addresses blocked from receiving email on the selected site. Select a site in the admin site switcher to continue.',
    'fields' => [
        'email' => 'Email address',
        'reason' => 'Reason',
        'source' => 'Source',
        'notes' => 'Notes',
        'suppressed_at' => 'Suppressed at',
        'released_at' => 'Released at',
    ],
    'erased' => 'Address erased',
    'active' => 'Active',
    'add' => 'Suppress address',
    'add_heading' => 'Suppress address on :site',
    'add_description' => 'Block email to this address on the selected site. Mail to the address on other sites is unaffected.',
    'site_changed' => 'The selected site has changed. Reload this page before suppressing an address.',
    'release' => 'Release suppression',
    'release_description' => 'Allow email to this address on the selected site again. Other active suppressions, including global blocks, still apply. Confirm that the recipient can receive email before continuing.',
    'release_changed' => 'This suppression has changed. Review it and reopen the confirmation.',
    'added' => 'Address suppressed',
    'released' => 'Suppression released',
];
