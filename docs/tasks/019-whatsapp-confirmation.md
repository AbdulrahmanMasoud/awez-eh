# Task 019: Phone confirmation on WhatsApp

- **Branch:** `task/019-whatsapp-confirmation`. **Depends on:** task 018. **Step:** 4.3b (expand it first). ADR 0003 describes it.

## Why

Production refuses the `log` driver (task 005). Residents confirm their number by sending us a code on WhatsApp, which costs nothing (a conversation the customer starts).

## 1. The driver

- `whatsapp_inbound` implements task 005's `PhoneVerifier`: `start()` returns `{ method: "whatsapp", link, expires_at }`, where `link` is `https://wa.me/<our number>?text=<message>` and the message is short Arabic text with a one-time code (for example `كود تأكيد عاوز إيه: 482913`).
- **The sender's number is the number confirmed.** With this driver the app does not need to ask for the number first: `POST /me/phone` without `phone` starts it, and whatever WhatsApp number sends the right code becomes the account's confirmed number (`phone_taken` still applies). With `phone` given, a different sender is refused. Record as Review.
- Codes, expiry, attempts and rate limits as in task 005.

## 2. The webhook

`CLAUDE.md`'s webhook rules (SellBubble's invariant 7, here too):

- `GET /webhooks/whatsapp`: Meta's verification challenge with our verify token.
- `POST /webhooks/whatsapp`: verify `X-Hub-Signature-256` with the app secret (constant-time), store the raw event once (`whatsapp_events`, unique by message id), dispatch a job, return 200. No parsing beyond what storing needs, no outbound HTTP in the request.
- The job (idempotent): reads text messages, finds the code, matches the open verification, confirms the sender's number (E.164 from `wa_id` through `PhoneNumber`), and sends one reply through the Cloud API (`تم تأكيد رقمك ✅` / the failure reason), inside the free service window. Other messages get one polite automatic reply pointing to the app, at most once a day per number.
- Events kept 30 days (a scheduled job), message bodies never logged.

## 3. Testing without Meta

Signed payload fixtures in `tests/Fixtures/whatsapp`, Http faked. The report lists the owner's Meta steps (app, WhatsApp product, the number, webhook URL and fields, permanent token, app secret, verify token) and environment names.

## Acceptance

- `sail composer check` green; migrations verified.
- Real run with a fixture sent by `curl` with a valid signature to the local webhook: the number is confirmed, the reply call is made (faked), a replay of the same event does nothing, a bad signature gets 403 and stores nothing.
