# Storefront visual refresh — 27 October 2026

The revised storefront uses a retail catalog layout: a compact utility/header/navigation stack, a photographic category banner, photographic department links, a persistent desktop filter column, and restrained product rows. Headings describe products and services directly. Rounded promotional cards, decorative gradients and CSS-drawn devices were removed.

References reviewed:

- [KEH storefront](https://www.keh.com/) and [catalog](https://www.keh.com/shop): department navigation, clear condition information and a separate sell/trade entry.
- [Adorama pre-owned](https://www.adorama.com/Used) and [storefront](https://www.adorama.com/): prominent search, category-led browsing and product-focused information hierarchy.

The reference pages were readable through web search/open. Direct headless-browser screenshots encountered the sites' automated-access restrictions; those blocked screens were not treated as visual references.

## Editorial photographs

Photos are downloaded into `public/images/editorial` so page rendering does not depend on third-party image requests. They illustrate departments and services, not the condition or identity of a particular listed device.

| Local image | Source |
| --- | --- |
| `workstation.jpg` | [Unsplash original](https://images.unsplash.com/photo-1496181133206-80ce9b88a853) |
| `phone.jpg` | [Unsplash original](https://images.unsplash.com/photo-1511707171634-5f897ff02aa9) |
| `laptop.jpg` | [Unsplash original](https://images.unsplash.com/photo-1517336714731-489689fd1ca8) |
| `tablet.jpg` | [Unsplash original](https://images.unsplash.com/photo-1544244015-0df4b3ffc6b0) |
| `watch.jpg` | [Unsplash original](https://images.unsplash.com/photo-1523275335684-37898b6baf30) |
| `camera.jpg` | [Unsplash original](https://images.unsplash.com/photo-1516035069371-29a1b244cc32) |

Source license: [Unsplash License](https://unsplash.com/license), reviewed on 27 October 2026.

Product cards and product details display the listing's own `image_url`. Missing, invalid or failed image URLs show an explicit photo-pending placeholder. Generic editorial photography is not substituted for a specific listed device.
