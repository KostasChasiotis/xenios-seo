<?php

namespace XeniosSEO;

if (! defined('ABSPATH')) {
    exit;
}

class Frontend
{
    public static function init()
    {
        add_filter('pre_get_document_title', [__CLASS__, 'filter_document_title'], 20);
        add_filter('get_canonical_url', [__CLASS__, 'filter_canonical_url'], 20, 2);
        add_filter('wp_robots', [__CLASS__, 'filter_robots'], 20);
        add_action('wp_head', [__CLASS__, 'render_head_meta'], 1);
    }

    /** Do not publish metadata for previews, protected or non-public content. */
    private static function public_post_id(): int
    {
        if (Compat::conflicting_seo_active() || ! is_singular() || is_preview() || is_search() || is_feed() || is_404() || is_embed()) {
            return 0;
        }
        $post = get_queried_object();
        return $post instanceof \WP_Post && is_post_publicly_viewable($post) && $post->post_password === ''
            ? (int) $post->ID : 0;
    }

    /** Only actual, publicly viewable term archives, never feeds or search. */
    private static function public_term(): ?\WP_Term
    {
        if (Compat::conflicting_seo_active() || is_singular() || is_preview()
            || ! (is_category() || is_tag() || is_tax()) || is_search() || is_feed() || is_404() || is_embed()) {
            return null;
        }
        $term = get_queried_object();
        return $term instanceof \WP_Term && Meta::supports_taxonomy($term->taxonomy) ? $term : null;
    }

    /** Null = unsupported query; zero = latest-posts homepage; positive = posts page ID. */
    private static function posts_index_id(): ?int
    {
        if (Compat::conflicting_seo_active() || ! is_home() || is_singular() || is_preview()
            || is_search() || is_feed() || is_404() || is_embed()) {
            return null;
        }
        $mode = get_option('show_on_front');
        if ($mode === 'posts') {
            return 0;
        }
        $id = (int) get_option('page_for_posts');
        if ($mode !== 'page' || ! $id) {
            return null;
        }
        $page = get_queried_object();
        // Never use the current loop post, or expose a private/protected posts page.
        return $page instanceof \WP_Post && (int) $page->ID === $id && $page->post_type === 'page'
            && is_post_publicly_viewable($page) && $page->post_password === '' ? $id : null;
    }

    /** Shared SEO context. Resolve descriptions lazily, only when a mapping requests them. */
    public static function schema_context(): ?array
    {
        if (Compat::conflicting_seo_active() || is_preview() || is_search() || is_feed() || is_404() || is_embed()) { return null; }
        $post = self::public_post_id();
        $term = $post ? null : self::public_term();
        $index = ($post || $term) ? null : self::posts_index_id();
        if (! $post && ! $term && $index === null) {
            // Global mappings can also appear on public author/date/CPT archives.
            if (is_singular() || is_home() || is_category() || is_tag() || is_tax()) { return null; }
            $base = '';
            $kind = 'archive';
            $archiveType = '';
            if (is_post_type_archive()) {
                $type = get_queried_object();
                if (! $type instanceof \WP_Post_Type || ! $type->public || ! is_post_type_viewable($type)) { return null; }
                $base = get_post_type_archive_link($type->name);
                $kind = 'post_type_archive'; $archiveType = $type->name;
            } elseif (is_author()) {
                $base = get_author_posts_url(get_queried_object_id());
            } elseif (is_day()) {
                $base = get_day_link((int) get_query_var('year'), (int) get_query_var('monthnum'), (int) get_query_var('day'));
            } elseif (is_month()) {
                $base = get_month_link((int) get_query_var('year'), (int) get_query_var('monthnum'));
            } elseif (is_year()) {
                $base = get_year_link((int) get_query_var('year'));
            }
            if (! $base) { return null; }
            $url = self::archive_page_url($base, self::archive_page());
            return ['post' => null, 'term' => null, 'kind' => $kind, 'archive_type' => $archiveType, 'front' => false,
                'url' => $url, 'identity' => $url, 'title' => static fn() => Meta::plain_text(wp_get_document_title()), 'description' => ''];
        }
        return self::content_schema_context($post, $term, $index, is_front_page(), self::archive_page());
    }

