@props(['url'])

<div
    x-data="{ copied: false }"
    class="space-y-3"
>
    <p class="text-sm text-gray-600 dark:text-gray-300">
        {{ __('capell-email-studio::profiles.messages.endpoint_modal_body') }}
    </p>

    <x-filament::input.wrapper>
        <x-filament::input
            type="text"
            readonly
            :value="$url"
            x-ref="endpointUrl"
            x-on:focus="$event.target.select()"
        />
    </x-filament::input.wrapper>

    <x-filament::button
        type="button"
        color="gray"
        icon="heroicon-o-clipboard-document"
        x-on:click="navigator.clipboard.writeText($refs.endpointUrl.value); copied = true; setTimeout(() => copied = false, 2000)"
    >
        <span
            x-show="! copied"
            >{{ __('capell-email-studio::profiles.messages.copy') }}</span
        >
        <span
            x-show="copied"
            x-cloak
            >{{ __('capell-email-studio::profiles.messages.copied') }}</span
        >
    </x-filament::button>
</div>
