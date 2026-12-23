# Demo data for testing business processes

Load it (adds its own company, never touches other companies, safe to run twice):

    php artisan migrate
    php artisan db:seed --class=DemoDataSeeder

Sign in at `/login`, then pick **Bukid Multi-Purpose Cooperative (Demo)** in the company switcher.
Every login uses the password `password`.

| Login | Role | Linked employee |
|---|---|---|
| admin@clierp.test | Admin (everything) | |
| accountant@clierp.test | Accountant | Maria Santos |
| purchasing@clierp.test | Purchasing | Jose Reyes |
| warehouse@clierp.test | Warehouse | Ana Cruz |
| dispatcher@clierp.test | Dispatcher | |
| sales@clierp.test | Sales | Jenny Ocampo |
| hr@clierp.test | HR | Lorna Aquino |
| auditor@clierp.test | External auditor (view only) | |

## What is loaded

Master data, then real documents run through the same services the screens use, so each hand-off is genuine (nothing is written to a table directly). Dates are relative to the day you seed.

- **Setup:** all modules on, 9 contacts-linked employees in 5 departments, 7 customers, 6 vendors, 8 products with min/max levels, 2 warehouses (MAIN, STORE), 3 vehicles, 4 commission plans, 3 salespeople, 3 price rules. Members' share capital of ₱3,000,000 is banked.
- **Purchase to inventory to accounting**
  - `PO` Agri Supply Center, 150 urea: approved, received, billed with 1% EWT, **paid in full**.
  - `PO` Luzon Feeds, hog and chicken feeds: received and billed, **still owed** (payables, aging).
  - `PO` PackRight, 1,500 boxes: **1,000 received**, 500 still expected.
  - `PO` NutriRice, 200 rice sacks: approved, **nothing received** (shows as incoming goods).
  - `PO` Golden Grain, sugar: **waiting for an approver**. A requisition for urea is **waiting for approval**.
- **Sales to inventory to accounting**
  - Barangay Dagat Coop, 40 rice (plus 4 free from the buy-10-get-1 promo): delivered by truck, invoiced, **paid and deposited** to the bank.
  - Hacienda Luntian, 30 hog feeds: delivered, invoiced, **unpaid**, with a credit note for 2 torn sacks.
  - Mabini Grocers, sugar and oil: delivered, invoiced, **part paid, payment waiting to be deposited**.
  - Golden Farm, 25 chicken feeds: approved and **reserved**, no delivery yet.
  - Sta. Rosa Bakery, 120 sugar: delivery **scheduled for tomorrow**, not yet out.
  - Two quotations (one sent, one draft). Jenny Ocampo's commission for the month is **generated and approved**.
- **Accounting:** three fixed assets with depreciation posted to last month, BIR filings 2550Q and 0619-E as drafts.

Checks that hold on this data (and are asserted in `tests/Feature/DemoDataSeederTest.php`): stock value equals the inventory account, customer balances equal receivables, the ledger balances, and every login can open every page.

## Processes to walk through

1. **Purchase to pay:** Purchasing creates a requisition for `UREA-50`, then RFQ, order, goods receipt (Warehouse), vendor bill, payment with EWT.
2. **Order to cash:** Sales makes a quotation for Hacienda Luntian, converts it to an order, approves it, delivers it, invoices it, receives payment, deposits it.
3. **Price rules:** order 10+ sacks of `RICE-25` for Lourdes Pascual (member price and free goods), 20+ `FEED-HOG` for the volume deal.
4. **Delivery:** Dispatcher schedules a delivery for an approved order on a vehicle and dispatches it.
5. **Credit control:** order above a customer's credit limit (Lourdes Pascual, 20,000) is blocked or held.
6. **Returns:** customer credit note; vendor return with debit memo.
7. **Stock control:** physical count, loss report, valuation, bin locations.
8. **Commissions:** after paying invoices, generate the month for Jenny Ocampo, approve, pay.
9. **Month end:** bank reconciliation, trial balance, financial statements, VAT return, SLSP, 2307, BIR filings, fixed asset depreciation, year-end close.
10. **People:** HR adds an employee, links a contact and a user, records resume and skills; only roles with payroll permission see pay.
