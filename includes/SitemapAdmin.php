<?php
declare(strict_types=1);
namespace XeniosSEO;

if (! defined('ABSPATH')) exit;

/** Administrator configuration and explicit edits of the shared exclusion flag. */
final class SitemapAdmin
{
    const PAGE = 'xenios-seo-sitemaps';
    private static $hook = false;

    public static function init(): void
    {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_enqueue_scripts', [self::class, 'assets']);
        add_action('admin_post_xseo_save_sitemap', [self::class, 'save']);
        add_action('wp_ajax_xseo_sitemap_content', [self::class, 'ajax']);
    }

    public static function menu(): void
    {
        self::$hook = add_submenu_page('xenios-seo', 'Sitemaps', 'Sitemaps', 'manage_options', self::PAGE, [self::class, 'render']);
    }

    public static function assets($hook): void
    {
        if (! self::$hook || $hook !== self::$hook) return;
        wp_enqueue_script('xseo-sitemap', XSEO_URL . 'assets/sitemap-admin.js', [], XSEO_VERSION, true);
        wp_enqueue_style('xseo-sitemap', XSEO_URL . 'assets/sitemap-admin.css', [], XSEO_VERSION);
    }

    public static function url(): string { return admin_url('admin.php?page=' . self::PAGE); }

    private static function posted(string $key): string
    {
        return isset($_POST[$key]) && is_string($_POST[$key]) ? wp_unslash($_POST[$key]) : '';
    }

    /** Validate on save, not on normal frontend requests. Every selected term must
     * belong to a public taxonomy actually attached to the post type. */
    public static function validate(array $input): array
    {
        $types = Sitemap::postTypes();
        $taxonomies = Sitemap::taxonomies();
        $settings = Sitemap::defaults();
        foreach (['enabled','authors','lastmod','legacy_alias'] as $key) $settings[$key] = Meta::sanitize_noindex($input[$key] ?? false);
        foreach (['disabled_posts' => $types, 'disabled_terms' => $taxonomies] as $key => $available) {
            $values = $input[$key] ?? [];
            if (! is_array($values)) throw new \InvalidArgumentException('Invalid sitemap selection.');
            $settings[$key] = array_values(array_intersect(array_keys($available), array_filter($values, 'is_string')));
        }
        $rules = $input['rules'] ?? [];
        if (! is_array($rules)) throw new \InvalidArgumentException('Invalid taxonomy filters.');
        foreach ($types as $type => $object) {
            $rule = $rules[$type] ?? [];
            if (! is_array($rule)) throw new \InvalidArgumentException('Invalid taxonomy filter.');
            $mode = $rule['mode'] ?? 'all';
            if ($mode === 'all') continue;
            if (! in_array($mode, ['include','exclude'], true)) throw new \InvalidArgumentException('Invalid taxonomy filter mode.');
            $raw = $rule['terms'] ?? '';
            if (! is_string($raw) || strlen($raw) > 6000 || ! preg_match('/^[0-9]+(?:,[0-9]+)*$/D', $raw)) throw new \InvalidArgumentException('Select at least one valid term for ' . $type . '.');
            $values = explode(',', $raw);
            $ids = Sitemap::ids($values, Sitemap::MAX_TERMS + 1);
            if (count($values) > Sitemap::MAX_TERMS || count($ids) !== count($values)) throw new \InvalidArgumentException('Invalid or too many selected terms for ' . $type . '.');
            foreach ($ids as $id) {
                $term = get_term($id);
                if (! $term instanceof \WP_Term || ! isset($taxonomies[$term->taxonomy]) || ! is_object_in_taxonomy($type, $term->taxonomy)
                    || ! current_user_can('edit_term', $id)) throw new \InvalidArgumentException('A selected term is unavailable or not permitted for ' . $type . '. Remove it before saving.');
            }
            $settings['filters'][$type] = ['mode' => $mode, 'terms' => $ids];
        }
        return $settings;
    }

