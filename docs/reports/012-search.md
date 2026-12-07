# Report 012: Search

- PR: #21 (https://github.com/AbdulrahmanMasoud/awez-eh/pull/21). CI: green on fa03056 (run 47726446981); see the PR for the report commit.
- Branch: task/012-search. Commit: fa03056 (the last before this report).

**Read first: one thing was built differently from the brief** (decision 1 below). The brief's way of comparing was built, tested and measured first. On the brief's own scale it took 5 to 12 seconds for one search. The engine now compares what was typed with a table of known words. The same searches take under a second, and they match the same things. Nothing was stopped: the brief named no package beyond Scout, which `CLAUDE.md` names.

## What changed

**For a resident**

- **Typing finds things, however it is spelled.** `شقه` finds `شقة`, `ايجار` finds `للإيجار`, `كشرى` finds `كشري`, `تلاجة` finds `ثلاجة`, and a typo (`بيتذا`, `صيدلة`, `ايجرا`) still finds. English names work too (`plumber`).
- **Every list takes `q`**: properties, craftsmen, places and used items, together with every filter and sort they already had. The best match comes first unless another sort is asked (`relevance` is the new sort, the default with `q`). Pages work as before.
- **One search for the home screen**, `GET /api/v1/search?q=`: first the trades, categories of places and districts the words name ("سباك" first offers the trade), then the best 5 properties, craftsmen, places and used items, each group with how many there are in all.
- **Suggestions while typing**, `GET /api/v1/search/suggest?q=`, from two letters: names of trades, categories and districts, then terms people search often.
- **A craftsman is found by the trade** ("سباك" finds every plumber, whatever the bio says), and **a place by its category and by what it sells** ("بيتزا" finds the pastry shop that has pizza on its menu).
- **Short words no longer match everything** (the owner's decision, DECISIONS 39): `منزل` used to find every text with `من` in it. A search of short words alone (`في`) answers an empty list and a hint, "اكتب كلمة من ٣ حروف أو أكتر.", never the whole list.
- Only published content is found, in every endpoint, and nothing in a search answer leads to an owner's number, account or email.

**For the owner and the team**

- **اللي الناس دورت عليه**, a new page in the panel under النشاط, for super admins and data entry: what residents searched for each week, the terms that found nothing first. It says which craftsmen and places to add next. It says nothing of who searched.
- What people search is kept 180 days, then deleted by a daily job.
- Search stays in PostgreSQL: nothing new to run. It goes through Laravel Scout, so moving to Meilisearch later is configuration and an import.

**For the code**

- `laravel/scout` 11.11 with our engine `pgtrgm` (`TrigramEngine`); one door to search, `TextSearch`; a term is always a `SearchTerm`; a searchable model uses `SearchableText` and says which rows may be found (`LimitsSearch`).
- A new domain, `Search`: the search of everything, suggestions, what was searched, the refill of the search texts.
- Two tables: `search_terms` (what people searched) and `search_words` (the words search knows).

## Decisions for the owner

Each is recorded in `DECISIONS.md` (step 2.6) and marked **Review** there.

1. **The engine compares what was typed with a table of known words, not with every row's text** (DECISIONS 141).
    - Done: the brief's way (`strict_word_similarity` and `%>>` against each row's `search_text`) was built first and passed every test. Measured on 20,000 properties, 5,000 places, 5,000 craftsmen and 10,000 used items, one `GET /search` took **5.1 s for "شقه ايجار" and 11.9 s for "بيتزا"**; a list of properties with `q` took 1.0 to 1.6 s (and 6 s before a first speed-up). The cause is how pg_trgm works: it compares a word with a text in time that grows with the text, and its index cannot narrow a short word, so nearly every row is compared.
    - Now: every distinct word of every search text is kept in `search_words`. A typed word is compared with those few thousand words (same measure, same 0.25), and rows are found by the words they hold, through the trigram index. The same searches take **0.6 s and 0.27 s**.
    - What a resident loses: one rare case. The old way could match `ابوعلي` against `ابو علي` read as one; the new way compares word with word.
    - The other ways: (a) the brief's way as built: fine up to a few thousand rows a table, seconds beyond; it is in this branch's history (commit `d4d8240`). (b) Meilisearch now: about a day, and one more service to run.
