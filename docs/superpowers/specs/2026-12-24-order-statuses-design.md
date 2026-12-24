# Order statuses

Date: 2026-12-24. Status: **approved by the owner on 2026-12-24**. Part of step 4 of [the shop](2026-12-22-hata-shop-design.md).

## Why

Every order stays `new`: the team cannot mark what it has dealt with.

## What

- Statuses `new`, `confirmed`, `shipped`, `completed`, `cancelled`. Any change is allowed (a small shop corrects its own
  mistakes) and recorded in the order's history: from, to, who, when.
- **List:** tabs All and one per status, each with its count; the status as a colored badge.
- **Card:** one button for the next step (confirm → ship → complete); any other status, cancelling included, from the
  header's menu. A button or a status dialog that no longer fits the order (someone else moved it) writes nothing and says so.
- **Manager's note:** internal, never shown or sent to the buyer; edited from the card. Not recorded in the history.
- **Permissions:** `shop-orders.view` sees; `shop-order-changes.edit` changes the status and the note.
- Nothing is sent to the buyer or the team on a change. A buyer's repeat still corrects only a `new` order.

## Not now

Changing the goods, filters by date, source and delivery, export, widgets, letters about a status.

## Approaches

1. **Actions on the read-only card** (picked): buttons and dialogs on the existing page; the buyer's data stays
   uneditable. Hata gained only a way to drop its read-only line and (0.45.1) to say a button went stale.
2. An editable resource with a status select and a note field under one Save: registers create and delete permissions
   nobody may use, and makes "next step" two clicks.
