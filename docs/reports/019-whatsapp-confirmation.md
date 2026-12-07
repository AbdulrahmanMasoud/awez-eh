# Report 019: Phone confirmation on WhatsApp

- PR: #32 (https://github.com/AbdulrahmanMasoud/awez-eh/pull/32). CI: see the PR.
- Branch: task/019-whatsapp-confirmation. Step 4.3b.

Nothing was stopped. No package was added. **No Meta account, number, token or secret was used**: the webhook was tried with signed fixtures and the replies went to the `log` client. Nothing has ever been sent to or received from Meta.

## What changed

**For a resident**

- **Confirming a number is one tap and one send.** `POST /api/v1/me/phone` answers `{ method: "whatsapp", link, expires_at }`. The link opens WhatsApp on a chat with our number, with a ready message: `كود تأكيد عاوز إيه: 482913`. The resident presses send. We confirm **the number the message came from**, answer `تم تأكيد رقمك ✅` in the chat, and the app sees `needs_phone: false` on `GET /me`.
- **The app does not have to ask for the number**: `phone` may be left out. When the app does send one, only that number may send the code.
- The code lives 10 minutes, and the limits on starts are the same as before (5 an hour per account, 20 per address, and per number when one is given).
- Other answers in the chat: a wrong or expired code, a code sent from another number than the one typed, a number already confirmed on another account. Someone who writes anything else to our number gets one polite reply a day pointing to the app.

**How it works**