    /** Same content context as the frontend, without changing the main query. */
    private static function content_schema_context(int $post, ?\WP_Term $term, ?int $index, bool $front, int $page, bool $sample = false): array
    {
        $id = $post ?: $index;
        $termLink = $term ? get_term_link($term) : '';
        $identity = $post ? get_permalink($post) : ($term ? self::archive_page_url(is_wp_error($termLink) ? '' : $termLink, $page) : self::archive_page_url($id ? get_permalink($id) : home_url('/'), $page));
        $canonical = $post ? (wp_get_canonical_url($post) ?: get_permalink($post)) : ($term ? self::term_canonical($term, $page) : self::index_canonical($index, $page));
        // Core's canonical filter is deliberately query-bound; explicitly apply the same
        // stored override for a first-page admin sample, without impersonating a query.
        if ($sample && $post) {
            $override = Meta::sanitize_canonical(get_post_meta($post, Meta::KEY_CANONICAL, true));
            if ($override !== '') { $canonical = $override; }
        }
        return [
            'post' => $id ? get_post($id) : null,
            'term' => $term,
            'kind' => $post ? 'post' : ($term ? 'term' : 'index'),
            'front' => $front,
            'url' => $canonical,
            'identity' => $identity,
            'title' => static fn() => $post ? self::compute_title($post) : ($term ? self::term_title($term, $page) : self::index_title($index, $page)),
            'description' => static fn() => $post ? self::compute_description($post) : ($term ? self::term_description($term) : self::index_description($index)),
        ];
    }

    /** Admin preview only: public first-page samples, no query/global mutations. */
    public static function schema_sample_context(string $kind, int $id = 0, string $type = ''): ?array
    {
        $static = get_option('show_on_front') === 'page';
        $home = $static ? (int) get_option('page_on_front') : 0;
        $index = $static ? (int) get_option('page_for_posts') : 0;
        if ($kind === 'homepage' || $kind === 'index') {
            if (! $static) {
                return self::content_schema_context(0, null, 0, true, 1, true);
            }
            $id = $kind === 'homepage' ? $home : $index;
            $kind = 'post';
            $type = '';
            if (! $id) { return null; }
        }
        if ($kind === 'post' && $id > 0) {
            $object = get_post($id);
            if (! $object instanceof \WP_Post || $object->post_type === 'attachment' || $object->post_status !== 'publish'
                || ! is_post_publicly_viewable($object) || $object->post_password !== '' || ! current_user_can('read_post', $id)) { return null; }
            $postType = get_post_type_object($object->post_type);
            if (! $postType || ! $postType->public || ($type !== '' && $type !== $object->post_type)) { return null; }
            if ($static && $id === $index && $object->post_type === 'page') { return self::content_schema_context(0, null, $id, false, 1, true); }
            return self::content_schema_context($id, null, null, $static && $id === $home, 1, true);
        }
        if ($kind === 'term' && $id > 0) {
            $term = get_term($id);
            if (! $term instanceof \WP_Term || ! Meta::supports_taxonomy($term->taxonomy) || ($type !== '' && $type !== $term->taxonomy) || ! current_user_can('edit_term', $id)) { return null; }
            return self::content_schema_context(0, $term, null, false, 1, true);
        }
        if ($kind === 'archive') {
            $object = get_post_type_object($type);
            if (! $object || ! $object->public || ! is_post_type_viewable($object) || ! $object->has_archive) { return null; }
            $url = get_post_type_archive_link($type);
            if (! $url) { return null; }
            return ['post' => null, 'term' => null, 'kind' => 'post_type_archive', 'archive_type' => $type, 'front' => false,
                'url' => $url, 'identity' => $url, 'title' => static fn() => Meta::format_title($object->labels->name), 'description' => ''];
        }
        return null;
    }

    private static function archive_page(): int
    {
        return max(1, (int) get_query_var('paged'));
    }

    /** Build a clean page URL from the archive permalink, not request parameters. */
    private static function archive_page_url($url, $page): string
    {
        if ($page <= 1 || $url === '') {
            return $url;
        }
        global $wp_rewrite;
        if (! $wp_rewrite->using_permalinks() || strpos($url, '?') !== false) {
            return add_query_arg('paged', $page, $url);
        }
        return user_trailingslashit(rtrim($url, '/') . '/' . $wp_rewrite->pagination_base . '/' . $page, 'paged');
    }

    private static function term_canonical(\WP_Term $term, ?int $page = null): string
    {
        $page ??= self::archive_page();
        // Never collapse different pages of an archive onto the page-one override.
        if ($page === 1) {
            $override = Meta::sanitize_canonical(get_term_meta($term->term_id, Meta::KEY_CANONICAL, true));
            if ($override !== '') {
                return $override;
            }
        }
        $link = get_term_link($term);
        return is_wp_error($link) ? '' : self::archive_page_url($link, $page);
    }

