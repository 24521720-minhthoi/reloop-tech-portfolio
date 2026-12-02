# ReLoop administration workspace

The back office is independent of the retail storefront. Administrators land on
`/admin` after login; inspectors land on `/operations/trade-in`. A storefront
preview is available from the sidebar, with purchasing controls removed for
staff accounts. Role checks are enforced by Laravel, including for staff who
also have a buyer role. Customer accounts cannot read administrative APIs.

## Screens and real actions

| Screen | Capability |
| --- | --- |
| Overview | Paid-order revenue, customer/listing counts, incoming trade-ins, inspection, fulfillment, payout and return queues |
| Orders | Server search/filter/pagination, purchase snapshots, payment records, verified shipment and delivery, carrier/reference/address, shipping audit history and printing |
| Products | Server search/filter/pagination, editing title/price/description, uploading a real device photo and hiding/relisting eligible products |
| Inventory | Serial/IMEI search, ownership and stock state, passport revisions, acquisition price and publication from inspected stock |
| Models & categories | Model creation, brand/category creation and counts from actual inventory |
| Customers & staff | Search, role/status filters, order/trade-in history, permission changes and account locking |
| Trade-in operations | Search and stage filter, handover records, inspection checklist, final valuation and reverse-shipment updates |
| Payouts | Pending/processing/paid filters, seller-confirmed bank account, locked recipient and outgoing VietQR, mandatory successful-transfer attestation, unique bank reference and serial, idempotent reconciliation and inventory receipt |
| Returns | Search/filter/pagination, customer and evidence counts, existing private-evidence review and refund workflow |
| Support & disputes | Separate B2C/C2B cases, private three-party chat, evidence comparison, priority, compensation and linked return/refund resolution |
| Product reviews | Verified-purchase approval queue, rating statistics, moderation reasons and official store replies |
| Reports | 7/30/90-day date ranges, interactive daily revenue chart, refund reconciliation and CSV export |
| Settings | Persistent store/contact/reception/packing information, displayed on the support page |

Order fulfillment is stored separately from the purchase snapshot and financial
status. It cannot start before payment, skip a stage, overwrite a previous
shipment or proceed while an active return exists. Pending/reserved or sold
listings cannot be edited. Permission changes revoke existing tokens; an admin
cannot lock or demote themselves, and the last active administrator is protected.

The payout screen records an already performed and reconciled payment; it does
not call a bank. Carrier details record actual handover information; there is
no external carrier API or automatic pickup booking. Timeline wording reflects
this distinction. Uploaded product images are public; return evidence remains
on the private disk and authenticated download route.

## Visual direction and references

The user's supplied KEH screenshot is the main color and legibility reference:
white backgrounds, charcoal text/navigation, orange accents, restrained borders
and prominent purchase/sell actions. ReLoop keeps its own wordmark and content.
The storefront text is larger and darker; back-office tables use 14px body text,
clear headings, readable controls and mobile navigation.

Public documentation reviewed:

- [Shopify admin navigation](https://help.shopify.com/en/manual/shopify-admin/shopify-admin-overview): business sections and persistent sidebar navigation.
- [Shopify Home](https://help.shopify.com/en/manual/shopify-admin/shopify-home): operational tasks, sales metrics and recent activity.
- [WooCommerce order overview](https://woocommerce.com/document/managing-orders/overview-and-bulk-management/): order tables, searching and status filters.
- [WooCommerce order management](https://woocommerce.com/document/managing-orders/): separate order details and processing workflow.
- [KEH storefront](https://www.keh.com/): retail identity reference, alongside the user-provided screenshot.

Metrics and charts use real database records; there are no invented growth
percentages, sample orders or fake customers in the application. Positive-data
browser screenshots use isolated in-browser fixtures, not the working database.

## Validation

Run `docker compose exec -T app php artisan test` for backend tests (SQLite in
memory), `npm run test:frontend` for customer flows, `npm run test:admin` for
isolated administrative browser workflows and `npm run next:build` for the
production frontend. Browser tests require Chrome and a frontend at port 3000.
Administrative browser mutations are intercepted as fixtures and do not change
MySQL. Backend tests cover actual persistence and permission/transition rules.

Verified on 27 October 2026: 51 backend tests passed (485 assertions), customer
and administrative Chrome workflows passed, and Next.js/Vite production builds
completed. Live admin login and all administrative screens were also checked
against the working API without creating business records. A temporary product
photo was uploaded, fetched successfully through the Next/Nginx route, then
removed. Live warmed administrative GET requests measured 134–233 ms in that
check; login measured 597 ms. Test login tokens were revoked afterwards.
