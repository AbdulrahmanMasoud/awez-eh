# Open questions

Questions waiting on the owner, and known issues not fixed yet.

1. The commission rate and the brokerage agreement's terms (needed by step 4.3).
2. Prices of featured packages (needed by step 4.1).
3. Sadat City's full list of districts, with a centre for each (DECISIONS 43).
4. Known issue until step 2.6, which fixes it as the owner decided (DECISIONS 39): at the 0.25 threshold, search matches short common words (`منزل` matches every text with `من`), and the planner skips the GIN trigram index until the operator's cost is raised.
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
