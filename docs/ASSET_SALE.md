# Acquired Asset Sale mode

The same system can run as an **Acquired Asset Sale** website instead of an online bidding site. Records, security,
the audit trail, approvals and licensing work the same in both modes. Only the presentation and the sale options change.

## Turning it on

1. Sign in as **Super Admin** and open **Admin → Settings → Site mode**.
2. Choose **Acquired Asset Sale**.
3. Leave the box ticked to publish the standard **Terms and Conditions of Sale**, **Privacy Notice** and **Location
   Consent** as new versions. Buyers are asked to accept them at their next sign-in. You can edit them later under
   **Terms & Privacy**.
4. Click **Save site mode**. The website name changes to "Cityland Acquired Assets for Sale" unless you changed it
   earlier.

You can switch back at any time. Records made in either mode are kept.

## What changes on the website

| Online Property Bidding | Acquired Asset Sale |
|---|---|
| Bid, bidder, bidding | Offer (Offer to Purchase), buyer, sale |
| Starting / minimum bid | Selling price |
| Countdown "Bidding closes in" | "Accepting offers until …" (no ticking clock) |
| Open, Closed, Under Evaluation, Awarded, Cancelled | Available, Offer Period Ended, Under Review (or Reserved), Sold, Withdrawn from Sale |
| Winning bidder, award, Notice of Award | Approved buyer, acceptance, Notice of Acceptance |
| Bid references `BID-…` | Offer references `OFR-…` (older references keep their prefix) |
| Anti-sniping, visible highest bid and ranking | Not used |

Emails and in-app notifications use the same wording. Legal documents are never reworded automatically: they are shown
exactly as published.

## Setting up a property (Admin → Properties → Edit)

**Sale method**
- **Sealed offers**: offers are collected until the end of the offer period. Then you review buyers, mark one
  **Qualified** and recommend the sale for approval, as with bidding.
- **Negotiated sale**: offers can come in at any time. On **Offers & Evaluation**, each current offer has a **Respond** menu:
  - **Accept for review**: stops new offers and moves the property to Under Review.
  - **Send counter-offer**: the amount must be higher than the offer. The buyer can accept it in one click, which records
    a revised offer with the same payment terms, or make a different offer.
  - **Decline offer**: the buyer is told and may revise their offer.
- **First come, first served**: the first valid offer at or above the selling price **reserves** the property right away.
  Other buyers see "Reserved" and can no longer make offers. If the buyer does not comply, for example the reservation
  fee is not paid, use **Release reservation & reopen offers**. Offers reopen if the offer period has not ended.

**Payment terms**: tick which ones buyers may choose: **Spot cash**, **Installment** or **Bank financing**. Optionally set the
minimum down payment (%) and the maximum installment months. The buyer's choice is recorded with the offer, shown on the
acknowledgment, the admin pages and the approval page, and included in the offer's integrity hash.

**Reservation fee**: an amount and the number of days to pay it. It falls due when a first-come-first-served offer
reserves the property, or when an offer is approved for the other methods. The buyer gets an email and a dashboard
prompt and submits the payment reference under **Pay reservation fee**. Admins reconcile it under **Admin → Payments**.

Sale method, payment terms and reservation fee are locked once offers exist, like the other sale rules.

Every sale still ends with the usual two-person approval: one officer recommends and another approves.

## Updating an existing installation

Upload the new files over the old ones. On the first page load the database is updated automatically: new columns and the
`offer_decisions` table are added, and the update is recorded in the audit trail. No manual SQL is needed.
