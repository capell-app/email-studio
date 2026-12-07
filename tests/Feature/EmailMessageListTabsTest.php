<?php

declare(strict_types=1);

use Capell\EmailStudio\Enums\EmailMessageStatus;
use Capell\EmailStudio\Filament\Resources\EmailMessages\EmailMessageResource;
use Capell\EmailStudio\Filament\Resources\EmailMessages\Pages\ListEmailMessages;
use Capell\EmailStudio\Models\EmailMessage;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Illuminate\Support\Facades\DB;

uses(CreatesAdminUser::class);

it('splits the delivery messages list into failed, partially failed and uncertain tabs with badges', function (): void {
    $this->actingAsAdmin();

    $failed = EmailMessage::factory()->create(['status' => EmailMessageStatus::Failed]);
    $partiallyFailed = EmailMessage::factory()->create(['status' => EmailMessageStatus::PartiallyFailed]);
    $uncertain = EmailMessage::factory()->count(2)->create(['status' => EmailMessageStatus::Uncertain]);
    $sent = EmailMessage::factory()->create(['status' => EmailMessageStatus::Sent]);

    DB::enableQueryLog();
    $tabs = (new ListEmailMessages)->getTabs();
    $grouped = collect(DB::getQueryLog())->pluck('query')->first(static fn (mixed $sql): bool => is_string($sql) && str_contains($sql, 'group by'));
    DB::disableQueryLog();

    // Bug caught: the badge count grouped by status while selecting every column (the resource adds withCount),
    // which MySQL and MariaDB reject under ONLY_FULL_GROUP_BY, so the list crashed outside SQLite.
    expect($grouped)->toBeString()
        ->and($grouped)->not->toContain('.*')
        ->and($grouped)->not->toContain('recipients_count');
    $idsFor = static fn (string $tab): array => $tabs[$tab]->modifyQuery(EmailMessageResource::getEloquentQuery())->orderBy('id')->pluck('id')->all();

    expect(array_keys($tabs))->toBe(['all', 'failed', 'partially_failed', 'uncertain'])
        ->and($tabs['failed']->getBadge())->toEqual(1)
        ->and($tabs['partially_failed']->getBadge())->toEqual(1)
        ->and($tabs['uncertain']->getBadge())->toEqual(2)
        ->and($idsFor('failed'))->toBe([$failed->getKey()])
        ->and($idsFor('partially_failed'))->toBe([$partiallyFailed->getKey()])
        ->and($idsFor('uncertain'))->toBe($uncertain->modelKeys())
        ->and($idsFor('all'))->toBe([$failed->getKey(), $partiallyFailed->getKey(), ...$uncertain->modelKeys(), $sent->getKey()]);
});
