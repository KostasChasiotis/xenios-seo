<?php
declare(strict_types=1);
namespace XeniosSEO;
if (! defined('ABSPATH')) exit;

final class RedirectAdmin
{
    const PAGE='xenios-seo-redirects';
    const ACTION='xseo_redirect_action';
    private static $hook=false;
    public static function init(): void
    {
        add_action('admin_enqueue_scripts',[self::class,'assets']);
        add_action('admin_post_'.self::ACTION,[self::class,'handle']);
        add_action('wp_ajax_xseo_redirect_migrate',[self::class,'migrate']);
        add_action('wp_ajax_xseo_redirect_chains',[self::class,'chains']);
    }
    public static function url(array $args=[]): string {return add_query_arg(['page'=>self::PAGE]+$args,admin_url('admin.php'));}
    public static function menu(): void {self::$hook=add_submenu_page(AdminUI::PARENT,'Xenios SEO — Redirect Rules','Redirect Rules','manage_options',self::PAGE,[self::class,'page']);}
    public static function menuHook() {return self::$hook;}
    public static function assets(string $hook): void
    {
        if (current_user_can('manage_options')&&($hook===self::$hook||(Admin::isSettingsHook($hook)&&Admin::settingsTab()==='redirects')||($hook===Migration::menuHook()&&Migration::tab()==='redirects'))) {
            wp_enqueue_script('xseo-redirects',XSEO_URL.'assets/redirect-admin.js',['xseo-admin-ui'],XSEO_VERSION,true);
            wp_enqueue_style('xseo-redirects',XSEO_URL.'assets/redirect-admin.css',[],XSEO_VERSION);
        }
    }
    private static function param(array $array,string $key,string $default=''): string {return isset($array[$key])&&is_string($array[$key])?wp_unslash($array[$key]):$default;}
    private static function id(string $raw): int {return preg_match('/^(0|[1-9][0-9]{0,17})$/D',$raw)?(int)$raw:0;}
    private static function fail(string $message,int $status=400): void {wp_die(esc_html($message),'Xenios SEO',['response'=>$status]);}
    private static function auth(string $nonce): bool {return current_user_can('manage_options')&&wp_verify_nonce($nonce,self::ACTION);}
    private static function form(string $task,string $class=''): void
    {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="'.esc_attr($class).'">';
        wp_nonce_field(self::ACTION);echo '<input type="hidden" name="action" value="'.esc_attr(self::ACTION).'"><input type="hidden" name="task" value="'.esc_attr($task).'">';
    }
    private static function finish(string $notice,array $args=[]): void {wp_safe_redirect(self::url(['notice'=>$notice]+$args));exit;}
    public static function handle(): void
    {
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST'||!self::auth(self::param($_POST,'_wpnonce'))) {self::fail('You cannot manage redirects.',403);return;}
        if (!Redirects::ready()) {self::fail('Redirect storage is not ready.',503);return;}
        $task=self::param($_POST,'task');$id=self::id(self::param($_POST,'id'));
        try {
            if ($task==='settings') {
                $settings=['enabled'=>self::param($_POST,'enabled')==='1','automatic'=>self::param($_POST,'automatic')==='1'];
                update_option(Redirects::OPTION,$settings,false);Redirects::clear();
                if (Redirects::settings()!==$settings) throw new \RuntimeException('Settings save failed.');
                wp_safe_redirect(AdminUI::settingsUrl('redirects',['notice'=>'settings']));exit;
            }
            if ($task==='export') {self::export();return;}
            if ($id&&!Redirects::get($id)) throw new \InvalidArgumentException('Rule no longer exists.');
            if ($task==='delete'&&$id) {Redirects::remove($id);self::finish('deleted');}
            if ($task==='toggle'&&$id) {
                $existing=Redirects::get($id);$existing['enabled']=!(bool)$existing['enabled'];
                $prepared=Redirects::prepare($existing,$id,$existing['owner_kind'],(int)$existing['owner_id']);
                Redirects::store($prepared['row']);self::finish('saved',$prepared['warning']!==''?['chain'=>'1']:[]);
            }
            if ($task==='save') {
                $input=[];foreach (['source','match_type','destination','code','enabled','ignore_case','forward_query'] as $key) $input[$key]=self::param($_POST,$key);
                // Editing an auto alias explicitly converts it into an independent manual rule.
                $prepared=Redirects::prepare($input,$id);
                $saved=Redirects::store($prepared['row']);self::finish('saved',['edit'=>$saved]+($prepared['warning']!==''?['chain'=>'1']:[]));
            }
            throw new \InvalidArgumentException('Unknown redirect operation.');
        } catch (\InvalidArgumentException $e) {self::fail($e->getMessage());}
        catch (\Throwable $e) {self::fail('Redirect operation failed. Reload the page and check the stored rules.',500);}
    }
    public static function migrate(): void
    {
        nocache_headers();
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST'||!self::auth(self::param($_POST,'nonce'))) wp_send_json_error(['message'=>'You cannot import redirects.'],403);
        if (!Redirects::ready()) wp_send_json_error(['message'=>'Redirect storage is not ready.'],503);
        $mode=self::param($_POST,'mode');$cursor=self::param($_POST,'cursor');$offset=self::param($_POST,'offset','0');
        if (!in_array($mode,['scan','apply'],true)||!preg_match('/^(0|[1-9][0-9]{0,17})$/D',$cursor)||!preg_match('/^(0|[1-9][0-9]{0,2})$/D',$offset)) wp_send_json_error(['message'=>'Invalid migration request.'],400);
        try {wp_send_json_success(RedirectTransfer::rankMathBatch($mode==='apply',(int)$cursor,(int)$offset,self::param($_POST,'original_base'),RedirectTransfer::approvedOrigins(self::param($_POST,'approved_origins'))));}
        catch (\InvalidArgumentException $e) {wp_send_json_error(['message'=>$e->getMessage()],400);}
        catch (\Throwable $e) {wp_send_json_error(['message'=>'Redirect import batch failed. Previously imported rules remain saved; rerun the dry run to continue.'],500);}
    }
    public static function chains(): void
    {
        nocache_headers();
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST'||!self::auth(self::param($_POST,'nonce'))) wp_send_json_error(['message'=>'You cannot analyze redirect rules.'],403);
        if (!Redirects::ready()) wp_send_json_error(['message'=>'Redirect storage is not ready.'],503);
        try {
            $task=self::param($_POST,'task');
            if ($task==='scan') {
                $cursor=self::param($_POST,'cursor','0');
                if (!preg_match('/^(0|[1-9][0-9]{0,17})$/D',$cursor)) throw new \InvalidArgumentException('Invalid scan cursor.');
                wp_send_json_success(RedirectChain::batch((int)$cursor));
            }
            if ($task==='apply') {
                $raw=self::param($_POST,'plans');
                if (strlen($raw)>10000) throw new \InvalidArgumentException('Too many selected rules.');
                $plans=json_decode($raw,true,5);
                if (!is_array($plans)||!array_is_list($plans)||!$plans||count($plans)>RedirectChain::MAX_APPLY) throw new \InvalidArgumentException('Choose up to 50 reviewed rules.');
                $seen=[];
                foreach ($plans as $plan) {
                    if (!is_array($plan)||!is_int($plan['id']??null)||$plan['id']<1||isset($seen[$plan['id']])||!is_string($plan['revision']??null)||!preg_match('/^[a-f0-9]{64}$/D',$plan['revision'])) throw new \InvalidArgumentException('Invalid reviewed rule.');
                    $seen[$plan['id']]=true;
                }
                $results=[];
                foreach ($plans as $plan) {
                    try {$saved=RedirectChain::optimize($plan['id'],$plan['revision']);$results[]=['id'=>$plan['id'],'saved'=>$saved,'message'=>$saved?'Optimized.':'Rule or chain changed; check again.'];}
                    catch (\InvalidArgumentException $e) {$results[]=['id'=>$plan['id'],'saved'=>false,'message'=>$e->getMessage()];}
                }
                wp_send_json_success(['results'=>$results]);
            }
            throw new \InvalidArgumentException('Unknown chain operation.');
        } catch (\InvalidArgumentException $e) {wp_send_json_error(['message'=>$e->getMessage()],400);}
        catch (\Throwable $e) {wp_send_json_error(['message'=>'Chain operation interrupted. Earlier changes may be saved; check the rules again.'],500);}
    }

