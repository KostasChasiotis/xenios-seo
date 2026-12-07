# Structured data mapping guide

Xenios SEO 1.1.0 incorporates the modular schema definitions from Xenios Schema. The new engine has no built-in post-type/schema assignments and no automatic graph nodes. Create enabled mappings explicitly at **Xenios SEO > Schema Mappings**.

## Create a mapping

1. In the mapping list select **Add New Schema**, choose a schema type and click **Continue**. Give it a descriptive mapping name. To edit an existing mapping, click its name or **Edit** in the list.
2. Choose its scope: all supported public pages, a singular post type, a taxonomy archive, a post-type archive, the posts index, or the homepage. For post type/taxonomy scopes choose the target. Each mapping has an independent permanent ID; several mappings of the same schema type are valid.
3. Use **Map field** to activate only the properties needed. Remove a property to stop mapping it. The ACF-style property table is generated from the schema blueprint, including nested objects and object lists. Each mapped row summarizes its source and value; click the property name to expand its controls and child property table. Existing mapped properties start collapsed; newly mapped properties open for editing. Nested list tables identify the active repeater source. Google importance labels are property-level guidance, not a rich-results eligibility guarantee. See [schema coverage](schema-coverage.md).
4. Select a source. Expand **Advanced settings** for optional array paths and transformations (where applicable). The row summary updates as you edit. Expanded property rows and advanced controls retain their state during structural edits in the current editor session; this UI state is not saved. `none` uses the blueprint's built-in type conversion. Invalid or empty scalar values are omitted; schema-specific validation suppresses incomplete nodes. Static image and image-list fields support the native WordPress Media Library. **Select image** replaces a single image; **Add images** appends distinct attachment IDs to an image list without removing manual URLs. Upload or select existing images in the modal; the current value remains directly editable as an ID or URL (one per line for lists). Deleted attachments are omitted on render. Static URL lists such as `sameAs` accept URLs only. Controlled values (including Offer availability, price currency, weekday, author and reviewed-item types) use a dropdown generated from the schema blueprint. Other sources, including ACF, remain available. Availability accepts a valid Schema.org member URI or short member name (use the default `none` transformer for short names); legacy `http://schema.org/` URIs normalize to HTTPS. Unknown availability values are omitted, rather than invalidating the entire Offer. Existing saved mappings are not rewritten. Static date fields use a native calendar input; time fields use a native time input. Date/time fields allow a date alone, or a date with time and optional UTC offset (blank means the WordPress site timezone; explicit offsets such as `+02:00` or `Z` are supported). Compatible legacy values are displayed in the picker without changing stored data, and unrepresentable legacy values remain visible as a notice until deliberately replaced or cleared. ACF and other dynamic sources are unchanged.
5. Select **Save schema mapping** to reload the edit screen. Only this mapping is changed. Disabling a mapping retains its configuration; deleting it requires confirmation from the list. Reload before saving if the central configuration changed in another session. The list displays name, type, scope, status and mapped top-level property count. Existing mapping IDs, references and local overrides remain unchanged.

## Transfer mappings between websites (1.2.1+)

1. Open **Xenios SEO > Import / Export > Schema** and select **Export mappings**. Save the JSON file. It contains every central mapping (including disabled ones), stable mapping IDs and references, static configuration and field definitions, but no resolved dynamic values, post/term overrides, individual SEO settings, media files or content. Keep files containing business information private.
2. On the destination, open the same screen, choose the JSON file and select **Import mappings**. The destination must have the relevant schema classes registered. Imports are administrator-only, nonce-protected and checked using the same mapping validation as normal edits. Invalid files, duplicate IDs, stale revisions and conflicting definitions fail before a save. All existing mappings are kept; identical definitions are skipped without changing their enabled status. IDs are never regenerated, so intra-file references remain intact.
3. New mappings are disabled. Static image/attachment IDs and direct static values using post-ID transformers are cleared by default, including in nested/manual items. Explicit HTTP(S) URLs are retained; a simple mixed image list retains its valid URL entries and drops IDs. If restoring into the same database, explicitly choose **Retain static media and post IDs** to keep the original values. This does not activate the imported mappings. No image is downloaded or copied.
4. Review the new definitions: static business details and URLs are not rewritten, field names/keys and scope slugs must exist on the destination, and imported references may target missing or disabled mappings. Review any custom static arrays, source paths and site-specific values too. Select local media, update business information, test the mappings and enable the desired ones. Existing local overrides are left untouched; an override referring to a restored central ID can become active again when enabled.

