<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Filament\Resources\EmailMessages\Pages;

use Capell\EmailStudio\Enums\EmailMessageStatus;
use Capell\EmailStudio\Filament\Resources\EmailMessages\EmailMessageResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Override;

final class ListEmailMessages extends ListRecords
{
    /** @return class-string<EmailMessageResource> */
    #[Override]
    public static function getResource(): string
    {
        return EmailMessageResource::class;
    }

    /** @return array<string, Tab> */
    #[Override]
    public function getTabs(): array
    {
        $counts = self::getResource()::getEloquentQuery()
            ->reorder()
            ->whereIn('status', [EmailMessageStatus::Failed, EmailMessageStatus::PartiallyFailed, EmailMessageStatus::Uncertain])
            ->groupBy('status')
            ->select('status')->selectRaw('count(*) as aggregate')
            ->pluck('aggregate', 'status');

        $tab = fn (EmailMessageStatus $status, string $label, string $color): Tab => Tab::make($label)
            ->badge($this->countFor($counts, $status->value) ?: null)
            ->badgeColor($color)
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', $status));

        return [
            'all' => Tab::make(__('capell-email-studio::delivery.tabs.all')),
            'failed' => $tab(EmailMessageStatus::Failed, __('capell-email-studio::generic.statuses.message.failed'), 'danger'),
            'partially_failed' => $tab(EmailMessageStatus::PartiallyFailed, __('capell-email-studio::generic.statuses.message.partially_failed'), 'danger'),
            'uncertain' => $tab(EmailMessageStatus::Uncertain, __('capell-email-studio::generic.statuses.message.uncertain'), 'warning'),
        ];
    }

    #[Override]
    public function getSubheading(): string
    {
        return __('capell-email-studio::delivery.subheading.delivery_messages');
    }

    /** @return array<int, mixed> */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [];
    }

    /** @param  Collection<array-key, mixed>  $counts */
    private function countFor(Collection $counts, string $key): int
    {
        $value = $counts[$key] ?? 0;

        return is_numeric($value) ? (int) $value : 0;
    }
}
