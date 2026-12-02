# ReLoop storefront and returns: reference notes

Reviewed on 27 October 2026 using the official sites below.

| Reference | Observed pattern | ReLoop implementation |
| --- | --- | --- |
| [Adorama storefront](https://www.adorama.com/) and [pre-owned](https://www.adorama.com/Used) | Prominent search, category navigation, a dedicated used area and a separate trade-in entry | Shared store header, visible sign-up, functional search/category/grade/price filters, editorial hero, product information and trade-in entry |
| [KEH sell](https://www.keh.com/sell) | Configure equipment, request a quote, ship for evaluation, then choose whether to sell | Four-step trade-in wizard, preliminary versus inspected price, inspection results, offer expiry and explicit acceptance/rejection |
| [KEH FAQ](https://www.keh.com/faq) | Customers can decline the evaluated offer and have their equipment returned | Confirmed recipient/address, a distinct reverse shipment and a timeline through delivery back to the customer |
| [Shopee request guide](https://help.shopee.vn/portal/4/article/79233) | Select a purchased item, reason, desired resolution and supporting photos/video | Return request opened from a paid order, private evidence uploads, review queue and customer timeline |
| [Shopee processing guide](https://help.shopee.vn/portal/4/article/190242) | Review determines whether a refund needs a physical return; return shipping and inspection are tracked | Staff approval, refund-only or return-and-refund branches, pickup/drop-off, receipt confirmation and refund reconciliation |

ReLoop uses its own branding, illustrations, wording and application code. The references inform information hierarchy and workflow; their commercial deadlines, warranty promises, promotions, logos and regional shipping policies are not ReLoop policies.

## Operational boundaries

- Shipment numbers beginning with `RLT-` are internal ReLoop references. Creating a case records a logistics workflow; it does not book an SPX/Shopee carrier shipment.
- Staff confirm shipment handoff, receipt and physical inspection. Access is enforced through API roles.
- Acceptance of a trade-in offer creates the existing acquisition/pending-payout records.
- An approved purchase return proceeds to refund processing after the necessary checks. `REFUNDED` requires staff to provide the reference for an actual completed refund; the application does not initiate a bank transfer.
- Automated carrier booking, signed carrier webhooks, payment-provider refunds and payout integration require the actual provider account, documented API and credentials.
- Evidence is stored on Laravel's private local disk. Only the case owner or an administrator can download it through an authenticated endpoint.
- New return tables are additive migrations. Existing shop data remains in use.