The export is a compact versioned JSON configuration file, not a full site backup. Import is additive, not a replace/restore operation for existing IDs. A different definition with an existing ID rejects the whole file; resolve that conflict deliberately before retrying. No new database table, option, transient, job or frontend processing is introduced. The existing 100-mapping/512 KiB configuration limits apply to the combined configuration, with a small allowance for the file envelope. Stale-save protection follows the existing optimistic revision check, not a cross-request database transaction.

### Sources

| Source | Value |
| --- | --- |
| `static` | Literal value; lists may contain one value per line |
| `post_field` | Current post title, saved excerpt/content, ID, dates, permalink or featured-image ID |
| `seo` | Resolved Xenios title, description, canonical URL or social-image ID |
| `acf_field` | A registered ACF field's raw value on the current post or term |
| `acf_repeater` | A registered repeater source for object-list loops |
| `acf_sub_field` | Named field of the current repeater row, or nested array using an optional path |
| `loop_index` | One-based list position |
| `term_field` | Current term name, description, slug or URL |
| `taxonomy` | Names of assigned terms in a public, viewable taxonomy; use a numeric array path to select a single name |
| `author_field` | Public author display name, biography or website |
| `site_option` | Allowlisted site name, tagline, home/site URL, site icon or custom-logo attachment ID |
| `post_meta` | Explicitly allowlisted, unprotected custom post meta |

ACF is optional. Enter the field **name or key** as registered in ACF, not a label; enter the subfield name for repeater row sources. Raw values avoid executing WYSIWYG content filters or shortcodes. Flexible-content rows are restricted to the registered layout and its declared fields; password fields are omitted at any known nested level. Compound fields without usable definitions are omitted. Valid declared names and raw-key paths in flexible layouts remain supported. Image/gallery fields and relationship/post-object fields can be converted with image and public-post transformers. To extract part of an array, use a dot-separated path (e.g. `lat`, `address.city`, `0`). Arbitrary plugin options, protected metadata, password fields and private author attributes are deliberately unavailable. Only administrators with `manage_options` may author schemas because mappings publish data to the public website. Always map public information only.

To allow a specific custom meta field from trusted plugin/theme code (only use public data):

```php
add_filter('xseo_schema_public_post_meta', static function (array $keys, WP_Post $post): array {
    if ($post->post_type === 'tour') {
        $keys[] = 'public_tour_price';
    }
    return $keys;
}, 10, 2);
```

No arbitrary functions or PHP expressions are executed from mapping configuration. Registered ACF field values are fetched only for matched mappings and are cached within the current render.

## ACF Google Map object mappings (2.1.0+)

When a schema field represents a `PostalAddress` or `GeoCoordinates` object (including a single address in Organization), use **Map field**, choose **ACF Google Map field** in the Object or List selector, and select the source. Enter the actual registered field name/key for the current post or taxonomy term, the current repeater subfield name, or a registered field name/key in the default ACF options-page storage (`option`). The options-page source is available only in these two object adapters, not as a general option reader. Custom options-page storage IDs are not supported.

Each object is configured separately. For example, the address can read `business_address` while geo reads `meeting_point`. Choose the same field in both objects only when that is intentional. Mapping either object does not add or modify the other. The manual nested-property mode remains available; switching modes deliberately replaces that object's mapping configuration.

| PostalAddress property | Saved ACF component |
| --- | --- |
| `streetAddress` | `street_name` (fallback `street_name_short`) followed by `street_number`, if present |
| `addressLocality` | `city` |
| `addressRegion` | `state`, falling back to `state_short` |
| `postalCode` | `post_code` |
| `addressCountry` | Two-letter `country_short`, falling back to `country` |