    public static function save(): void
    {
        if (! current_user_can('manage_options')) wp_die('You cannot manage sitemaps.', '', ['response' => 403]);
        check_admin_referer('xseo_save_sitemap');
        if (self::posted('xseo_sitemap_complete') !== '1' || ! is_array($_POST['xseo_sitemap'] ?? null)) wp_die('Incomplete sitemap settings. No changes were saved.', '', ['response' => 400, 'back_link' => true]);
        try {
            $settings = self::validate(wp_unslash($_POST['xseo_sitemap']));
            // Avoid an autoloaded option on upgrades; never write on normal frontend requests.
            if (! add_option(Sitemap::OPTION, $settings, '', false)) update_option(Sitemap::OPTION, $settings, false);
            if (Sitemap::settings() !== $settings) throw new \RuntimeException('Sitemap settings could not be saved.');
        } catch (\InvalidArgumentException | \RuntimeException $error) {
            wp_die(esc_html($error->getMessage()), '', ['response' => 400, 'back_link' => true]);
        }
        wp_safe_redirect(add_query_arg('updated', '1', self::url()));
        exit;
    }

    private static function checkbox(string $key, bool $value, string $label): void
    {
        echo '<p><label><input type="checkbox" name="xseo_sitemap[' . esc_attr($key) . ']" value="1" ' . checked($value, true, false) . '> ' . esc_html($label) . '</label></p>';
    }

    private static function searchMarkup(string $label): void
    {
        echo '<div class="xseo-sitemap-picker"><label><span>' . esc_html($label) . '</span><input type="search" class="regular-text xseo-sitemap-search" role="combobox" aria-autocomplete="list" aria-expanded="false" autocomplete="off" maxlength="200" placeholder="Search by name or ID"></label><div class="xseo-sitemap-results" role="listbox" hidden></div><p class="description xseo-sitemap-status" role="status" aria-live="polite"></p></div>';
    }

