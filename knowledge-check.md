# Knowledge check 4.4.0

Version: 4.4.0
Since: v4.3.0

## Changelog entries

- **No step needed, no breaking change.** No new setting, right, console option or schema step; floors unchanged. — CHANGELOG › Unreleased › "Host / operator" (adoption steps)
- **Ships with the package:** the prompt `AI.Search.Rerank` (`config/app/AI/Prompts/AI/Search/Rerank.md`; an application's own file at that path still overrides it) and the usage scope `AI.SEARCH.RERANK.RELEVANCE` of the rerank's costs. The rerank calls gpt-oss-120b over OpenRouter and is never capped by an AI budget; a host usage gate that refuses the call leaves the input order. — skill `ddd-module-ai-specialist` › "Passage rerank (search precision)"; README › "Passage rerank"
- Update together with mgamadeus/ddd-agents (its conversation search reranks through this service and no longer ships the prompt file). — mgamadeus/ddd-agents CHANGELOG (refactor(search)) and its `ddd-module-agents-context-specialist` › `references/recall-and-search.md`
- **feat(rerank): a generic passage rerank.** `AIPassageRerankService::rerankPassageIndices(string $query, array $passageTexts, ?Account $budgetAccount = null, ?Entity $billingEntity = null): array` returns the indices of the passages relevant to a query, best-first, through the new Argus op `ArgusPassageRerank` (gpt-oss-120b, reasoning effort `low`, fastest provider, not capped by the AI budget). At most `MAX_RERANK_CANDIDATES` (40) passages of `RERANK_PASSAGE_CHARACTERS` (400) characters are sent; a parseable verdict is honoured exactly (drops included), a failed call keeps the input order, a verdict is cached for `RERANK_VERDICT_CACHE_TTL_SECONDS` (600). The prompt `AI.Search.Rerank` (`config/app/AI/Prompts/AI/Search/Rerank.md`) and the usage scope `AI.SEARCH.RERANK.RELEVANCE` now ship with this package (`ArgusPassageRerank::AI_PROMPT_NAME`, `AI_USAGE_SCOPE`); mgamadeus/ddd-agents moves its conversation-search rerank onto it and no longer ships the prompt file. No breaking change. Host steps: none (an application's own `config/app/AI/Prompts/AI/Search/Rerank.md` still overrides the prompt). — skill `ddd-module-ai-specialist` › "Passage rerank (search precision)"; README › "Passage rerank". — skill `ddd-module-ai-specialist` › "Passage rerank (search precision)"; README › "Passage rerank"

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AIPassageRerankService` | src/Domain/AI/Services/Texts/Rerank/AIPassageRerankService.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |
| `ArgusPassageRerank` | src/Domain/AI/Repo/Argus/Texts/Rerank/ArgusPassageRerank.php | .claude/skills/ddd-module-ai-specialist/SKILL.md |

## Knowledge pass (a fresh session, not the one that built the change)

Checked by a session that did not build the change, over `git diff v4.3.0..HEAD` (3f9a95b), `## Unreleased`, the skill,
README and AGENTS.md.

- **Code against docs (checked):** `rerankPassageIndices()` sends the first `MAX_RERANK_CANDIDATES` passages, each cut to
  `RERANK_PASSAGE_CHARACTERS` (multibyte-safe), returns without a call for 0 or 1 passage, honours a parseable verdict
  exactly (drops, empty verdict, out-of-range and repeated indices ignored), returns the sent indices in input order on
  a thrown or unparseable call and caches only a verdict (`RERANK_VERDICT_CACHE_KEY_PREFIX` + sha256 of the trimmed
  query and the sent texts, `RERANK_VERDICT_CACHE_TTL_SECONDS`). `ArgusPassageRerank` carries gpt-oss-120b, effort
  `low`, temperature 0, speed routing, `enforceBudget: false`, prompt `AI_PROMPT_NAME`, scope `AI_USAGE_SCOPE`; labels
  `c<index>`, strips a code fence, a fused label becomes one out-of-range index. The service lies in the module's public
  `DDD\Domain\AI\Services\` namespace (fetchable with `getService()`). Matches the skill section, the README and the
  changelog.
- **Code finding:** none blocking. A verdict served from the cache books no usage (intended: no call). The verdict cache
  key is not scoped by account or database scope; it holds only indices derived from the query and the texts
  themselves, so nothing leaks between tenants.
- **ddd-standards:** no token, secret, env variable or own setting added; the HTTP call goes through the existing Argus
  OpenRouter op path; the cache goes through Core's `Cache`.
- **Code rules:** no `private` / `final`, `declare(strict_types=1)` in every new file.
- Skills new or updated, their `description` triggers: `ddd-module-ai-specialist` — body section "Passage rerank
  (search precision)"; the description names "passage rerank (AIPassageRerankService)" and the trigger "reranking
  search hits" (1,022 characters, under the limit, no space-hash, quoted). No new skill.
- References and READMEs updated: README.md › "Passage rerank", AGENTS.md (source tree), CHANGELOG.md (Host / operator
  part added in this pass).
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): none in this package;
  mgamadeus/ddd-agents removed its copy of the prompt file and points its search reference at this service.
- Version fields of the release: `composer.json` `version`, SKILL.md `metadata.version`.
- Tests: `vendor/bin/phpunit` 213 tests, the new `AIPassageRerankServiceTest` (8) green. One failure outside this change:
  `AIImageGenerationConcurrentCallsTest::testTwelveStartedCallsRunAtOnceAndEachCostIsBookedOnce` measured at most 4
  overlapping requests (expects 10) on a machine under load average 24; it measures the built-in PHP server's
  workers, not the package code.

## Trigger questions

| Question | Skill picked |
|---|---|
| "My search returns a scatter of loosely related hits after the vector search: how do I let a model keep only the relevant ones, best-first?" | `ddd-module-ai-specialist` ("passage rerank", "reranking search hits" → "Passage rerank (search precision)": `AIPassageRerankService::rerankPassageIndices()`) |
| "Which model and prompt does the rerank use, is it capped by the account's AI budget, and how do I change its prompt in my application?" | `ddd-module-ai-specialist` (`ArgusPassageRerank`: gpt-oss-120b effort low, `enforceBudget: false`, prompt `AI.Search.Rerank` overridden by the app's own `config/app/AI/Prompts/AI/Search/Rerank.md`) |
