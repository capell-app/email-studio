<?php

declare(strict_types=1);

namespace Capell\EmailStudio\Support;

use Capell\EmailStudio\Exceptions\EmailTemplateRenderingException;
use Capell\EmailStudio\Settings\EmailStudioSettings;
use Illuminate\Support\Arr;
use Stringable;
use Throwable;

class EmailVariableRenderer
{
    private const string VARIABLE_PATTERN = '/{{\s*([A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)*)\s*}}/';

    /**
     * @param  array<string, mixed>  $variables
     * @param  array<int, string>  $declaredVariables
     */
    public function renderHtml(string $template, array $variables, array $declaredVariables, bool $preview): string
    {
        return $this->render($template, $variables, $declaredVariables, $preview, escape: true);
    }

    /**
     * @param  array<string, mixed>  $variables
     * @param  array<int, string>  $declaredVariables
     */
    public function renderText(?string $template, array $variables, array $declaredVariables, bool $preview): ?string
    {
        if ($template === null) {
            return null;
        }

        return $this->render($template, $variables, $declaredVariables, $preview, escape: false);
    }

    /**
     * @param  array<string, mixed>  $variables
     * @param  array<int, string>  $declaredVariables
     */
    public function renderEscapedText(?string $template, array $variables, array $declaredVariables, bool $preview): ?string
    {
        if ($template === null) {
            return null;
        }

        return $this->render($template, $variables, $declaredVariables, $preview, escape: true);
    }

    /**
     * @param  array<string, mixed>  $variables
     * @param  array<int, string>  $declaredVariables
     */
    private function render(
        string $template,
        array $variables,
        array $declaredVariables,
        bool $preview,
        bool $escape,
    ): string {
        $missingVariables = $this->missingVariables($template, $variables, $declaredVariables);

        if ($missingVariables !== [] && ! $preview) {
            throw EmailTemplateRenderingException::missingVariables($missingVariables);
        }

        return (string) preg_replace_callback(
            self::VARIABLE_PATTERN,
            function (array $matches) use ($variables, $declaredVariables, $escape): string {
                $variableName = $matches[1];

                $value = $this->resolveVariable($variableName, $variables, $declaredVariables);

                if ($value === null) {
                    return $matches[0];
                }

                return $escape ? e($value) : $value;
            },
            $template,
        );
    }

    /**
     * @param  array<string, mixed>  $variables
     * @param  array<int, string>  $declaredVariables
     * @return array<int, string>
     */
    private function missingVariables(string $template, array $variables, array $declaredVariables): array
    {
        preg_match_all(self::VARIABLE_PATTERN, $template, $matches);

        $missingVariables = [];

        foreach ($matches[1] as $variableName) {

            if ($this->resolveVariable($variableName, $variables, $declaredVariables) === null) {
                $missingVariables[] = $variableName;
            }
        }

        return array_values(array_unique($missingVariables));
    }

    /**
     * @param  array<string, mixed>  $variables
     * @param  array<int, string>  $declaredVariables
     */
    private function resolveVariable(string $variableName, array $variables, array $declaredVariables): ?string
    {
        if (! in_array($variableName, $declaredVariables, true)) {
            return null;
        }

        if (str_starts_with($variableName, 'config.')) {
            return $this->configVariableValue(substr($variableName, 7));
        }

        if (! Arr::has($variables, $variableName)) {
            return null;
        }

        return $this->stringValue(Arr::get($variables, $variableName));
    }

    private function configVariableValue(string $configKey): ?string
    {
        $allowedConfigKeys = $this->allowedConfigKeys();

        if (! is_array($allowedConfigKeys) || ! in_array($configKey, $allowedConfigKeys, true)) {
            return null;
        }

        return $this->stringValue(config($configKey));
    }

    /**
     * @return list<string>
     */
    private function allowedConfigKeys(): array
    {
        try {
            if (app()->bound(EmailStudioSettings::class)) {
                /** @var EmailStudioSettings $settings */
                $settings = resolve(EmailStudioSettings::class);

                return array_values(array_filter(
                    $settings->template_config_variables,
                    static fn (mixed $key): bool => is_string($key) && $key !== '',
                ));
            }
        } catch (Throwable) {
            // Settings may not be migrated in early package boot or isolated unit tests.
        }

        $allowedConfigKeys = config('capell-email-studio.template_config_variables', []);

        if (! is_array($allowedConfigKeys)) {
            return [];
        }

        return array_values(array_filter(
            $allowedConfigKeys,
            static fn (mixed $key): bool => is_string($key) && $key !== '',
        ));
    }

    private function stringValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_scalar($value) || $value instanceof Stringable) {
            return (string) $value;
        }

        return '';
    }
}
