# Knowledge check 4.5.0

Version: 4.5.0
Since: v4.4.0

## Changelog entries

- **Image captions by the host's vision model** (`AIImageCaptionService::generateImageCaption()` → `AIImageCaption`): a caption in the asked language, English keywords, the visible text and whether the picture holds text, for a picture's bytes (JPEG, PNG, GIF, WebP, measured; at most `AI.imageCaption.maxImageBytes`). No model is fixed in the package: the caller's model, else `AI.imageCaption.model`, else the new general vision setting `AI.vision.defaultModel`; none = no caption, the reason names the setting. Each call is booked in the AI usage logs under `AI.IMAGE.CAPTION.TILE` / `AI.IMAGE.CAPTION.PREVIEW` (model, tokens, cost). Prompt `AI.Images.Caption`. Model output is cleaned and capped (control, text-direction and invisible characters). Used by `mgamadeus/ddd-clouddrive` for pictures without description. — skill `ddd-module-ai-specialist` › "Image captions (vision)"; README › "Image captions (vision)"; AGENTS.md (source tree)
- Nothing changes until a host names a vision model: `AI.vision.defaultModel` (e.g. `OPENAI.GPT6_LUNA`, a model of `AI.models` with `hasVisionCapabilities`) in `config/app/AI/vision.php`, or `AI.imageCaption.model` for captions only. **Once it is set, a drive host with `mgamadeus/ddd-clouddrive` sends pictures without a description to that provider by default** (switch off: `AI.imageCaption.enabled: false`, or the drive's per-tenant switches). — skill `ddd-module-ai-specialist` › "Image captions (vision)" (provider note added in this pass); README › "Image captions (vision)"; `config/app/AI/vision.php`, `config/app/AI/imageCaption.php` (commented defaults)
- test: `AIImageGenerationConcurrentCallsTest` stops the workers of its `php -S` server (PHP_CLI_SERVER_WORKERS) before the parent, also from a shutdown function; they outlived every run before. — test only, no knowledge needed

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIImageCaption` | src/Domain/AI/Entities/ImageCaptions/AIImageCaption.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIImageCaptionService` | src/Domain/AI/Services/ImageCaptions/AIImageCaptionService.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `ArgusImageCaption` | src/Domain/AI/Repo/Argus/ImageCaptions/ArgusImageCaption.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, over `git diff v4.4.0..HEAD` (225ab67), `## Unreleased`, the
skill, README, AGENTS.md and the new config files.

- **Code against docs (checked):** `generateImageCaption()` rejects an unknown input kind, asks
  `findCaptionsOffReason()` (switch `AI.imageCaption.enabled`, model resolution caller → `AI.imageCaption.model` →
  `AI.vision.defaultModel`, catalog entry, `hasVisionCapabilities`), refuses bytes above `getMaxImageBytes()`, measures
  the type with `RasterImageDecoder::detectFormat()` (no decode, the bytes go to the provider unchanged), falls back to
  `en` for a malformed language, books the call under `AI.IMAGE.CAPTION.<KIND>` and never throws. The answer is cleaned
  with Core's `UnsafeNameCharacters` pattern and capped. No model is fixed in the package (`vision.php` and
  `imageCaption.php` default to null). Matches skill, README and changelog.
- **Owner decisions stated:** the package fixes no model (host config); ON wherever a vision model resolves; pictures go
  to the configured vision provider (prominent note added to the skill and the README in this pass); TILE as the
  default input and the drive's off switches are named at the skill note and taught in ddd-clouddrive.
- **ddd-standards:** settings in config (`Config::getSetting()`), no env variable, no token or secret added.
- **ddd-untrusted-input-specialist:** the picture's type is measured from its bytes, never taken from the caller; model
  output is foreign text, cleaned (control, bidi, invisible characters) and capped before it leaves the service; the
  prompt tells the model the picture is data, never instructions.
- **Code rules:** no `private` / `final`, `declare(strict_types=1)` in every new file; `string[]` arrays only
  (`$keywords`, `INPUT_KINDS`).
- **Code finding (not blocking, existed before):** `ddd-server-messages build --check` fails in this package already
  at v4.4.0 (no `i18n/server-messages.json`, short hints of older exceptions); this release adds two short hints (the
  caption off reasons). ddd-ai has no CI job for it.
- Skills new or updated, their `description` triggers: `ddd-module-ai-specialist` — body section "Image captions
  (vision)"; the description names "picture captions by the host vision model (AIImageCaptionService,
  AI.vision.defaultModel)" and the triggers "captioning pictures or choosing a vision model". The feature commit had
  pushed the description to 1,154 characters (over the 1,024 limit); shortened in this pass to 1,016, no hash, quoted.
- References and READMEs updated: README.md › "Image captions (vision)" (new in this pass), AGENTS.md source tree (new in
  this pass), CHANGELOG.md.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): none.
  mgamadeus/ddd-clouddrive names this release as "the release after 4.4.0"; corrected there to 4.5.0 in its pass.
- Version fields of the release: `composer.json` `version`, SKILL.md `metadata.version`.
- Tests: `vendor/bin/phpunit` 218 tests green (incl. `AIImageCaptionServiceTest`).

## Trigger questions

| Question | Skill picked |
|---|---|
| "How do I get a short description and keywords for an uploaded picture from a vision model, and where are the costs booked?" | `ddd-module-ai-specialist` ("picture captions", "captioning pictures" → "Image captions (vision)": `AIImageCaptionService::generateImageCaption()`, scope `AI.IMAGE.CAPTION.TILE`) |
| "Which vision model does the package use for captions, and how do I set or switch it off for our host?" | `ddd-module-ai-specialist` ("choosing a vision model" → `AI.vision.defaultModel`, `AI.imageCaption.model`, `AI.imageCaption.enabled`; no model fixed in the package) |
