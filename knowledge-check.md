# Knowledge check 4.7.0

Version: 4.7.0
Since: v4.6.0

## Changelog entries

- **GPT-6.1 Terra** (`AIModel::MODEL_OPENAI_GPT6_1_TERRA`): the mid tier of GPT-6.1, below Sol; $1.00/$5.00 per 1M, cached input $0.05, above 272K prompt tokens $2.00/$7.50 (OpenRouter list, checked 2026-12-17). No agent tier, no verified fast tier. — skill `ddd-module-ai-specialist` › model constants list (`AIModel::MODEL_OPENAI_GPT6_1_TERRA`, prices, no agent tier) and "Decision models" › "Prices that are assumptions" (12h cache factor); `config/app/AI/models.php` row comment; `AIModel` docblock
- **GPT-6 / 6.2 / 6.3 Astra** (`MODEL_OPENAI_GPT6_ASTRA`, `MODEL_OPENAI_GPT6_2_ASTRA`, `MODEL_OPENAI_GPT6_3_ASTRA`): 6.3 is the current OpenAI flagship ($8/$40, cached $0.40, above 272K $16/$60, like 6.2); GPT-6 Astra $10/$50. No agent tier (no weighted agentic benchmark catalogued), no verified fast tier. — skill `ddd-module-ai-specialist` › model constants list (6.3 current flagship, 6.2 / 6 kept for stored names) and "Prices that are assumptions"; `config/app/AI/models.php` row comments; `AIModel` docblocks
- **Jev 1.14 and Jev 1.16** (`MODEL_TYPESAFE_JEV_1_14`, `MODEL_TYPESAFE_JEV_1_16`): decision models with text and image state; Jev 1.16 adds bounding boxes and is booked at $0.021 per 1M input (OpenRouter shows a 50 % discount on the $0.042 of 1.13 / 1.14, no end date published), output free. — skill `ddd-module-ai-specialist` › model constants list and "Decision models — a catalog row that is not a chat model" (Jev 1.16 / 1.14 / 1.13; "Prices that are assumptions": the 1.16 discount); `config/app/AI/models.php` row comments
- **`AIModel::DEFAULT_DECISION_MODEL`** = Jev 1.16: the one constant every decision class names. Pinned to the version, never `~typesafe/jev-latest`; it moves only with a release. — skill `ddd-module-ai-specialist` › "Decision models" › "The decision model is ONE constant"; README › "Adding AI to an Argus repo entity" ("Model as a host setting", last sentence)
- **Model as a host setting:** `ArgusLanguageModel::$modelNameSettingPath` (new attribute argument, by name): `getAIModel()` takes the catalog model named by that setting ahead of scope, tier and `defaultAIModelName`; an unknown name is logged once and ignored. — skill `ddd-module-ai-specialist` › "Decision models" › "Model as a host setting"; README › "Adding AI to an Argus repo entity" ("Model as a host setting"); `ArgusLanguageModel::$modelNameSettingPath` docblock
- Nothing changes for an existing call: no class of this package sets `modelNameSettingPath`, and no pin or tier moved. Code that names `MODEL_TYPESAFE_JEV_1_13` keeps running on 1.13; follow the decision model with `AIModel::DEFAULT_DECISION_MODEL` instead. — skill `ddd-module-ai-specialist` › model constants list (1.13 kept beside `AIModel::DEFAULT_DECISION_MODEL`); `MODEL_TYPESAFE_JEV_1_13` docblock and catalog description say "Superseded by Jev 1.16"
- A tool that compares the catalog with OpenRouter's model list reads `/api/v1/models?output_modalities=all`: the plain list omits the decision models (output modality `decisions`). — skill `ddd-module-ai-specialist` › "Decision models" › "OpenRouter's model list hides the decision models"
- Two prices are assumptions, marked `ASSUMPTION` in `config/app/AI/models.php`: the Jev 1.16 discount (no end date published; back to $0.042 when it ends) and the 12h cache-write factor 2.5x of the new GPT-6.x rows (taken from the Sol family, not listed for them). — skill `ddd-module-ai-specialist` › "Decision models" › "Prices that are assumptions"; `config/app/AI/models.php` (`ASSUMPTION` comments on the Jev 1.16 row and the four GPT-6.x rows)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIModel::DEFAULT_DECISION_MODEL` | src/Domain/AI/Entities/Models/AIModel.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIModel::MODEL_OPENAI_GPT6_1_TERRA` | src/Domain/AI/Entities/Models/AIModel.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIModel::MODEL_OPENAI_GPT6_2_ASTRA` | src/Domain/AI/Entities/Models/AIModel.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIModel::MODEL_OPENAI_GPT6_3_ASTRA` | src/Domain/AI/Entities/Models/AIModel.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIModel::MODEL_OPENAI_GPT6_ASTRA` | src/Domain/AI/Entities/Models/AIModel.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIModel::MODEL_TYPESAFE_JEV_1_14` | src/Domain/AI/Entities/Models/AIModel.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIModel::MODEL_TYPESAFE_JEV_1_16` | src/Domain/AI/Entities/Models/AIModel.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `ArgusLanguageModel::$modelNameSettingPath` | src/Domain/AI/Repo/Argus/Attributes/ArgusLanguageModel.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, over `git diff v4.6.0..HEAD` (6f9a09c), `## Unreleased`, the
skill, README, AGENTS.md, `config/app/AI/models.php` and the three new tests.

