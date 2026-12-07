# Report 020: Web readiness (the PWA and share pages)

- PR: #33 (https://github.com/AbdulrahmanMasoud/awez-eh/pull/33). CI: see the PR.
- Branch: task/020-web-readiness. Step 4.0 (new in `docs/BUILD_PLAN.md`).

Nothing was stopped. No package was added. No migration. No real account or key was used; no crawler (Facebook, WhatsApp, Google) has seen these pages yet.

## What changed

**For the PWA**

- **CORS**: the API answers cross-origin to the origins in `AWEZ_WEB_APP_ORIGINS` only (none by default), on `/api/*` only, without credentials. Allowed headers: `Authorization`, `Accept`, `Accept-Language`, `Content-Type`, `X-Request-Id`. The app can read `X-Request-Id`, `Retry-After` and `Content-Language`. Tokens stay Bearer tokens, never cookies, so there is no CSRF surface.
- **Google on the web** is one more client id in `AWEZ_GOOGLE_CLIENT_IDS`; a token with the web audience signs in (tested), a token for somebody else's client does not.
- **`GET /api/v1/app/config`** (public, cached five minutes): minimum app version, how a phone is confirmed (`code` or `whatsapp`), the city with its centre, `features.urgent`, the support WhatsApp number and its `wa.me` link, the PWA's address.
- **The urgent switch is real**: with `AWEZ_FEATURE_URGENT=false` the API refuses an urgent request with `feature_unavailable` (403), not only the app hiding the button.
- **Web push** needed nothing: the payload is four short strings, and the service worker opens `route` on its own origin.

**Share pages**

- `/p/{id}` property, `/c/{id}` craftsman, `/s/{id}` place, `/u/{id}` used item, on the API's domain. Arabic, RTL, one inline stylesheet with the brand colours and the self-hosted Readex Pro, **no JavaScript, no session, no cookie**, cacheable for five minutes.
- Each carries Open Graph and Twitter tags, a canonical URL, the main facts (price, district, details, description, photos) and a fixed button **"افتح في عاوز إيه"** to the PWA (`AWEZ_WEB_APP_URL` + `/properties/{id}`, `/providers/{id}`, `/places/{id}`, `/used-items/{id}`).
- **The preview image is a new conversion, `share`: a 1200×630 JPEG** made for every photo of the shareable collections. A listing with no photo shows `public/share-default.jpg`.
- **Published content only.** Anything else, for anyone, answers a friendly Arabic 404 marked `noindex`.
- **A brokered property's page says "بوساطة عاوز إيه"** and never loads the owner.
- `GET /api/v1/{properties|providers|places|used-items}/{id}/share` returns `url`, `title`, a ready Arabic `text` for WhatsApp and `image_url`.

**SEO**

- Index pages with Latin addresses: `/properties-for-rent`, `/properties-for-sale`, `/craftsmen`, `/places`, `/used-items`, and `/{section}/{district slug}`, 24 per page, with district chips. An empty one is `noindex` and left out of the sitemap.
- `/sitemap.xml`: the home page, the index pages that list something, the 10,000 newest published listings of each kind. Rebuilt every hour by a job and served from the cache.
- `/robots.txt` is a route: it closes `/api/`, `/admin`, `/webhooks/`, `/docs` and names the sitemap.
- `/` is a small Arabic home page in place of Laravel's welcome page.

## Decisions for the owner

All in DECISIONS 163, marked **Review**.

1. **Share links are `/p/{id}`, `/c/{id}`, `/s/{id}`, `/u/{id}` on the API's domain**, with the UUID and no slug: a changed title never breaks a shared link.
2. **Index pages have Latin addresses** (an Arabic address is copied out of a browser as a run of percent signs). Titles and text are Arabic.
3. **A share image for every photo**, not only the first: re-ordering photos never loses the preview. Cost: one more file per photo (about 17 KB on the demo photos; 60 to 150 KB expected on real ones).
4. **No page for the owner's own unpublished listing**: a link that works only for the person who shares it is a trap.
5. **No Apple sign-in on the web** for now (it needs a Services ID and a return URL). One more entry in `AWEZ_APPLE_CLIENT_IDS` when wanted.
6. **The app's minimum version, the support number and the urgent switch live in `.env`**, not in the panel: changing one is a redeploy. A panel page is a small follow-up if wanted.
7. **The default share image is a placeholder** drawn in the brand's colours until the real one is supplied.
8. **"Open in the app" assumes the PWA's routes** are `/properties/{id}`, `/providers/{id}`, `/places/{id}`, `/used-items/{id}`. The PWA developer confirms, or the names change in `ShareKind::resource()`.

## The owner's steps

Nothing now. **Before links are shared**, in this order:

1. `APP_URL=` the public HTTPS address of the API: share links, canonical URLs and the sitemap are built on it.
2. `AWEZ_WEB_APP_URL=` the PWA's address (for example `https://app.example.com`).
3. `AWEZ_WEB_APP_ORIGINS=` the PWA's origins, comma separated, scheme and host only (the same address, plus a staging one if any).
4. Add the **web** OAuth client id to `AWEZ_GOOGLE_CLIENT_IDS` (Google Cloud console → Credentials → OAuth client ID → Web application, with the PWA's origin as an authorised JavaScript origin).
5. `AWEZ_SUPPORT_WHATSAPP=` the support number in digits with the country code; `AWEZ_APP_MIN_VERSION=` (default `1.0.0`); `AWEZ_FEATURE_URGENT=` `true` or `false`.
6. Replace `public/share-default.jpg` with the real image (1200×630 JPEG, under 300 KB).
7. Once, after the deploy: `php artisan media-library:regenerate --only=share --only-missing --force` so photos uploaded before this task get their share image.
8. **Check**: paste one link of each kind into Facebook's Sharing Debugger and into a WhatsApp chat; submit `https://<api domain>/sitemap.xml` in Google Search Console.

## Verification

The gate on this machine (the same commands as `sail composer check`, PHPStan and Pest limited to two workers): see the PR for CI.

- Pint: nothing to fix. Rector `--dry-run`: no changes. PHPStan (max): 0 errors.
- Pest (unit, feature, arch): **3,437 passed**. Before this task: 3,366.
- `sail composer docs`: no error; the five new endpoints are in the API docs.

Tests added:

- `tests/Feature/Web/CorsTest.php`: the PWA's origin allowed on the API with the preflight's headers; another origin gets nothing; a share page and a webhook get no CORS header; no credentials.
- `tests/Feature/Web/AppConfigTest.php`: every field; the phone method following the driver; the answer cached and public; **urgent off refused by the API**; a Google token with the web audience signs in and another client's does not.
- `tests/Feature/Web/SharePagesTest.php`: each kind's page with its tags, facts and button; the share image and the default one; **every status but published answers 404, for the owner too**; a bad id; **no script, no cookie, no session**; the cache header on 200 only; text escaped.
- `tests/Feature/Web/ShareLinksTest.php`: the four endpoints, the Arabic text, 404 for unpublished.
- `tests/Feature/Web/IndexPagesTest.php`: each section, a district, pages, an unknown district or section, `noindex` when empty, the sitemap's content and cache, the hourly job, `robots.txt`, the home page.
- `tests/Feature/Search/SearchPrivacyTest.php` extended: **the brokered property's share page, share link, index page and the sitemap searched for the owner's name, numbers, email, id and agreement**.

### Real run (the worktree's stack, port 8031, demo data)

Times are `curl`'s total on a development container, not a production measure. The first request after a restart took 0.56 s; the others are warm.

| Page | HTML | Time |
| --- | --- | --- |
| `/p/{id}` property | 8,562 bytes | 0.15 s (0.56 s first) |
| `/c/{id}` craftsman | 8,377 bytes | 0.19 s |
| `/s/{id}` place | 8,090 bytes | 0.15 s |
| `/u/{id}` used item | 7,642 bytes | 0.15 s |
| `/p/{id}` brokered | 8,822 bytes | 0.15 s |
| 404 page | 7,191 bytes | 0.03 s |
| `/` | 7,134 bytes | 0.13 s |
| `/properties-for-rent` (10 listings) | 12,649 bytes | 0.16 s |
| `/properties-for-rent/residential-1` (4) | 10,102 bytes | 0.17 s |
| `/properties-for-sale` (13) | 13,956 bytes | 0.16 s |
| `/craftsmen` (24) | 18,854 bytes | 0.18 s |
| `/places` (24) | 18,492 bytes | 0.16 s |
| `/used-items` (24) | 18,883 bytes | 0.17 s |
| `/sitemap.xml` (174 URLs) | 18,308 bytes | 0.04 s |

About 6 KB of every page is the inline stylesheet. The fonts (two woff2 files) are separate and cached by the browser.

```
== 1. the share pages
-- GET /p/{id}: HTTP 200, 8562 bytes of HTML, 0.561536s
title>محل للبيع مساحة 80 متر بسعر مناسب | عاوز إيه
meta name="description" content="931,000 جنيه · المنطقة السكنية السابعة — السعر قابل للتفاوض في حدود المعقول. المعاينة بميعاد مسبق، والتواصل من خلال التطبيق."
link rel="canonical" href="http://localhost:8031/p/01a25254-33d9-730a-82db-c5ff07bfabda"
meta property="og:site_name" content="عاوز إيه"
meta property="og:locale" content="ar_EG"
meta property="og:type" content="website"
meta property="og:title" content="محل للبيع مساحة 80 متر بسعر مناسب"
meta property="og:description" content="931,000 جنيه · المنطقة السكنية السابعة — السعر قابل للتفاوض في حدود المعقول. المعاينة بميعاد مسبق، والتواصل من خلال التطبيق."
meta property="og:url" content="http://localhost:8031/p/01a25254-33d9-730a-82db-c5ff07bfabda"
meta property="og:image" content="http://localhost:8031/storage/01a25254-4bf2-74c8-a2be-6245b52c2036/conversions/photo-share.jpg"
meta property="og:image:type" content="image/jpeg"
meta property="og:image:width" content="1200"
meta property="og:image:height" content="630"
meta name="twitter:card" content="summary_large_image"
meta name="twitter:title" content="محل للبيع مساحة 80 متر بسعر مناسب"
meta name="twitter:description" content="931,000 جنيه · المنطقة السكنية السابعة — السعر قابل للتفاوض في حدود المعقول. المعاينة بميعاد مسبق، والتواصل من خلال التطبيق."
meta name="twitter:image" content="http://localhost:8031/storage/01a25254-4bf2-74c8-a2be-6245b52c2036/conversions/photo-share.jpg"
scripts on the page: 0; cookies set: 0; Cache-Control: max-age=300, public
-- GET /c/{id}: HTTP 200, 8377 bytes of HTML, 0.187287s
title>شريف إبراهيم لخدمات النظافة | عاوز إيه
meta name="description" content="عامل نظافة، نجار · المنطقة السكنية الثانية — تنظيف الشقق بعد التشطيب، والسجاد والكنب. خبرة 18 سنة."
meta property="og:title" content="شريف إبراهيم لخدمات النظافة"
meta property="og:image" content="http://localhost:8031/storage/01a25254-7e11-7d26-9a3e-cd79b8cb87fd/conversions/photo-share.jpg"
scripts on the page: 0; cookies set: 0; Cache-Control: max-age=300, public
-- GET /s/{id}: HTTP 200, 8090 bytes of HTML, 0.146846s
title>المصري للموبايلات | عاوز إيه
meta name="description" content="موبايلات · المنطقة السكنية السابعة — خدمة ممتازة وأسعار مناسبة."
meta property="og:title" content="المصري للموبايلات"
meta property="og:image" content="http://localhost:8031/storage/01a25254-5c15-7b4f-94ba-70580b7b68e6/conversions/photo-share.jpg"
scripts on the page: 0; cookies set: 0; Cache-Control: max-age=300, public
-- GET /u/{id}: HTTP 200, 7642 bytes of HTML, 0.151822s
title>خيمة رحلات | عاوز إيه
meta name="description" content="2,450 جنيه · قابل للتفاوض · المنطقة الصناعية — فيه خدش صغير مش باين."
meta property="og:title" content="خيمة رحلات"
meta property="og:image" content="http://localhost:8031/storage/01a25254-6e84-7316-bcec-22d8d58c1940/conversions/photo-share.jpg"
scripts on the page: 0; cookies set: 0; Cache-Control: max-age=300, public
== 2. a share page's body (the property)
<article>
<img class="hero" src="http://localhost:8031/storage/{media}/conversions/photo-share.jpg" width="1200" height="630" alt="صورة محل للبيع مساحة 80 متر بسعر مناسب">
<h1>محل للبيع مساحة 80 متر بسعر مناسب</h1>
<p class="lead">931,000 جنيه</p>
<p class="muted">المنطقة: المنطقة السكنية السابعة</p>
<section class="card">
<h2 style="margin-top:0">التفاصيل</h2>
<dl class="facts">
<dt>النوع</dt><dd>محل للبيع</dd>
<dt>المساحة</dt><dd>80 م²</dd>
<dt>التشطيب</dt><dd>سوبر لوكس</dd>
</dl>
</section>
<section class="card"><p class="text">السعر قابل للتفاوض في حدود المعقول. المعاينة بميعاد مسبق، والتواصل من خلال التطبيق.</p></section>
<h2>الصور</h2>
<div class="photos">
<img src="http://localhost:8031/storage/{media}/conversions/photo-large.webp" loading="lazy" alt="صورة محل للبيع مساحة 80 متر بسعر مناسب">
(two more)
</div>
</article>
<div class="cta"><a href="http://localhost:5173/properties/{id}">افتح في عاوز إيه</a></div>
== 3. the preview image
HTTP 200, 16599 bytes, image/jpeg
JPEG image data, JFIF standard 1.01, baseline, precision 8, 1200x630
the default image (a listing with no photo): 1200x630, components 3, 20982 bytes
photos with a share image: 490 of 490
== 4. a brokered property's page, searched for its owner
GET /p/{brokered}: HTTP 200, 8822 bytes of HTML, 0.149760s
بوساطة عاوز إيه
7 traces of the owner (account name, numbers in four spellings, email, account id, the agreement's name and number) searched in 5 answers:
  the share page: 0 found
  the share link: 0 found
  the for-sale index: 0 found
  the for-rent index: 0 found
  the sitemap: 0 found
== 5. what is not published, and what does not exist
a property that is not published (status paused): HTTP 404, 7224 bytes of HTML, 0.112005s; <h1>الصفحة دي مش موجودة</h1>; robots: name="robots" content="noindex"
its share link: HTTP 404
an id that is not one: HTTP 404, 7191 bytes of HTML, 0.031042s; an unknown page: HTTP 404, 7191 bytes of HTML, 0.032851s
== 6. the share link (GET /api/v1/properties/{id}/share)
{
 "data": {
  "url": "http://localhost:8031/p/{id}",
  "title": "محل للبيع مساحة 80 متر بسعر مناسب",
  "text": "محل للبيع مساحة 80 متر بسعر مناسب\n931,000 جنيه · المنطقة السكنية السابعة\nشوف التفاصيل على «عاوز إيه»:\nhttp://localhost:8031/p/{id}",
  "image_url": "http://localhost:8031/storage/{id}/conversions/photo-share.jpg"
 }
}
== 8. sitemap.xml and robots.txt
GET /sitemap.xml: HTTP 200, 18308 bytes, application/xml; charset=UTF-8, 0.039749s; urls: 174
well-formed XML
by kind: /p/=23 /c/=32 /s/=33 /u/=48 index pages=37
-- robots.txt
User-agent: *
Disallow: /api/
Disallow: /admin
Disallow: /webhooks/
Disallow: /docs

Sitemap: http://localhost:8031/sitemap.xml
== 9. what the PWA asks at start, and CORS
{"data": {"minimum_app_version": "1.0.0", "phone_confirmation": "code", "city": {"id": "{id}", "slug": "sadat-city", "name_ar": "مدينة السادات", "name_en": "Sadat City", "center": {"lat": 30.3811, "lng": 30.5266}}, "features": {"urgent": true}, "support": {"whatsapp": "+201000000001", "whatsapp_url": "https://wa.me/201000000001"}, "app_url": "http://localhost:5173"}}
from the PWA's origin (http://localhost:5173):
Cache-Control: max-age=300, public
Access-Control-Allow-Origin: http://localhost:5173
Vary: Origin
Access-Control-Expose-Headers: X-Request-Id, Retry-After, Content-Language
preflight for PATCH /me:
HTTP/1.0 204 No Content
Access-Control-Allow-Origin: http://localhost:5173
Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS
Access-Control-Allow-Headers: authorization, accept, accept-language, content-type, x-request-id
Access-Control-Max-Age: 3600
from another origin: 0 Access-Control-Allow-Origin headers
a share page from the PWA's origin: 0 Access-Control-Allow-Origin headers
```

The "draft" of the acceptance list was a paused property here: every status but `published` takes the same path (and the tests cover each one).

### On a phone width (375 px, the built-in browser)

| A brokered property's share page | The rent index |
| --- | --- |
| ![share page](assets/020-share-page.jpg) | ![index page](assets/020-index-page.jpg) |

## Not done and follow-ups

- **No crawler has seen these pages.** Facebook's and WhatsApp's previews are the owner's check after the first deploy (step 8).
- The pages are Arabic only.
- The sitemap is one file; it must be split into several when a kind passes 10,000 listings.
- A listing that stops being published may stay in a browser's cache for up to five minutes.
- No structured data (`schema.org`) yet: a small follow-up once the pages are indexed.
- No panel page for the app's version, support number and switches (decision 6).

## Deploy notes

- No migration. New environment names: `AWEZ_WEB_APP_ORIGINS`, `AWEZ_WEB_APP_URL`, `AWEZ_APP_MIN_VERSION`, `AWEZ_SUPPORT_WHATSAPP`, `AWEZ_FEATURE_URGENT`.
- Once: `php artisan media-library:regenerate --only=share --only-missing --force` (queued on `media` like every conversion).
- The schedule gained `RefreshSitemap` every hour.
- `public/robots.txt` is gone: a web server rule that serves the file directly must let `/robots.txt` and `/sitemap.xml` reach the app.
- Found while testing on the development machine, not part of the code: closing the terminal tab that runs `sail composer dev` leaves its processes alive inside the container; several of them had been eating about 3 GB and killing the test run. Stop the old tree before starting a new one.
