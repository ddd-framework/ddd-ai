# Knowledge check 4.2.0

Version: 4.2.0
Since: v4.1.0

## Changelog entries

- **feat: price per quality of an image model offer** (`AIImageModelOffer::findPricesPerQuality()`, an `AIImageQualityPrices` set in the order of the model's qualities, each the estimate of one 1024 × 1024 image), so a model list can name every quality's price instead of the default quality's only. — skill
  `ddd-module-ai-specialist` › "Image Generation" (one sentence) and `references/image-generation.md` › estimate
  section ("The price list a caller shows BEFORE it picks a quality").
- **feat: cost per image of an image call** (`AIImageGenerationResult::getCostsPerImage()`: the booked cost divided by the images delivered). Host steps: none. — skill `ddd-module-ai-specialist` › "Image Generation" and `references/image-generation.md` ›
  `AIImageGenerationResult`.

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIImageGenerationResult::getCostsPerImage()` | src/Domain/AI/Entities/ImageGeneration/AIImageGenerationResult.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |
| `AIImageModelOffer::findPricesPerQuality()` | src/Domain/AI/Entities/ImageGeneration/AIImageModelOffer.php | .claude/skills/ddd-module-ai-specialist/references/image-generation.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, over `git diff v4.1.0..HEAD`, `## Unreleased`, the skill and
`references/image-generation.md`.

- **Code against docs (checked):** `AIImageModelOffer::findPricesPerQuality()` returns an empty `AIImageQualityPrices`
  without an `AIImageModelSetting`; it walks the capabilities' `qualities` in order (none: one entry under
  `defaultQuality`, else `standard`, priced without a quality: the highest per-quality price, else the flat price) and asks
  `AIImageModelSetting::findEstimatedCostsPerImageInUSD()` per quality, which gives a quality without its own price
  the highest price, like the budget gate; a quality without any price is left out. `AIImageQualityPrice` /
  `AIImageQualityPrices` existed in 4.1.0 (no new class). `AIImageGenerationResult::getCostsPerImage()` divides
  `costs` by the count of `images`; null without costs or without images; the currency is kept (`USD` when unset).
  Changelog, reference and code agree. `vendor/bin/phpunit`: 199 tests OK (incl. `ImageModelCatalogAndCostsTest`).
- **Fixed in this pass:** SKILL.md › "Image Generation" named neither figure, so a cost question reached the reference
  only through the description's "estimating AI costs"; one sentence now names both methods.
- **ddd-standards:** no token, secret, setting or env variable added.
- Version fields of the release: `composer.json` `version`, SKILL.md `metadata.version`.
- Skills new or updated, their `description` triggers: `ddd-module-ai-specialist` (body sentence; the description
  already routes "image generation", "estimating AI costs", "generating or editing images"; unchanged, 1,014
  characters). No new skill.
- References and READMEs updated: `references/image-generation.md` (`getCostsPerImage()`, price list per quality),
  CHANGELOG.md. README needs no change (it names no per-image cost figures).
- Stale knowledge removed: none found; the reference's estimate rule ("an unknown quality takes the highest") still
  holds and is what `findPricesPerQuality()` reuses.

## Trigger questions

| Question | Skill picked |
|---|---|
| "What does an image cost per quality (low, medium, high) for the offered image models, before the user picks one?" | `ddd-module-ai-specialist` ("Image Generation" → `AIImageModelOffer::findPricesPerQuality()`, `references/image-generation.md`) |
| "A call generated 3 images for one booked cost: how do I show the cost of each image?" | `ddd-module-ai-specialist` (`AIImageGenerationResult::getCostsPerImage()`, `references/image-generation.md` › `AIImageGenerationResult`) |
