# Knowledge check 4.0.0

Version: 4.0.0
Since: v3.9.2

## Changelog entries

- BREAKING: the provider key env variables are renamed, no alias, no fallback (`OPENROUTER_KEY` →
  `AI_MODEL_CALLS_OPENROUTER_API_KEY`, `OPEN_AI_KEY` → `AI_OPENAI_API_KEY`); requires `mgamadeus/ddd` ^4.0 and
  `mgamadeus/ddd-argus` ^2.0 — .claude/skills/ddd-module-ai-specialist/SKILL.md (Batch Endpoints: "Keys (env, secrets)";
  Request shape and egress: `openRouterApiKeyEnvName` default), README.md (Environment Variables), AGENTS.md (Environment
  Variables, Depends on), renames.json (machine-readable renames for `ddd-renames`)
- Added: `OpenAIService::API_KEY_ENV_NAME`, `OpenRouterService::API_KEY_ENV_NAME`,
  `ModelCallSettings::DEFAULT_OPENROUTER_API_KEY_ENV_NAME` — .claude/skills/ddd-module-ai-specialist/SKILL.md (Batch
  Endpoints, Request shape and egress), AGENTS.md (Environment Variables)
- Changed: an unset key no longer fails while `OpenAIService` / `OpenRouterService` is built; the call answers the
  provider's 401 — .claude/skills/ddd-module-ai-specialist/SKILL.md (Batch Endpoints: "An unset key fails the call with
  the provider's 401")
- Host steps (rename env and secret-manager entries, a config value naming `OPENROUTER_KEY`, Argus base URL, the CLI
  account as Core setting `Common.Cli.defaultAccountIdForCliOperations`) — CHANGELOG.md, README.md (Environment
  Variables, Security configuration), AGENTS.md (Environment Variables)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `OpenAIService::API_KEY_ENV_NAME` | src/Domain/Batch/Services/AI/OpenAIService.php | .claude/skills/ddd-module-ai-specialist/SKILL.md, AGENTS.md |
| `OpenRouterService::API_KEY_ENV_NAME` | src/Domain/Batch/Services/AI/OpenRouterService.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `ModelCallSettings::DEFAULT_OPENROUTER_API_KEY_ENV_NAME` | src/Domain/AI/Entities/ModelCalls/ModelCallSettings.php | .claude/skills/ddd-module-ai-specialist/SKILL.md, AGENTS.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the 4.0.0 change: `git diff v3.9.2..HEAD` (the two batch services,
`ModelCallSettings`, the removed commented-out key line in `ArgusAILanguageModelTrait`, `renames.json`, the new test
`ProviderApiKeyEnvNamesTest`) read against README.md, AGENTS.md, the CHANGELOG and the skill
`ddd-module-ai-specialist`, and against the installed ddd-argus 2.0 (`ArgusApiOperations::getMicroserviceBaseUrl()`)
and Core 4.0; `vendor/bin/phpunit` green (176 tests); `ddd-renames validate` without problems;
`ddd-knowledge-check release --since v3.9.2` run after the pass.

- Env names: no source file reads `OPEN_AI_KEY` or `OPENROUTER_KEY`; they appear only in `renames.json`, the CHANGELOG
  and the test that proves they are not read. Every reader reads one name: the batch services their constant, the
  egress authentication the one name the config gives (LiteLLM, OpenRouter direct or passthrough — exclusive branches,
  no chain from one name to another).
- Standards (`ddd-standards`): keys stay secrets in env; key names of model calls are settings in `AI/modelCalls.php`;
  no own token or signing format in the diff.
- Skills new or updated, their `description` triggers: no description changed (1,023 characters, quoted, no '#');
  the env names are body knowledge a session reaches through the existing "OpenRouter / OpenAI" triggers.
- References and READMEs updated: README.md and AGENTS.md name the new variables and the Core setting of the batch
  auth account (done with the feature).
- Stale knowledge removed (this pass): README.md and AGENTS.md said the Argus base URL comes from
  `Base.Repo.argus` and the env variable only when the config has none; Argus 2.0 reads `PLATFORM_ARGUS_API_URL` first
  and the config is the default. Both corrected. AGENTS.md named the package as v1.0.x; now v4.0.x.
- Trigger questions:
  - "OpenRouterService sends no key after the update — which env variable does it read now?" →
    ddd-module-ai-specialist › Batch Endpoints (`AI_MODEL_CALLS_OPENROUTER_API_KEY`, `OpenRouterService::API_KEY_ENV_NAME`).
  - "Our model calls to openrouter.ai fail with 'env var is missing' after moving to ddd-ai 4.0" →
    ddd-module-ai-specialist › Request shape and egress (`openRouterApiKeyEnvName` default changed; rename the env variable
    or name the own one in `AI/modelCalls.php`).
- Findings and fixes:
  - README.md / AGENTS.md Argus base URL precedence contradicted ddd-argus 2.0 — fixed in this pass.
- Open points: none.