`GeoCoordinates` reads `lat` and `lng`, including zero. Both must be valid finite coordinates in their respective latitude/longitude ranges; otherwise the object is omitted. PostalAddress uses only available, valid components, never parses the formatted `address` string or reverse geocodes. Older maps with only formatted address and coordinates can produce geo but require a richer saved map value or manual address mappings for PostalAddress. Missing optional properties are omitted; the parent schema's existing validation still applies (e.g. LocalBusiness requires an address). The adapters read raw stored data; no Google requests, geocoding, database writes or frontend assets. Direct and options sources require registered `google_map` field definitions. Repeater subfields use the existing filtered row data and read only the supported map keys. Preview uses saved ACF values and the unsaved adapter configuration. Import/export transfers source selectors, not location values. Mapping files using this mode require Xenios SEO 2.1.0 or later.

ACF references: [Google Map field](https://www.advancedcustomfields.com/resources/google-map/) and [options-page values](https://www.advancedcustomfields.com/resources/get-values-from-an-options-page/). Use only location details intended to be public.

## Example: tourism website

These are illustrative field names; use the actual names/keys from your website.

| Mapping | Scope | Example properties |
| --- | --- | --- |
| Organization | Global | Name → site option `blogname`; URL → `home`; logo → `custom_logo`; `sameAs` → static public profile URLs |
| Tour Product | Post type `tour` | Name → `post_title`; description → SEO description; image → featured image; nested Offer price → actual ACF price field; priceCurrency → `EUR`; seller → reference to Organization |
| TouristTrip | Post type `tour` | Name → post title; provider → Organization reference; itinerary → nested ItemList with `itemListElement` loop |
| Tour FAQPage | Post type `tour` | `mainEntity` → repeat over the actual ACF FAQ repeater; Question name → question subfield; nested Answer text → answer subfield |
| TouristAttraction | Appropriate attraction post type | Name → post title; address → nested PostalAddress; geo → nested GeoCoordinates using ACF coordinate fields or paths; either object can instead use its own ACF Google Map adapter |

### Product aggregate rating

Map **Aggregate Rating** inside Product, then map **Rating Value** and at least one of **Rating Count** or **Review Count**. Counts must be non-negative integers, with at least one positive count. Map **Best Rating** and **Worst Rating** when using a different scale from the default 1–5; a rating must be within its scale. Static values and dynamic sources (including ACF fields) are supported. Empty or invalid rating objects are omitted; no rating or count is invented. Product needs its name and at least one valid Offer, AggregateRating or Review, so an incomplete rating does not suppress an otherwise valid Product with an Offer. Google merchant listings still require an Offer. Only map genuine product-specific ratings and counts visible on the page, not ratings aggregated from other websites.

For Product `brand`, map a nested Brand with its name (and optional logo), or choose **Reference another mapping** and select an active Organization or compatible subtype, such as TravelAgency, when that entity is also the product brand. The brand and seller may reference the same entity without duplicating it. Google's merchant-listing guide specifically documents `Brand.name`; a nested Brand is available if that format is needed. Missing, invalid and incompatible reference targets are omitted.

For the itinerary, choose the repeater source on `itemListElement`, map `position` to `loop_index` and map the other ListItem fields from each row. `item` can be a nested TouristAttraction (e.g. public relationship ID → `post_title` / `post_url` transformers) or a reference to another applicable mapping. For FAQs or other finite lists without ACF, use the **Manual items** list mode. Only map content which is actually shown to visitors and use genuine offers and prices. Valid Schema.org markup does not necessarily qualify for a Google rich result.

## Business, article and breadcrumb mappings

- Use the most specific supported business type. Map its name and physical address. For business hours, map `openingHoursSpecification` as a single object or as multiple manual/ACF repeater rows. In each row, select one or more days (or map an ACF checkbox/list), opens, closes and optional dates. Overnight hours and dated periods are supported. Do not fabricate coordinates or business hours.
- Article, BlogPosting and NewsArticle share all Google Article properties. For a single author, map the nested author name, type and profile URL; a legacy object without a type remains a Person. Choose Manual items or a repeater for multiple authors. For an existing Person or Organization mapping use Reference another mapping. Do not combine author names in a single value. Map post dates from the published/modified date sources to include timezone. Existing date-only values stay date-only.
- BreadcrumbList uses `itemListElement`: map the visible breadcrumb names and page URLs in manual order or from a repeater. Position is inferred from order when unmapped. At least two items are required. Only the last item may omit its URL. No automatic URL-derived breadcrumbs are generated.
- Standalone Review requires the reviewed item type/name (or a valid reference), a genuine reviewer and a rating. Product and LocalBusiness can instead contain nested reviews, where the parent supplies the item. Individual Rating accepts numbers, fractions and percentages; aggregate counts remain integers. Google does not award self-serving LocalBusiness/Organization review stars. Use only first-hand ratings and reviews visible on the page.
- Service is semantic markup, not a standalone Google rich-result category. Use a provider reference to a configured business and genuine service data.

For property coverage and scope boundaries see [schema-coverage.md](schema-coverage.md).

## Individual overrides

Open an existing post/page/CPT or a taxonomy term. The **Xenios SEO — Structured data** metabox or term-edit section provides:

- **Inherit:** use the central configuration and any later central edits; no override record is saved.
- **Disable:** omit this specific mapping on the current content.
- **Replace fields:** start from a copy of the inherited mapping and edit its properties locally. This replaces the field tree; subsequent changes to that central field tree do not merge into the local replacement.
- **Add schema:** create an independent local mapping without modifying the centrally configured rules.

Choose Inherit or remove an added schema to clear its override. Expanded or collapsed local schema cards and property rows keep their state when other cards or fields are added or removed. Empty override sets are deleted from the database. The Schema tab in the unified Xenios SEO metabox uses the same editor in both Classic Editor and Gutenberg. Term editors also contain SEO and Schema tabs in a single row. Tab visibility does not change the submitted fields or override permissions. Taxonomy rules apply to archives, not posts merely assigned to a term. An assigned posts page uses the posts-index scope rather than the singular-page scope.

## Rendering and storage

The central option `xseo_schema_mappings` is created only when a mapping is saved and is non-autoloaded. One optional `_xseo_schema_overrides` meta value per post or term holds its local actions. No custom tables, separate schema posts, persistent render caches, background tasks, crawler or third-party requests are introduced. Runtime resolves only matching enabled mappings, builds valid nodes with one `@graph` and safely JSON-encodes it in the page head. Runtime limits include 100 items per object list, 250 items per scalar/image list, 256 KiB per source string, 20,000 resolved fields, 20,000 visited raw values, 4 MiB of visited source strings and a 2 MiB encoded graph. Registered ACF compound traversal has a separate 20,000-item budget. A mapping that exceeds a processing or graph budget is omitted; other nodes remain when budget allows, and preview reports the failure. These limits bound Xenios processing, not memory allocated internally by WordPress, ACF or third-party hooks. Global static/site-option mappings use a site-wide entity ID; content-dependent templates and local replacements use the page's identity plus mapping ID. References resolve only valid active mappings of the expected type or a supported subtype; missing or disabled references are omitted. Paginated archives use their actual page identity. Author/date archives support global mappings. Search, feeds, embeds, 404s, previews, private/protected content and known conflicting SEO plugins are excluded.

Guardrails: up to 100 central mappings, 100 overrides per content item, 100 list rows, depth-limited field trees and a per-request resolution budget. Configurations are limited to 512 KiB per saved payload. These are deliberate safety limits for a lightweight configuration-oriented plugin. Central saves check a revision fingerprint against stale edits; this is an optimistic check, not a database transaction. Local override saves follow normal WordPress editing/locking.

## Add a new schema class

The classes are in `includes/Schema/Schemas/`. Implement `XeniosSEO\Schema\Core\Schema` with `slug()`, `type()`, `label()`, `blueprint()`, `validate()` and `assemble()`. Use `SchemaField`, `FieldValueType` and the value objects. For a constrained scalar field, declare `enumeration: MyBackedEnum::class` in the field definition. The enum supplies static dropdown choices and runtime normalization; image and image-list types receive the native media picker automatically. Keep retrieval of WP/ACF values in the source/resolution layers. For a nested typed reference, use the base `nested()` assembly helper. Register a class through `xseo_schema_classes`, for example:

```php
add_filter('xseo_schema_classes', static function (array $classes): array {
    $classes[] = MyTourSchema::class;
    return $classes;
});
```

Only registered, admin-selectable schema modules can be used as root mappings; the remaining definitions are reusable nested components. Root schemas: Organization, LocalBusiness, TravelAgency, Restaurant, LodgingBusiness, Hotel, Person, WebSite, WebPage, CollectionPage, Article, BlogPosting, NewsArticle, Product, TouristTrip, TouristAttraction, FAQPage, BreadcrumbList, Service, Review, Event, VideoObject, VacationRental, TouristDestination and ProfilePage. There is no unrestricted raw JSON-LD or arbitrary Schema.org property editor in this release.

## Upgrading from standalone Xenios Schema

Xenios SEO reuses the schema class architecture but the mapping storage and mapping editor differ. Old custom-post-type mapping records are not automatically imported or deleted. Recreate the desired mappings in the new interface (no default rules are generated). If the standalone plugin is active, Xenios SEO suppresses its own structured data and shows an admin warning so the two graphs do not overlap. Deactivate the old schema plugin when ready to switch. Do not uninstall the standalone plugin until its configurations have been backed up.

PHP 8.1+ is required for the retained enums, readonly properties and typed modular definitions. PHP 8.5 is not required. The existing automated Docker baseline remains PHP 8.3 / WordPress 6.8.3. Manual browser verification in WordPress and real ACF Pro field/repeater validation remain separate release checks; the included ACF unit fixtures test raw-value shapes but do not install ACF Pro.

## Stateless JSON-LD preview (v1.2.2)

In a central mapping add/edit screen, use the **JSON-LD preview** section. Select the sample type and content type, then use the Sample content search-select field to search by title/name or numeric ID (up to 25 results). Choose a suggestion using the mouse or arrow keys and Enter. Clear the selection or change filters to choose a different sample. Homepage, posts index and post-type archive samples do not need a search. Click **Generate Preview** explicitly. The request uses your current unsaved central mapping, not the saved version of that mapping, and all other currently saved mappings. It respects scope, enabled status and the sample's saved local overrides. To preview an imported disabled mapping, temporarily enable it in the editor; no save is necessary. Choose another sample if a local replacement prevents testing central fields.

Choose **Selected mapping** for its node or **Complete graph** for all effective nodes and reference targets. Use the complete graph when checking links in external validators. Engine validation errors and mapped property omissions are shown below the result; they are not an exhaustive Schema.org or Google rich-result eligibility check. A mapped value may be absent because it is empty, invalid or omitted by a schema rule. Optional list entries may be omitted. The preview reflects saved source content and SEO values only, not unsaved post/term fields or unsaved local overrides. It is a first-page sample; archive SEO titles use the type label and site name without executing the frontend query, and query-dependent theme/plugin filters can differ. A conflicting SEO/schema plugin suppresses actual Xenios output; the preview explicitly notes hypothetical output in that case.

Only administrators with a valid session nonce can preview. Preview requests use existing config and revision validation and public samples; no preview options, metadata, transients, files or persistent preview caches are created by Xenios. No external calls are made by the preview implementation. Core and other plugins may perform their ordinary request/cache operations. Changes are saved only through Save Mapping. A successful save reloads the same mapping edit screen (including newly created mappings), with a fresh revision and notice. Deletion returns to the mapping list. Responses are limited to 4 MiB and discarded after editor changes; reload if the central configuration changed elsewhere.
