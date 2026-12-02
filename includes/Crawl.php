<?php
declare(strict_types=1);
namespace XeniosSEO;

if (! defined('ABSPATH')) exit;

/** Opt-in WordPress cleanup only; never removes API routes or query parameters. */
final class Crawl
{
    const OPTION = 'xseo_crawl';
    public static function groups(): array
    {
        return [
            'Head and HTTP metadata' => [
                'shortlink' => 'Remove shortlink discovery links and headers',
                'rest_discovery' => 'Remove REST API discovery links and headers (API remains available)',
                'rsd' => 'Remove RSD and WLW discovery links',
                'oembed' => 'Remove oEmbed discovery links',
                'generator' => 'Remove WordPress generator metadata',
                'pingback' => 'Remove X-Pingback HTTP header',
                'powered_by' => 'Remove PHP X-Powered-By header where possible',
            ],
            'Feeds (disabled feeds return HTTP 404)' => [
                'feed_global' => 'Disable global posts feed',
                'feed_comments' => 'Disable global comments feed',
                'feed_post_comments' => 'Disable individual post comments feeds',
                'feed_author' => 'Disable author feeds',
                'feed_post_type' => 'Disable post type feeds',
                'feed_category' => 'Disable category feeds',
                'feed_tag' => 'Disable tag feeds',
                'feed_taxonomy' => 'Disable custom taxonomy feeds',
                'feed_search' => 'Disable search results feeds',
                'feed_atom_rdf' => 'Disable Atom and RDF formats (all feed types)',
            ],
            'Unused resources' => ['emoji' => 'Remove frontend WordPress emoji detection scripts and styles'],
            'Crawler instructions (virtual robots.txt)' => [
                'robots_rest' => 'Discourage REST API crawling',
                'robots_search' => 'Discourage internal search crawling',
                'bot_ads' => 'Disallow Google AdsBot crawlers (only if you do not use Google Ads)',
                'bot_google_extended' => 'Disallow Google-Extended',
                'bot_gpt' => 'Disallow GPTBot',
                'bot_cc' => 'Disallow Common Crawl (CCBot)',
            ],
        ];
    }

    public static function sanitize($value): array
    {
        $result = [];
        if (! is_array($value)) return $result;
        foreach (self::groups() as $group) foreach ($group as $key => $label) {
            if (in_array($value[$key] ?? null, [true, 1, '1'], true)) $result[$key] = true;
        }
        return $result;
    }

    private static array $settings = [];
    public static function init(): void
    {
        if (is_admin() || Compat::conflicting_seo_active()) return;
        self::$settings = self::sanitize(get_option(self::OPTION, []));
        if (! self::$settings) return;
        foreach ([
            'shortlink' => [['wp_head', 'wp_shortlink_wp_head', 10], ['template_redirect', 'wp_shortlink_header', 11]],
            'rest_discovery' => [['wp_head', 'rest_output_link_wp_head', 10], ['template_redirect', 'rest_output_link_header', 11]],
            'rsd' => [['wp_head', 'rsd_link', 10], ['wp_head', 'wlwmanifest_link', 10]],
            'oembed' => [['wp_head', 'wp_oembed_add_discovery_links', 10]],
            'generator' => [['wp_head', 'wp_generator', 10]],
            'emoji' => [['wp_head', 'print_emoji_detection_script', 7], ['wp_print_styles', 'print_emoji_styles', 10], ['wp_enqueue_scripts', 'wp_enqueue_emoji_styles', 10]],
        ] as $key => $actions) {
            if (empty(self::$settings[$key])) continue;
            foreach ($actions as [$hook, $callback, $priority]) remove_action($hook, $callback, $priority);
        }
        if (! empty(self::$settings['generator'])) add_filter('the_generator', '__return_empty_string', PHP_INT_MAX);
        if (! empty(self::$settings['pingback'])) add_filter('wp_headers', [self::class, 'headers']);
        if (! empty(self::$settings['powered_by'])) add_action('send_headers', [self::class, 'removePoweredBy']);
        if (array_filter(array_keys(self::$settings), static fn($key) => str_starts_with($key, 'feed_'))) {
            // Wrap core discovery (including WP 6.0, before per-context filters existed).
            // Do not reintroduce a discovery callback that a theme has already removed.
            add_action('wp', [self::class, 'configureFeedDiscovery']);
            add_action('template_redirect', [self::class, 'blockFeed'], 0);
        }
        if (array_filter(array_keys(self::$settings), static fn($key) => str_starts_with($key, 'robots_') || str_starts_with($key, 'bot_'))) {
            add_filter('robots_txt', [self::class, 'robots'], 20, 2);
        }
    }

    public static function headers(array $headers): array
    {
        foreach (array_keys($headers) as $key) if (strcasecmp($key, 'X-Pingback') === 0) unset($headers[$key]);
        return $headers;
    }
    public static function removePoweredBy(): void
    {
        if (! headers_sent()) header_remove('X-Powered-By');
    }

