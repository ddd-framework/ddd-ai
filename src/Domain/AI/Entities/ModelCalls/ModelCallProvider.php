<?php

declare(strict_types=1);

namespace DDD\Domain\AI\Entities\ModelCalls;

use DDD\Domain\Base\Entities\ValueObject;

/**
 * A provider that serves models over the OpenAI-compatible Chat Completions API as an alternative to OpenRouter, one
 * entry of `AI.modelCalls.providers` ({@see ModelCallSettings::$providers}). A catalog model names it with
 * `modelCallProvider` (and its id there with `modelCallProviderModelId`); a call of that model then goes to
 * `<baseUrl>/chat/completions` with the key of `apiKeyEnvName` as `Authorization: Bearer`, the model id of the provider,
 * and none of the fields only OpenRouter knows.
 *
 * Config shape: `'providers' => ['<name>' => ['baseUrl' => 'https://llm.example.com/v1', 'apiKeyEnvName' =>
 * 'AI_MODEL_CALLS_EXAMPLE_API_KEY', 'reasoningFormat' => 'reasoning']]`. The key itself is a secret and lives only in
 * the environment.
 */
class ModelCallProvider extends ValueObject
{
    /** @var string The effort goes as `reasoning: {effort}` (the OpenRouter form many compatible providers accept) */
    public const string REASONING_FORMAT_REASONING_OBJECT = 'reasoning';

    /** @var string The effort goes as `reasoning_effort` (the OpenAI Chat Completions form) */
    public const string REASONING_FORMAT_REASONING_EFFORT = 'reasoning_effort';

    /** @var string No effort is sent; the provider's model default applies */
    public const string REASONING_FORMAT_NONE = 'none';

    /** @var string[] The values {@see $reasoningFormat} accepts */
    public const array REASONING_FORMATS = [
        self::REASONING_FORMAT_REASONING_OBJECT,
        self::REASONING_FORMAT_REASONING_EFFORT,
        self::REASONING_FORMAT_NONE,
    ];

    /** @var string The path of the Chat Completions API below the base URL */
    public const string CHAT_COMPLETIONS_PATH = '/chat/completions';

    /** @var string The name of the provider, as the catalog's `modelCallProvider` names it */
    public string $name = '';

    /** @var string The base URL of the provider's OpenAI-compatible API (e.g. `https://llm.example.com/v1`) */
    public string $baseUrl = '';

    /** @var string The env var holding the provider's API key */
    public string $apiKeyEnvName = '';

    /** @var string How the reasoning effort is sent, one of {@see REASONING_FORMATS} */
    public string $reasoningFormat = self::REASONING_FORMAT_REASONING_OBJECT;

    /**
     * The provider of one config entry. Values of a wrong type are left at their default, so a broken entry is kept
     * and reported by {@see findConfigurationProblem()} when a model uses it, never when the settings are read.
     */
    public static function fromConfig(string $providerName, mixed $providerConfig): static
    {
        $modelCallProvider = new static();
        $modelCallProvider->name = trim($providerName);
        if (!is_array($providerConfig)) {
            return $modelCallProvider;
        }
        foreach (['baseUrl', 'apiKeyEnvName', 'reasoningFormat'] as $settingName) {
            if (isset($providerConfig[$settingName]) && is_string($providerConfig[$settingName])) {
                $modelCallProvider->$settingName = trim($providerConfig[$settingName]);
            }
        }
        return $modelCallProvider;
    }

    /**
     * What keeps the provider from being called, or null when its entry is complete: a base URL that is no http(s) URL,
     * no env var name for the key, or a reasoning format outside {@see REASONING_FORMATS}.
     */
    public function findConfigurationProblem(): ?string
    {
        $baseUrlScheme = strtolower((string)parse_url($this->baseUrl, PHP_URL_SCHEME));
        if ($this->baseUrl === '' || !in_array($baseUrlScheme, ['https', 'http'], true) || (string)parse_url($this->baseUrl, PHP_URL_HOST) === '') {
            return "AI.modelCalls.providers.{$this->name}.baseUrl must be an http(s) URL, e.g. https://llm.example.com/v1";
        }
        if ($this->apiKeyEnvName === '') {
            return "AI.modelCalls.providers.{$this->name}.apiKeyEnvName must name the env var that holds the provider's API key";
        }
        if (!in_array($this->reasoningFormat, self::REASONING_FORMATS, true)) {
            return "AI.modelCalls.providers.{$this->name}.reasoningFormat must be one of " . implode(', ', self::REASONING_FORMATS);
        }
        return null;
    }

    /** The URL of the provider's Chat Completions API */
    public function getChatCompletionsUrl(): string
    {
        return rtrim($this->baseUrl, '/') . self::CHAT_COMPLETIONS_PATH;
    }

    /** The Argus load endpoint of the provider's Chat Completions API (`POST:<url>`) */
    public function getChatCompletionsLoadEndpoint(): string
    {
        return 'POST:' . $this->getChatCompletionsUrl();
    }

    /**
     * The request body fields of a reasoning effort in this provider's format: `['reasoning' => ['effort' => …]]`,
     * `['reasoning_effort' => …]` or none.
     *
     * @return array<string, mixed>
     */
    public function buildReasoningEffortBodyFields(string $reasoningEffort): array
    {
        return match ($this->reasoningFormat) {
            self::REASONING_FORMAT_REASONING_EFFORT => ['reasoning_effort' => $reasoningEffort],
            self::REASONING_FORMAT_NONE => [],
            default => ['reasoning' => ['effort' => $reasoningEffort]],
        };
    }

    public function uniqueKey(): string
    {
        return static::uniqueKeyStatic($this->name);
    }
}