    public static function render(): void
    {
        if (! current_user_can('manage_options')) return;
        $settings = Sitemap::settings();
        $types = Sitemap::postTypes();
        $taxonomies = Sitemap::taxonomies();
        $state = ['url' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('xseo_sitemap_content'), 'types' => [], 'taxonomies' => []];
        foreach ($types as $key => $type) $state['types'][$key] = $type->label;
        foreach ($taxonomies as $key => $taxonomy) $state['taxonomies'][$key] = $taxonomy->label;
        echo '<div class="wrap xseo-sitemap-settings"><h1>Xenios SEO — Sitemaps</h1>';
        echo '<script type="application/json" id="xseo-sitemap-config">' . wp_json_encode($state, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) . '</script>';
        if (isset($_GET['updated']) && $_GET['updated'] === '1') echo '<div class="notice notice-success is-dismissible"><p>Sitemap settings saved.</p></div>';
        if (Compat::conflicting_seo_active()) echo '<div class="notice notice-warning"><p>Another SEO plugin is active. Its sitemap behavior takes precedence.</p></div>';
        if (! get_option('blog_public')) echo '<div class="notice notice-warning"><p>WordPress discourages indexing this site. Sitemaps remain disabled until Settings &gt; Reading permits indexing.</p></div>';
        echo '<p>Uses the WordPress sitemap engine. Published public content is listed unless excluded, noindexed or canonicalized elsewhere.</p><p><strong>Sitemap index:</strong> <a href="' . esc_url(Sitemap::indexUrl()) . '" target="_blank" rel="noopener noreferrer">' . esc_html(Sitemap::indexUrl()) . '</a></p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="xseo_save_sitemap">';
        wp_nonce_field('xseo_save_sitemap');
        self::checkbox('enabled', $settings['enabled'], 'Enable XML sitemaps');
        self::checkbox('lastmod', $settings['lastmod'], 'Include post last modified dates');
        self::checkbox('legacy_alias', $settings['legacy_alias'], 'Redirect the old /sitemap_index.xml URL to the native sitemap index (if otherwise a 404)');
        echo '<h2>Post types</h2><p>Choose whether each sitemap is enabled. Filters match directly assigned terms, not their descendants. Multiple selected terms match any of them.</p><table class="widefat striped xseo-sitemap-table"><thead><tr><th>Post type</th><th>Sitemap</th><th>Content filter</th></tr></thead><tbody>';
        foreach ($types as $key => $type) {
            $rule = $settings['filters'][$key] ?? ['mode'=>'all','terms'=>[]];
            $name = 'xseo_sitemap[rules][' . $key . ']';
            // Use explicit "disable" control: unchecked entries preserve native visibility.
            echo '<tr><td><strong>' . esc_html($type->label) . '</strong><br><code>' . esc_html($key) . '</code></td><td><label><input type="checkbox" name="xseo_sitemap[disabled_posts][]" value="' . esc_attr($key) . '" ' . checked(in_array($key,$settings['disabled_posts'],true),true,false) . '> Hide sitemap</label></td><td><div class="xseo-sitemap-rule"><label>Mode <select class="xseo-sitemap-mode" name="' . esc_attr($name . '[mode]') . '">';
            foreach (['all'=>'All eligible content','include'=>'Include selected terms','exclude'=>'Exclude selected terms'] as $mode => $label) echo '<option value="' . esc_attr($mode) . '" ' . selected($rule['mode'],$mode,false) . '>' . esc_html($label) . '</option>';
            echo '</select></label><div class="xseo-sitemap-rule-terms"><input type="hidden" class="xseo-sitemap-term-ids" name="' . esc_attr($name . '[terms]') . '" value="' . esc_attr(implode(',',$rule['terms'])) . '"><ul class="xseo-sitemap-selected">';
            foreach ($rule['terms'] as $id) {
                $term = get_term($id);
                $label = $term instanceof \WP_Term ? $term->name . ' (' . $term->taxonomy . ' #' . $id . ')' : 'Unavailable term #' . $id;
                echo '<li data-id="' . esc_attr($id) . '"><span>' . esc_html($label) . '</span> <button type="button" class="button-link-delete xseo-sitemap-remove">Remove</button></li>';
            }
            echo '</ul><label>Taxonomy <select class="xseo-sitemap-taxonomy">';
            foreach ($taxonomies as $tax => $taxonomy) if (is_object_in_taxonomy($key,$tax)) echo '<option value="' . esc_attr($tax) . '">' . esc_html($taxonomy->label) . '</option>';
            echo '</select></label>';
            self::searchMarkup('Find a term to add');
            echo '</div></div></td></tr>';
        }
        echo '</tbody></table><h2>Taxonomies</h2>';
        foreach ($taxonomies as $key=>$taxonomy) echo '<p><label><input type="checkbox" name="xseo_sitemap[disabled_terms][]" value="' . esc_attr($key) . '" ' . checked(in_array($key,$settings['disabled_terms'],true),true,false) . '> Hide ' . esc_html($taxonomy->label) . ' sitemap <code>' . esc_html($key) . '</code></label></p>';
        echo '<h2>Other</h2>';
        self::checkbox('authors',$settings['authors'],'Include author archives');
        echo '<input type="hidden" name="xseo_sitemap_complete" value="1">';
        submit_button('Save sitemap settings');
        echo '</form><hr><h2>Individual exclusions</h2><p>Find a published post, page or term, then explicitly exclude or restore it. This updates the same checkbox as its Xenios SEO editor immediately, independently of the settings above. Restoring an exclusion does not override other eligibility rules.</p><div id="xseo-sitemap-individual"><label>Content <select class="xseo-sitemap-kind"><option value="post">Posts and pages</option><option value="term">Taxonomy terms</option></select></label> <label>Type <select class="xseo-sitemap-type"><option value="">All</option></select></label> <label><input type="checkbox" class="xseo-sitemap-excluded-only"> Explicitly excluded only</label>';
        self::searchMarkup('Find content');
        echo '<p class="xseo-sitemap-choice" aria-live="polite"></p><button type="button" class="button button-primary xseo-sitemap-change" disabled>Exclude from sitemap</button><p class="description xseo-sitemap-message" role="status" aria-live="polite"></p></div></div>';
    }

    private static function label($object, string $kind): array
    {
        $id = (int) ($kind === 'post' ? $object->ID : $object->term_id);
        $label = $kind === 'post' ? $object->post_title . ' (' . $object->post_type . ' #' . $id . ')' : $object->name . ' (' . $object->taxonomy . ' #' . $id . ')';
        $excluded = $kind === 'post' ? get_post_meta($id, Meta::KEY_SITEMAP_EXCLUDE, true) : get_term_meta($id, Meta::KEY_SITEMAP_EXCLUDE, true);
        return ['id'=>$id,'label'=>Meta::plain_text(html_entity_decode($label, ENT_QUOTES | ENT_HTML5, 'UTF-8')), 'excluded'=>Meta::sanitize_noindex($excluded)];
    }

