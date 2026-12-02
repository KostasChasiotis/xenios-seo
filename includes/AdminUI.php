<?php
declare(strict_types=1);
namespace XeniosSEO;
if (! defined('ABSPATH')) exit;

/** Presentation helpers only. No settings or state are stored here. */
final class AdminUI
{
    const PARENT = 'xenios-seo-schema';
    const SETTINGS = 'xenios-seo';
    const SETTINGS_TABS = ['seo'=>'SEO','crawl'=>'Crawl','sitemaps'=>'Sitemaps','redirects'=>'Redirects'];
    const IMPORT_TABS = ['metadata'=>'SEO Metadata','schema'=>'Schema','redirects'=>'Redirects'];

    public static function tab(array $tabs,string $default): string
    {
        $value = $_GET['tab'] ?? '';
        return is_string($value) && isset($tabs[$value]) ? $value : $default;
    }
    public static function settingsUrl(string $tab='seo',array $args=[]): string
    {
        return add_query_arg(['page'=>self::SETTINGS,'tab'=>$tab]+$args,admin_url('admin.php'));
    }
    public static function tabs(string $page,array $tabs,string $active): void
    {
        echo '<nav class="nav-tab-wrapper xseo-page-tabs" aria-label="Xenios SEO sections">';
        foreach ($tabs as $key=>$label) echo '<a class="nav-tab'.($key===$active?' nav-tab-active':'').'"'.($key===$active?' aria-current="page"':'').' href="'.esc_url(add_query_arg(['page'=>$page,'tab'=>$key],admin_url('admin.php'))).'">'.esc_html($label).'</a>';
        echo '</nav>';
    }
    public static function summary(string $message,array $counts,string $state='success'): void
    {
        if (!in_array($state,['success','warning','error','info'],true)) $state='info';
        echo '<section class="xseo-result-card is-'.esc_attr($state).'" role="status"><h3>'.esc_html($message).'</h3><div class="xseo-result-counts">';
        foreach ($counts as $label=>$value) echo '<div><span>'.esc_html((string)$label).'</span><strong>'.esc_html((string)$value).'</strong></div>';
        echo '</div></section>';
    }
    public static function progress(): string
    {
        return '<div class="xseo-import-status" data-role="status" role="status" aria-live="polite"></div><div class="xseo-import-counts" data-role="counts"></div>';
    }
}
