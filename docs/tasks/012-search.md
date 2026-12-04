# Task 012: Search

- **Branch:** `task/012-search`, in `.worktrees/012-search`.
- **Depends on:** task 011 (merged).
- **Build plan step:** 2.6. Expand it in `docs/BUILD_PLAN.md` first.

## Why

"What do you want" starts with typing it. Arabic search must forgive the ways people spell (`شقه`, `شقة`), typos, and short words, and must stay switchable to Meilisearch by configuration (invariant 6, DECISIONS 5).

## 1. The engine

- Add **Laravel Scout** (named in `CLAUDE.md`). Write a Scout engine **`pgtrgm`** (`App\Support\Search\TrigramEngine`) over the existing `search_text` columns: `strict_word_similarity` at `config('awez.search.similarity_threshold')`, ranked by similarity, then the model's own default order. Scout's `where`/`whereIn` and a query callback for our filters, cursor pagination preserved.
- **The owner's decisions (DECISIONS 39):**
    - words under three letters are dropped from `search_text` (when it is built) and from the search term; a term with nothing left answers an empty result with a hint, not everything;
    - a migration raises the cost of the trigram operator's function (`ALTER FUNCTION … COST 100`) so the planner uses the GIN index; we self-host PostgreSQL. `down()` restores the cost.
- Refill `search_text` for existing rows after the short-word change (a command, idempotent, `chunkById`).
- Models: `Property`, `Provider` (with its trades' names), `Place` (with its category's name and its items' names), `UsedItem`, `ServiceRequest` (open ones; used by task 013), `GuideEntry`, `NewsItem`.
- Configuration chooses the engine (`SCOUT_DRIVER=pgtrgm`); a test runs a search through Scout's `collection` driver too, to prove no code depends on our engine.

## 2. Endpoints

- `q` on each list endpoint (`properties`, `providers`, `places`, `used-items`), combined with their filters and sorts (`relevance` added as a sort, the default when `q` is set).
- `GET /api/v1/search?q=`: one call for the home screen: the top 5 of each area, plus matching **trades, place categories and districts** ("سباك" should first offer the trade سباك), each group with its total count.
- `GET /api/v1/search/suggest?q=` (as the resident types, two letters and up): names of trades, categories, districts and the most searched terms, from the cache, under 50 ms.
- Results never include unpublished content.

## 3. What people could not find

- A table `search_terms` (normalized term, area, `results_count`, `searched_on` date, `count`), upserted per day, **no user id, no IP** (record the privacy choice). A scheduled job keeps 180 days.
- An admin page **اللي الناس دورت عليه** (super admins and data entry): top terms, and **terms with no results** first, by week. This tells the owner which craftsmen and places to add next.

## 4. Measurements in the report

- With the demo city plus 20,000 generated properties and 5,000 places (in a transaction, rolled back, or a separate database): the `EXPLAIN ANALYZE` of a search with a filter and with `near`, before and after the cost migration, and the time of `/search` and `/search/suggest` (median of 20 calls).
- A table of 20 real Arabic queries (typos, ة/ه, ى/ي, hamza forms, Egyptian spellings like `سباك`/`سباكه`/`سباكة`, `صيدليه`, `بيتزا`, `شقه ايجار`, `ثلاجه`) with what came first. Fix what is wrong, or record why not.

## Acceptance

- `sail composer check` green; the migration verified on `testing` (up, down, up).
- The measurements and the query table in the report.
