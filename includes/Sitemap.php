<?php
declare(strict_types=1);
namespace XeniosSEO;

if (! defined('ABSPATH')) exit;

/** Extend core providers: the same query filters run for counts and URL lists. */
final class Sitemap
{
    const OPTION = 'xseo_sitemap';
    const QUERY = '_xseo_sitemap_query';
    const MAX_TERMS = 250;
    private static array $canonicalExclusions = [];
    private static array $redirectExclusions = [];
    private static ?array $settingsCache = null;
    private static $settingsRaw;

    public static function defaults(): array
    {
        // Preserve the native provider defaults on an existing installation.
        return ['enabled' => true, 'authors' => true, 'lastmod' => true, 'legacy_alias' => true,
            'disabled_posts' => [], 'disabled_terms' => [], 'filters' => []];
    }

    public static function postTypes(): array
    {
        $types = get_post_types(['public' => true], 'objects');
        unset($types['attachment']);
        return array_filter($types, 'is_post_type_viewable');
    }

    public static function taxonomies(): array
    {
        return array_filter(get_taxonomies(['public' => true], 'objects'), 'is_taxonomy_viewable');
    }

    /** Strict IDs, including for SQL lists. No negative, floating or coerced input. */
    public static function ids($values, int $limit = PHP_INT_MAX): array
    {
        if (! is_array($values)) return [];
        $ids = [];
        foreach ($values as $value) {
            if ((! is_int($value) && (! is_string($value) || ! ctype_digit($value))) || (int) $value < 1
                || (is_string($value) && strlen(ltrim($value, '0')) > strlen((string) PHP_INT_MAX))) continue;
            $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) continue;
            $ids[$id] = $id;
            if (count($ids) >= $limit) break;
        }
        return array_values($ids);
    }

    private static function names($values): array
    {
        if (! is_array($values)) return [];
        return array_values(array_unique(array_filter($values, static fn($v) => is_string($v) && preg_match('/^[a-z0-9_-]{1,32}$/D', $v))));
    }

    /** Normalize saved data without DB lookups on ordinary frontend requests. */
    public static function normalize($raw): array
    {
        $settings = self::defaults();
        if (! is_array($raw)) return $settings;
        foreach (['enabled', 'authors', 'lastmod', 'legacy_alias'] as $key) {
            if (array_key_exists($key, $raw)) $settings[$key] = Meta::sanitize_noindex($raw[$key]);
        }
        foreach (['disabled_posts', 'disabled_terms'] as $key) $settings[$key] = self::names($raw[$key] ?? []);
        if (is_array($raw['filters'] ?? null)) foreach ($raw['filters'] as $type => $rule) {
            if (! is_string($type) || ! self::names([$type]) || ! is_array($rule)) continue;
            $mode = $rule['mode'] ?? '';
            if (! in_array($mode, ['include', 'exclude'], true)) continue;
            $settings['filters'][$type] = ['mode' => $mode, 'terms' => self::ids($rule['terms'] ?? [], self::MAX_TERMS)];
        }
        return $settings;
    }

    public static function settings(): array
    {
        $raw = get_option(self::OPTION, []);
        if (self::$settingsCache === null || self::$settingsRaw !== $raw) {
            self::$settingsRaw = $raw;
            self::$settingsCache = self::normalize($raw);
        }
        return self::$settingsCache;
    }

    public static function init(): void
    {
        add_filter('wp_sitemaps_enabled', [self::class, 'enabled'], PHP_INT_MAX);
        add_filter('wp_sitemaps_add_provider', [self::class, 'provider'], 100, 2);
        add_filter('wp_sitemaps_post_types', [self::class, 'postTypeFilter'], 100);
        add_filter('wp_sitemaps_taxonomies', [self::class, 'taxonomyFilter'], 100);
        add_filter('wp_sitemaps_posts_query_args', [self::class, 'postArgs'], 100, 2);
        add_filter('wp_sitemaps_taxonomies_query_args', [self::class, 'termArgs'], 100, 2);
        add_filter('wp_sitemaps_users_query_args', [self::class, 'userArgs'], 100);
        add_filter('posts_where', [self::class, 'postWhere'], 100, 2);
        add_filter('terms_clauses', [self::class, 'termClauses'], 100, 3);
        add_filter('wp_sitemaps_posts_entry', [self::class, 'postEntry'], 100, 2);
        add_filter('wp_sitemaps_posts_show_on_front_entry', [self::class, 'homeEntry'], 100);
        add_action('template_redirect', [self::class, 'legacyAlias'], 0);
        add_action('template_redirect', [self::class, 'blockDisabledAuthors'], 0);
        // Reset request-local results if metadata changes in the same PHP request.
        foreach (['post', 'term'] as $kind) foreach (['added', 'updated', 'deleted'] as $event) {
            add_action($event . '_' . $kind . '_meta', [self::class, 'clearCanonicalCache']);
        }
        add_action('clean_post_cache', [self::class, 'clearCanonicalCache']);
        add_action('clean_term_cache', [self::class, 'clearCanonicalCache']);
        add_action('set_object_terms', [self::class, 'clearCanonicalCache']);
        add_action('deleted_term_relationships', [self::class, 'clearCanonicalCache']);
        add_action('switch_blog', [self::class, 'clearCanonicalCache']);
    }

    public static function clearCanonicalCache(): void { self::$canonicalExclusions = []; self::$redirectExclusions = []; }

    public static function enabled($enabled): bool
    {
        if (Compat::conflicting_seo_active()) return (bool) $enabled;
        // Never override core/third-party restrictions or a private site.
        return (bool) $enabled && (bool) get_option('blog_public') && self::settings()['enabled'];
    }

    public static function provider($provider, $name)
    {
        if (! Compat::conflicting_seo_active() && $name === 'users' && ! self::settings()['authors']) return false;
        return $provider;
    }

    /** Core returns without a status when a provider was removed from its registry. */
    public static function blockDisabledAuthors(): void
    {
        if (get_query_var('sitemap') !== 'users' || Compat::conflicting_seo_active()
            || self::settings()['authors']) return;
        nocache_headers();
        wp_die(esc_html__('This sitemap is disabled.', 'xenios-seo'), '', ['response' => 404]);
    }

    public static function postTypeFilter(array $types): array
    {
        if (Compat::conflicting_seo_active()) return $types;
        return array_diff_key($types, array_flip(self::settings()['disabled_posts']));
    }

    public static function taxonomyFilter(array $types): array
    {
        if (Compat::conflicting_seo_active()) return $types;
        return array_diff_key($types, array_flip(self::settings()['disabled_terms']));
    }

    public static function postArgs(array $args, string $type): array
    {
        if (Compat::conflicting_seo_active()) return $args;
        $args['post_status'] = ['publish'];
        $args['has_password'] = false;
        $args['ignore_sticky_posts'] = true;
        $args['suppress_filters'] = false;
        $args[self::QUERY] = ['canonical' => self::excludedIds('post', $type),
            'rule' => self::settings()['filters'][$type] ?? null];
        return $args;
    }

    public static function termArgs(array $args, string $type): array
    {
        if (Compat::conflicting_seo_active()) return $args;
        // Deterministic ordering across pages; keep core's nonempty archive policy.
        $args['orderby'] = 'term_id';
        $args['order'] = 'ASC';
        $args['hierarchical'] = false;
        $args[self::QUERY] = ['canonical' => self::excludedIds('term', $type)];
        return $args;
    }

    private static function excludedIds(string $kind,string $type): ?array
    {
        $canonical=self::canonicalExclusions($kind,$type);
        if ($canonical===null) return null;
        return array_values(array_unique(array_merge($canonical,self::redirectedIds($kind,$type))));
    }

    /** Scan only during sitemap provider queries, using keyset batches and indexed rule lookups.
     * Exact and pattern rules are evaluated against generated permalinks, never HTTP requests.
     * Automatic aliases are 404-only and cannot disqualify currently published URLs. */
    private static function redirectedIds(string $kind,string $type): array
    {
        if (!class_exists(Redirects::class)) return [];
        // The scan's eligibility depends on the current taxonomy settings.
        $rule=$kind==='post'?self::settings()['filters'][$type]??null:null;
        $key=$kind.':'.$type.':'.hash('sha256',serialize($rule));
        if (array_key_exists($key,self::$redirectExclusions)) return self::$redirectExclusions[$key];
        try {
            if (!Redirects::hasManual()) return self::$redirectExclusions[$key]=[];
            global $wpdb;$cursor=0;$excluded=[];
            do {
                // Never generate permalinks for content already excluded by
                // Xenios flags or the configured post-type taxonomy filter.
                if ($kind==='post') {
                    $sql=$wpdb->prepare("SELECT p.ID FROM {$wpdb->posts} p WHERE p.post_type=%s AND p.post_status='publish' AND p.post_password='' AND p.ID>%d",$type,$cursor)
                        .self::flagsSql($wpdb->postmeta,'post_id','p.ID').self::taxonomySql($rule,'p.ID').' ORDER BY p.ID ASC LIMIT 250';
                } else {
                    $sql=$wpdb->prepare("SELECT tt.term_id FROM {$wpdb->term_taxonomy} tt WHERE tt.taxonomy=%s AND tt.term_id>%d",$type,$cursor)
                        .self::flagsSql($wpdb->termmeta,'term_id','tt.term_id').' ORDER BY tt.term_id ASC LIMIT 250';
                }
                $ids=$wpdb->get_col($sql);
                if ($wpdb->last_error!==''||!is_array($ids)) throw new \RuntimeException('Sitemap candidate read failed.');
                $ids=self::ids($ids);if (!$ids) break;
                // Core permalink generation needs the objects/relationships,
                // not every ACF and plugin metadata value for the entire catalog.
                // A custom permalink filter can still lazily load metadata.
                if ($kind==='post') _prime_post_caches($ids,true,false);else _prime_term_caches($ids,false);
                $urls=[];foreach ($ids as $id) $urls[$id]=$kind==='post'?get_permalink($id):get_term_link($id,$type);
                array_push($excluded,...Redirects::redirectedUrls($urls));$cursor=end($ids);
            } while (count($ids)===250);
            return self::$redirectExclusions[$key]=$excluded;
        } catch (\Throwable $e) {
            // Redirect routing also fails open on storage failures. Preserve core sitemap availability.
            return self::$redirectExclusions[$key]=[];
        }
    }

    public static function userArgs(array $args): array
    {
        if (!class_exists(Redirects::class)||Compat::conflicting_seo_active()) return $args;
        try {
            if (!Redirects::hasManual()) return $args;
            $key='users:'.hash('sha256',serialize($args));
            if (!array_key_exists($key,self::$redirectExclusions)) {
                $scan=$args;$scan['fields']='ID';$scan['number']=250;$scan['count_total']=false;$scan['orderby']='ID';$scan['order']='ASC';unset($scan['paged'],$scan['offset']);
                $excluded=[];$offset=0;
                do {
                    $scan['offset']=$offset;$ids=self::ids(get_users($scan));if (!$ids) break;
                    $urls=[];foreach ($ids as $id) $urls[$id]=get_author_posts_url($id);
                    array_push($excluded,...Redirects::redirectedUrls($urls));$offset+=count($ids);
                } while (count($ids)===250);
                self::$redirectExclusions[$key]=$excluded;
            }
            $args['exclude']=array_values(array_unique(array_merge(wp_parse_id_list($args['exclude']??[]),self::$redirectExclusions[$key])));
        } catch (\Throwable $e) { /* Leave native sitemap usable on failed redirect storage. */ }
        return $args;
    }

    /** The only meta flags recognized by the renderer are true/1/'1'. WP stores 1 as '1'.
     * NOT EXISTS avoids NULL/duplicate-meta join problems and works with native counts. */
    private static function flagsSql(string $table, string $foreignKey, string $idColumn): string
    {
        global $wpdb;
        return $wpdb->prepare(" AND NOT EXISTS (SELECT 1 FROM {$table} xseo_sm WHERE xseo_sm.{$foreignKey} = {$idColumn} AND xseo_sm.meta_key IN (%s,%s) AND BINARY xseo_sm.meta_value = '1')",
            Meta::KEY_NOINDEX, Meta::KEY_SITEMAP_EXCLUDE);
    }

    private static function canonicalSql($ids, string $column): string
    {
        if (! is_array($ids)) return ' AND 1=0'; // A failed candidate read must not leak exclusions.
        $ids = self::ids($ids);
        return $ids ? " AND {$column} NOT IN (" . implode(',', $ids) . ')' : '';
    }

    public static function postWhere(string $where, $query): string
    {
        $marker = $query->get(self::QUERY);
        if (! is_array($marker) || Compat::conflicting_seo_active()) return $where;
        global $wpdb;
        $id = $wpdb->posts . '.ID';
        $where .= self::flagsSql($wpdb->postmeta, 'post_id', $id);
        $where .= self::canonicalSql($marker['canonical'] ?? null, $id);
        return $where . self::taxonomySql($marker['rule'] ?? null,$id);
    }

    /** Share eligibility SQL between the native query and redirect scan. */
    private static function taxonomySql($rule,string $id): string
    {
        if (!is_array($rule) || !in_array($rule['mode']??'', ['include','exclude'],true)) return '';
        $ids=self::ids($rule['terms']??[],self::MAX_TERMS);
        if (!$ids) return $rule['mode']==='include'?' AND 1=0':'';
        global $wpdb;
        $not=$rule['mode']==='exclude'?'NOT ':'';
        return " AND {$not}EXISTS (SELECT 1 FROM {$wpdb->term_relationships} xseo_sr INNER JOIN {$wpdb->term_taxonomy} xseo_st ON xseo_st.term_taxonomy_id=xseo_sr.term_taxonomy_id WHERE xseo_sr.object_id={$id} AND xseo_st.term_id IN (".implode(',',$ids).'))';
    }

    public static function termClauses(array $clauses, array $taxonomies, array $args): array
    {
        $marker = $args[self::QUERY] ?? null;
        if (! is_array($marker) || Compat::conflicting_seo_active()) return $clauses;
        global $wpdb;
        $clauses['where'] .= self::flagsSql($wpdb->termmeta, 'term_id', 't.term_id');
        $clauses['where'] .= self::canonicalSql($marker['canonical'] ?? null, 't.term_id');
        return $clauses;
    }

    /** Compare explicitly configured canonicals only, before core paginates. No crawling.
     * Keyset batches prime core caches; the ID exclusion set is request-local. */
    private static function canonicalExclusions(string $kind, string $type): ?array
    {
        $key = $kind . ':' . $type;
        if (array_key_exists($key, self::$canonicalExclusions)) return self::$canonicalExclusions[$key];
        global $wpdb;
        $excluded = [];
        $cursor = 0;
        do {
            if ($kind === 'post') {
                $sql = $wpdb->prepare("SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id=p.ID WHERE p.post_type=%s AND p.post_status='publish' AND p.post_password='' AND p.ID>%d AND m.meta_key=%s AND m.meta_value<>'' ORDER BY p.ID ASC LIMIT 250", $type, $cursor, Meta::KEY_CANONICAL);
            } else {
                $sql = $wpdb->prepare("SELECT DISTINCT tt.term_id FROM {$wpdb->term_taxonomy} tt INNER JOIN {$wpdb->termmeta} m ON m.term_id=tt.term_id WHERE tt.taxonomy=%s AND tt.term_id>%d AND m.meta_key=%s AND m.meta_value<>'' ORDER BY tt.term_id ASC LIMIT 250", $type, $cursor, Meta::KEY_CANONICAL);
            }
            $ids = $wpdb->get_col($sql);
            if ($wpdb->last_error !== '' || ! is_array($ids)) return self::$canonicalExclusions[$key] = null;
            $ids = self::ids($ids);
            if (! $ids) break;
            if ($kind === 'post') _prime_post_caches($ids, true, true);
            else _prime_term_caches($ids, true);
            foreach ($ids as $id) {
                $canonical = Meta::sanitize_canonical($kind === 'post' ? get_post_meta($id, Meta::KEY_CANONICAL, true) : get_term_meta($id, Meta::KEY_CANONICAL, true));
                if ($canonical === '') continue;
                $url = $kind === 'post' ? get_permalink($id) : get_term_link($id, $type);
                if (! is_string($url) || ! self::sameUrl($canonical, $url)) $excluded[] = $id;
            }
            $cursor = end($ids);
        } while (count($ids) === 250);
        return self::$canonicalExclusions[$key] = $excluded;
    }

    /** Scheme/host case and default ports are equivalent; path/query are not rewritten. */
    public static function sameUrl(string $a, string $b): bool
    {
        $normalize = static function (string $url): ?array {
            $parts = wp_parse_url(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) return null;
            $scheme = strtolower($parts['scheme']);
            return [$scheme, strtolower($parts['host']), $parts['port'] ?? ($scheme === 'https' ? 443 : 80), $parts['path'] ?? '/', $parts['query'] ?? '', $parts['fragment'] ?? ''];
        };
        $left = $normalize($a);
        return $left !== null && $left === $normalize($b);
    }

    public static function postEntry(array $entry, $post): array
    {
        if (Compat::conflicting_seo_active()) return $entry;
        // Available on the minimum supported WP too; no invented timestamps.
        unset($entry['lastmod']);
        if (! self::settings()['lastmod'] || empty($post->post_modified_gmt) || $post->post_modified_gmt === '0000-00-00 00:00:00') return $entry;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $post->post_modified_gmt, new \DateTimeZone('UTC'));
        if ($date && $date->format('Y-m-d H:i:s') === $post->post_modified_gmt) $entry['lastmod'] = $date->format(DATE_W3C);
        return $entry;
    }

    public static function homeEntry(array $entry): array
    {
        // No authoritative modified date for the dynamic latest-posts homepage.
        if (! Compat::conflicting_seo_active()) unset($entry['lastmod']);
        return $entry;
    }

    public static function indexUrl(): string
    {
        global $wp_rewrite;
        return home_url($wp_rewrite->using_permalinks() ? '/wp-sitemap.xml' : '/?sitemap=index');
    }

    public static function legacyAlias(): void
    {
        global $wp;
        if (! in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'HEAD'], true) || ! is_404()
            || ($wp->request ?? '') !== 'sitemap_index.xml' || Compat::conflicting_seo_active()
            || ($_SERVER['QUERY_STRING'] ?? '') !== '' || get_query_var('sitemap')
            || str_contains((string) ($wp->matched_rule ?? ''), 'sitemap')
            || ! self::settings()['legacy_alias'] || ! wp_sitemaps_get_server()->sitemaps_enabled()) return;
        if (wp_safe_redirect(self::indexUrl(), 301, 'Xenios SEO')) exit;
    }
}
