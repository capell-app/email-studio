<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Tests\Feature;

use Capell\EmailStudio\Bridges\MailLog\EmailStudioSuppressionList;
use Capell\EmailStudio\Enums\SuppressionReason;
use Capell\EmailStudio\Models\EmailSuppression;
use Capell\EmailStudio\Support\EmailAddressNormalizer;
use Capell\MailLog\Contracts\RecipientSuppressionList;
use UnexpectedValueException;

function esSuppress(string $address, SuppressionReason $reason, ?string $releasedAt = null): void
{
    EmailSuppression::query()->create([
        'site_scope_key' => 'global',
        'email_hash' => resolve(EmailAddressNormalizer::class)->hash($address),
        'reason' => $reason,
        'suppressed_at' => now(),
        'released_at' => $releasedAt,
    ]);
}

function esMailLogList(): RecipientSuppressionList
{
    $lists = iterator_to_array(app()->tagged(RecipientSuppressionList::TAG));

    foreach ($lists as $list) {
        if (str_contains($list::class, 'EmailStudio')) {
            return $list;
        }
    }

    throw new UnexpectedValueException('Email Studio did not tag its suppression list for Mail Log.');
}

it('lets Mail Log sending see an Email Studio unsubscribe, ignoring released rows and other addresses', function (): void {
    // Catches: Email Studio unsubscribes and manual suppressions being ignored by Mail Log sending, so an unsubscribed person still gets mail.
    esSuppress('Gone@Example.test', SuppressionReason::Unsubscribe);
    esSuppress('back@example.test', SuppressionReason::Manual, now()->toDateTimeString());

    $list = esMailLogList();

    expect($list)->toBeInstanceOf(EmailStudioSuppressionList::class)
        ->and($list->isSuppressed('gone@example.test'))->toBeTrue()
        ->and($list->isSuppressed('back@example.test'))->toBeFalse()
        ->and($list->isSuppressed('other@example.test'))->toBeFalse();
});

it('does not let an Email Studio complaint block security mail', function (): void {
    // Catches: a complaint about marketing mail stopping the person's password reset from being sent.
    esSuppress('complainer@example.test', SuppressionReason::Complaint);

    $list = esMailLogList();

    expect($list->isSuppressed('complainer@example.test'))->toBeTrue()
        ->and($list->isSuppressed('complainer@example.test', includeComplaints: false))->toBeFalse();
});