    private static function term_title(\WP_Term $term, ?int $page = null): string
    {
        $custom = (string) get_term_meta($term->term_id, Meta::KEY_TITLE, true);
        $title = trim($custom) !== '' ? $custom : Meta::format_title($term->name);
        return self::archive_title($title, $page);
    }

    private static function archive_title(string $title, ?int $page = null): string
    {
        $page ??= self::archive_page();
        if ($page > 1) {
            $title = ($title !== '' ? $title . ' - ' : '') . sprintf(__('Page %d', 'xenios-seo'), $page);
        }
        return $title;
    }

    private static function index_canonical(int $id, ?int $page = null): string
    {
        $page ??= self::archive_page();
        if ($id && $page === 1) {
            $override = Meta::sanitize_canonical(get_post_meta($id, Meta::KEY_CANONICAL, true));
            if ($override !== '') {
                return $override;
            }
        }
        $url = $id ? get_permalink($id) : home_url('/');
        if (! $url) {
            return '';
        }
        // The root URL omits index.php, but path-info pagination requires it.
        global $wp_rewrite;
        if (! $id && $page > 1 && $wp_rewrite->using_index_permalinks()) {
            $url = rtrim($url, '/') . '/' . $wp_rewrite->index . '/';
        }
        return self::archive_page_url($url, $page);
    }

    private static function index_title(int $id, ?int $page = null): string
    {
        return self::archive_title($id ? self::compute_title($id) : Meta::site_name(), $page);
    }

    private static function index_description(int $id): string
    {
        return $id ? self::compute_description($id) : self::description_from_text(get_bloginfo('description'));
    }

    private static function term_description(\WP_Term $term): string
    {
        $custom = (string) get_term_meta($term->term_id, Meta::KEY_DESCRIPTION, true);
        return trim($custom) !== '' ? $custom : self::description_from_text($term->description);
    }

    private static function compute_title($post_id): string
    {
        $custom = (string) get_post_meta($post_id, Meta::KEY_TITLE, true);
        return trim($custom) !== '' ? $custom : Meta::default_title($post_id);
    }

    public static function filter_document_title($title)
    {
        if ($title !== '') {
            return $title;
        }
        $post_id = self::public_post_id();
        $term = $post_id ? null : self::public_term();
        $index_id = ($post_id || $term) ? null : self::posts_index_id();
        if (! $post_id && ! $term && $index_id === null) {
            return $title;
        }
        $computed = $post_id ? self::compute_title($post_id)
            : ($term ? self::term_title($term) : self::index_title($index_id));
        // A pre_get_document_title result bypasses the normal core title formatting.
        return $computed !== '' ? esc_html($computed) : $title;
    }

    /** Filter WordPress's canonical link; do not add a second tag or redirect. */
    public static function filter_canonical_url($url, $post)
    {
        $post_id = self::public_post_id();
        if (! $post_id || ! $post instanceof \WP_Post || $post_id !== (int) $post->ID) {
            return $url;
        }
        $override = Meta::sanitize_canonical(get_post_meta($post_id, Meta::KEY_CANONICAL, true));
        return $override !== '' ? $override : $url;
    }

    /** Leave core and third-party restrictions intact when noindex is off. */
    public static function filter_robots(array $robots): array
    {
        $post_id = self::public_post_id();
        $term = $post_id ? null : self::public_term();
        $index_id = ($post_id || $term) ? null : self::posts_index_id();
        $source_id = $post_id ?: $index_id;
        $noindex = $source_id ? get_post_meta($source_id, Meta::KEY_NOINDEX, true)
            : ($term ? get_term_meta($term->term_id, Meta::KEY_NOINDEX, true) : false);
        if (Meta::sanitize_noindex($noindex)) {
            unset($robots['index']);
            $robots['noindex'] = true;
        }
        return $robots;
    }

    /** Derive text from stored content only; never execute blocks or shortcodes. */
    protected static function compute_description($post_id): string
    {
        $custom = (string) get_post_meta($post_id, Meta::KEY_DESCRIPTION, true);
        if (trim($custom) !== '') {
            return $custom;
        }

        return self::fallback_post_description($post_id);
    }

