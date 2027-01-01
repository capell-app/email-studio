<?php

declare(strict_types=1);

return [
    'label' => 'Suppression',
    'plural' => 'Suppressions',
    'description' => 'Addresses the selected site sends no email to. Choose all sites in the site switcher to see the blocks that count for every site: a bounced sign-in or welcome email makes one of those.',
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
    'release_description' => 'Allow email to this address again. Other active blocks for it still apply, such as one for every site. Check that the person can receive email before you continue.',
    'release_changed' => 'This suppression has changed. Review it and reopen the confirmation.',
    'added' => 'Address suppressed',
    'released' => 'Suppression released',
];
