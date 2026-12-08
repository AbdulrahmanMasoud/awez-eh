# 0010. Launch switches: sign-in methods and phone confirmation chosen in the panel

## Context

ADR 0003 chose Google and Apple sign-in and confirming numbers on WhatsApp, and task 021 made production refuse to start without them. The owner wants to launch before the Google clients, Meta's business number and Firebase exist, and to turn each on later without a deploy. Residents also expect to sign in with their mobile number alone.

## Decision

- Phone sign-in is a third method, beside Google and Apple: a number and a code (or, on WhatsApp, the code sent from that number) finds or creates the account, the number confirmed.
- The panel's إعدادات الدخول (`SignInSettings`) turns each method on or off and chooses how numbers are confirmed: `whatsapp_inbound`, or `static_code`, a code the owner sets for an allow-list (or explicitly any number) that ends by itself within 30 days and is logged at every use.
- Production checks follow the settings: a method that is off needs no keys. Saving refuses a switch the server could not honour. The first values come from the environment, so a fresh install neither fails its check nor starts a method without its keys.
- Push has a `none` driver for production before Firebase.
- Every panel page names the temporary switches that are on, until they are off.

## Consequences

- Production can start today with the static code and push off, and each provider is added by setting its keys and turning its switch on.
- Anyone who learns the static code can sign in as an allowed number until it ends: the allow-list, the 30-day limit, the end job and the access log bound that risk; it is meant for the team before launch, not for residents.
- `AWEZ_PHONE_VERIFICATION_DRIVER` is no longer a production setting, only a development override (`log`).
- An SMS driver, if added, is one more confirmation method in the same settings.
