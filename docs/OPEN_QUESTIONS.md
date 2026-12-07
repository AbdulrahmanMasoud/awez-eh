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
11. Closed (DECISIONS 156): an archived craftsman's profile is not reopened.
12. Closed (DECISIONS 156): the craftsmen's default order (5 reviews of 4 stars) is approved.
13. Known limit: for places, `nearest` computes a distance for every published place within the radius before sorting, and "open now" reads the opening hours of every candidate place (DECISIONS 127 and 128; the timings are in report 010). Fine for one city.
14. Closed (DECISIONS 156): no limit on how many places an account owns.
15. Closed (DECISIONS 156): the sidebar says المطاعم والمحلات.
16. Closed (DECISIONS 156): admins edit a place only while nobody owns it.
17. Closed (DECISIONS 156): a used item's pin stays optional.
18. Known limit: for used items, `nearest` computes a distance for every published item within the radius before sorting, as for the other kinds (the timings are in report 011). Fine for one city.
19. Search (step 2.6) compares what was typed with a table of known words, not with each row's text, because the brief's way took seconds on large tables (DECISIONS 141). Is that approved, and should the cost migration the engine no longer needs stay (DECISIONS 142)?
20. The similarity threshold stays 0.25, as decided (DECISIONS 39). It still lets a three-letter word match another that shares its first two letters (`بيع` finds `بيت`). Raising it to 0.3 would lose the swapped-letter typo (0.27).
21. Known limit: a word written with `و` ("and") joined to it (`وسباكة`) is found by that word (`سباكة`), not by a shorter form (`سباك`), since the `و` is not cut (DECISIONS 143).
22. Known limit: with `q`, a list pages through the best 500 matches (DECISIONS 140). Guide entries and news are searchable but not yet in `GET /search` (DECISIONS 144). Requests stay out of it on purpose; their public feed takes `q` (DECISIONS 151).
23. Closed (DECISIONS 156): requests of matched areas are read only by their owner and the matched accounts.
24. Until districts have centres (question 3), a request with a district and no pin is sent to the craftsmen based in that district only (DECISIONS 147). A craftsman next door whose radius would reach it is not told.
25. Closed (DECISIONS 156): a real-estate request is matched by district and by rent or sale read from its text.
26. Closed (DECISIONS 156): the text filter of requests and replies is approved as it is.
27. The sales team's "district" in الطلبات is a filter, not a district per sales account (DECISIONS 152). Does the owner want each sales account tied to districts?
28. Known limit: طلبات من غير رد reads every open request to find the unanswered ones (41 ms for 50,000 open requests here). Open requests are few, since each expires in 7 days.