- **Code against docs (checked):** `getAIModel()` resolves: a model already set on the instance; then
  `resolveAIModelFromModelNameSetting()` (`Config::getSetting()` at the attribute's `modelNameSettingPath`, trimmed,
  looked up with `AIModelsService::getAIModelByName()`; null path or empty / non-string value = skip; an unknown name
  is logged once per class, path and value, log failures swallowed, never throws); then scope, tier, default name.
  Matches skill, README and changelog. `AIModel::DEFAULT_DECISION_MODEL` = `MODEL_TYPESAFE_JEV_1_16`, not prefixed
  `MODEL_`, so `getModelNames()` does not list it. No class of the package sets `modelNameSettingPath` or names a Jev
  constant, so no call changes. Catalog rows checked against the changelog prices (Terra, Astra 6 / 6.2 / 6.3, Jev
  1.14 $0.042, Jev 1.16 $0.021, output free).
- **ddd-standards:** the model name is a setting read with `Config::getSetting()` (config, stage files apply), no env
  variable; no token, link or secret in the diff.
- **Code rules:** no `private` / `final`; the new static `$loggedUnknownModelNameSettings` is a log-once cache of
  strings like the reasoning-effort one of 4.6.0 (ddd-ai keeps no process-state classification).
- **Pricing assumptions (checked, marked in this pass):** the Jev 1.16 price ($0.021, OpenRouter's 50 % discount
  without a published end date) and the 12h cache-write factor 2.5x of the four GPT-6.x rows (taken from the Sol
  family) are now marked `ASSUMPTION` in `config/app/AI/models.php`, named in the skill ("Prices that are
  assumptions") and in the changelog (Host / operator).
- Skills new or updated, their `description` triggers: `ddd-module-ai-specialist` — model constants list, "Decision
  models" (with the feature; "Prices that are assumptions" added in this pass; plural grammar of the Jev paragraph
  fixed). The description already carries "decision models", "adding or repricing a model" and "picking a model per
  scope" (1,022 characters, no room to add; the trigger questions below route through those).
- References and READMEs updated: README.md › "Adding AI to an Argus repo entity" ("Model as a host setting", with the
  feature), CHANGELOG.md (assumption note, this pass).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): the Jev 1.13 catalog
  description no longer says it is used at turn boundaries (with the feature); this pass adds "Superseded by Jev 1.16
  (`AIModel::DEFAULT_DECISION_MODEL`)" to the `MODEL_TYPESAFE_JEV_1_13` docblock. No remaining text names Jev 1.13 as
  the current decision model (skill, README, AGENTS.md, src, config searched; the 3.x changelog entry naming JEV 1.13
  is history). No symbol renamed or removed.
- Server messages: no new client-facing message (the unknown-model warning is a log line);
  `ddd-server-messages build --check` green.
- Version fields of the release: `composer.json` `version`, SKILL.md `metadata.version`.
- Tests: `vendor/bin/phpunit` green (incl. `TypeSafeJevCatalogTest`, `OpenAIGpt6AstraTerraCatalogTest`,
  `ArgusAILanguageModelTraitModelNameSettingTest`).

## Trigger questions

| Question | Skill picked |
|---|---|
| "Which Jev version do our decision classes use, and how do I make a host run a different decision model without a subclass?" | `ddd-module-ai-specialist` ("decision models" → "The decision model is ONE constant": `AIModel::DEFAULT_DECISION_MODEL`; "Model as a host setting": `modelNameSettingPath`) |
| "Add the new OpenAI flagship to the catalog — what does GPT-6.3 Astra cost and is the cache price verified?" | `ddd-module-ai-specialist` ("adding or repricing a model" → model constants list, "Prices that are assumptions") |