- `GET /webhooks/whatsapp` answers Meta's challenge when it brings our verify token.
- `POST /webhooks/whatsapp` checks `X-Hub-Signature-256` against the app secret on the raw body, in constant time. A delivery that fails gets 403 and **nothing is stored**. A good one is stored once per message (`whatsapp_events`, unique by WhatsApp's message id), a job is queued, and the answer is 200. The request reads nothing else and calls nobody.
- The job reads the message, finds the code, and confirms. **Run again, or delivered again by Meta, it confirms nothing twice and sends no second reply.** If the reply cannot be sent it is tried again; the number is confirmed either way.
- A number that sends 5 wrong codes in an hour is not matched again that hour.
- Stored messages are deleted after 30 days. Message bodies, codes and whole numbers are never written to a log.
- `POST /api/v1/me/phone/confirm` (typing a code) keeps working for the `log` driver in development and **never confirms a WhatsApp confirmation**.

## Decisions for the owner

All in DECISIONS 162, marked **Review**.

1. **The sender's number is the number confirmed**, and the app may start without asking for one. The other way (always ask first) adds a screen and proves nothing more.
2. **Typing the code back is refused on WhatsApp**: the app holds the code, so it proves nothing.
3. **Only Egyptian mobiles** are confirmed; another country's number gets no reply.
4. **Five wrong codes an hour per WhatsApp number**, then nothing is matched for that number for the hour.
5. **One automatic reply a day per number** to messages that are not a code.
6. **Replies have their own switch** (`AWEZ_WHATSAPP_CLIENT`: `log` or `cloud`), apart from the confirmation driver. With `log` in production the number is still confirmed and the chat stays silent.
7. **Messages are kept 30 days**, with the sender's WhatsApp id, then deleted.
8. **Production refuses to start** with `whatsapp_inbound` and no number, app secret or verify token.
9. **The Graph API version is a setting** (`AWEZ_WHATSAPP_GRAPH_URL`, default `https://graph.facebook.com/v23.0`): check it against what the Meta app shows.

## The owner's steps

Nothing now. **Before real residents confirm numbers**, in this order (the same Meta setup as SellBubble's):

1. **A Meta app** (developers.facebook.com → My Apps → Create app → Business), linked to the business portfolio.
2. Add the **WhatsApp** product. Add the **business phone number** residents will write to and verify it. Note its **Phone number ID**.
3. **App secret**: App settings → Basic → App secret. The backend's secret: never in the repository, never in chat.
4. **A permanent access token**: Business settings → System users → create one (Admin), give it the app and the WhatsApp account with `whatsapp_business_messaging`, then Generate token with no expiry.
5. **Choose a verify token**: any long random string of your own.
6. On the server set:
   - `AWEZ_PHONE_VERIFICATION_DRIVER=whatsapp_inbound`
   - `AWEZ_WHATSAPP_NUMBER=` the business number in digits with the country code, no plus (for example `201012345678`)
   - `AWEZ_WHATSAPP_APP_SECRET=` step 3
   - `AWEZ_WHATSAPP_VERIFY_TOKEN=` step 5
   - `AWEZ_WHATSAPP_CLIENT=cloud`
   - `AWEZ_WHATSAPP_PHONE_NUMBER_ID=` step 2
   - `AWEZ_WHATSAPP_ACCESS_TOKEN=` step 4
   - optional `AWEZ_WHATSAPP_GRAPH_URL=` if the app shows another API version
7. **The webhook**, after the server is up with those values: WhatsApp → Configuration → Webhook → Callback URL `https://<api domain>/webhooks/whatsapp`, Verify token from step 5, then subscribe to the field **`messages`**.
8. Make sure the queue worker and the scheduler run (task 021).
9. **Check**: sign in on the PWA, start confirming, send the ready message from your own WhatsApp, see the reply in the chat and the number on the account.

## Verification

The gate, in pieces on this machine (the same commands as `sail composer check`, PHPStan and Pest limited to two workers):

- Pint: nothing to fix. Rector `--dry-run`: no changes. PHPStan (max): 0 errors.
- Pest (unit, feature, arch): **3,366 passed** (3,293 unit and feature in parallel, 73 arch run on their own: twice the parallel run lost a worker to the container's memory limit on `tests/Arch/ConventionsTest.php`, exit 137, not a failing test). Before this task: 3,287.
- `sail composer docs`: no error; `POST me/phone` shows the WhatsApp answer.

Tests added (`Http` faked everywhere; fixtures in `tests/Fixtures/whatsapp`, signed in the test with a test secret):

- `tests/Unit/Domains/Identity/WhatsappCodeTest.php` (13): the code in the ready message, alone, in Arabic-Indic digits, with leading zeros; five digits, seven digits and a phone number are not a code.
- `tests/Feature/Identity/WhatsappStartTest.php` (12): the link and its message in both languages, only the code's HMAC stored, starting with and without a number, two open confirmations never sharing a code, the limits, **typing the code back refused**, the `log` driver still needing a number, production refusing a half setup.
- `tests/Feature/Webhooks/WhatsappWebhookTest.php` (22): the challenge with the right token and with wrong, missing or empty ones; a signed message stored once and queued; a replay; **six kinds of bad signature and a body changed after signing: 403 and nothing stored**; deliveries with no message; several messages in one delivery; no session or CSRF on the route.
- `tests/Feature/Identity/WhatsappConfirmationTest.php` (29): the number confirmed and the reply; **the job run three more times and Meta's replay: one confirmation, one reply**; a failed reply owed and sent on the next try; the code from another number than the one asked for; a wrong, expired, replaced, used-up or other driver's code; a suspended account; **a number another account holds never moved**; the right account among two waiting; five wrong codes; automatic replies once a day; another country's number; the 24-hour window; the sweep and its schedule; the Cloud API call itself (URL, token header, body) and its failures; the logs holding no number, code or message.

Tests changed because the rule changed: none removed; `phpunit.xml` forces `AWEZ_WHATSAPP_CLIENT=log`.

### Real run (the worktree's stack, port 8031, `whatsapp_inbound`, replies to the `log` client)

Deliveries are `tests/Fixtures/whatsapp/text-message.json` with the sender, id and text filled in, signed with `openssl dgst -sha256 -hmac` under a secret made for this run and sent by `curl`. The lines under "reply" are `storage/logs/whatsapp.log` without timestamps.

```
driver: whatsapp_inbound, replies: log
== 1. Meta's check of the webhook
our verify token: HTTP 200, body 1158201444
a wrong token: HTTP 403
== 2. the resident starts with no number (POST /me/phone)
answer: ('whatsapp', 'https://wa.me/201000000000?text=%', True)
the message the app pre-fills: كود تأكيد عاوز إيه: <code>
needs_phone before: True
typing the code back instead: verification_code_expired
== 3. a delivery with a bad signature
HTTP 403; stored: 0
== 4. the signed message from the resident's WhatsApp
HTTP 200; before the job: wamid.RUN019-ONE=unread
after the job: wamid.RUN019-ONE=confirmed+reply
reply:
WhatsApp reply to 010*****678: تم تأكيد رقمك ✅ ارجع لتطبيق «عاوز إيه».
the account: (False, '+201012345678')
== 5. the same delivery again
HTTP 200
events: wamid.RUN019-ONE=confirmed+reply
new replies: 0; the job run twice more by hand: done, replies after: 0
== 6. a second account, the same WhatsApp number, then a wrong code and a greeting
HTTP 200 200 200 200
events: wamid.RUN019-ONE=confirmed+reply | wamid.RUN019-HELLO2=other | wamid.RUN019-TAKEN=phone_taken+reply | wamid.RUN019-WRONG=code_unknown+reply | wamid.RUN019-HELLO=other+reply
replies:
WhatsApp reply to 010*****678: الرقم ده مؤكَّد على حساب تاني في «عاوز إيه».
WhatsApp reply to 011*****678: الكود ده مش صحيح أو انتهت صلاحيته. اطلب كود جديد من التطبيق وابعته تاني.
WhatsApp reply to 011*****678: أهلًا بيك في «عاوز إيه» 👋 الرقم ده لتأكيد أرقام الموبايل بس. كل اللي محتاجه هتلاقيه في التطبيق.
the second account: (True, None)
whole numbers or codes in the logs: 0
```

### Migrations

On `testing`: `migrate:fresh --seed`; `migrate:rollback --step=1` (the events table gone, `phone_verifications.phone` required again); `migrate` again.

## Not done and follow-ups

- **Nothing was exchanged with Meta.** The Cloud API call is tested against a faked HTTP client only, and the payload shape is Meta's documented one. The first real message is the owner's step 9.
- A resident with no WhatsApp cannot confirm a number; an admin can confirm it from the panel (#25).
- No panel page for the stored messages: the brief asks for none.
- The PWA must poll `GET /me` after opening the link (task 020 is the backend's side of the PWA).

## Deploy notes

- One migration: the table `whatsapp_events`; `phone_verifications.phone` may be empty for a WhatsApp confirmation; an index on the code's hash.
- Environment names: `AWEZ_PHONE_VERIFICATION_DRIVER=whatsapp_inbound`, `AWEZ_WHATSAPP_NUMBER`, `AWEZ_WHATSAPP_APP_SECRET`, `AWEZ_WHATSAPP_VERIFY_TOKEN`, `AWEZ_WHATSAPP_CLIENT`, `AWEZ_WHATSAPP_PHONE_NUMBER_ID`, `AWEZ_WHATSAPP_ACCESS_TOKEN`; optional `AWEZ_WHATSAPP_GRAPH_URL`, `LOG_WHATSAPP_PATH`.
- `POST /webhooks/whatsapp` must reach the app untouched: a proxy that rewrites the body breaks the signature.
- The schedule gained `SweepWhatsapp` every ten minutes.
