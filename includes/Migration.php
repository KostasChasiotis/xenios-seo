<?php
declare(strict_types=1);
namespace XeniosSEO;

if (! defined('ABSPATH')) exit;

/** Explicit same-site migration. No source plugin execution, no background state. */
final class Migration
{
    const PAGE = 'xenios-seo-transfer';
    const BATCH = 50;
    private static $hook = false;

    public static function init(): void
    {
        add_action('admin_enqueue_scripts', [self::class, 'assets']);
        add_action('wp_ajax_xseo_migrate', [self::class, 'request']);
    }
    public static function url(array $args = []): string
    {
        return add_query_arg(['page' => self::PAGE] + $args, admin_url('admin.php'));
    }
    public static function menu(): void
    {
        self::$hook = add_submenu_page(AdminUI::PARENT, 'Xenios SEO — Import / Export', 'Import / Export', 'manage_options', self::PAGE, [self::class, 'page']);
    }
    public static function menuHook() {return self::$hook;}
    public static function tab(): string {return AdminUI::tab(AdminUI::IMPORT_TABS, isset($_GET['updated']) && $_GET['updated']==='imported' ? 'schema' : 'metadata');}
    public static function assets(string $hook): void
    {
        if ($hook === self::$hook && self::tab()==='metadata' && current_user_can('manage_options')) {
            wp_enqueue_script('xseo-migration', XSEO_URL . 'assets/migration.js', ['xseo-admin-ui'], XSEO_VERSION, true);
        }
    }
    public static function page(): void
    {
        if (! current_user_can('manage_options')) return;
        $tab=self::tab();
        echo '<div class="wrap xseo-admin"><h1>Xenios SEO — Import / Export</h1>';
        AdminUI::tabs(self::PAGE,AdminUI::IMPORT_TABS,$tab);
        echo '<section class="xseo-card xseo-tab-card">';
        if ($tab==='schema') {
            if (isset($_GET['updated']) && $_GET['updated']==='imported') AdminUI::summary('Schema import completed', ['Added'=>self::queryInt('added'),'Skipped'=>self::queryInt('skipped'),'Static IDs cleared'=>self::queryInt('reset')]);
            \XeniosSEO\Schema\Admin::renderTransfer();
            echo '</section></div>';return;
        }
        if ($tab==='redirects') { RedirectAdmin::renderTransfer();echo '</section></div>';return; }
        if (Compat::conflicting_seo_active()) echo '<div class="notice notice-warning"><p>Another SEO plugin is active. Import can read its stored data, but it continues to own frontend SEO output until deactivated. Review the report before switching.</p></div>';
        echo '<h2>Import SEO metadata</h2><p>Import existing post and taxonomy metadata from this WordPress database, even if the source plugin is inactive. Back up the database first. Existing Xenios values and all source data are preserved.</p>';
        echo '<p>Only meta titles, meta descriptions, explicit custom canonical URLs and noindex settings are imported. Supported variables resolve to plain text using current content. WordPress slugs and permalinks remain unchanged. Other plugin data is ignored. Import existing Rank Math redirects separately in the Redirects tab.</p>';
        echo '<div id="xseo-migration" data-endpoint="' . esc_url(admin_url('admin-ajax.php')) . '" data-nonce="' . esc_attr(wp_create_nonce('xseo_migrate')) . '">';
        echo '<p><label for="xseo-migration-source">Source plugin</label> <select id="xseo-migration-source"><option value="yoast">Yoast SEO</option><option value="rankmath">Rank Math SEO</option></select></p>';
        echo '<p><button class="button button-secondary" type="button" data-action="scan">Dry run</button> <button class="button button-primary" type="button" data-action="apply" disabled>Import missing fields</button> <button class="button" type="button" data-action="stop" disabled>Stop after current batch</button></p>';
        echo '<p class="description">Saved inherited noindex defaults are copied as individual flags; global settings themselves are not imported. Dry run makes no Xenios database writes. Import rechecks each field. Keep this page open while processing. Stop and rerun safely; existing values are never overwritten. Counts show content items checked/skipped and individual fields ready, imported, unchanged, conflicting or needing attention.</p>' . AdminUI::progress() . '<label for="xseo-migration-report">Conflicts and issues with the four imported fields (first 500 entries)</label><textarea id="xseo-migration-report" data-role="report" readonly rows="12" class="large-text code"></textarea><p><button class="button" type="button" data-action="download" disabled>Download report</button></p></div></section></div>';
    }
    private static function queryInt(string $key): int
    {
        return isset($_GET[$key]) && is_string($_GET[$key]) ? max(0, (int) $_GET[$key]) : 0;
    }
    private static function posted(string $key): string
    {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? wp_unslash($_POST[$key]) : '';
    }
    public static function request(): void
    {
        nocache_headers();
        if (! current_user_can('manage_options') || ! wp_verify_nonce(self::posted('nonce'), 'xseo_migrate')) {
            wp_send_json_error(['message'=>'You cannot import SEO metadata. Reload this screen if your session expired.'], 403);
        }
        $provider = self::posted('source'); $mode = self::posted('mode'); $kind = self::posted('kind'); $cursor = self::posted('cursor');
        if (! in_array($provider, ['yoast','rankmath'], true) || ! in_array($mode, ['scan','apply'], true)
            || ! in_array($kind, ['post','term'], true) || ! preg_match('/^(0|[1-9][0-9]{0,17})$/D', $cursor)) {
            wp_send_json_error(['message'=>'Invalid migration request.'], 400);
        }
        try { wp_send_json_success(self::batch($provider, $mode === 'apply', $kind, (int) $cursor)); }
        catch (\Throwable $e) { wp_send_json_error(['message'=>'The batch could not be completed. Previously imported fields remain saved; rerun the dry run to continue.'], 500); }
    }

