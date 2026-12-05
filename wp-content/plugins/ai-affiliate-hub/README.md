# AI Affiliate Hub

## Social network integrations

Each social network must provide its own class implementing
`AiAffiliateHub\Integrations\Social\AdapterInterface`, then register it with
the `aah_social_network_adapters` filter. Only report capabilities that the
adapter actually implements. The starter plugin does not include network API
adapters and does not simulate API publishing.

When a network has no supported API integration, use the shared manual-link
normalizer or CSV parser:

```php
$result = ( new \AiAffiliateHub\Integrations\Social\ManualLinkAdapter() )
	->normalize( 'network-id', 'https://example.com/post', 'Post title' );

$result = ( new \AiAffiliateHub\Integrations\Social\CsvImporter() )
	->parse( "network,url,title\nnetwork-id,https://example.com/post,Post title\n" );
```

The CSV parser returns validated rows in `items` and row-specific validation
messages in `errors`. It does not publish posts, persist imported data, or call
network APIs. CSV files must have `network` and `url` columns; `title` is
optional.

## Affiliate clicks and conversion reports

Affiliate links are managed as the `Affiliate Links` post type under the plugin
menu. Each published link requires an HTTP(S) destination and is available at
`/go/{link-slug}`. A redirect records an internal click UUID, link, optional
WooCommerce product, referring article (when available), referring host, and
timestamp, then redirects to the configured affiliate URL. It does not add
tracking query parameters to that destination by default. A network-specific
integration that supports a sub-ID can use the `aah_affiliate_redirect_url`
filter to map the internal click ID to that network's documented parameter.
No generic parameter is invented. No IP address or user agent is stored.

Singular-page loads are counted in daily aggregate rows without visitor IDs;
the dashboard's CTA click rate is attributed redirect clicks divided by those
page loads and is therefore non-unique. Traffic-source reports use the referring
host, not inferred campaign attribution.

Conversions and commission are recorded only from a validated CSV export of an
affiliate-network report. Required columns are `network`, `order_id`, `amount`,
`commission`, and `currency`; `click_id`, `country`, and `converted_at` are
optional. Re-importing the same network/order ID updates the existing row.
Currency totals are always grouped by currency. Top-article conversion
attribution is available only when the report's click ID matches an internal
click UUID; the click ID is not automatically sent to merchants or networks.

## Shopee Affiliate products

The `Shopee Products` screen uses Shopee Vietnam's official Affiliate Open API
GraphQL endpoint (`https://open-api.affiliate.shopee.vn/graphql`). Enter the
App ID and App Secret supplied for your Shopee Affiliate Open API integration
in **AI Affiliate Hub > Shopee Products**. The plugin signs each request with
HMAC-SHA256; it does not require a login session or browser cookie. Keep the
App Secret private. Shopee must enable Affiliate Open API access for your
account, including the `productOfferV2` operation.

The importer reads product data from `data.productOfferV2.nodes`, including
`offerLink`, and requests pages sequentially. New offers are always saved as
draft Affiliate Links and are never published automatically. Manual imports
and scheduled sync share a limit of 100 new products per site-local day;
existing products can still be updated. Duplicate Shopee item IDs are skipped.
Bulk import generates Vietnamese descriptions with the configured OpenAI
account; API usage may incur charges. The Open API product-offer fields used
here do not include video metadata, so new products may have no video. Existing
video metadata is preserved when a sync response does not provide it. Products
appear wherever the `[aah_shopee_products]` shortcode is placed. The product
title, image, video, and purchase button use the tracked `/go/{link-slug}`
redirect to open the Shopee offer in a new tab.

The plugin schedules a daily sync for 23:00 in the WordPress site timezone
when API credentials are configured. Existing offers are matched by Shopee
item ID and updated without changing their publication status; newly found
offers are added as draft Affiliate Links. Products no longer returned by
Shopee are not deleted, and existing descriptions are preserved. The sync
processes one page per WP-Cron event.
WordPress cron is traffic-triggered, so it may start late on a quiet site; use
a server cron that invokes `wp-cron.php` for a reliable 23:00 start.

## AI product and social content

Configure an OpenAI API key under `AI Affiliate Hub > AI Content`. On an
Affiliate Link edit screen, use `Generate content with AI` to create a Vietnamese
product description, Facebook caption, TikTok caption, and short TikTok video
script based on the product title. Generated text is saved as editable post
metadata; save the post after editing. Only the product title is sent to OpenAI.
The plugin does not publish content to Facebook or TikTok, and API usage may
incur charges on the configured OpenAI account.
