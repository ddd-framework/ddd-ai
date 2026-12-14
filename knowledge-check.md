# Knowledge check 4.6.0

Version: 4.6.0
Since: v4.5.0

## Changelog entries

- **Reasoning effort as a host setting** (`ArgusAILanguageModelTrait`): an op overrides the new protected `getReasoningEffortSettingPath()` with a dot path; `resolveReasoningEffort()` takes that setting when it holds a known effort (`ArgusOpenAIReasoningEffort::ALL`, new, with `ArgusOpenAIReasoningEffort::isKnownReasoningEffort()`; `none` included), else the attribute's `reasoningEffort` as before. An unknown value is logged once and ignored, never failing the call. Both payload paths (Chat Completions, Responses) read the effort through it. — skill `ddd-module-ai-specialist` › "Request shape and egress (3.0)" ("Effort as a host setting"; the wire line corrected in this pass); README › "Adding AI to an Argus repo entity" ("Reasoning effort", new in this pass)
- **`AI.imageCaption.reasoningEffort`** (default null): the reasoning effort of picture captions (`ArgusImageCaption::REASONING_EFFORT_SETTING_PATH`). — skill `ddd-module-ai-specialist` › "Image captions (vision)" ("Effort"); README › "Image captions (vision)"; `config/app/AI/imageCaption.php` (commented default)
- Nothing changes by default (null = the attribute's effort or the model's default). A host that captions with a reasoning model sets e.g. `'reasoningEffort' => 'none'` in its `config/app/AI/imageCaption.php` (or a stage file); with `'model' => 'OPENAI.GPT6_LUNA'` beside it, captions run on GPT-6 Luna at the lowest effort. No code, no subclass. — skill `ddd-module-ai-specialist` › "Image captions (vision)" ("Effort": null = the model's default, `none` for GPT-6 Luna); `config/app/AI/imageCaption.php`

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `ArgusImageCaption::REASONING_EFFORT_SETTING_PATH` | src/Domain/AI/Repo/Argus/ImageCaptions/ArgusImageCaption.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `ArgusOpenAIReasoningEffort::ALL` | src/Domain/AI/Repo/Argus/Attributes/ArgusOpenAIReasoningEffort.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `ArgusOpenAIReasoningEffort::isKnownReasoningEffort()` | src/Domain/AI/Repo/Argus/Attributes/ArgusOpenAIReasoningEffort.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, over `git diff v4.5.0..HEAD` (1f2603d), `## Unreleased`, the
skill, README, AGENTS.md and `config/app/AI/imageCaption.php`.

- **Code against docs (checked):** `resolveReasoningEffort()` reads the setting named by
  `getReasoningEffortSettingPath()` with `Config::getSetting()`, trims and lower-cases a string, takes it when
  `ArgusOpenAIReasoningEffort::isKnownReasoningEffort()` holds, else falls back to the attribute's `reasoningEffort`
  (null = model default); an unknown non-empty value is logged once per class, path and value (log failures
  swallowed). Both payload builders (Chat Completions and Responses) use it and still send the effort only for
  `isReasoningModel`. `ArgusImageCaption` overrides the path with `REASONING_EFFORT_SETTING_PATH`; the default in
  `imageCaption.php` is null, so nothing changes by default. Matches skill, README and changelog.
- **ddd-standards:** the effort is a setting in config (`Config::getSetting()`, stage files apply), no env variable,
  no token or secret.
- **Code rules:** no `private` / `final`; `ALL` is a flat `string[]`. The new static
  `$loggedInvalidReasoningEffortSettings` is a log-once cache of strings (no scope-bound state); ddd-ai keeps no
  process-state classification.
- Skills new or updated, their `description` triggers: `ddd-module-ai-specialist` — body "Effort as a host setting"
  (with the feature) and "Image captions (vision)" › "Effort"; the description now says "reasoning effort, also per
  host setting" (1,022 characters, under the 1,024 limit; "(budget, ledger)" dropped for room, budgets stay in the
  "enforcing an AI budget" trigger).
- References and READMEs updated: README.md › "Adding AI to an Argus repo entity" (new paragraph "Reasoning effort":
  attribute vs host setting), README › "Image captions (vision)" (line rewrapped), CHANGELOG.md.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): the skill line under
  "Request shape and egress" tied the `reasoning` / `reasoning_effort` choice to the Responses mode; corrected to the
  code (Responses and OpenRouter Chat Completions: `reasoning: {effort}`; direct OpenAI Chat Completions:
  `reasoning_effort`). No symbol renamed or removed. mgamadeus/ddd-clouddrive (2.19.0) names this mechanism for its
  query translation.
- Server messages: `i18n/server-messages.json` added with hints of 40+ characters for the six client-facing messages
  (separate commit); `ddd-server-messages build --check` reports 0 problems.
- Version fields of the release: `composer.json` `version`, SKILL.md `metadata.version`.
- Tests: `vendor/bin/phpunit` 225 tests green (incl. `ArgusImageCaptionReasoningEffortTest`,
  `ArgusAILanguageModelTraitReasoningEffortSettingTest`).

## Trigger questions

| Question | Skill picked |
|---|---|
| "Our picture captions run on a reasoning model and are slow and expensive; how do we lower the reasoning effort without code?" | `ddd-module-ai-specialist` ("captioning pictures", "reasoning effort, also per host setting" → "Image captions (vision)" › "Effort": `AI.imageCaption.reasoningEffort`) |
| "How can a host choose the reasoning effort of my own Argus AI op instead of hard-coding it in the attribute?" | `ddd-module-ai-specialist` ("reasoning effort, also per host setting" → "Effort as a host setting": override `getReasoningEffortSettingPath()`, values `ArgusOpenAIReasoningEffort::ALL`) |
