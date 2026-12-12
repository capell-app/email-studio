<?php

declare(strict_types=1);

use Capell\EmailStudio\Filament\Settings\EmailStudioSettingsSchema;
use Filament\Forms\Components\Field;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Livewire\Component as LivewireComponent;
use PHPUnit\Framework\Assert;

it('adds translated helper text to MailTracker settings', function (): void {
    $livewire = new class extends LivewireComponent implements HasSchemas
    {
        use InteractsWithSchemas;
    };
    $schema = Schema::make($livewire);
    $schema->components(EmailStudioSettingsSchema::make($schema));

    $components = array_values(array_filter(
        $schema->getComponents(),
        static fn (mixed $component): bool => $component instanceof Component,
    ));
    $components = flattenEmailStudioSettingsComponents($components);

    $helperTranslations = [
        'mail_tracker_log_content_strategy' => __('capell-email-studio::settings.mail_tracker_log_content_strategy_helper'),
        'mail_tracker_filesystem' => __('capell-email-studio::settings.mail_tracker_filesystem_helper'),
        'mail_tracker_queue' => __('capell-email-studio::settings.mail_tracker_queue_helper'),
        'mail_tracker_content_max_size' => __('capell-email-studio::settings.mail_tracker_content_max_size_helper'),
        'mail_tracker_search_date_start_days' => __('capell-email-studio::settings.mail_tracker_search_date_start_days_helper'),
    ];

    foreach ($helperTranslations as $field => $translation) {
        expect($translation)
            ->toBeString()
            ->not->toBeEmpty()
            ->not->toBe("capell-email-studio::settings.{$field}_helper");

        $component = collect($components)
            ->first(fn (mixed $component): bool => $component instanceof Component
                && method_exists($component, 'getName')
                && $component->getName() === $field);

        Assert::assertInstanceOf(Component::class, $component);
        expect(emailStudioHelperText($component))->toBe($translation);
    }

    expect($helperTranslations['mail_tracker_search_date_start_days'])
        ->toContain('MailTracker looks back')
        ->toContain('does not drive the date filters in Sent Emails');
});

it('keeps the mail tracker tuning fields in a collapsed Advanced section at the end', function (): void {
    $livewire = new class extends LivewireComponent implements HasSchemas
    {
        use InteractsWithSchemas;
    };
    $schema = Schema::make($livewire);
    $schema->components(EmailStudioSettingsSchema::make($schema));

    $topLevel = array_values(array_filter(
        $schema->getComponents(),
        static fn (mixed $component): bool => $component instanceof Component,
    ));
    $advanced = end($topLevel);

    Assert::assertInstanceOf(Section::class, $advanced);
    expect($advanced->getHeading())->toBe(__('capell-email-studio::settings.advanced'))
        ->and($advanced->getKey(isAbsolute: false))->toBe('advanced')
        ->and($advanced->isCollapsed())->toBeTrue();

    $fieldNames = collect(flattenEmailStudioSettingsComponents(array_values(array_filter(
        $advanced->getChildComponents(),
        static fn (mixed $child): bool => $child instanceof Component,
    ))))
        ->filter(static fn (Component $component): bool => $component instanceof Field)
        ->map(static fn (Field $field): string => $field->getName())
        ->values()
        ->all();

    expect($fieldNames)->toBe([
        'mail_tracker_log_content_strategy',
        'mail_tracker_filesystem',
        'mail_tracker_queue',
        'mail_tracker_content_max_size',
        'mail_tracker_search_date_start_days',
        'mail_tracker_purge_retention_days',
    ]);
});

function emailStudioHelperText(Component $component): string
{
    $belowContent = $component->getChildComponents('below_content');

    Assert::assertCount(1, $belowContent);
    Assert::assertInstanceOf(Text::class, $belowContent[0]);

    $content = $belowContent[0]->getContent();
    Assert::assertIsString($content);

    return $content;
}

/**
 * @param  array<array-key, Component>  $components
 * @return list<Component>
 */
function flattenEmailStudioSettingsComponents(array $components): array
{
    /** @var list<Component> $flattenedComponents */
    $flattenedComponents = [];

    foreach ($components as $component) {
        $flattenedComponents[] = $component;
        $childComponents = array_values(array_filter(
            $component->getChildComponents(),
            static fn (mixed $childComponent): bool => $childComponent instanceof Component,
        ));

        array_push($flattenedComponents, ...flattenEmailStudioSettingsComponents($childComponents));
    }

    return $flattenedComponents;
}
