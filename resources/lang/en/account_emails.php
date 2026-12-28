<?php

declare(strict_types=1);

return [
    'plain' => [
        'title' => 'An account email was sent without your template: :email',
        'body' => 'Email Studio could not build it, so the person got the plain version, which works. :reason Check the template under Email Studio.',
    ],
    'not_sent' => [
        'title' => 'An account email was not sent: :email',
        'body' => ':reason Fix this, then ask the person to try again.',
    ],
    'see_log' => 'The full error is in the application log.',
    'alert_group' => [
        'label' => 'Account emails',
        'description' => 'Password reset, verification and other account emails that Email Studio could not build.',
    ],
];
