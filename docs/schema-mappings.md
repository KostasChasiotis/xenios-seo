# Structured data mapping guide

Xenios SEO 1.1.0 incorporates the modular schema definitions from Xenios Schema. The new engine has no built-in post-type/schema assignments and no automatic graph nodes. Create enabled mappings explicitly at **Settings > Xenios SEO Schema** (also linked from Settings > Xenios SEO).

## Create a mapping

1. In the mapping list select **Add New Schema**, choose a schema type and click **Continue**. Give it a descriptive mapping name. To edit an existing mapping, click its name or **Edit** in the list.
2. Choose its scope: all supported public pages, a singular post type, a taxonomy archive, a post-type archive, the posts index, or the homepage. For post type/taxonomy scopes choose the target. Each mapping has an independent permanent ID; several mappings of the same schema type are valid.
3. Use **Map field** to activate only the properties needed. Remove a property to stop mapping it. The ACF-style property table is generated from the schema blueprint, including nested objects and object lists. Each mapped row summarizes its source and value; click the property name to expand its controls and child property table. Existing mapped properties start collapsed; newly mapped properties open for editing. Nested list tables identify the active repeater source. Google importance labels are guidance from the original blueprint, not a rich-results eligibility guarantee.
4. Select a source. Expand **Advanced settings** for optional array paths and transformations (where applicable). The row summary updates as you edit. Expanded property rows and advanced controls retain their state during structural edits in the current editor session; this UI state is not saved. `none` uses the blueprint's built-in type conversion. Invalid or empty scalar values are omitted; schema-specific validation suppresses incomplete nodes. Static image and image-list fields support the native WordPress Media Library. **Select image** replaces a single image; **Add images** appends distinct attachment IDs to an image list without removing manual URLs. Upload or select existing images in the modal; the current value remains directly editable as an ID or URL (one per line for lists). Deleted attachments are omitted on render. Static URL lists such as `sameAs` accept URLs only. Controlled values (currently Offer availability and price currency) use a dropdown generated from the schema blueprint. Other sources, including ACF, remain available. Availability accepts a valid Schema.org member URI or short member name (use the default `none` transformer for short names); legacy `http://schema.org/` URIs normalize to HTTPS. Unknown availability values are omitted, rather than invalidating the entire Offer. Existing saved mappings are not rewritten.
5. Select **Save schema mapping** to return to the list. Only this mapping is changed. Disabling a mapping retains its configuration; deleting it requires confirmation from the list. Reload before saving if the central configuration changed in another session. The list displays name, type, scope, status and mapped top-level property count. Existing mapping IDs, references and local overrides remain unchanged.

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

ACF is optional. Enter the field **name or key** as registered in ACF, not a label; enter the subfield name for repeater row sources. Raw values avoid executing WYSIWYG content filters or shortcodes. Image/gallery fields and relationship/post-object fields can be converted with image and public-post transformers. To extract part of an array, use a dot-separated path (e.g. `lat`, `address.city`, `0`). Arbitrary plugin options, protected metadata, password fields and private author attributes are deliberately unavailable. Only administrators with `manage_options` may author schemas because mappings publish data to the public website. Always map public information only.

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

## Example: tourism website

These are illustrative field names; use the actual names/keys from your website.

| Mapping | Scope | Example properties |
| --- | --- | --- |
| Organization | Global | Name → site option `blogname`; URL → `home`; logo → `custom_logo`; `sameAs` → static public profile URLs |
| Tour Product | Post type `tour` | Name → `post_title`; description → SEO description; image → featured image; nested Offer price → actual ACF price field; priceCurrency → `EUR`; seller → reference to Organization |
| TouristTrip | Post type `tour` | Name → post title; provider → Organization reference; itinerary → nested ItemList with `itemListElement` loop |
| Tour FAQPage | Post type `tour` | `mainEntity` → repeat over the actual ACF FAQ repeater; Question name → question subfield; nested Answer text → answer subfield |
| TouristAttraction | Appropriate attraction post type | Name → post title; address → nested PostalAddress; geo → nested GeoCoordinates using ACF coordinate fields or paths |