2. **The cost migration is kept, though the engine no longer needs it** (DECISIONS 142). It is the owner's decision and it does what it was taken for (below: six of nine searches read the whole table before it, none after, with the brief's way). The engine's searches plan the same with or without it. Dropping it is deleting one file.
3. **Words far apart in length must be half alike** (DECISIONS 141). At 0.25 "بيتزا" found `بيع` and `بيت`, so pizza found every house for sale (14,799 properties on the scaled data). Now two words whose lengths differ by two letters or more match only at 0.5. Typos of one letter are found as before. The other way: leave it, and totals of long words are full of short look-alikes.
4. **Several words: the rows that match the most of them** (DECISIONS 140). "شقه ايجار" finds apartments for rent only; "شقه فاخره" still finds apartments. The other ways: all words must match (one unknown word empties the result), or any word (a second word widens the result).
5. **The article is taken off words, stored and typed** (DECISIONS 143): `للإيجار` is `ايجار`, `الشقة` is `شقه`. Without it a typo of `ايجار` did not find `للإيجار`. A `و` joined to a word is not cut, so `وسباكة` is found by `سباكة` and not by `سباك` (OPEN_QUESTIONS 21). Punctuation is dropped and each word is stored once.
6. **A list with `q` pages through the best 500 matches** (DECISIONS 140). The other way: no cap; a search of a very common word then carries thousands of ids between the two queries.
7. **Suggested terms**: a term is offered only once it was counted 3 times in 30 days (a searcher counts once a day), and only if it found something (DECISIONS 144). Since the second review, every word of it must also be a word some content holds; the cost is that a popular term with a word no listing uses is not offered, and the words of unpublished drafts still count as known (see the second review). The other way: offer everything searched; one person's search of a name would then be shown to everyone.
8. **A search is counted once a day per searcher** (an account, or a guest's address), so the page shows how many people looked for a thing. The searcher is never stored: it names a cache key for a day, hashed with the app's key. **A term with seven digits or more in a row is not stored at all**: it may be a phone number (DECISIONS 145).
9. **The page sits under النشاط**, behind `View:SearchedTerms` (super admins and data entry, as the brief says). The approved design lists no such page; it could sit under النظام instead: one line.
10. **Requests, guide entries and news are searchable but not yet in `GET /search`** (DECISIONS 144): they have no public endpoint to show them. Requests join in task 013.
11. **The threshold stays 0.25**, as decided. It still lets `بيع` find `بيت` (one letter apart, 0.33). Raising it to 0.3 loses the swapped-letter typo (0.27). OPEN_QUESTIONS 20.

## The owner's steps

On production, when this is deployed:

1. `php artisan migrate --force`. It creates the two tables, prices the two pg_trgm functions (the database user must own the `pg_trgm` extension, as on our own PostgreSQL), and refills `search_text` for every row. The refill took 2 minutes 20 seconds for 57,000 rows here; production has far fewer.
2. `php artisan db:seed --class=ReferenceDataSeeder --force`, so data entry receives `View:SearchedTerms`.
3. The scheduler must be running: a daily job deletes old search terms, and a weekly command (`awez:refill-search-text`, Sunday 04:15 UTC) puts the search texts and the known words right.
4. `SCOUT_DRIVER=pgtrgm` is the default; nothing to set. The database must have a UTF-8 character type, not `C` (pg_trgm reads no Arabic letters under `C`); ours is `en_US.utf8`.
5. After the deploy: `GET /api/v1/search?q=سباك` answers the trade and the plumbers.

## Verification

### Tests

- `sail composer check`: green. Pint, Rector and Larastan (max, no baseline, no ignores) pass. Pest passes 2,624 tests with 13,637 assertions. `main` had 2,394; this task adds 230.
- Tests added: 230 (in `tests/Feature/Search`, `tests/Feature/Admin/SearchedTermsPageTest.php`, `tests/Unit/Support/Text`, `tests/Unit/Support/Search`, `tests/Unit/Domains/Search`, `tests/Arch`).
    - **The engine** (`TrigramEngineTest`): spelling forms and typos; short words; an empty term finds nothing; ranking; the most-words rule; totals; Scout's `where`, `whereIn`, `whereNotIn`, query callback, `orderBy`, `paginate`, `get`, `first`, `cursor`; the threshold from configuration, set for the search alone; and, for each of the seven models, that rows not open to search are never found and that `LimitsSearch` and `shouldBeSearchable()` agree row by row.
    - **The lists** (`ListSearchTest`): `q` with every filter and every sort of each of the four lists; `relevance` by default; cursor pages without a repeated or a lost row in three sorts; the hint; validation; a filter narrows the search itself, not its first hits; **all four lists and `/search` again through Scout's `collection` engine**.
    - **Privacy and moderation** (`SearchPrivacyTest`): 27 answers (each list in every sort, `/search`, `/search/suggest`), as a guest and signed in, are searched for the owner's number in five written forms and with any separators, the account id and the email; the same for a brokered property with its agreement's owner name; no unpublished row in any of them for five statuses, even for its owner; a row that is sold stops being found at once.
    - **What was searched** (`SearchedTermsTest`): one row per term, area and UTC day; once a day per searcher; the table's columns are exactly the eight expected; nothing of the account, the address or the number in the table or in the cache keys; number-like terms are not kept; counting never fails a search; the 180-day cleanup and its schedule.
    - **The words table** (`SearchVocabularyTest`), the texts' sources (`SearchTextSourcesTest`: trades, categories, items, renames, the refill and its command), `/search`, suggestions, the admin page per role, and the plans (`TrigramIndexTest`).
- **Existing tests touched, and why:**
    - `tests/Feature/Support/Text/SearchTextTest.php`: three expected texts. `search_text` no longer holds the article or words under three letters (`'صيدليه الشفاء'` is now `'صيدليه شفاء'`, `'… مفتوحه 24 ساعه'` is `'… مفتوحه ساعه'`).
    - `tests/Feature/Database/SearchTextColumnsTest.php`: three expected texts, for the same reason (the two-letter word `من`, the comma and the number `15` are gone, the article is off). The place's row now names its category, whose names are part of the text.
    - `tests/Feature/Admin/PanelAccessTest.php`: "hides the groups that have nothing yet" checked that a super admin sees no النشاط group. The group now has one page, so the test checks it for a moderator, who cannot open it; the navigation of each role lists the new page for the two roles that see it.
    - `tests/Feature/Places/PlaceLifecycleTest.php`: one expectation: an edited place's search text is checked for `جديد`, not `الجديد`, since the article is off.
    - `database/factories/ProviderFactory.php` (not a test, used by them): `withTrade()` now leaves the search text as `SetProviderTrades` does.
    - No other existing test changed.

### Migrations

On `testing`:

- `migrate:fresh --seed`: the four migrations run (the refill finds no rows yet; the seeders then write their texts and words by the same rule: 511 known words, craftsmen found by "سباك").
- `migrate:rollback --step=4`: the function's cost is 1 again, and `search_terms` and `search_words` are gone.
- `migrate`: the cost is 100, and the refill learned the 511 words again from the rows, in 0.4 seconds. So a rollback followed by a migrate leaves search working.
- `sail composer docs` (Scribe) reports no error; `GET /search` and `GET /search/suggest` are in the docs under "Search", and `q` with the sort `relevance` on the four lists.

### The trigram index is used, per searched table

The scaled data: the demo city's published rows copied by the database to 20,030 properties, 5,040 places, 5,040 craftsmen, 10,060 used items, 5,020 requests, 10,006 guide entries and 2,005 news items, each copy with a pin of its own and one word of its own, in the worktree's own database, then deleted. `EXPLAIN (ANALYZE)` of the query the engine itself sends, with no planner setting changed (the lines that name the table and the indexes):

```
-- properties: "شقه ايجار" with purpose=rent
-> Bitmap Heap Scan on properties (actual rows=5224.00 loops=1)
Recheck Cond: (((purpose)::text = 'rent'::text) AND (search_text ~ '(^| )(ايجار|شقه|شقق)( |$)'::text))
Rows Removed by Filter: 3
-> BitmapAnd (actual rows=0.00 loops=1)
-> Bitmap Index Scan on properties_purpose_type_index (actual rows=5227.00 loops=1)
Index Cond: ((purpose)::text = 'rent'::text)
-> Bitmap Index Scan on properties_search_text_trgm_index (actual rows=6099.00 loops=1)
Index Cond: (search_text ~ '(^| )(ايجار|شقه|شقق)( |$)'::text)
Rows Removed by Filter: 2
Execution Time: 168.763 ms

-- properties: "شقه" near (2 km)
-> Bitmap Heap Scan on properties (actual rows=611.00 loops=1)
Recheck Cond: (search_text ~ '(^| )(شقه|شقق)( |$)'::text)
Rows Removed by Filter: 436
-> BitmapAnd (actual rows=0.00 loops=1)
-> Bitmap Index Scan on properties_search_text_trgm_index (actual rows=3485.00 loops=1)
Index Cond: (search_text ~ '(^| )(شقه|شقق)( |$)'::text)
-> Bitmap Index Scan on properties_location_spatialindex (actual rows=6154.00 loops=1)
Index Cond: (location && _st_expand('<point>'::geography, '2000'::double precision))
Rows Removed by Filter: 1
Execution Time: 36.433 ms

-- places: "صيدليه" near (2 km)
-> Bitmap Heap Scan on places (actual rows=95.00 loops=1)
Recheck Cond: (search_text ~ '(^| )(صيدليه|صيدليات)( |$)'::text)
Rows Removed by Filter: 77
-> BitmapAnd (actual rows=0.00 loops=1)
-> Bitmap Index Scan on places_search_text_trgm_index (actual rows=609.00 loops=1)
Index Cond: (search_text ~ '(^| )(صيدليه|صيدليات)( |$)'::text)
-> Bitmap Index Scan on places_location_spatialindex (actual rows=1496.00 loops=1)
Index Cond: (location && _st_expand('<point>'::geography, '2000'::double precision))
Execution Time: 7.340 ms

-- places: "مشويات" with delivers=true
-> Bitmap Heap Scan on places (actual rows=305.00 loops=1)
Recheck Cond: ((search_text ~ '(^| )(مشويات|مشويه)( |$)'::text) AND delivers)
Rows Removed by Filter: 2
-> BitmapAnd (actual rows=0.00 loops=1)
-> Bitmap Index Scan on places_search_text_trgm_index (actual rows=307.00 loops=1)
Index Cond: (search_text ~ '(^| )(مشويات|مشويه)( |$)'::text)
-> Bitmap Index Scan on places_delivers_index (actual rows=2901.00 loops=1)
Index Cond: (delivers = true)
Rows Removed by Filter: 1
Execution Time: 9.606 ms

-- providers: "سيراميك"
-> Bitmap Heap Scan on providers (actual rows=316.00 loops=1)
Recheck Cond: (search_text ~ '(^| )(سيراميك)( |$)'::text)
Rows Removed by Filter: 2
-> Bitmap Index Scan on providers_search_text_trgm_index (actual rows=318.00 loops=1)
Index Cond: (search_text ~ '(^| )(سيراميك)( |$)'::text)
Execution Time: 9.090 ms

-- used_items: "ثلاجه"
-> Bitmap Heap Scan on used_items (actual rows=209.00 loops=1)
Recheck Cond: (search_text ~ '(^| )(تلاجه)( |$)'::text)
-> Bitmap Index Scan on used_items_search_text_trgm_index (actual rows=209.00 loops=1)
Index Cond: (search_text ~ '(^| )(تلاجه)( |$)'::text)
Execution Time: 6.438 ms

-- requests: "غساله"
-> Bitmap Heap Scan on requests (actual rows=251.00 loops=1)
Recheck Cond: (search_text ~ '(^| )(غساله|غسالات)( |$)'::text)
-> Bitmap Index Scan on requests_search_text_trgm_index (actual rows=251.00 loops=1)
Index Cond: (search_text ~ '(^| )(غساله|غسالات)( |$)'::text)
Rows Removed by Filter: 1
Execution Time: 9.529 ms

-- guide_entries: "مستوصف"
-> Bitmap Heap Scan on guide_entries (actual rows=40.00 loops=1)
Recheck Cond: (search_text ~ '(^| )(مستوصف|مستعمل|مستعمله)( |$)'::text)
-> Bitmap Index Scan on guide_entries_search_text_trgm_index (actual rows=40.00 loops=1)
Index Cond: (search_text ~ '(^| )(مستوصف|مستعمل|مستعمله)( |$)'::text)
Rows Removed by Filter: 2
Execution Time: 1.688 ms

-- news_items: "تطعيم"
-> Bitmap Heap Scan on news_items (actual rows=40.00 loops=1)
Recheck Cond: (search_text ~ '(^| )(تطعيم)( |$)'::text)
-> Bitmap Index Scan on news_items_search_text_trgm_index (actual rows=40.00 loops=1)
Index Cond: (search_text ~ '(^| )(تطعيم)( |$)'::text)
Execution Time: 1.390 ms
```

- Every search reads its table through `<table>_search_text_trgm_index`, combined with the purpose, the delivery or the location index when a filter is sent.
- When a term matches a large share of a table (a third of the guide entries, say), the planner reads the table instead, which is faster then: the pattern is cheap to check.
- `TrigramIndexTest` checks the same plan for each of the seven tables with 4,000 rows, in every CI run.
- Rows just written wait in a GIN index's pending list until autovacuum files them, and the planner then prefers reading the table. The measurements were taken after `VACUUM ANALYZE`, as a table at rest.

### Before and after the cost migration

With the engine as it is now, the nine plans above are the same before and after (the engine does not use the priced operators), within 1 to 25 ms of each other.

With the brief's way of comparing, which the migration was decided for, on the same data:

| Search | Before (cost 1) | After (cost 100) |
| --- | --- | --- |
| properties, "شقه ايجار", `purpose=rent` | whole table, 1,307 ms | index, 1,410 ms |
| properties, "شقه", near 2 km | index, 657 ms | index, 661 ms |
| places, "صيدليه", near 2 km | index, 24 ms | index, 28 ms |
| places, "بيتزا", `delivers=true` | whole table, 205 ms | index, 16 ms |
| craftsmen, "صيانه" | whole table, 723 ms | index, 344 ms |
| used items, "ثلاجه" | index, 76 ms | index, 78 ms |
| requests, "غساله" | whole table, 282 ms | index, 6 ms |
| guide entries, "اسعاف" | whole table, 61 ms | index, 7 ms |
| news, "سوق" | whole table, 190 ms | index, 139 ms |

So the owner's decision works as measured in DECISIONS 39: the planner uses the index once the operator is priced. It could not make the first two searches fast: those compare thousands of rows whichever way they are read.

### Times (median of 20 calls)

On the worktree's stack: PostgreSQL's amd64 image, emulated on an Apple Silicon Mac, which is several times slower than a server. `GET /properties` without `q` takes about 185 ms here, and a cached answer 30 ms, so most of a small number below is the request itself.

| Call | Demo city (201 rows) | Scaled data (57,000 rows) | Range on the scaled data |
| --- | --- | --- | --- |
| `GET /services/options` (cached, for comparison) | 30 | 29 | 27 to 93 |
| `GET /search?q=سباك` | 265 | 265 | 256 to 325 |
| `GET /search?q=صيدليه` | 267 | 295 | 285 to 367 |
| `GET /search?q=ثلاجه` | 248 | 259 | 251 to 342 |
| `GET /search?q=بيتزا` | 259 | 266 | 258 to 330 |
| `GET /search?q=شقه ايجار` | 282 | 594 | 582 to 674 |
| `GET /search/suggest?q=سب` | 30 | 35 | 29 to 67 |
| `GET /search/suggest?q=صيدل` | 29 | 30 | 29 to 32 |
| `GET /search/suggest?q=الحي` | 29 | 31 | 29 to 36 |
| `GET /properties?q=شقه ايجار&purpose=rent` | 222 | 409 | 403 to 486 |
| `GET /properties?q=شقه&lat=30.3705&lng=30.5085&radius_m=2000` | 315 | 404 | 397 to 502 |
| `GET /places?q=صيدليه&lat=30.3705&lng=30.5085&radius_m=2000` | 324 | 350 | 341 to 430 |
| `GET /used-items?q=ثلاجه` | 213 | 237 | 232 to 373 |

The same calls with the brief's way of comparing, on the scaled data: `/search` 300 ms (سباك), 1,100 (صيدليه), 426 (ثلاجه), 11,868 (بيتزا) and 5,138 (شقه ايجار); the four lists 1,646, 1,020, 359 and 302 ms. `/search/suggest` was the same: it reads the cache only (a test checks it runs no query once warm).

- `/search/suggest` answers in about 30 ms, under the brief's 50.
- The refill: 2 minutes 20 seconds for 57,201 rows when every row is rewritten (2.5 ms a row, one row at a time so each model applies its own rule), 20 seconds when nothing differs. On the demo city: under half a second.

### Twenty real queries, on the demo city

What came first in each group, and how many matched (`GET /api/v1/search`):

| # | Typed | Compared as | Names offered | Properties | Craftsmen | Places | Used items |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 1 | `سباك` | `سباك` | سباك | 0 | 5: الأسطى عمرو زكي | 0 | 0 |
| 2 | `سباكه` | `سباكه` | سباك | 0 | 5: الأسطى عمرو زكي | 0 | 0 |
| 3 | `سباكة` | `سباكه` | سباك | 0 | 5: الأسطى عمرو زكي | 0 | 0 |
| 4 | `السباك` | `سباك` | سباك | 0 | 5: الأسطى عمرو زكي | 0 | 0 |
| 5 | `كهربائى` | `كهربايي` | كهربائي | 10: محل للإيجار مساحة 150 متر موقع مميز | 2: الأسطى علي الشافعي | 3: المنزل الحديث | 0 |
| 6 | `كهربا` | `كهربا` | كهربائي | 10: محل للإيجار مساحة 150 متر موقع مميز | 2: الأسطى علي الشافعي | 3: المنزل الحديث | 0 |
| 7 | `صيدليه` | `صيدليه` | صيدليات | 0 | 0 | 4: صيدلية النور | 0 |
| 8 | `صيدلة` | `صيدله` | — | 0 | 0 | 4: صيدلية النور | 0 |
| 9 | `بيتزا` | `بيتزا` | بيتزا | 0 | 0 | 3: بيتزا نابولي | 0 |
| 10 | `بيتذا` | `بيتذا` | بيتزا | 0 | 0 | 3: بيتزا نابولي | 0 |
| 11 | `شقه ايجار` | `شقه ايجار` | — | 3: شقة للإيجار 3 غرف بالقرب من الخدمات | 6: الأسطى علي الشافعي | 0 | 0 |
| 12 | `شقة للإيجار` | `شقه ايجار` | — | 3: شقة للإيجار 3 غرف بالقرب من الخدمات | 6: الأسطى علي الشافعي | 0 | 0 |
| 13 | `إيجار شقه` | `ايجار شقه` | — | 3: شقة للإيجار 3 غرف بالقرب من الخدمات | 6: الأسطى علي الشافعي | 0 | 0 |
| 14 | `ثلاجه` | `ثلاجه` | — | 0 | 0 | 0 | 1: تلاجة شارب ١٤ قدم |
| 15 | `تلاجة` | `تلاجه` | — | 0 | 3: محمد حسن لصيانة الأجهزة | 0 | 1: تلاجة شارب ١٤ قدم |
| 16 | `غساله توشيبا` | `غساله توشيبا` | — | 0 | 3: محمد حسن لصيانة الأجهزة | 0 | 2: غسالة توشيبا ٧ كيلو |
| 17 | `موبيل` | `موبيل` | — | 0 | 0 | 2: تكنو فون | 0 |
| 18 | `كشرى` | `كشري` | — | 0 | 0 | 3: مطعم الأصيل | 0 |
| 19 | `أرض للبيع` | `ارض بيع` | — | 3: أرض للبيع مساحة 1800 متر بالمنطقة الصناعية | 3: محمد حسن لصيانة الأجهزة | 3: ماركت البركة | 24: موتوسيكل هوجن ٢٠٢٢ |
| 20 | `مطعم مشويات` | `مطعم مشويات` | مشويات، مطاعم | 0 | 0 | 2: مشويات أبو حسين | 0 |
| 21 | `منزل` | `منزل` | أدوات منزلية | 0 | 0 | 3: المنزل الحديث | 0 |
| 22 | `في` | `` | — | 0 | 0 | 0 | 0 |

What is right, and what is not:

- 1 to 4, 7, 9, 14 to 16, 18, 20: the spellings of one word find the same things, and the trade or the category is offered first.
- 8 (`صيدلة`): the pharmacies are found. The category صيدليات is not offered: the two words are two letters apart and under half alike (decision 3). Recorded, not changed: the rule that costs this also keeps "pizza" from offering every word that begins with بي.
- 10 (`بيتذا`): found by its nearest word, `بيتزا`.
- 5 and 6 (`كهربائى`, `كهربا`): the electricians and the trade come, and 10 properties whose descriptions mention the electricity meter (`الكهرباء`). Right by the rule; the app shows craftsmen and properties apart.
- 11 to 13 (`شقه ايجار` in three spellings): the 3 apartments for rent. Among craftsmen no one holds both words, so those who hold one (painters of `شقق`) are listed: the most-words rule, per kind. Recorded: asking every word of every kind would empty many honest searches.
- 17 (`موبيل`): the two phone shops, by `موبايل`. The category موبايلات is not offered (three letters apart).
- 19 (`أرض للبيع`): the 3 plots first. In the other kinds, where nothing holds both words, whatever mentions `بيع` is listed (24 used items say "للبيع"). The same rule as 11.
- 21 (`منزل`): `المنزل الحديث` and household goods. Before this step it matched every text with `من`.
- 22 (`في`): nothing, and the hint.

### Real run

On the worktree's stack (`http://localhost:8036`), after `migrate` and the refill:

```
GET /properties?q=شقه ايجار&purpose=rent -> 200, 3 rows, first: ['شقة للإيجار 3 غرف بالقرب من الخدمات', 'شقة للإيجار 4 غرف على شارع رئيسي', 'شقة للإيجار 3 غرف واجهة بحري'], meta.search: {'term': 'شقه ايجار', 'hint': None}
GET /properties?q=شقة&sort=price_asc -> 200, 4 rows, first: ['شقة للإيجار 3 غرف بالقرب من الخدمات', 'شقة للإيجار 3 غرف واجهة بحري', 'شقة للإيجار 4 غرف على شارع رئيسي'], meta.search: {'term': 'شقه', 'hint': None}
GET /providers?q=سباك&lat=30.3705&lng=30.5085 -> 200, 5 rows, first: ['الأسطى عمرو زكي', 'الأسطى سيد نصار', 'الأسطى رضا الشافعي'], meta.search: {'term': 'سباك', 'hint': None}
GET /places?q=صيدليه&open_now=true -> 200, 4 rows, first: ['صيدلية النور', 'صيدلية د. سارة', 'صيدلية الحياة'], meta.search: {'term': 'صيدليه', 'hint': None}
GET /places?q=بيتزا -> 200, 3 rows, first: ['بيتزا نابولي', 'فطاطري السلطان', 'بيتزا نابولي'], meta.search: {'term': 'بيتزا', 'hint': None}
GET /used-items?q=تلاجة&price_max=20000 -> 200, 1 rows, first: ['تلاجة شارب ١٤ قدم'], meta.search: {'term': 'تلاجه', 'hint': None}
GET /properties?q=في -> 200, 0 rows, first: [], meta.search: {'term': '', 'hint': 'اكتب كلمة من ٣ حروف أو أكتر.'}
GET /properties?sort=relevance -> 422 validation_failed ['q']
GET /search?q=سباك -> 200 {'term': 'سباك', 'hint': None, 'trades': 1, 'place_categories': 0, 'districts': 0, 'properties': 0, 'providers': 5, 'places': 0, 'used_items': 0} | first trade: سباك | first craftsman: الأسطى عمرو زكي
GET /search?q=في -> 200 hint: اكتب كلمة من ٣ حروف أو أكتر. | totals: 0
GET /search -> 422 validation_failed
GET /search/suggest?q=سب -> 200 [('trade', 'سباك'), ('term', 'سباك')]
GET /search/suggest?q=صيد -> 200 [('place_category', 'صيدليات'), ('term', 'صيدليه')]
GET /search/suggest?q=الصنا -> 200 [('district', 'المنطقة الصناعية')]
GET /search/suggest?q=pl -> 200 [('trade', 'سباك'), ('trade', 'محارة')]
GET /search/suggest?q=س -> 422 validation_failed
```

- Each list answered its `q` with a filter; the sort `relevance` without `q` and `/search` without `q` answered 422; short words answered the hint.
- `search_terms` after the run held one row per term and area for the day, with the count and the last result count, and nothing else (`\d search_terms`: `id`, `term`, `area`, `results_count`, `searched_on`, `count` and the two timestamps).
- `awez:refill-search-text` on the demo city: 201 rows, under a second; run again: 0 changed.
- The panel page per role is checked by test (200 for super admins and data entry, 403 for moderators and sales), not in a browser.

## What the review found

The author reviewed the diff against the brief and `CLAUDE.md`'s invariants. It is a self-review, not an independent one.

- **Found and fixed: the brief's design was too slow at the brief's own scale** (decision 1). Measured first, then changed, then measured again. The tests of what matches passed unchanged across the change.
- **Found and fixed: marks inside a word split it.** Punctuation was removed before the text was normalized, so the shadda of `صيدليّة` was taken for a separator and the word became `صيدلي`. Normalization now comes first. The existing tests caught it; a unit test names the case.
- **Found and fixed: "pizza" found every house for sale** (decision 3), and `ايجار` found `النجار` through the article they share (decision 5). Seen in the twenty queries, not in a test; both have tests now.
- **Found and fixed: a term could become a suggestion after one person searched it three times.** A search is now counted once a day per searcher (decision 8).
- **Found and fixed, not from this task: `composer check` failed on this machine at Rector's step**, for `main` as well: with four parallel workers a cold run lost one worker's files ("results for 45 of 946 files are missing"), twice in two runs; with two workers it passed twice, in the same time. `rector.php` now asks for two. CI was green with four; it stays green with two.
- **Found and fixed, not from this task: the API docs page answered 500 once regenerated.** Four example responses of the used items' endpoints (task 011) began with a doubled brace, which is not JSON and is Blade's echo. The four are corrected, and a new architecture test reads every `@response` example as JSON (270 of them).
- **Found and fixed: a suggestion repeated a name**: "سباك" as the trade and again as an often-searched term. A term that only repeats a name is left out.
- **Found and fixed: a test that failed now and then** (`SearchEverythingTest`): a craftsman's random name could hold the other trade's word. The rows are named now.
- **Arabic normalization (invariant 6):** every stored text and every term go through `SearchText`, which calls `ArabicNormalizer` first; `SearchTerm` is the only way to build a term, and the engine builds one again from what it is given, so an engine never sees raw text. The names of trades, categories and districts are normalized the same way before they are matched.
- **Search goes through Scout (invariant 6):** `TextSearch` is the only caller of `Model::search()` in `app/`, and an architecture test (`tests/Arch/SearchTest.php`) lets only `App\Support\Search` and its provider name Scout. Not through Scout, and there before this task: the panel's own table filters (users by name or number). The four lists and `/search` pass a test under Scout's `collection` engine. Not hidden: with an engine that keeps its own index, a list's filters narrow the best 500 of a term until the filter columns are indexed (DECISIONS 140).
- **Moderation (invariant 9):** the engine adds each model's own rule to every search, and every list and `/search` read the rows again through `published()`. Tests for every endpoint and five statuses. Found nothing.
- **The commission (invariant 2):** search shows a property as its list shows it, so a brokered one carries the platform as advertiser. The owner's name, number, id and email are searched for in 54 answers. The agreement's owner name is in no search text. Found nothing.
- **Private data:** a place's phone and WhatsApp are shown, as in its list: they are the business's (DECISIONS 128). A test checks that this is the only number that appears. `search_terms` has no account and no address. Counting uses a hashed cache key for a day.
- **Ownership (invariant 1):** no new user-owned table. `search_terms` and `search_words` have no owner column, by design.
- **Money, time, PostGIS:** untouched. Days in `search_terms` are UTC days; the page's weeks run Saturday to Friday in UTC, so a search between midnight and 02:00 Cairo time falls on the day before (not worth a time zone column).
- **Jobs (invariant 7):** `PruneSearchedTerms` takes no id, is unique, and deleting twice deletes nothing twice. The weekly refill writes only what differs.
- **API stability (invariant 10):** additions only: `q`, the sort `relevance`, `meta.search` when `q` is sent, and two endpoints. A list without `q` answers as before (its tests are unchanged).
- **Existing data:** one migration rewrites `search_text` of every row of seven tables (shorter text, same words). Its `down()` does nothing, by design (DECISIONS 143).
- **Domain rules:** `RefillSearchText` (Search) asks each model to recompute its own text; it writes no other domain's table itself. `search_words` is written by `SearchVocabulary` in `App\Support`, called from the trait that writes `search_text`.
- **`CLAUDE.md`, every change** (none in "Non-negotiable invariants"):
    - "Code organization": `Search` added to the list of domains.
    - "Models": "searchable text uses `HasSearchText`" now names `SearchableText`, `FoundWhenPublished`, `LimitsSearch` and `SearchableModels`.
    - "Moderated content": one sentence added: a list's `q` uses `SearchRules` and `SearchForList`; text is searched only through `TextSearch`; a term is always a `SearchTerm`.
    - "Tests": the line on schema tests now mentions `tests/Feature/Search`.
- **Not checked:** the panel page in a real browser (its access per role, its rows, order, filters and pages are tested through Livewire). Meilisearch itself (only Scout's `collection` engine stands in for "another engine"). A server's real speed: every time here is from an emulated database.

### Second review (the run's reviewer, before merging)

An independent read of the diff: the engine and the vocabulary, the search texts, the four lists, the two endpoints and their resources, counting, the suggestions, the page's access, the migrations, and `CLAUDE.md`. The two endpoints were called on the worktree's stack: "سباك" answered the trade and five craftsmen, with no number, account id or email in the body.

- **Found and fixed: anyone could write a line of their own into the suggestions everyone sees.** A term was offered once it was counted three times and "found something". But a term finds something as soon as one of its words matches (the rows that match the most words are returned), and a searcher counts again each day and each address. So "سباك" followed by any words at all, searched on three days, became a public suggestion: residents' text that no admin reviewed (invariant 9 in spirit), and the sentence "one person's odd search is not shown to everyone" was not true. Now a term is offered only when every word of it is a word some content holds (`search_words`), with a test. Still open, recorded in DECISIONS 144: the words of unpublished drafts are known words too.
- `SearchPrivacyTest` stored its suggested term with the article (`الاختبار`), a form `search_terms` never holds; it stores `اختبار` now, as a real search does.
- Checked and found nothing: the pattern and the arrays the engine sends are built from known words, which are letters and digits only (`SearchText`), and are bound, never concatenated into SQL; Eastern digits are normalized before the seven-digit rule, so a number typed in Arabic digits is not stored either; unpublished rows are excluded twice (the engine's `limitSearch`, then `published()` when the rows are read); the page is behind `View:SearchedTerms`; `scout.queue` is off and the engine's `update` does nothing, so a save queues no job.
- For the owner to know, not changed: the cost migration runs `ALTER FUNCTION` on pg_trgm's functions, which needs the database role that owns the extension; on a server where the app's role does not, `migrate` stops there. The refill migration calls the app's command, so it reads today's models; on an empty database it does nothing.
- Not done in this review: the panel page in a browser; mutation testing of the new pure classes.

## Not done and follow-ups

- **Requests, guide entries and news in `GET /search`** (decision 10): the models are searchable; they join when they have public endpoints.
- **`search_alerts.search_text`** is left as it was; alerts are a later step.
- **The mutation suite** was not run: none of the classes it covers changed. The new pure rules (`SearchText`, `SearchTerm`, `TrigramSimilarity`, `ReferenceMatcher`) have unit tests but are not in the mutation list; adding them is a follow-up.
- **A word joined to `و`** is not found by a shorter form (OPEN_QUESTIONS 21).
- **Relevance within a kind** is by words only. Featured listings (step 4.1) and distance do not weigh in yet.
- **OPEN_QUESTIONS**: 4 is closed; 19 to 22 are new.

## Deploy notes

- **New package:** `laravel/scout` ^11.11 (named in `CLAUDE.md`). No new service.
- **Migrations (4):** `create_search_terms_table`; `create_search_words_table`; `price_trigram_word_operators` (`ALTER FUNCTION … COST 100`, needs the extension's owner; `down()` restores 1); `refill_search_text_without_short_words` (runs `awez:refill-search-text`; about 2.5 ms a row; `down()` does nothing).
- **Configuration:** `config/scout.php` (`SCOUT_DRIVER`, default `pgtrgm`); `awez.search.*` (threshold, 10 word forms, 500 hits, 5 per group, 8 suggestions, 180 days); `awez.rate_limits.suggest` (`AWEZ_SUGGEST_RATE_LIMIT_PER_USER`, `AWEZ_SUGGEST_RATE_LIMIT_PER_IP`, optional).
- **Scheduler:** `PruneSearchedTerms` daily at 03:45 UTC; `awez:refill-search-text` weekly, Sunday 04:15 UTC.
- **Permissions:** `View:SearchedTerms`, given to super admins and data entry by `ReferenceDataSeeder`.
- **Cache:** suggestions read the options' caches and keep the often-searched terms for 15 minutes (`search:top-terms`); a counted search leaves one hashed key for a day.
- **After a large import**, `VACUUM ANALYZE` the tables before judging search plans.
