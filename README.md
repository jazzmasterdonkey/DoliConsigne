# DoliConsigne

*[Version française](README-fr.md)*

Deposit (*consigne*) on wine bottles for [Dolibarr](https://www.dolibarr.org) ERP/CRM.

Add a deposit amount per product. DoliConsigne then adds and maintains the deposit lines on draft customer orders and invoices, lets you refund the deposit when bottles come back, and shows each customer's deposit balance.

## Features

- **Deposit categories** (dictionary *Setup > Dictionaries > Deposit categories*): a code, a label and an amount per bottle (e.g. "Bottle 75 cl" 0.50, "Magnum" 2.00). Each product gets its category in the "Deposit category" field of its card (excluding tax). The amount is changed in one place.
- **Automatic deposit lines** on draft customer orders and invoices: one line per category ("Bottle 75 cl", quantity = bottles concerned). The lines follow every addition, change and deletion of a product line and stay at the bottom of the document. A credit note refunds the deposit together with the goods.
- **VAT configurable**: no VAT (security deposit, the default) or VAT at a configurable rate.
- **Per customer**: a "Deposit management" checkbox on the third party (extrafield, checked by default at creation). Customers without it get no deposit line, no zone on their delivery notes and no return deduction. A setup button enables it for existing customers.
- **Delivery note zone**: when deposit bottles are delivered, a box is added at the bottom of the delivery note PDF: one row per category (delivered x unit amount), a box for the driver to write the bottles returned and the amount, and the total to deduct. Also on the copy of the delivery note.
- **Returns per category**: the **Deposit returned** button (delivery note and draft invoice) opens a page with one field per category. On the invoice, bottles brought back outside a delivery ("returned directly") can be entered too. Each category becomes one negative line "Return ..." on the draft invoice. Not capped to the quantity delivered.
- **Deposit return without delivery**: *Billing > DoliConsigne > Deposit return* deducts returned bottles from the customer's most recent draft invoice, or creates a draft credit note containing only the deposit.
- **TakePOS**: the deposit lines appear in the till automatically (also for the generic customer, see setup). A "Deposit returned" button on the till screen opens a popup to enter the bottles brought back per category, added to the sale as negative lines. Without a sale in progress (customer who brings bottles back and buys nothing), a sale with only the return lines is created; paying it validates a credit note and records the refund, even when the customer has no earlier invoice. The same goes for a ticket with products where the returned bottles are worth more than the purchase: the difference is refunded on the payment method chosen, and the products sold leave the stock.
- **Balance per customer**: invoiced, refunded and remaining deposit, from validated invoices. Abandoned invoices do not count.
- **Update notice**: the version check of the module list announces a new release of DoliConsigne.
- **Standalone**: its own triggers, hooks, tables and pages. No dependency on any other custom module.
- Languages: French, English.

## Requirements

- Dolibarr 20.0 or later (tested on versions 20 to 24)
- Module *Shipments* for the delivery note features
- PHP 7.4 or later
- Module *Invoices* enabled; *TakePOS* for the till features

## Installation

1. Download `module_doliconsigne-x.y.z.zip` from the [latest release](https://github.com/jazzmasterdonkey/DoliConsigne/releases/latest) (not the "Source code" archive) and drop it in *Home > Setup > Modules > Deploy/Install external app/module*. You can also copy this folder to `htdocs/custom/doliconsigne`.
2. In *Home > Setup > Modules*, enable **DoliConsigne**. After an upgrade, disable and re-enable it so the new tables, hooks and extrafields are registered.
3. In *Setup > Dictionaries > Deposit categories*, create your categories (code, label, amount in your currency). The amount uses a dot or a comma.
4. Open the module setup: choose whether the deposit is subject to VAT and at which rate, and optionally the sales account for the deposit products. The deposit and return products of each category are created automatically on first use (button in the setup to create them right away).
5. If the deposit is not subject to VAT, point that account to a balance sheet account (deposits received) rather than a revenue account. Ask your accountant.
6. Fill in the "Deposit category" field on each wine product.

### Upgrading from 1.x

On activation, every distinct "Deposit (per unit)" amount found on the products becomes a category named "Deposit" followed by the amount and the products are attached to it. The old field and its data are kept (hidden from use). Existing automatic lines are replaced by lines of the new category products the next time their draft document is touched. The bottles returned entered on a delivery note with 1.x are attributed to the only category delivered; with several categories, enter them again.

## Usage

- **Selling**: add products to a draft order or invoice as usual. The deposit lines appear and update by themselves. Switch the automatic behaviour off in the setup if you prefer to manage lines by hand.
- **Taking bottles back**: with the **Deposit returned** button of the delivery note or of the draft invoice, or *Billing > DoliConsigne > Deposit return*, or the till button.
- **Cancelling a sale**: create a credit note from the invoice. It takes over the deposit and the returned bottles.
- **Following deposits**: *Billing > DoliConsigne > Deposit balance*.

## Delivery notes

The zone is added to the PDF **after** Dolibarr has generated it (hook `afterPDFCreation`), so it works with any delivery note model and touches no other module. Two placements, chosen in the setup:

- *Bottom of the last page*: drawn at a distance from the page bottom (default 60 mm) over a white box, tall enough for the number of categories delivered. Adjust the distance to your model so it falls under the table and above the free text and footer.
- *Extra page*: a page of its own, no risk of overlapping anything.

If the PDF cannot be rewritten the original is left untouched and the error is logged. When the delivery note model appends a copy of the document (pages stamped with a word, "COPIE" by default, configurable in the setup), the zone is added to the last page of the original **and** of the copy.

The returned quantities are entered on paper (written in the boxes) and then on screen with the **Deposit returned** button. They are stored per category in the table `llx_doliconsigne_return`; saving refreshes the draft invoices created from the same order.

## How it works

Each category owns two service products created by the module: the deposit product (label = category label) and the return product ("Return" followed by that label). Their labels follow the category label, so documents, PDFs and the till print one line per category without a second text line. Deposit lines carry the marker 500210 in `special_code`, return lines 500211. Only marked lines are created, changed or deleted by the module; lines added by hand, and those created by *Deposit return*, are left alone. The module acts on drafts only, so validated documents are never modified.

## Invoice PDF: returned deposit shown as a discount

Dolibarr's own invoice models (checked on `sponge`, 24.0.1) count every line with a negative total as a discount: the totals block then shows "Total HT before discount", "Total discount" and "Total HT". The returned deposit line is such a line, so its amount appears as the discount. The arithmetic is right and the line itself is labelled in the table. To remove those two rows from the PDF, set `MAIN_HIDE_AMOUNT_DISCOUNT` to 1 in *Setup > Other setup* (this hides them for genuine discounts too).

## Limits

- The zone position is a setting: it cannot know where your model's table ends. Check one real delivery note and adjust.
- Changing the amount of a category changes the draft documents when they are next touched, and the figures of the delivery note zone immediately. Validated invoices are never modified.
- Deposits are not added retroactively to documents that are already validated.
- The balance is an accounting balance: it does not check that a returned bottle was actually sold to that customer.
- TakePOS: the till integration was tested in a browser on blank installations of Dolibarr 20 to 24 (sale, cash and card payment, refund), without ticket printer, cheque or restaurant mode. If another module replaces the till ticket (hook `TakeposReceipt`), the deposit lines are printed the way that module prints invoice lines.

## Uninstalling

Disabling the module keeps the extrafield and its data. Existing deposit lines stay on their documents.

## License

GNU General Public License v3.0 or later, see [LICENSE](LICENSE).