For the itinerary, choose the repeater source on `itemListElement`, map `position` to `loop_index` and map the other ListItem fields from each row. `item` can be a nested TouristAttraction (e.g. public relationship ID → `post_title` / `post_url` transformers) or a reference to another applicable mapping. For FAQs or other finite lists without ACF, use the **Manual items** list mode. Only map content which is actually shown to visitors and use genuine offers and prices. Valid Schema.org markup does not necessarily qualify for a Google rich result.

## Individual overrides

Open an existing post/page/CPT or a taxonomy term. The **Xenios SEO — Structured data** metabox or term-edit section provides:

- **Inherit:** use the central configuration and any later central edits; no override record is saved.
- **Disable:** omit this specific mapping on the current content.
- **Replace fields:** start from a copy of the inherited mapping and edit its properties locally. This replaces the field tree; subsequent changes to that central field tree do not merge into the local replacement.
- **Add schema:** create an independent local mapping without modifying the centrally configured rules.

Choose Inherit or remove an added schema to clear its override. Expanded or collapsed local schema cards and property rows keep their state when other cards or fields are added or removed. Empty override sets are deleted from the database. The same schema metabox is used in both Classic Editor and Gutenberg; it is separate from the existing SEO controls. Taxonomy rules apply to archives, not posts merely assigned to a term. An assigned posts page uses the posts-index scope rather than the singular-page scope.

## Rendering and storage

The central option `xseo_schema_mappings` is created only when a mapping is saved and is non-autoloaded. One optional `_xseo_schema_overrides` meta value per post or term holds its local actions. No custom tables, separate schema posts, persistent render caches, background tasks, crawler or third-party requests are introduced. Runtime resolves only matching enabled mappings, builds valid nodes with one `@graph` and safely JSON-encodes it in the page head. Global static/site-option mappings use a site-wide entity ID; content-dependent templates and local replacements use the page's identity plus mapping ID. References resolve only valid active mappings of the expected type; missing or disabled references are omitted. Paginated archives use their actual page identity. Author/date archives support global mappings. Search, feeds, embeds, 404s, previews, private/protected content and known conflicting SEO plugins are excluded.

Guardrails: up to 100 central mappings, 100 overrides per content item, 100 list rows, depth-limited field trees and a per-request resolution budget. Configurations are limited to 512 KiB per saved payload. These are deliberate safety limits for a lightweight configuration-oriented plugin. Central saves check a revision fingerprint against stale edits; this is an optimistic check, not a database transaction. Local override saves follow normal WordPress editing/locking.

## Add a new schema class

The classes are in `includes/Schema/Schemas/`. Implement `XeniosSEO\Schema\Core\Schema` with `slug()`, `type()`, `label()`, `blueprint()`, `validate()` and `assemble()`. Use `SchemaField`, `FieldValueType` and the value objects. For a constrained scalar field, declare `enumeration: MyBackedEnum::class` in the field definition. The enum supplies static dropdown choices and runtime normalization; image and image-list types receive the native media picker automatically. Keep retrieval of WP/ACF values in the source/resolution layers. For a nested typed reference, use the base `nested()` assembly helper. Register a class through `xseo_schema_classes`, for example:

```php
add_filter('xseo_schema_classes', static function (array $classes): array {
    $classes[] = MyTourSchema::class;
    return $classes;
});
```

Only registered, admin-selectable schema modules can be used as root mappings; the remaining definitions are reusable nested components. Root schemas: Organization, Person, WebSite, WebPage, CollectionPage, BlogPosting, Product, TouristTrip, TouristAttraction and FAQPage. There is no unrestricted raw JSON-LD or arbitrary Schema.org property editor in this release.

## Upgrading from standalone Xenios Schema

Xenios SEO reuses the schema class architecture but the mapping storage and mapping editor differ. Old custom-post-type mapping records are not automatically imported or deleted. Recreate the desired mappings in the new interface (no default rules are generated). If the standalone plugin is active, Xenios SEO suppresses its own structured data and shows an admin warning so the two graphs do not overlap. Deactivate the old schema plugin when ready to switch. Do not uninstall the standalone plugin until its configurations have been backed up.

PHP 8.1+ is required for the retained enums, readonly properties and typed modular definitions. PHP 8.5 is not required. The existing automated Docker baseline remains PHP 8.3 / WordPress 6.8.3. Manual browser verification in WordPress and real ACF Pro field/repeater validation remain separate release checks; the included ACF unit fixtures test raw-value shapes but do not install ACF Pro.