29. Closed (DECISIONS 156): suggestions come from names only; what residents searched for is never offered.
30. **Found by trying the whole API by hand after tasks 008 to 013, left for the owner** (`docs/reports/VERIFY-008-013.md`). None is a crash.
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
31. Step 2.9 (DECISIONS 157), for the owner: account ids are now shown where blocking needs them; a reply is hidden only by a moderator (its single possible reporter is the request's owner); one permission covers reading and deciding البلاغات; `me/replies` was renamed `me/request-replies`. Approved?
32. Known limit: `GET /search` totals and the suggestions do not leave out a blocked account's rows (DECISIONS 157). A listing's own page still opens for someone who blocked its owner.
33. Step 3.1 (DECISIONS 158), for the owner: a booking shows no phone number to either side (they use "show number" on the listing, and the resident's number is not given to the owner or the craftsman at all). Should a confirmed booking show each side the other's number? Also: the resident moving a confirmed booking needs the other side's yes again, while the other side moving it does not need the resident's. Approved?
34. Known limit: a viewing run by its owner that is a day past its time is flagged (`outcome_due_at`) but nobody is told until notifications come (step 3.4); the panel acts only on brokered viewings.
35. Step 3.2 (DECISIONS 159), for the owner: a review's comment refuses phone numbers and links; reports alone never hide a review (a moderator does); "بيرد بسرعة" needs 5 answered bookings; a viewing is not reviewed. Approved?
36. Known limit: a resident cannot block a reviewer from a review (no account id is shown); a changed badge threshold shows the next morning. (Since task 017 the craftsman is told of a review and the resident of its answer.)
37. Step 3.4 (DECISIONS 160), for the owner: the groups a resident can mute are my listings, requests, bookings, reviews and my account; the sales team is not pushed about brokered viewings (they read the panel); a notification never names a person. Approved?
38. For the owner, before push works for real: a Firebase project with a web app (its VAPID key goes to the PWA) and a service account (`FIREBASE_CREDENTIALS` or `FIREBASE_CREDENTIALS_BASE64`), then `AWEZ_PUSH_DRIVER=fcm`. Until then pushes are written to `storage/logs/push.log`.
39. Known limits of push: a device that fails alone (Firebase busy for that token) is not retried; search alerts are not built; an owner's own viewing a day past its time still tells nobody (item 34); `composer audit` reports advisories in Filament and the framework that were there before this task (updating them is a version change, which needs the owner's yes).
40. Steps 4.2 and 3.3 (DECISIONS 161), for the owner: only verified craftsmen take urgent jobs (a setting); the first offer stops new craftsmen being asked; a request closes 30 minutes after it was made; the urgent push cannot be muted; availability ends after 8 hours unless renewed; a resident may ask 3 times a day. Approved? These are all in إعدادات المستعجل except the first-offer rule and the mute.
41. Known limits of the urgent craftsman: a craftsman's place is where they said they were when they turned availability on, not followed live (the app must send it again as they move); there is no price for the urgent service itself and no commission (item 21); a craftsman who offers and does not come is handled like any missed booking; the feature needs the scheduler and a queue worker running every minute, which task 021 sets up.
42. Step 4.3b (DECISIONS 162), for the owner: the app may start confirmation without asking for a number (the WhatsApp number that sends the code is confirmed); only Egyptian mobiles; five wrong codes an hour per number; other messages to our number get one automatic reply a day. Approved?
43. For the owner, before real residents confirm numbers: a Meta app with the WhatsApp product, a business number, the webhook (`https://<api domain>/webhooks/whatsapp`, field `messages`), then the six `AWEZ_WHATSAPP_*` names and `AWEZ_PHONE_VERIFICATION_DRIVER=whatsapp_inbound`. The steps are in report 019. Nothing was sent to or received from Meta yet: the first real message is the owner's check.
44. Known limits of WhatsApp confirmation: a resident with no WhatsApp cannot confirm a number (an admin can, from the panel); the sweep and the job need the scheduler and a queue worker (task 021); a number on WhatsApp Business with an Egyptian mobile works like any other.
45. Step 4.0 (DECISIONS 163), for the owner: the share links' shape (`/p/{id}` and the like, on the API's domain); the Latin addresses of the index pages; a share image made for every photo (one more file each); no Apple sign-in on the web; the app's version, support number and the urgent switch live in `.env` rather than in the panel.
46. For the owner, before links are shared: the real default share image (1200×630 JPEG, replaces `public/share-default.jpg`); the PWA's address (`AWEZ_WEB_APP_URL`) and origins (`AWEZ_WEB_APP_ORIGINS`); the web client id added to `AWEZ_GOOGLE_CLIENT_IDS`; the support WhatsApp number; `APP_URL` set to the public HTTPS address, since share links and the sitemap are built on it. After the first deploy, each page checked in Facebook's Sharing Debugger and by pasting a link into WhatsApp: no crawler has seen these pages yet.
47. Known limits of the public pages: existing photos have no share image until `sail artisan media-library:regenerate --only=share --only-missing --force` runs once (new photos get it on upload); the pages are Arabic only; the sitemap is one file (10,000 listings per kind), to be split into several when a kind outgrows it; a listing that stops being published keeps its cached page for up to five minutes in a browser that already opened it; the PWA developer must confirm the app's routes match `/properties/{id}`, `/providers/{id}`, `/places/{id}`, `/used-items/{id}`.
