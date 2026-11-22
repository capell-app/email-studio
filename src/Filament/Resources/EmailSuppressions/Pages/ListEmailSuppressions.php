<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Filament\Resources\EmailSuppressions\Pages;

use Capell\Core\Models\Site;
use Capell\Core\Support\Permissions\PermissionTeamContext;
use Capell\Core\Support\Permissions\SiteAccess;
use Capell\EmailStudio\Actions\AddEmailSuppressionAction;
use Capell\EmailStudio\Actions\ReleaseEmailSuppressionAction;
use Capell\EmailStudio\Filament\Resources\EmailSuppressions\EmailSuppressionResource;
use Capell\EmailStudio\Models\EmailSuppression;
use Capell\EmailStudio\Support\EmailSuppressionSite;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use Override;
use Spatie\Permission\PermissionRegistrar;

final class ListEmailSuppressions extends ListRecords
{
    #[Locked]
    public ?int $siteId = null;

    #[Locked]
    public ?string $siteName = null;

    #[Locked]
    public ?string $reviewedReleaseRevision = null;

    /** @return class-string<EmailSuppressionResource> */
    #[Override]
    public static function getResource(): string
    {
        return EmailSuppressionResource::class;
    }

    #[Override]
    public function mount(): void
    {
        parent::mount();

        $site = EmailSuppressionSite::current();
        $this->siteId = $site?->id;
        $this->siteName = $site?->name;
    }

    public function hydrateCanAuthorizeResourceAccess(): void
    {
        // This tab still displays the original site. Reauthorise its reads against that team.
        $this->withPageSiteTeam(self::authorizeResourceAccess(...));
    }

    #[Override]
    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->withPageSiteTeam(fn (): Builder => EmailSuppressionResource::queryForSite($this->siteId)))
            ->recordActions([
                Action::make('release')
                    ->label(__('capell-email-studio::suppressions.release'))
                    ->requiresConfirmation()
                    ->modalDescription(__('capell-email-studio::suppressions.release_description'))
                    ->visible(fn (Action $action, EmailSuppression $record): bool => ($record->released_at === null
                        || ($this->reviewedReleaseRevision !== null && $this->isActionMounted($action))) && EmailSuppressionResource::canEdit($record))
                    ->mountUsing(function (EmailSuppression $record): void {
                        abort_unless($record->released_at === null && EmailSuppressionResource::canEdit($record), 403);
                        $this->reviewedReleaseRevision = $record->revisionToken();
                    })
                    ->action(function (EmailSuppression $record): void {
                        $revision = $this->reviewedReleaseRevision;
                        $this->reviewedReleaseRevision = null;

                        if ($revision === null || ! ReleaseEmailSuppressionAction::run($record, $revision)) {
                            Notification::make()->title(__('capell-email-studio::suppressions.release_changed'))->warning()->send();

                            return;
                        }

                        Notification::make()->title(__('capell-email-studio::suppressions.released'))->success()->send();
                    }),
            ]);
    }

    #[Override]
    public function getSubheading(): string
    {
        return (string) __('capell-email-studio::suppressions.description');
    }

    /** @return array<int, mixed> */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            Action::make('addSuppression')
                ->label(__('capell-email-studio::suppressions.add'))
                ->modalHeading(fn (): string => __('capell-email-studio::suppressions.add_heading', ['site' => $this->siteName]))
                ->modalDescription(__('capell-email-studio::suppressions.add_description'))
                ->visible(fn (Action $action): bool => $this->siteId !== null
                    && ($this->isActionMounted($action) || EmailSuppressionResource::canCreate()))
                ->schema([
                    TextInput::make('email')->label(__('capell-email-studio::suppressions.fields.email'))->required()->email()->maxLength(255),
                    Textarea::make('notes')->label(__('capell-email-studio::suppressions.fields.notes'))->maxLength(2000),
                ])
                ->mountUsing(function (Schema $schema): void {
                    abort_if($this->siteId === null, 403);
                    if ($this->siteId === EmailSuppressionSite::currentId()) {
                        abort_unless(EmailSuppressionResource::canCreate(), 403);
                    }
                    $schema->fill();
                })
                ->beforeFormValidated(function (Action $action): void {
                    if ($this->siteId === null || $this->siteId !== EmailSuppressionSite::currentId()) {
                        Notification::make()->title(__('capell-email-studio::suppressions.site_changed'))->warning()->send();
                        $action->cancel();
                    }
                })
                ->action(function (array $data): void {
                    AddEmailSuppressionAction::run(
                        email: (string) $data['email'],
                        siteId: $this->siteId,
                        notes: isset($data['notes']) ? (string) $data['notes'] : null,
                    );
                    Notification::make()->title(__('capell-email-studio::suppressions.added'))->success()->send();
                }),
        ];
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $operation
     * @return TResult
     */
    private function withPageSiteTeam(Closure $operation): mixed
    {
        if ($this->siteId === null) {
            return $operation();
        }

        $actor = auth()->user();
        $access = SiteAccess::forActor($actor, acrossAssignedSites: true);
        abort_unless($access->query(Site::class)->whereKey($this->siteId)->exists(), 403);

        return $actor instanceof Model && resolve(PermissionRegistrar::class)->teams
            ? PermissionTeamContext::run($this->siteId, $operation, $actor)
            : $operation();
    }
}