    public static function feedDisabled(array $settings, string $kind, string $format): bool
    {
        return ! empty($settings['feed_' . $kind]) || (! empty($settings['feed_atom_rdf']) && in_array($format, ['atom', 'rdf'], true));
    }
    private static function archiveKind(): string
    {
        if (is_post_type_archive()) return 'post_type';
        if (is_category()) return 'category';
        if (is_tag()) return 'tag';
        if (is_tax()) return 'taxonomy';
        if (is_author()) return 'author';
        if (is_search()) return 'search';
        return 'global';
    }
    public static function configureFeedDiscovery(): void
    {
        $format = get_default_feed();
        // Core feed_links() handles the two site-wide links. Use a scoped wrapper
        // so hiding global comments does not hide a singular comments feed too.
        $priority = has_action('wp_head', 'feed_links');
        if ($priority !== false && (self::feedDisabled(self::$settings, 'global', $format) || self::feedDisabled(self::$settings, 'comments', $format))) {
            remove_action('wp_head', 'feed_links', $priority);
            add_action('wp_head', [self::class, 'globalDiscovery'], $priority);
        }
        $kind = is_singular() ? 'post_comments' : self::archiveKind();
        if (self::feedDisabled(self::$settings, $kind, $format)) {
            $priority = has_action('wp_head', 'feed_links_extra');
            if ($priority !== false) remove_action('wp_head', 'feed_links_extra', $priority);
        }
    }
    public static function globalDiscovery(): void
    {
        $hooks = [];
        $hide = static fn() => false;
        foreach (['global' => 'feed_links_show_posts_feed', 'comments' => 'feed_links_show_comments_feed'] as $kind => $hook) {
            if (self::feedDisabled(self::$settings, $kind, get_default_feed())) {
                add_filter($hook, $hide, PHP_INT_MAX);
                $hooks[] = $hook;
            }
        }
        try { feed_links(); }
        finally { foreach ($hooks as $hook) remove_filter($hook, $hide, PHP_INT_MAX); }
    }
    public static function blockFeed(): void
    {
        if (! is_feed()) return;
        $kind = is_comment_feed() ? (is_singular() ? 'post_comments' : 'comments') : self::archiveKind();
        $format = (string) get_query_var('feed');
        if ($format === '' || $format === 'feed') $format = get_default_feed();
        if (self::feedDisabled(self::$settings, $kind, $format)) {
            nocache_headers();
            wp_die(esc_html__('This feed is disabled.', 'xenios-seo'), '', ['response' => 404]);
        }
    }
    /** Build only scoped path rules. Never emit a wildcard Disallow: / for REST/search. */
    public static function robotsRules(array $settings, string $home, string $rest, string $searchBase): array
    {
        $base = '/' . trim((string) wp_parse_url($home, PHP_URL_PATH), '/');
        $base = rtrim($base, '/') . '/';
        $rules = [];
        if (! empty($settings['robots_rest'])) {
            $path = (string) wp_parse_url($rest, PHP_URL_PATH);
            if ($path !== '' && rtrim($path, '/') !== rtrim($base, '/') && ! wp_parse_url($rest, PHP_URL_QUERY) && str_starts_with($path, $base)) {
                $rules[] = rtrim($path, '/') . '/';
                $rules[] = rtrim($path, '/') . '$';
            }
            // Plain permalinks and rest_route aliases, scoped to this site path.
            $rules[] = $base . '*?rest_route=';
            $rules[] = $base . '*&rest_route=';
        }
        if (! empty($settings['robots_search'])) {
            $search = trim($searchBase, '/');
            if ($search !== '' && preg_match('~^[a-zA-Z0-9_./-]+$~D', $search)) $rules[] = $base . $search . '/';
            $rules[] = $base . '*?s=';
            $rules[] = $base . '*&s=';
        }
        return array_values(array_unique(array_filter($rules, static fn($rule) => $rule !== '/' && ! preg_match('/[\r\n]/', $rule))));
    }
    public static function robots(string $output, $public): string
    {
        if (! $public) return $output;
        global $wp_rewrite;
        $search = $wp_rewrite->using_permalinks() ? (($wp_rewrite->using_index_permalinks() ? 'index.php/' : '') . $wp_rewrite->search_base) : '';
        $rules = self::robotsRules(self::$settings, home_url('/'), get_rest_url(), $search);
        // Separate wildcard group; do not attach rules to a third-party specific agent group.
        if ($rules) $output = "User-agent: *\nDisallow: " . implode("\nDisallow: ", $rules) . "\n\n" . $output;
        foreach (['bot_ads'=>['AdsBot-Google','AdsBot-Google-Mobile'], 'bot_google_extended'=>['Google-Extended'], 'bot_gpt'=>['GPTBot'], 'bot_cc'=>['CCBot']] as $key => $agents) {
            if (! empty(self::$settings[$key])) $output = rtrim($output) . "\n\nUser-agent: " . implode("\nUser-agent: ", $agents) . "\nDisallow: /\n";
        }
        return $output;
    }
    public static function renderSettings(): void
    {
        $settings = self::sanitize(get_option(self::OPTION, []));
        echo '<input type="hidden" name="xseo_crawl[_present]" value="1">';
        $first = true;
        foreach (self::groups() as $heading => $group) {
            if (! $first) echo '<hr>';
            $first = false;
            echo '<fieldset class="xseo-crawl-group"><legend><strong>' . esc_html($heading) . '</strong></legend>';
            foreach ($group as $key => $label) {
                echo '<p><label><input type="checkbox" name="xseo_crawl[' . esc_attr($key) . ']" value="1" ' . checked(! empty($settings[$key]), true, false) . '> ' . esc_html($label) . '</label></p>';
            }
            echo '</fieldset>';
        }
        echo '<p class="description">All options are off by default. Feed controls can affect subscribers and integrations. robots.txt rules are advisory, only apply to the WordPress-generated file, and do not remove indexed URLs or disable APIs. A physical robots.txt or another SEO plugin may take precedence. No URL parameter cleanup.</p>';
    }
}
