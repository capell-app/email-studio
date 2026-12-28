<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Tests\Fixtures;

use Capell\Tests\Fixtures\Models\User;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Override;

/** A person whose application asks them to verify their address. */
final class VerifiableUser extends User implements MustVerifyEmail
{
    protected $table = 'users';

    #[Override]
    public function getMorphClass(): string
    {
        return (new User)->getMorphClass();
    }
}
