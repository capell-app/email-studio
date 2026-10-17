<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Providers;

use Capell\Core\Support\Packages\RegistersInstalledRuntime;
use Illuminate\Support\ServiceProvider;
use Override;

class FrontendServiceProvider extends ServiceProvider
{
    use RegistersInstalledRuntime;

    #[Override]
    public function register(): void
    {
        $this->registerInstalledRuntime(EmailStudioServiceProvider::$packageName, 'frontend');
    }

    public function boot(): void {}

    protected function bootInstalledRuntime(): void {}
}