    /** Only the four portable SEO properties; never inventory unrelated source data. */
    public static function sourceKeys(string $provider, string $kind): array
    {
        if ($provider === 'yoast') {
            $p = $kind === 'post' ? '_yoast_wpseo_' : 'wpseo_';
            return ['title'=>$p.'title', 'description'=>$p.($kind === 'post' ? 'metadesc' : 'desc'), 'canonical'=>$p.'canonical',
                'robots'=>$p.($kind === 'post' ? 'meta-robots-noindex' : 'noindex')];
        }
        return ['title'=>'rank_math_title', 'description'=>'rank_math_description', 'canonical'=>'rank_math_canonical_url', 'robots'=>'rank_math_robots'];
    }
    private static function ids(string $kind, int $cursor): array
    {
        global $wpdb;
        if ($kind === 'post') {
            $types = array_values(array_diff(get_post_types(['public'=>true]), ['attachment','revision']));
            if (! $types) return [];
            $marks = implode(',', array_fill(0, count($types), '%s'));
            $sql = $wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID > %d AND post_type IN ($marks) AND post_status IN ('publish','future','draft','pending','private') ORDER BY ID LIMIT %d", array_merge([$cursor], $types, [self::BATCH]));
        } else {
            $types = array_values(array_filter(get_taxonomies(['public'=>true]), [Meta::class, 'supports_taxonomy']));
            if (! $types) return [];
            $marks = implode(',', array_fill(0, count($types), '%s'));
            $sql = $wpdb->prepare("SELECT DISTINCT term_id FROM {$wpdb->term_taxonomy} WHERE term_id > %d AND taxonomy IN ($marks) ORDER BY term_id LIMIT %d", array_merge([$cursor], $types, [self::BATCH]));
        }
        $ids = $wpdb->get_col($sql);
        if ($wpdb->last_error || ! is_array($ids)) throw new \RuntimeException('Cannot read migration candidates.');
        return array_map('intval', $ids);
    }
    private static function options(string $provider): array
    {
        $options = get_option($provider === 'yoast' ? 'wpseo_titles' : 'rank-math-options-titles', []);
        return is_array($options) ? $options : [];
    }
    private static function sourceValues(string $provider, string $kind, int $id, string $type, array $yoastTerms): array
    {
        $result = [];
        $legacy = $provider === 'yoast' && $kind === 'term';
        $row = $legacy ? ($yoastTerms[$type][$id] ?? []) : [];
        if (! is_array($row)) $row = [];
        foreach (self::sourceKeys($provider, $kind) as $field => $key) {
            if ($legacy) {
                // Current Yoast uses the taxonomy option. Do not mix in cached indexables.
                if (array_key_exists($key, $row)) $result[$field] = $row[$key];
            } elseif (metadata_exists($kind, $id, $key)) {
                $result[$field] = get_metadata($kind, $id, $key, true);
            }
        }
        return $result;
    }
    /** Convert a documented subset into a snapshot without calling either plugin, filters or shortcodes. */
    public static function expand(string $provider, string $raw, array $values, ?string &$reason = null): ?string
    {
        $reason = null;
        if (strlen($raw) > 65536) { $reason = 'value exceeds migration size limit'; return null; }
        $bytes = 0;
        $pattern = $provider === 'yoast' ? '/%%([^%\r\n]+)%%/' : '/%([a-zA-Z][^%\r\n]*?)%/';
        $text = preg_replace_callback($pattern, static function ($match) use ($values, &$reason, &$bytes) {
            if ($reason !== null) return '';
            if (! array_key_exists($match[1], $values) || ! is_string($values[$match[1]])) { $reason = 'unsupported variable'; return ''; }
            // Bound replacement bytes during construction, not after an
            // arbitrarily repeated long title/excerpt has already expanded.
            $bytes += strlen($values[$match[1]]);
            if ($bytes > 65536) { $reason = 'expanded value exceeds migration size limit'; return ''; }
            return $values[$match[1]];
        }, $raw);
        if ($reason !== null) return null;
        if ($text === null || ($provider === 'yoast' && str_contains($text, '%%'))) { $reason = 'unsupported variable'; return null; }
        if (strlen($text) > 65536) { $reason = 'expanded value exceeds migration size limit'; return null; }
        return $text;
    }
    private static function variables(string $provider, $object, array $options): array
    {
        $term = $object instanceof \WP_Term;
        $decode = static fn($s) => Meta::plain_text(html_entity_decode((string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $separator = $options['separator'] ?? 'sc-dash';
        if (! is_string($separator)) $separator = '';
        $sep = $provider === 'yoast' ? ([
            'sc-dash'=>'-', 'sc-ndash'=>'–', 'sc-mdash'=>'—', 'sc-middot'=>'·', 'sc-bull'=>'•', 'sc-star'=>'*', 'sc-smstar'=>'⋆', 'sc-pipe'=>'|', 'sc-tilde'=>'~', 'sc-laquo'=>'«', 'sc-raquo'=>'»', 'sc-lt'=>'<', 'sc-gt'=>'>'
        ][$separator] ?? null) : ($options['title_separator'] ?? '-');
        if (! is_string($sep) || strlen($sep) > 32) $sep = null;
        $values = ['sitename'=>Meta::site_name(), 'sitedesc'=>$decode(get_bloginfo('description')), 'sep'=>$sep === null ? null : html_entity_decode($sep, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 'page'=>''];
        if ($term) {
            $values += ['term_title'=>$decode($object->name), 'term_description'=>Frontend::description_from_text($object->description)];
            if ($provider === 'rankmath') $values['term'] = $values['title'] = $values['term_title'];
            else {
                if ($object->taxonomy === 'category') $values['category_description'] = $values['term_description'];
                if ($object->taxonomy === 'post_tag') $values['tag_description'] = $values['term_description'];
            }
        } else {
            $values += ['title'=>$decode($object->post_title), 'excerpt'=>Frontend::fallback_post_description($object->ID), 'excerpt_only'=>$decode(strip_shortcodes($object->post_excerpt)), 'id'=>(string) $object->ID];
        }
        if ($provider === 'rankmath') $values['separator'] = $values['sep'];
        return $values;
    }
    /** Convert known indexing directives, preserving explicit overrides over saved type defaults. */
    public static function indexing(string $provider, string $kind, string $type, $raw, array $options): array
    {
        if ($provider === 'yoast') {
            if (in_array($raw, $kind === 'post' ? ['1',1] : ['noindex'], true)) return [true, false];
            if (in_array($raw, $kind === 'post' ? ['2',2] : ['index'], true)) return [false, false];
            if (! in_array($raw, [null,'','0',0,'default'], true)) return [null, true];
            $value = $options[($kind === 'term' ? 'noindex-tax-' : 'noindex-').$type] ?? false;
            if (! in_array($value, [false,true,0,1,'0','1',''],true)) return [null,true];
            return [in_array($value,[true,1,'1'],true), false];
        }
        if ($raw === null || $raw === '' || $raw === []) {
            $prefix = ($kind === 'post' ? 'pt_' : 'tax_').$type;
            $custom = in_array($options[$prefix.'_custom_robots'] ?? null, ['on',true,1,'1'], true);
            $raw = $custom ? ($options[$prefix.'_robots'] ?? []) : ($options['robots_global'] ?? []);
        }
        if (! is_array($raw) || array_filter($raw, static fn($r)=>! is_string($r))) return [null, true];
        if (in_array('index', $raw, true) && in_array('noindex', $raw, true)) return [null, true];
        // Other valid string directives are outside this migration's scope.
        return [in_array('noindex', $raw, true), false];
    }
    /** Pure conversion of four properties; ignore unrelated source fields even if supplied. */
    public static function plan(string $provider, string $kind, string $type, array $source, array $variables, array $options): array
    {
        $values = []; $issues = [];
        foreach (['title'=>[Meta::KEY_TITLE,'sanitize_title',300], 'description'=>[Meta::KEY_DESCRIPTION,'sanitize_description',1000], 'canonical'=>[Meta::KEY_CANONICAL,'sanitize_canonical',0]] as $field => [$key,$sanitize,$limit]) {
            $raw = $source[$field] ?? '';
            if ($raw === '') continue;
            if (! is_string($raw) || strlen($raw) > 65536) { $issues[$field] = 'invalid value'; continue; }
            $reason = null;
            $expanded = $field === 'canonical' ? $raw : self::expand($provider, $raw, $variables, $reason);
            if ($expanded === null) { $issues[$field] = $reason ?? 'unsupported variable'; continue; }
            $clean = Meta::$sanitize($expanded);
            if ($clean === '') { $issues[$field] = 'empty or invalid value after conversion'; continue; }
            if ($limit && mb_strlen(Meta::plain_text($expanded),'UTF-8') > $limit) { $issues[$field] = 'value exceeds Xenios length limit'; continue; }
            $values[$key] = $clean;
        }
        [$noindex, $invalidRobots] = self::indexing($provider, $kind, $type, $source['robots'] ?? null, $options);
        if ($noindex === true) $values[Meta::KEY_NOINDEX] = true;
        // Explicit index means Xenios's missing/false flag already satisfies it.
        // A stored noindex flag is a conflict, not a request to delete it.
        $rawRobots = $source['robots'] ?? null;
        if ($noindex === false && ($provider === 'yoast' ? in_array($rawRobots, ['2',2,'index'],true) : (is_array($rawRobots) && in_array('index',$rawRobots,true)))) $values[Meta::KEY_NOINDEX] = false;
        if ($invalidRobots) $issues['noindex'] = 'invalid or contradictory indexing directives';
        return ['values'=>$values,'issues'=>$issues];
    }
    private static function counts(): array
    {
        return ['scanned'=>0,'skipped'=>0,'ready'=>0,'imported'=>0,'unchanged'=>0,'conflict'=>0,'review'=>0,'denied'=>0,'failed'=>0];
    }
    public static function batch(string $provider, bool $apply, string $kind, int $cursor): array
    {
        if (! in_array($provider, ['yoast','rankmath'], true) || ! in_array($kind, ['post','term'], true) || $cursor < 0) throw new \InvalidArgumentException('Invalid batch.');
        if (! current_user_can('manage_options')) throw new \RuntimeException('Not authorized.');
        $ids = self::ids($kind, $cursor); $options = self::options($provider);
        $yoastTerms = $provider === 'yoast' && $kind === 'term' ? get_option('wpseo_taxonomy_meta', []) : [];
        if (! is_array($yoastTerms)) $yoastTerms = [];
        $counts = self::counts();
        $details = [];
        foreach ($ids as $id) {
            $counts['scanned']++;
            $object = $kind === 'post' ? get_post($id) : get_term($id);
            if (($kind === 'post' && ! $object instanceof \WP_Post) || ($kind === 'term' && ! $object instanceof \WP_Term)
                || ! current_user_can($kind === 'post' ? 'edit_post' : 'edit_term', $id)) {
                $counts['denied']++; $details[] = "$kind #$id: unavailable or not editable"; continue;
            }
            $type = $kind === 'post' ? $object->post_type : $object->taxonomy;
            $source = self::sourceValues($provider,$kind,$id,$type,$yoastTerms);
            // Avoid excerpt/title resolution on objects without source variables.
            $hasVariables = false;
            foreach (['title','description'] as $field) if (is_string($source[$field] ?? null) && str_contains($source[$field], '%')) $hasVariables = true;
            $variables = $hasVariables ? self::variables($provider,$object,$options) : [];
            $plan = self::plan($provider,$kind,$type,$source,$variables,$options);
            if (! $plan['values'] && ! $plan['issues']) { $counts['skipped']++; continue; }
            foreach ($plan['issues'] as $field=>$reason) { $counts['review']++; $details[] = "$kind #$id $field: $reason"; }
            foreach ($plan['values'] as $key=>$value) {
                if (metadata_exists($kind,$id,$key)) {
                    $existing = get_metadata($kind,$id,$key,true);
                    $same = $key === Meta::KEY_NOINDEX ? Meta::sanitize_noindex($existing) === $value : $existing === $value;
                    $counts[$same ? 'unchanged' : 'conflict']++;
                    if (! $same) $details[] = "$kind #$id $key: existing Xenios value preserved";
                    continue;
                }
                if ($value === false) { $counts['unchanged']++; continue; }
                if (! $apply) { $counts['ready']++; continue; }
                $added = add_metadata($kind,$id,$key,is_string($value) ? wp_slash($value) : $value,true);
                $saved = get_metadata($kind,$id,$key,true);
                $matches = $key === Meta::KEY_NOINDEX ? Meta::sanitize_noindex($saved) === $value : $saved === $value;
                if ($added && ! is_wp_error($added) && $matches) { $counts['imported']++; }
                else { $counts['failed']++; $details[] = "$kind #$id $key: could not add field; rerun to recheck"; }
            }
        }
        return ['counts'=>$counts, 'details'=>$details, 'cursor'=>$ids ? end($ids) : $cursor, 'done'=>count($ids)<self::BATCH];
    }
}
