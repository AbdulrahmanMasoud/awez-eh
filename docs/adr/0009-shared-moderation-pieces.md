# 0009. The pieces of moderation every content domain shares

## Context

ADR 0008 gave moderated content one status machine and left the rest to each domain: "steps 2.3 to 2.5 copy `ChangePropertyStatus` for their own models". Task 008 then built, inside real estate, a transition, an edit rule, a contact reveal, the owner's endpoints, a rounded location, review notifications and the panel's review screens. Step 2.3 (craftsmen) needs all of them, and steps 2.4 and 2.5 (places, used items) will too. Copying them three times means three places to fix every rule of moderation.

Two rules limit how they can be shared: a domain writes only its own tables (CLAUDE.md), and Filament classes are final (an architecture test).

## Decision

- **Moderation owns what is the same for every kind**, and each domain calls it for its own model:
    - `ChangeContentStatus` moves a row as the machine allows (lock, review columns, activity entry, event after commit). It is called only by the owning domain's Action (`ChangePropertyStatus`, `ChangeProviderStatus`), which names that domain's event for each action. The named Actions (`SubmitProperty`, `ApproveProvider`, ...) stay the entry points.
    - `EditContent` applies an owner's edit (lock, `not_editable`, the status after it, the flag, the log); the domain's Action makes the changes in a closure and configures a `ContentEditPolicy` with the fields that keep published content public.
    - `RevealOwnerContact`, `ContentReviewed` and `NotifyOwnerOfReview`, `ContentStatusChanged`, the policy trait `AnswersForModeratedContent`, and the contract `ModeratedContent` that models implement.
- **The API's shared pieces** are requests and field sets, not controllers: `OwnerActionRequest`, `ContactOwnerRequest`, `OwnerContactResource`, `OwnerStatusFields`, `LocationFields`. Each domain keeps its own thin controllers, because each endpoint has its own documentation.
- **The panel's shared pieces** are traits and helpers, since its classes are final: `ReviewsModeratedContent`, `ModeratesRecord`, `ModerationFields`, `ReasonForm`.
- What is not domain code is in `App\Support` (`Point::rounded`, `HasLocation::withDistanceFrom`).

This amends ADR 0008's "no shared transition Action": the transition is shared, and each domain's own Actions still decide when it runs and for which row.

## Consequences

- A rule of moderation changes in one place, and task 008's tests prove the shared code for every kind.
- A new kind writes: its model's `contentState()`, a `Change…Status` with its events, its named Actions (a dozen lines each), a `ContentEditPolicy` and the closure of its edit, a notification and a listener (a few lines each), and a review kind. It copies no logic.
- Moderation's Actions write other domains' rows. It is deliberate and narrow: only the moderation columns (`status`, the review's columns, `changed_since_review`), only for a model handed to them by its own domain.
- Events of every kind carry `contentId`; a property's also keep `propertyId`.
