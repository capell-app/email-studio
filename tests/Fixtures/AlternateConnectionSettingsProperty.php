<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Tests\Fixtures;

use Spatie\LaravelSettings\Models\SettingsProperty;

final class AlternateConnectionSettingsProperty extends SettingsProperty
{
    protected $connection = 'email_studio_settings_guard';
}
