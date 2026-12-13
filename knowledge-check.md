# Knowledge check 4.3.0

Version: 4.3.0
Since: v4.2.0

## Changelog entries

- **feat: several image calls of one process run at once.** `AIImageGenerationService::startImageCall()` runs the checks and gates of `runImageCall()` and sends the request without waiting (`AIImageCallInFlight`), `waitForSettledImageCalls()` lets the started calls (`AIImageCallsInFlight`) progress and returns the settled ones, `completeImageCall()` hands over a result and books its cost once. Adapters gain `startGenerateImages()`, `startEditImages()` and `advanceProviderCalls()` (`AIImageGenerationProviderCall`); the defaults run the call at once, so an application's adapter works unchanged. The OpenAI adapter multiplexes the started calls on one curl multi handle (`ADVANCE_SELECT_TIMEOUT_SECONDS`); measured against a local stand-in, twelve one-second calls end after about one second. `runImageCall()` keeps its signature and behaviour (its checks moved into `prepareImageCall()`). No breaking change: the new methods are additions. Host steps: none. — skill `ddd-module-ai-specialist` › "Image
  Generation" ("Many pictures at once in one process", with the start / wait / complete example) and
  `references/image-generation.md` › "Several calls at once" and "Providers"; README › "Image generation".

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIImageCallInFlight` | src/Domain/AI/Entities/ImageGeneration/AIImageCallInFlight.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIImageCallsInFlight` | src/Domain/AI/Entities/ImageGeneration/AIImageCallsInFlight.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIImageGenerationProviderAdapter::advanceProviderCalls()` | src/Domain/AI/Services/ImageGeneration/AIImageGenerationProviderAdapter.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageGenerationProviderAdapter::startEditImages()` | src/Domain/AI/Services/ImageGeneration/AIImageGenerationProviderAdapter.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageGenerationProviderAdapter::startGenerateImages()` | src/Domain/AI/Services/ImageGeneration/AIImageGenerationProviderAdapter.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageGenerationProviderCall` | src/Domain/AI/Entities/ImageGeneration/AIImageGenerationProviderCall.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIImageGenerationService::COMPLETE_MAX_WAIT_SECONDS` | src/Domain/AI/Services/ImageGeneration/AIImageGenerationService.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageGenerationService::COMPLETE_WAIT_STEP_SECONDS` | src/Domain/AI/Services/ImageGeneration/AIImageGenerationService.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageGenerationService::completeImageCall()` | src/Domain/AI/Services/ImageGeneration/AIImageGenerationService.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIImageGenerationService::startImageCall()` | src/Domain/AI/Services/ImageGeneration/AIImageGenerationService.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `AIImageGenerationService::waitForSettledImageCalls()` | src/Domain/AI/Services/ImageGeneration/AIImageGenerationService.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `OpenAIImageGenerationProviderAdapter::ADVANCE_SELECT_TIMEOUT_SECONDS` | src/Domain/AI/Services/ImageGeneration/OpenAIImageGenerationProviderAdapter.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, over `git diff v4.2.0..HEAD` (ffa39a2), `## Unreleased`, the skill,
`references/image-generation.md` and the README.

- **Code against docs (checked):** `startImageCall()` runs `prepareImageCall()` (offer, capabilities, size and quality,
  eligibility and budget gates with the estimate; a refusal throws before anything is sent) and then the adapter's
  `startGenerateImages()` / `startEditImages()`; an exact background removal or an upscale runs synchronously at its
  start. `waitForSettledImageCalls()` advances each adapter of the unsettled calls once per round until one call settled,
  none is left or the time passed, and returns every settled call (also those settled before); the caller removes them
  from its set. `completeImageCall()` waits in steps of `COMPLETE_WAIT_STEP_SECONDS`, fails a call older than
  `COMPLETE_MAX_WAIT_SECONDS`, throws the provider's failure (nothing booked), books once (`isCompleted`; a second
  completion returns the same result). The adapter defaults call `generateImages()` / `editImages()` and settle at once;
  the OpenAI adapter sends on its own client over one `CurlMultiHandler` (`select_timeout`
  `ADVANCE_SELECT_TIMEOUT_SECONDS`) with the same host and timeouts, and settles from the promise callbacks with the
  texts of the synchronous call. `runImageCall()` keeps its signature and order. `vendor/bin/phpunit`: 203 tests OK
  (incl. `AIImageGenerationConcurrentCallsTest`).
- **Code finding for the maintainer (not a knowledge gap):** `completeImageCall()` sets `isRerender` for every enhance /
  background removal, also for an exact removal or a true upscale, which `runImageCall()` leaves unmarked; unreachable
  with the shipped catalog (no row declares `backgroundRemoval: exact` or `upscale`).
- **Fixed in this pass:** SKILL.md named none of the new methods (only the reference did): a paragraph with the start /
  wait / complete example; the description routes "many calls at once" / "many in parallel" (1,024 characters, at the
  limit, by shortening wording elsewhere). The reference's "Providers" names the optional overrides for an adapter of
  its own and the second Guzzle client of the OpenAI adapter (same allowlisted fixed host). README › "Image generation"
  names the three calls. CHANGELOG says "No breaking change" explicitly.
- **ddd-standards:** no token, secret, setting or env variable added; the new HTTP client goes to the configured
  provider host, covered by the existing `config/untrusted-sinks-allowlist.php` entry of the adapter file.
- Version fields of the release: `composer.json` `version`, SKILL.md `metadata.version`.
- Skills new or updated, their `description` triggers: `ddd-module-ai-specialist` (body paragraph and example; the
  description now names "many calls at once" and "generating or editing images (many in parallel)"). No new skill.
- References and READMEs updated: `references/image-generation.md` (Providers), README.md, CHANGELOG.md.
- Stale knowledge removed: none found; "Its Guzzle client" (singular) in the reference corrected to both clients.

## Trigger questions

| Question | Skill picked |
|---|---|
| "I need to generate many pictures at once for one job: how do I avoid waiting for each image call in turn?" | `ddd-module-ai-specialist` ("Many pictures at once in one process" → `startImageCall()`, `waitForSettledImageCalls()`, `completeImageCall()`; `references/image-generation.md` › "Several calls at once") |
| "Can a worker run several image calls in parallel in one process, and what must my own provider adapter implement for that?" | `ddd-module-ai-specialist` (`references/image-generation.md` › "Providers": `startGenerateImages()`, `startEditImages()`, `advanceProviderCalls()`; the defaults run synchronously) |