    public static function search(string $kind, string $type, string $query, bool $excludedOnly): array
    {
        if (strlen($query)>200) throw new \InvalidArgumentException('Search text is too long.');
        $results = [];
        $query = trim($query);
        $id = Sitemap::ids([$query])[0] ?? 0;
        $meta = $excludedOnly ? [['key'=>Meta::KEY_SITEMAP_EXCLUDE,'value'=>'1']] : [];
        if ($kind === 'post') {
            $types = array_keys(Sitemap::postTypes());
            if ($type !== '') $types = array_values(array_intersect($types,[$type]));
            if (! $types) return [];
            $args = ['post_type'=>$types,'post_status'=>'publish','has_password'=>false,'posts_per_page'=>25,'no_found_rows'=>true,'ignore_sticky_posts'=>true,'meta_query'=>$meta,'update_post_term_cache'=>false];
            if ($id) $args['p']=$id; elseif ($query !== '') $args['s']=$query;
            foreach (get_posts($args) as $post) if ($post instanceof \WP_Post && $post->post_status==='publish' && in_array($post->post_type,$types,true) && $post->post_password==='' && is_post_publicly_viewable($post) && current_user_can('edit_post',$post->ID)) $results[]=self::label($post,'post');
        } elseif ($kind === 'term') {
            $taxonomies = array_keys(Sitemap::taxonomies());
            if ($type !== '') $taxonomies = array_values(array_intersect($taxonomies,[$type]));
            if (! $taxonomies) return [];
            $args = ['taxonomy'=>$taxonomies,'hide_empty'=>false,'hierarchical'=>false,'number'=>25,'meta_query'=>$meta];
            if ($id) $args['include']=[$id]; elseif ($query !== '') $args['search']=$query;
            $terms = get_terms($args);
            foreach (is_array($terms)?$terms:[] as $term) if ($term instanceof \WP_Term && in_array($term->taxonomy,$taxonomies,true) && current_user_can('edit_term',$term->term_id)) $results[]=self::label($term,'term');
        } else throw new \InvalidArgumentException('Invalid content type.');
        return $results;
    }

    public static function change(string $kind, int $id, bool $exclude): array
    {
        if ($kind === 'post') {
            $object = $id ? get_post($id) : null;
            if (! $object instanceof \WP_Post || ! isset(Sitemap::postTypes()[$object->post_type]) || $object->post_status !== 'publish' || $object->post_password !== '' || ! current_user_can('edit_post',$id)) throw new \InvalidArgumentException('Content is unavailable or not permitted.');
        } elseif ($kind === 'term') {
            $object = $id ? get_term($id) : null;
            if (! $object instanceof \WP_Term || ! isset(Sitemap::taxonomies()[$object->taxonomy]) || ! current_user_can('edit_term',$id)) throw new \InvalidArgumentException('Term is unavailable or not permitted.');
        } else throw new \InvalidArgumentException('Invalid content type.');
        if ($exclude) update_metadata($kind,$id,Meta::KEY_SITEMAP_EXCLUDE,true);
        else delete_metadata($kind,$id,Meta::KEY_SITEMAP_EXCLUDE);
        $result = self::label($object,$kind);
        if ($result['excluded'] !== $exclude) throw new \RuntimeException('Exclusion could not be saved.');
        return $result;
    }

    public static function ajax(): void
    {
        nocache_headers();
        if (! current_user_can('manage_options') || ! wp_verify_nonce(self::posted('nonce'),'xseo_sitemap_content')) wp_send_json_error(['message'=>'You cannot manage sitemap exclusions. Reload the page.'],403);
        try {
            $kind = self::posted('kind');
            $task = self::posted('task');
            if ($task === 'search') wp_send_json_success(['items'=>self::search($kind,self::posted('type'),self::posted('query'),self::posted('excluded_only')==='1')]);
            if ($task !== 'change' || ! in_array(self::posted('exclude'),['0','1'],true)) throw new \InvalidArgumentException('Invalid sitemap request.');
            $id = Sitemap::ids([self::posted('id')])[0] ?? 0;
            wp_send_json_success(['item'=>self::change($kind,$id,self::posted('exclude')==='1')]);
        } catch (\InvalidArgumentException $error) { wp_send_json_error(['message'=>$error->getMessage()],400); }
        catch (\Throwable $error) { wp_send_json_error(['message'=>'The sitemap request could not be completed.'],500); }
    }
}