    /** Shared with the admin preview; custom meta is intentionally excluded. */
    public static function fallback_post_description($post_id): string
    {
        foreach (['post_excerpt', 'post_content'] as $field) {
            $text = (string) get_post_field($field, $post_id, 'raw');
            if ($text === '') {
                continue;
            }
            $text = self::description_from_text($text);
            if ($text !== '') {
                return $text;
            }
        }
        return '';
    }

    public static function description_from_text($text): string
    {
        $text = strip_shortcodes((string) $text);
        // Retain word boundaries between HTML blocks and remove block comments.
        $text = preg_replace('~<!--.*?-->|</(?:p|div|h[1-6]|li|ul|ol|blockquote|section|article|td|tr)\s*>|<br\b[^>]*>~is', ' ', $text) ?? '';
        $text = html_entity_decode(wp_strip_all_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        return self::trim_chars($text, 160);
    }

    protected static function trim_chars($text, $limit): string
    {
        if (mb_strlen($text, 'UTF-8') <= $limit) {
            return $text;
        }
        $cut = mb_substr($text, 0, $limit - 1, 'UTF-8');
        $next = mb_substr($text, $limit - 1, 1, 'UTF-8');
        if (! preg_match('/\s/u', $next)) {
            $boundary = preg_replace('/\s+\S*$/u', '', $cut);
            if ($boundary !== '') {
                $cut = $boundary;
            }
        }
        return rtrim($cut, ' .,;:!?') . '…';
    }

    private static function tag($attribute, $name, $value, $url = false)
    {
        if ($value === '' || $value === false || $value === null) {
            return;
        }
        $escaped = $url ? esc_url($value) : esc_attr($value);
        if ($escaped !== '') {
            echo '<meta ' . $attribute . '="' . esc_attr($name) . '" content="' . $escaped . '" />' . "\n";
        }
    }

    /** Resolve the featured image, then the site fallback, for both output and preview. */
    public static function social_image(int $source_id): array
    {
        $thumb_id = $source_id ? (int) get_post_thumbnail_id($source_id) : 0;
        $thumb_url = $thumb_id ? wp_get_attachment_image_url($thumb_id, 'full') : false;
        if (! $thumb_url) {
            $thumb_id = (int) get_option(Meta::OPTION_THUMBNAIL, 0);
            $thumb_url = $thumb_id ? wp_get_attachment_image_url($thumb_id, 'full') : false;
        }
        $alt = $thumb_url ? Meta::plain_text(get_post_meta($thumb_id, '_wp_attachment_image_alt', true)) : '';
        return ['id' => $thumb_url ? $thumb_id : 0, 'url' => $thumb_url ?: '', 'alt' => $alt];
    }

    public static function render_head_meta()
    {
        $post_id = self::public_post_id();
        $term = $post_id ? null : self::public_term();
        $index_id = ($post_id || $term) ? null : self::posts_index_id();
        if (! $post_id && ! $term && $index_id === null) {
            return;
        }

        $title = wp_get_document_title();
        $desc = $post_id ? self::compute_description($post_id)
            : ($term ? self::term_description($term) : self::index_description($index_id));
        $canonical = $post_id ? (wp_get_canonical_url($post_id) ?: get_permalink($post_id))
            : ($term ? self::term_canonical($term) : self::index_canonical($index_id));
        // Core rel_canonical() only emits for singular queries.
        if (! $post_id && $canonical !== '' && esc_url($canonical) !== '') {
            echo '<link rel="canonical" href="' . esc_url($canonical) . '" />' . "\n";
        }
        $source_id = $post_id ?: $index_id;
        $image = self::social_image((int) $source_id);
        $thumb_url = $image['url'];
        $alt = $image['alt'];

        self::tag('name', 'description', $desc);
        self::tag('property', 'og:type', ! $post_id || is_front_page() || get_post_type($post_id) !== 'post' ? 'website' : 'article');
        self::tag('property', 'og:title', $title);
        self::tag('property', 'og:description', $desc);
        self::tag('property', 'og:site_name', Meta::site_name());
        self::tag('property', 'og:url', $canonical, true);
        self::tag('property', 'og:image', $thumb_url, true);
        self::tag('property', 'og:image:alt', $alt);
        self::tag('name', 'twitter:card', $thumb_url ? 'summary_large_image' : 'summary');
        self::tag('name', 'twitter:title', $title);
        self::tag('name', 'twitter:description', $desc);
        self::tag('name', 'twitter:image', $thumb_url, true);
        self::tag('name', 'twitter:image:alt', $alt);
    }
}
