# Open questions

Questions waiting on the owner, and known issues not fixed yet.

1. The commission rate and the brokerage agreement's terms (needed by step 4.3).
2. Prices of featured packages (needed by step 4.1).
3. Sadat City's full list of districts, with a centre for each (DECISIONS 43).
4. Closed by step 2.6 (DECISIONS 141 to 143): words under three letters are out of search, the trigram operator is priced at its real cost, and a long word no longer matches every short word that begins like it.
5. Sadat City's hospitals and transport lines for the city guide (DECISIONS 67).
6. The Google OAuth client ids (Android, iOS, web) and Apple's bundle id for `AWEZ_GOOGLE_CLIENT_IDS` and `AWEZ_APPLE_CLIENT_IDS` (BUILD_PLAN phase 0). Until then, every real ID token is refused and only the fake sign-in works, locally.
7. The digit style in the mobile app (Arabic-Indic `٤٢٬٥٠٠` or Western `42,500`). The admin panel's is settled: Western digits (DECISIONS 97).
8. Known issue: HEIC photos are refused. Sail's ImageMagick lists HEIC but its libheif has no HEVC decoder (DECISIONS 100), so the mobile app must send JPEG (Expo's image picker and manipulator can). Reading HEIC needs libheif's HEVC plugin (`libheif-plugin-libde265`) in the production image, for step 4.4 to decide.
9. Known limit: `nearest` computes the distance of every published property within the radius before sorting (229 ms for 3,100 within 5 km, DECISIONS 107). Fine for Sadat City; PostGIS's index ordering (`<->`) is the change if the city grows that dense.
10. Known limit: for craftsmen, `nearest` and "reaches this point" compute a distance for every published craftsman within 30 km, about 70 microseconds each (1 second for 15,050; about 70 ms for 1,000; DECISIONS 121). Fine for one city. A stored circle per craftsman (the pin grown by the radius) with its own GiST index is the change if it is ever needed.
11. A craftsman who archives their profile cannot open another through the app (DECISIONS 120). Should there be a "reopen" that brings it back as a draft, keeping the rating and the reviews?
12. The numbers of the craftsmen's default order: every craftsman starts as if they had 5 reviews of 4 stars (DECISIONS 121). Changing them is a config change and a migration.
13. Known limit: for places, `nearest` computes a distance for every published place within the radius before sorting, and "open now" reads the opening hours of every candidate place (DECISIONS 127 and 128; the timings are in report 010). Fine for one city.
14. Should an account be limited in how many places it may own? There is no limit now (DECISIONS 129); properties have one (10 open listings).
15. The sidebar says الأماكن (task 010's brief); the approved design says المطاعم والمحلات. One word in `lang/ar/admin.php`.
16. Should admins be able to edit a place that has an owner (a typo in a name, a wrong pin)? Now they cannot, as with residents' listings (DECISIONS 132): a moderator rejects or takes down with a reason.
17. Should a used item need a pin on the map? Now it is optional (DECISIONS 136): an item without one is listed by district and never as "near".
18. Known limit: for used items, `nearest` computes a distance for every published item within the radius before sorting, as for the other kinds (the timings are in report 011). Fine for one city.
19. Search (step 2.6) compares what was typed with a table of known words, not with each row's text, because the brief's way took seconds on large tables (DECISIONS 141). Is that approved, and should the cost migration the engine no longer needs stay (DECISIONS 142)?
20. The similarity threshold stays 0.25, as decided (DECISIONS 39). It still lets a three-letter word match another that shares its first two letters (`بيع` finds `بيت`). Raising it to 0.3 would lose the swapped-letter typo (0.27).
21. Known limit: a word written with `و` ("and") joined to it (`وسباكة`) is found by that word (`سباكة`), not by a shorter form (`سباك`), since the `و` is not cut (DECISIONS 143).
22. Known limit: with `q`, a list pages through the best 500 matches (DECISIONS 140). Guide entries and news are searchable but not yet in `GET /search` (DECISIONS 144). Requests stay out of it on purpose; their public feed takes `q` (DECISIONS 151).
23. Requests of services, places and real estate are read only by the accounts they were matched to, not by everyone as DECISIONS 46 said (DECISIONS 146). Is that the rule the owner wants, and should someone who replied keep reading a request after it closes?
24. Until districts have centres (question 3), a request with a district and no pin is sent to the craftsmen based in that district only (DECISIONS 147). A craftsman next door whose radius would reach it is not told.
25. A real-estate request is matched by district and by rent or sale read from its text, not by the kind of property (DECISIONS 147): the owner of an office for rent is told of a request for an apartment for rent. Should the request carry a property type?
26. The text filter of requests and replies does not catch numbers spelled in words or split by letters (DECISIONS 149). Reports handle those until chat (step 2.8) gives a better way to contact.
27. The sales team's "district" in الطلبات is a filter, not a district per sales account (DECISIONS 152). Does the owner want each sales account tied to districts?
28. Known limit: طلبات من غير رد reads every open request to find the unanswered ones (41 ms for 50,000 open requests here). Open requests are few, since each expires in 7 days.

29. **Suggested search terms can still be written by a resident** (found by the reviews of tasks 012 and 013). A searched term is offered to everyone once it was counted three times, found something, and all its words are words some content holds. But the words of unpublished drafts and of requests (which nobody reviews) are known words too, and one searcher counts again each day. So someone can write a word into a request, search a term with it on three days, and have that term offered to everyone for up to 30 days. Ways to close it: keep a vocabulary of published, moderated content only; or let an admin approve suggested terms on اللي الناس دورت عليه; or offer names only (trades, categories, districts) and no searched terms. Until the owner chooses, `awez.search.terms.suggest_min_count` can be raised to switch searched terms off.
30. **Found by trying the whole API by hand after tasks 008 to 013, left for the owner** (`docs/reports/VERIFY-008-013.md`). None is a crash.
    - An account with no confirmed number can still press "show number" and reply to public requests; the number is required only to add a listing, a request or a claim.
    - A pin is not bounded to the city: a request or a listing at any coordinates is accepted (a request there is told to nobody).
    - `open_now=false` on places means "no filter", while `verified=false` and `delivers=false` filter. Only places carry `distance_m` when sorted by nearest.
    - `GET /places/{id}/items` and `/offers` are the only lists without pages.
    - The owner's `GET /properties/{id}` (and the other kinds) has no `status` or `allowed_actions`; those are in `/me/*` only.
    - Some Arabic validation messages show raw values (`rent`, `nearest`, `q`, `now`, `H:i`), and a reply's body is called "نص الطلب".
    - A reply may be two letters long; a request needs ten.
    - Search noise: `كتب` finds offices (it sits inside مكتب); a district's full name brings rows that only share "المنطقة".
    - Refused reveals of a number still spend the hourly contact budget.
    - `/docs` answers 500, not 404, on a stack where the API docs were never generated.
    - Demo data: every demo place has an active offer, a demo request's text does not always fit its category, and its matches are all dated "now".