    private static function export(): void
    {
        nocache_headers();header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="xenios-seo-redirects.csv"');
        $stream=fopen('php://output','wb');fputcsv($stream,RedirectTransfer::COLUMNS,',','"','');$cursor=0;
        do {$rows=Redirects::exportBatch($cursor);foreach($rows as $row){fputcsv($stream,RedirectTransfer::csvRow($row),',','"','');$cursor=(int)$row['id'];}}while(count($rows)===250);
        fclose($stream);exit;
    }
    private static function csvUpload(): ?array
    {
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST'||!isset($_POST['xseo_csv_mode'])) return null;
        if (!self::auth(self::param($_POST,'_wpnonce'))) {self::fail('You cannot import redirects.',403);return null;}
        $mode=self::param($_POST,'xseo_csv_mode');$file=$_FILES['xseo_csv']??null;
        if (!in_array($mode,['scan','apply'],true)||!is_array($file)||($file['error']??null)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name'])||filesize($file['tmp_name'])>RedirectTransfer::MAX_CSV_BYTES) throw new \InvalidArgumentException('Choose a CSV file no larger than 2 MiB.');
        $stream=fopen($file['tmp_name'],'rb');if (!$stream) throw new \InvalidArgumentException('Unable to open uploaded file.');
        try {$rows=RedirectTransfer::parseCsv($stream);} finally {fclose($stream);}
        return RedirectTransfer::importCsv($rows,$mode==='apply');
    }
    private static function report(array $report): void
    {
        $scan=self::param($_POST,'xseo_csv_mode')==='scan';
        $warning=!empty($report['counts']['conflicts'])||!empty($report['counts']['invalid'])||!empty($report['issues']);
        AdminUI::summary(($scan?'CSV dry run completed':'CSV import completed').($warning?' — review issues':''),$report['counts'],$warning?'warning':($scan?'info':'success'));
        if ($report['issues']) echo '<textarea readonly rows="8" class="large-text code">'.esc_textarea(implode("\n",$report['issues'])).'</textarea>';
    }
    public static function renderSettings(): void
    {
        if (!current_user_can('manage_options')) return;
        if (self::param($_GET,'notice')==='settings') echo '<div class="notice notice-success"><p>Redirect settings saved.</p></div>';
        if (!Redirects::ready()) {echo '<div class="notice notice-error"><p>Redirect storage is not ready.</p></div>';return;}
        self::settingsForm();echo '<hr>';self::tester();
    }
    public static function renderTransfer(): void
    {
        if (!current_user_can('manage_options')) return;
        if (!Redirects::ready()) {echo '<div class="notice notice-error"><p>Redirect storage is not ready.</p></div>';return;}
        try {if ($report=self::csvUpload()) self::report($report);}
        catch (\InvalidArgumentException $e) {AdminUI::summary('CSV import could not be completed', ['Reason'=>$e->getMessage()],'error');}
        catch (\Throwable $e) {AdminUI::summary('CSV import interrupted', ['Review'=>'Check stored rules before retrying; earlier changes may have been saved.'],'error');}
        self::transfer();
    }
    private static function chainScreen(): void
    {
        echo '<p><a href="'.esc_url(self::url()).'">&larr; All redirect rules</a></p><section class="xseo-redirect-panel" id="xseo-chain-review" data-endpoint="'.esc_url(admin_url('admin-ajax.php')).'" data-nonce="'.esc_attr(wp_create_nonce(self::ACTION)).'"><h2>Check redirect chains</h2><p>Checks enabled manual exact rules against the local redirect table. No website requests are made. Patterns cannot be exhaustively enumerated; use the URL tester for concrete examples. Automatic aliases are not rewritten.</p><p>Shortening is offered only for local chains with matching permanent status codes and consistent query handling, without fragments or explicit query strings. If query forwarding is enabled, query-specific rules elsewhere require manual review.</p><p><button class="button button-primary" type="button" data-action="scan">Check redirect chains</button> <button class="button" type="button" data-action="stop" disabled>Stop after batch</button> <button class="button" type="button" data-action="optimize" disabled>Optimize all safe chains</button></p>'.AdminUI::progress().'<div data-role="findings" class="xseo-chain-findings"></div></section>';
    }
    public static function page(): void
    {
        if (!current_user_can('manage_options')) return;
        echo '<div class="wrap xseo-admin xseo-redirects"><h1>Xenios SEO — Redirect Rules <a class="page-title-action" href="'.esc_url(self::url(['edit'=>'new'])).'">Add New</a></h1>';
        if (!Redirects::ready()) {echo '<div class="notice notice-error"><p>Redirect table installation is incomplete. Check your WordPress database privileges and reload the page.</p></div></div>';return;}
        if (Compat::conflicting_seo_active()) echo '<div class="notice notice-warning"><p>Another SEO plugin is active. Xenios redirect execution and automatic alias creation are paused; you can safely import and review rules before switching.</p></div>';
        $notices=['saved'=>'Redirect saved.','deleted'=>'Redirect deleted.','settings'=>'Redirect settings saved.'];$notice=self::param($_GET,'notice');
        if (isset($notices[$notice])) echo '<div class="notice notice-success"><p>'.esc_html($notices[$notice]).'</p></div>';
        if (self::param($_GET,'chain')==='1') echo '<div class="notice notice-warning"><p>A redirect chain was detected. Consider pointing the source directly to the final URL.</p></div>';
        try {
            if (self::param($_GET,'view')==='chains') {self::chainScreen();echo '</div>';return;}
            $edit=self::param($_GET,'edit');
            if ($edit!=='') {
                $row=$edit==='new'?null:Redirects::get(self::id($edit));
                if ($edit!=='new'&&!$row) throw new \InvalidArgumentException('Redirect not found.');
                self::editor($row);echo '</div>';return;
            }
            echo '<p><a class="button" href="'.esc_url(self::url(['view'=>'chains'])).'">Check redirect chains</a></p>';self::listing();
        } catch (\InvalidArgumentException $e) {echo '<div class="notice notice-error"><p>'.esc_html($e->getMessage()).'</p></div><p><a href="'.esc_url(self::url()).'">Back to redirects</a></p>';}
        catch (\Throwable $e) {echo '<div class="notice notice-error"><p>Redirect operation failed. Previously imported rules may remain saved. Reload the page and review the list.</p></div>';}
        echo '</div>';
    }
    private static function settingsForm(): void
    {
        $s=Redirects::settings();echo '<section class="xseo-tab-section"><h2>Settings</h2>';self::form('settings');
        echo '<p><label><input type="checkbox" name="enabled" value="1" '.checked($s['enabled'],true,false).'> Enable redirects</label></p><p><label><input type="checkbox" name="automatic" value="1" '.checked($s['automatic'],true,false).'> Automatically create permanent redirects when published content URLs change</label></p><p class="description">Automatic aliases follow the latest URL of a published post, page or public term, only on 404 requests. Manual rules take precedence. Disabling creation keeps existing aliases.</p><button class="button button-primary">Save settings</button></form></section>';
    }
    private static function editor(?array $row): void
    {
        $row=$row??['id'=>0,'source'=>'','match_type'=>'exact','destination'=>'','code'=>301,'enabled'=>1,'ignore_case'=>0,'forward_query'=>0,'owner_kind'=>'','owner_id'=>0];
        echo '<p><a href="'.esc_url(self::url()).'">&larr; All redirects</a></p><section class="xseo-redirect-panel"><h2>'.($row['id']?'Edit redirect':'Add redirect').'</h2>';
        if ($row['owner_kind']!=='') echo '<p class="description">This is an automatic alias. Saving it here converts it to a manual redirect with a fixed destination.</p>';
        self::form('save','xseo-redirect-editor');echo '<input type="hidden" name="id" value="'.esc_attr((string)$row['id']).'">';
        echo '<table class="form-table"><tr><th><label for="xseo-r-source">Source</label></th><td><input class="large-text code" id="xseo-r-source" name="source" required maxlength="4096" value="'.esc_attr($row['source']===''?'':RedirectTransfer::displaySource($row)).'" placeholder="/old-url/"><p class="description">Exact sources may contain a query string. Patterns match the site-relative path without leading/trailing slashes.</p></td></tr>';
        echo '<tr><th><label for="xseo-r-type">Match type</label></th><td><select id="xseo-r-type" name="match_type">';
        foreach (['exact'=>'Exact','start'=>'Starts with','end'=>'Ends with','contains'=>'Contains','regex'=>'Regular expression'] as $key=>$label) echo '<option value="'.esc_attr($key).'" '.selected($row['match_type'],$key,false).'>'.esc_html($label).'</option>';
        echo '</select> <label><input type="checkbox" name="ignore_case" value="1" '.checked((bool)$row['ignore_case'],true,false).'> Ignore case</label><p class="description">Regex: enter the pattern without delimiters, e.g. ^old/(.*)$, and use $1 in the destination.</p></td></tr>';
        echo '<tr><th><label for="xseo-r-code">HTTP status</label></th><td><select id="xseo-r-code" name="code">';
        foreach ([301=>'301 Moved Permanently',302=>'302 Found',307=>'307 Temporary Redirect',308=>'308 Permanent Redirect',410=>'410 Gone',451=>'451 Unavailable For Legal Reasons'] as $key=>$label) echo '<option value="'.$key.'" '.selected((int)$row['code'],$key,false).'>'.esc_html($label).'</option>';
        echo '</select></td></tr><tr data-role="destination"><th><label for="xseo-r-destination">Destination</label></th><td><input class="large-text code" id="xseo-r-destination" name="destination" maxlength="4096" value="'.esc_attr(Redirects::displayDestination($row)).'" placeholder="/new-url/"><p class="description">Site-relative path or explicit HTTP(S) URL. Not used for 410/451.</p></td></tr>';
        echo '<tr data-role="query"><th>Query parameters</th><td><label><input type="checkbox" name="forward_query" value="1" '.checked((bool)$row['forward_query'],true,false).'> Forward incoming query parameters</label><p class="description">Default: discard incoming parameters. Forwarding is same-site only, and explicit destination parameters take precedence.</p></td></tr><tr><th>Status</th><td><label><input type="checkbox" name="enabled" value="1" '.checked((bool)$row['enabled'],true,false).'> Enabled</label></td></tr></table><button class="button button-primary">Save redirect</button></form></section>';
    }
    private static function listing(): void
    {
        $search=substr(self::param($_GET,'s'),0,250);$status=self::param($_GET,'status','all');$page=max(1,self::id(self::param($_GET,'paged','1')));
        $list=Redirects::pageRows($search,$status,$page);
        echo '<h2>Rules <span class="description">('.esc_html((string)$list['count']).')</span></h2><form method="get" class="xseo-redirect-filters"><input type="hidden" name="page" value="'.esc_attr(self::PAGE).'"><label class="screen-reader-text" for="xseo-r-search">Search rules</label><input id="xseo-r-search" name="s" type="search" value="'.esc_attr($search).'" placeholder="Search source or destination"><select name="status" aria-label="Status filter">';
        foreach (['all'=>'All statuses','enabled'=>'Enabled','disabled'=>'Disabled'] as $key=>$label) echo '<option value="'.$key.'" '.selected($status,$key,false).'>'.esc_html($label).'</option>';
        echo '</select> <button class="button">Filter</button></form><div class="xseo-redirect-table"><table class="widefat striped"><thead><tr><th>Source</th><th>Destination</th><th>Type</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
        if (!$list['rows']) echo '<tr><td colspan="5">No redirects found.</td></tr>';
        foreach ($list['rows'] as $row) {
            $id=(int)$row['id'];echo '<tr><td><a class="row-title" href="'.esc_url(self::url(['edit'=>$id])).'">'.esc_html(RedirectTransfer::displaySource($row)).'</a><br><span class="description">'.esc_html($row['match_type'].($row['ignore_case']?' · case insensitive':'').($row['owner_kind']!==''?' · automatic':'')).'</span></td><td>'.esc_html(Redirects::displayDestination($row)?:'—').'</td><td>'.esc_html((string)$row['code']).'</td><td>'.($row['enabled']?'<span class="xseo-status-pill is-success">Enabled</span>':'<span class="xseo-status-pill">Disabled</span>').'</td><td><a href="'.esc_url(self::url(['edit'=>$id])).'">Edit</a> ';
            foreach (['toggle'=>$row['enabled']?'Disable':'Enable','delete'=>'Delete'] as $task=>$label) {self::form($task,'xseo-inline-form');echo '<input type="hidden" name="id" value="'.$id.'"><button class="button-link'.($task==='delete'?' button-link-delete xseo-delete':'').'" type="submit">'.esc_html($label).'</button></form> ';}
            echo '</td></tr>';
        }
        echo '</tbody></table></div><p class="xseo-redirect-paging">Page '.esc_html((string)$list['page']).' of '.esc_html((string)$list['pages']).' ';
        foreach (['Previous'=>$list['page']-1,'Next'=>$list['page']+1] as $label=>$p) if ($p>=1&&$p<=$list['pages']) echo '<a class="button" href="'.esc_url(self::url(['s'=>$search,'status'=>$status,'paged'=>$p])).'">'.esc_html($label).'</a> ';
        echo '</p>';
    }
    private static function tester(): void
    {
        $test='';if (isset($_POST['xseo_test_url'])) {if (!self::auth(self::param($_POST,'_wpnonce'))) {self::fail('You cannot test redirects.',403);return;} $test=self::param($_POST,'xseo_test_url');}echo '<section class="xseo-tab-section"><h2>Test a URL</h2><p class="description">Checks stored rules and local chains without making a request. Automatic aliases are tested as if the source is a 404.</p><form class="xseo-url-test-form" method="post" action="'.esc_url(AdminUI::settingsUrl('redirects')).'">'.wp_nonce_field(self::ACTION,'_wpnonce',true,false).'<label class="screen-reader-text" for="xseo-r-test">Source URL</label><input id="xseo-r-test" name="xseo_test_url" class="regular-text code" value="'.esc_attr($test).'" placeholder="/old-url/" required maxlength="4096"> <button class="button">Test URL</button></form>';
        if ($test!=='') {
            $url=str_starts_with($test,'/')&&!str_starts_with($test,'//')?home_url($test):$test;
            $r=RedirectRule::local($url);
            if (!$r||RedirectRule::protected($r)) echo '<p>Invalid or protected URL.</p>';
            else {
                $row=Redirects::find($r,true);
                if (!$row) echo '<p>No matching enabled rule.</p>';
                else {$check=Redirects::inspect($r,$row,true);echo '<p>'.esc_html($check['result']?'HTTP '.$check['result']['code'].' → '.($check['result']['url']?:'No destination'):'No redirect will be emitted.').' '.esc_html($check['issue']).'</p>';}
            }
        }
        echo '</section>';
    }
    private static function transfer(): void
    {
        echo '<section class="xseo-tab-section" id="xseo-redirect-transfer"><h2>Import / Export redirects</h2><h3>Rank Math</h3><p>Import existing Rank Math redirects from this database, even if Rank Math is inactive. Multiple sources become separate rules. Existing Xenios rules and original Rank Math data are preserved.</p>';
        if (RedirectTransfer::rankMathAvailable()) {
            echo '<div id="xseo-redirect-migration" data-endpoint="'.esc_url(admin_url('admin-ajax.php')).'" data-nonce="'.esc_attr(wp_create_nonce(self::ACTION)).'"><p class="description">Current site: '.esc_html(home_url('/')).'. Current and recognized staging/production destinations are automatically made relative. Review any other destination domains after the dry run. Other domains stay absolute unless you explicitly convert them.</p><p><button type="button" class="button" data-action="scan">Dry run</button> <button type="button" class="button button-primary" data-action="apply" disabled>Import missing rules</button> <button type="button" class="button" data-action="stop" disabled>Stop after batch</button></p>'.AdminUI::progress().'<section class="xseo-domain-review" data-role="domains" hidden><h3>Review destination domains</h3><p>Choose whether each unfamiliar origin remains external or has its domain removed. The relative path is appended to the current WordPress home URL. Changing a choice requires another dry run. Choices are not saved.</p><div data-role="domain-list"></div></section><label for="xseo-r-report">Issues and notices (first 1000)</label><textarea id="xseo-r-report" rows="8" class="large-text code" data-role="report" readonly></textarea><p><button class="button" type="button" data-action="download" disabled>Download report</button></p></div>';
        } else echo '<p class="description">Rank Math redirect table not found.</p>';
        echo '<hr><h3>CSV</h3><p>Export all rules, or import up to 1000 rows (2 MiB) at a time using the Xenios CSV format. Automatic aliases are exported as fixed destinations, without object ownership. Existing matching sources are never overwritten.</p>';
        self::form('export');echo '<button class="button">Download CSV</button></form><form method="post" action="'.esc_url(Migration::url(['tab'=>'redirects'])).'" enctype="multipart/form-data" class="xseo-csv-upload xseo-import-form">';wp_nonce_field(self::ACTION);
        echo '<input type="file" name="xseo_csv" accept=".csv,text/csv" required aria-label="CSV file"> <button name="xseo_csv_mode" value="scan" class="button">Dry run CSV</button> <button name="xseo_csv_mode" value="apply" class="button button-primary">Import CSV</button><div class="xseo-import-status" data-role="upload-status" role="status" aria-live="polite"></div></form><p class="description">Header: '.esc_html(implode(', ',RedirectTransfer::COLUMNS)).'.</p></section>';
    }
}
