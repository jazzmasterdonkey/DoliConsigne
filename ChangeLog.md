# Changelog

## 2.1.8
- Security: the actions of the *Deposit return* and setup pages are refused without a Dolibarr security token. A link prepared by someone else could create a credit note in the name of the user who clicked it.
- Security: a user restricted to their own customers (or an external user) no longer sees the deposit balance of the other customers, and can no longer enter returned bottles or create a credit note for them.
- The page *Deposit returned* refuses an invoice that is no longer a draft.
- The setup button enabling the deposit for all customers only touches the third parties of the current entity (Multicompany).
- Code aligned with the Dolibarr development rules.

## 2.1.7
- README in French (README-fr.md), shown in Dolibarr to users in French. The English README is brought up to date.

## 2.1.6
- The version check of the module list announces a new release of DoliConsigne.

## 2.1.5
- Credit note cancelling an invoice with returned bottles (TakePOS or invoice card): the "Return ..." lines are kept. They were removed, so the credit note gave back more than the customer had paid. Check the credit notes already created from such invoices.
- Credit note cancelling an invoice: the deposit is given back at the price invoiced, even if the category amount changed since, and also when the deposit management of the customer is off.
- Deposit balance: abandoned and replaced invoices no longer count.

## 2.1.4
- TakePOS: a ticket mixing products and returned bottles can be paid when the customer gets money back, even without an earlier invoice: the difference is recorded on the payment method chosen (Dolibarr 20 and 21 included).
- TakePOS: on such a ticket, the products sold leave the stock. TakePOS added them to it.
- Coming from 2.1.2 or earlier: disable and re-enable the module (new hook).

## 2.1.3
- TakePOS: a deposit refund without a sale can be paid even when the customer of the till has no earlier invoice (new installation). TakePOS refused the payment without any message.
- TakePOS: with Dolibarr 20 and 21, the payment of that refund is now recorded and the credit note is closed.
- TakePOS: the "Deposit returned" button works right after a finished sale: it starts a new one.
- Disable and re-enable the module after this upgrade (new hook).

## 2.1.2
- Orders and invoices: a deposit line stays a service when its quantity changes. It was turned into a product and offered for shipping. Lines of draft documents are corrected the next time the document is touched.
- Deposit return page: the free line ("Other") is now added to the draft invoice or the credit note.
- The "About" tab no longer fails.
- Setup: the link to the dictionary of the deposit categories works again.
- Dolibarr 20.0 or later is required: the delivery note features never worked on 19.0.
- Release workflow: the zip is attached even when the release already exists.

## 2.1.1
- A "Return ..." line can now be deleted on an invoice or in TakePOS: the bottles entered directly on the invoice for that category are forgotten, so the line is not created again. Returns recorded on a delivery note are changed from the delivery note.

## 2.1.0
- TakePOS: the "Deposit returned" button no longer needs a sale in progress. Without one, a sale holding only the return lines is created (same way TakePOS creates it for a first item); paid, TakePOS turns it into a credit note and refunds the customer.

## 2.0.2
- The obsolete product field "Deposit (per bottle)" from 1.x is hidden on activation (its data is kept).

## 2.0.1
- Delivery note zone: the "Returned" label no longer wraps with wide fonts (columns widened and shifted, "CHF" kept inside the box).

## 2.0.0
- Deposit categories (dictionary): a code, a label and an amount per bottle category. Each product gets a category (replaces the free amount per product; migration from 1.x on activation).
- One deposit line and one "Return ..." line per category, each with its own service product (label = category label), so every line prints on a single line everywhere.
- Delivery note zone: one row per category, with a hand-written or printed return and total to deduct.
- Returns entered per category on the delivery note and the draft invoice (new table `llx_doliconsigne_return`), plus bottles returned directly on an invoice.
- Deposit return page and credit note work per category.
- TakePOS: deposit lines on every sale (setting for the generic customer) and a "Deposit returned" button with a popup per category.
- Setup: sales account of the deposit products, TakePOS option, list of categories and products.

## 1.6.1
- Deposit lines now stay at the bottom of the document: when a consigned product is added after the deposit line already exists, the deposit line is moved below it (the return line stays last).

## 1.6.0
- Deposit lines print on a single line on invoices and orders: the automatic line has an empty description (the unit price has its own column), and the "deposit returned" line uses its own service "Retour consigne" (CONSIGNE_RETOUR). Existing lines are rewritten the next time their document is touched.
- Setup: ID of the return service, and the create button now creates both services.

## 1.5.0
- Delivery note zone: the return row now reads "Bottles returned [ ] x unit deposit = Total to deduct [ ] CHF", so the driver can do the calculation by hand. When the returned quantity is already entered, the value and the total are printed. With several deposit amounts in the delivery, the unit shown is the weighted average (prefixed with ~), the same one used on the invoice.

## 1.4.0
- The deposit zone is also added to the copy of the delivery note (pages stamped COPIE by the model), not only to the last page of the file. The stamp word is a setting.

## 1.3.1
- Fix: the returned deposit is no longer capped to the quantity delivered. A customer can bring back more bottles than the day's delivery; the extra bottles are deducted at the same weighted average deposit.

## 1.3.0
- "Deposit returned" button in the action bar of the delivery note and of draft invoices linked to a delivery: a small entry page, one value per delivery note, stored on the delivery note. The invoice line follows. The extrafield stays editable on the shipment card.
- New hook context `invoicecard`: disable and re-enable the module after upgrading.

## 1.2.0
- Deposit return page: new button "Deduct from the customer's draft invoice" adds a negative deposit line to the customer's most recent draft invoice, without a credit note. The credit note remains available, and is the fallback when there is no draft invoice.

## 1.1.0
- Per-customer option "Deposit management" (third party extrafield, checked by default at creation); setup button to enable it for existing customers.
- Deposit zone on delivery note PDFs (bottom of last page or extra page): delivered deposit bottles and amount, box for the bottles returned.
- Shipment extrafield "Deposit returned (bottles)", deposit delivered shown on the shipment card.
- The returned quantity becomes a negative "Deposit returned" line on the draft invoice created from the order.
- New hooks: `pdfgeneration`, `expeditioncard`. Disable and re-enable the module after upgrading.

## 1.0.0
- Product extrafield "Deposit (per unit)", excluding tax.
- Automatic deposit line on draft orders and invoices (one line per unit amount), driven by the module's own trigger.
- VAT configurable: no VAT (security deposit) or a configurable rate.
- Deposit return: draft credit note containing only the deposit.
- Deposit balance per customer.
- Standalone module: no dependency on any other custom module.
- Translations: fr_FR, en_US.
