<?php
declare(strict_types=1);
namespace XeniosSEO;
if (! defined('ABSPATH')) exit;

/** Indexed rule repository and read-only request routing. No hit counters or access logs. */
final class Redirects
{
    const OPTION = 'xseo_redirects';
    const VERSION_OPTION = 'xseo_redirects_db_version';
    const DB_VERSION = '1';
    const MAX_PATTERNS = 250;
    const MAX_HOPS = 12;
    private static array $patterns = [], $before = [], $hasManual = [];

    public static function table(): string { global $wpdb; return $wpdb->prefix.'xseo_redirects'; }
    public static function settings(): array
    {
        $raw=get_option(self::OPTION,[]); $raw=is_array($raw)?$raw:[];
        return ['enabled'=>!array_key_exists('enabled',$raw)||in_array($raw['enabled'],[true,1,'1'],true), 'automatic'=>in_array($raw['automatic']??false,[true,1,'1'],true)];
    }
    public static function ready(): bool { return (string)get_option(self::VERSION_OPTION,'')===self::DB_VERSION; }
    public static function active(): bool { return !Compat::conflicting_seo_active() && self::ready() && self::settings()['enabled']; }
    public static function install(): bool
    {
        global $wpdb;
        require_once ABSPATH.'wp-admin/includes/upgrade.php';
        $table=self::table(); $collate=$wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            source text NOT NULL,
            source_key char(64) NOT NULL,
            match_type varchar(12) NOT NULL,
            ignore_case tinyint(1) unsigned NOT NULL DEFAULT 0,
            forward_query tinyint(1) unsigned NOT NULL DEFAULT 0,
            enabled tinyint(1) unsigned NOT NULL DEFAULT 1,
            code smallint(5) unsigned NOT NULL DEFAULT 301,
            destination text NOT NULL,
            owner_kind varchar(8) NOT NULL DEFAULT '',
            owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            UNIQUE KEY source_key (source_key),
            KEY enabled_match (enabled,match_type,id),
            KEY enabled_owner (enabled,owner_kind),
            KEY owner (owner_kind,owner_id)
        ) {$collate};");
        $columns=$wpdb->get_col("SHOW COLUMNS FROM {$table}");
        $columnsOk=$wpdb->last_error===''&&is_array($columns)&&!array_diff(['id','source','source_key','match_type','ignore_case','forward_query','enabled','code','destination','owner_kind','owner_id'],$columns);
        $indexes=$wpdb->get_results("SHOW INDEX FROM {$table}",ARRAY_A);
        if (!$columnsOk||$wpdb->last_error!==''||!is_array($indexes)||!self::validIndexes($indexes)) {
            // Do not mark a partially installed table ready. Retry on the next
            // administrator request rather than trusting a same-named index.
            delete_option(self::VERSION_OPTION);
            return false;
        }
        update_option(self::VERSION_OPTION,self::DB_VERSION,false);
        if (function_exists('wp_set_option_autoload')) wp_set_option_autoload(self::VERSION_OPTION,false);
        return self::ready();
    }
    /** Verify ordered, full-column indexes and their uniqueness, not just names. */
    public static function validIndexes(array $rows): bool
    {
        $required=['PRIMARY'=>[0,['id']], 'source_key'=>[0,['source_key']], 'enabled_match'=>[1,['enabled','match_type','id']], 'enabled_owner'=>[1,['enabled','owner_kind']], 'owner'=>[1,['owner_kind','owner_id']]];
        $actual=[];
        foreach ($rows as $row) {
            $name=$row['Key_name']??'';
            if (!isset($required[$name])) continue;
            $position=(int)($row['Seq_in_index']??0);
            if ($position<1||isset($actual[$name][$position])||!isset($row['Non_unique'],$row['Column_name'])||(int)$row['Non_unique']!==$required[$name][0]||($row['Sub_part']??null)!==null) return false;
            $actual[$name][$position]=$row['Column_name'];
        }
        foreach ($required as $name=>[$nonUnique,$columns]) {
            $found=$actual[$name]??[];ksort($found,SORT_NUMERIC);
            if ($found!==array_combine(range(1,count($columns)),$columns)) return false;
        }
        return true;
    }
    public static function upgrade(): void { if (current_user_can('manage_options')&&!self::ready()) self::install(); }
    public static function init(): void
    {
        add_action('admin_init',[self::class,'upgrade'],5);
        add_action('template_redirect',[self::class,'route'],5);
        add_action('pre_post_update',[self::class,'beforePost'],10,1);
        add_action('wp_after_insert_post',[self::class,'afterPost'],100,4);
        add_action('edit_terms',[self::class,'beforeTerm'],10,2);
        add_action('edited_term',[self::class,'afterTerm'],100,3);
        add_action('switch_blog',[self::class,'clear']);
    }
    public static function clear(): void { self::$patterns=[]; self::$hasManual=[]; if (class_exists(Sitemap::class)) Sitemap::clearCanonicalCache(); }
    private static function read(string $sql): array
    {
        global $wpdb; $rows=$wpdb->get_results($sql,ARRAY_A);
        if ($wpdb->last_error!==''||!is_array($rows)) throw new \RuntimeException('Redirect database read failed.');
        return $rows;
    }
    public static function get(int $id): ?array
    {
        global $wpdb; return self::read($wpdb->prepare('SELECT * FROM '.self::table().' WHERE id=%d',$id))[0]??null;
    }
    public static function byKey(string $key): ?array
    {
        global $wpdb; return self::read($wpdb->prepare('SELECT * FROM '.self::table().' WHERE source_key=%s',$key))[0]??null;
    }
    /** Batch exact lookup; the indexed hash keeps long Unicode URLs off the index. */
    private static function exact(array $keys): array
    {
        if (!$keys) return [];
        global $wpdb; $keys=array_values(array_unique($keys)); $placeholders=implode(',',array_fill(0,count($keys),'%s'));
        $rows=self::read($wpdb->prepare('SELECT * FROM '.self::table()." WHERE enabled=1 AND source_key IN ({$placeholders})",$keys));
        return array_column($rows,null,'source_key');
    }
    private static function patterns(): array
    {
        $table=self::table();
        if (!isset(self::$patterns[$table])) {
            $rows=self::read('SELECT * FROM '.$table." WHERE enabled=1 AND match_type<>'exact' ORDER BY id ASC LIMIT ".(self::MAX_PATTERNS+1));
            // Fail closed rather than silently dropping a suffix of the pattern rules.
            if (count($rows)>self::MAX_PATTERNS) throw new \RuntimeException('Enabled pattern limit exceeded.');
            self::$patterns[$table]=$rows;
        }
        return self::$patterns[$table];
    }
    public static function hasManual(): bool
    {
        if (!self::active()) return false;
        $table=self::table();
        if (!array_key_exists($table,self::$hasManual)) self::$hasManual[$table]=(bool)self::read('SELECT id FROM '.$table." WHERE enabled=1 AND owner_kind='' LIMIT 1");
        return self::$hasManual[$table];
    }
    private static function candidate(array $r,bool $auto,array $exact,?array $overlay=null): ?array
    {
        if (RedirectRule::protected($r)) return null;
        $exclude=(int)($overlay['id']??0);
        $automatic=null;
        foreach (RedirectRule::keys($r) as $key) {
            $row=$overlay && $overlay['enabled'] && $overlay['source_key']===$key ? $overlay : ($exact[$key]??null);
            if (!$row || ($row!==$overlay && $exclude && (int)$row['id']===$exclude) || RedirectRule::matches($row,$r)===null) continue;
            if (($row['owner_kind']??'')==='') return $row;
            if ($auto && $automatic===null) $automatic=$row;
        }
        // Explicit patterns precede automatic aliases; ordinary exact rules always win.
        $patterns=self::patterns();
        if ($overlay && $overlay['match_type']!=='exact' && $overlay['enabled']) {
            $patterns=array_values(array_filter($patterns,static fn($p)=>(int)$p['id']!==$exclude));
            $patterns[]=$overlay;
            usort($patterns,static fn($a,$b)=>((int)($a['id']?:PHP_INT_MAX))<=>((int)($b['id']?:PHP_INT_MAX)));
        }
        foreach ($patterns as $row) {
            if ($row!==$overlay && $exclude && (int)$row['id']===$exclude) continue;
            if (RedirectRule::matches($row,$r)!==null) return $row;
        }
        return $automatic;
    }
    public static function find(array $r,bool $auto=false,?array $overlay=null): ?array
    {
        if (RedirectRule::protected($r)) return null;
        return self::candidate($r,$auto,self::exact(RedirectRule::keys($r)),$overlay);
    }
    /** Auto aliases follow their own public object, not a possibly obsolete stored target. */
    public static function ownerUrl(string $kind,int $id,?string $taxonomy=null): ?string
    {
        if ($kind==='post') {
            $p=get_post($id);
            if (!$p || $p->post_status!=='publish'||$p->post_password!==''||$p->post_type==='attachment'||!is_post_publicly_viewable($p)) return null;
            $url=get_permalink($p);
        } elseif ($kind==='term') {
            $term=get_term($id,$taxonomy??'');
            if (!$term||is_wp_error($term)||!Meta::supports_taxonomy($term->taxonomy)) return null;
            $url=get_term_link($term);
        } else return null;
        return is_string($url)&&RedirectRule::local($url)!==null?$url:null;
    }
    public static function displayDestination(array $row): string
    {
        return ($row['owner_kind']??'')!=='' ? (self::ownerUrl($row['owner_kind'],(int)$row['owner_id'])??$row['destination']) : $row['destination'];
    }
    private static function result(array $rule,array $r): ?array
    {
        $captures=RedirectRule::matches($rule,$r);
        if ($captures===null) return null;
        if (($rule['owner_kind']??'')!=='') {
            $url=self::ownerUrl($rule['owner_kind'],(int)$rule['owner_id']);
            if ($url===null) return null;
            $rule['destination']=$url;
        }
        $url=RedirectRule::destination($rule,$r,$captures);
        return $url===null?null:['code'=>(int)$rule['code'],'url'=>$url,'id'=>(int)($rule['id']??0)];
    }
    private static function fingerprint(array $r): string { return $r['path']."\0".$r['query']; }
    /** Inspect local chains without HTTP requests. Block cycles and excessively deep paths. */
    public static function inspect(array $r,array $first,bool $auto=false,?array $overlay=null,?callable $lookup=null): array
    {
        $seen=[self::fingerprint($r)=>true]; $result=self::result($first,$r);
        if ($result===null) return ['result'=>null,'issue'=>'Invalid destination.','hops'=>0];
        $next=$result; $hops=1;
        while ($next['code']<400) {
            $local=RedirectRule::local($next['url']);
            if ($local===null) break;
            $key=self::fingerprint($local);
            if (isset($seen[$key])) return ['result'=>null,'issue'=>'Redirect loop detected.','hops'=>$hops];
            $seen[$key]=true;
            // A destination can be a valid published page, so auto aliases are not
            // assumed to fire on it. Manual rules apply regardless of 404 state.
            if (RedirectRule::protected($local)) break;
            $rule=$lookup===null ? self::find($local,false,$overlay) : self::candidate($local,false,$lookup(RedirectRule::keys($local)),$overlay);
            if (!$rule) break;
            if (++$hops>self::MAX_HOPS) return ['result'=>null,'issue'=>'Redirect chain exceeds the safe hop limit.','hops'=>$hops];
            $next=self::result($rule,$local);
            if ($next===null) return ['result'=>null,'issue'=>'A destination in the redirect chain is invalid.','hops'=>$hops];
        }
        return ['result'=>$result,'issue'=>$hops>1?'Redirect chain detected ('.$hops.' rules).':'','hops'=>$hops];
    }
    public static function decision(array $r,bool $auto=false): ?array
    {
        $row=self::find($r,$auto);
        return $row?self::inspect($r,$row,$auto)['result']:null;
    }
    /** Use one exact lookup per batch of sitemap URLs; no network or access logs. */
    public static function redirectedUrls(array $urls): array
    {
        $requests=[];$keys=[];$out=[];
        foreach ($urls as $id=>$url) if (is_string($url)&&($r=RedirectRule::local($url))&&!RedirectRule::protected($r)) {
            $requests[$id]=$r;array_push($keys,...RedirectRule::keys($r));
        }
        // Cache both hits and misses within this batch, including chain hops.
        // Multiple old URLs often share one new URL. Without this, every one
        // of them issues another exact lookup even if the target is already
        // known. The bounded memo is never reused across batches or writes.
        $exact=self::exact($keys);
        $known=array_replace(array_fill_keys($keys,null),$exact);
        $lookup=static function (array $wanted) use (&$known): array {
            $missing=array_values(array_filter($wanted,static fn($key)=>!array_key_exists($key,$known)));
            $fresh=$missing?array_replace(array_fill_keys($missing,null),self::exact($missing)):[];
            if (count($known)+count($fresh)<=4096) $known+=$fresh;
            $result=[];
            foreach ($wanted as $key) $result[$key]=$known[$key]??$fresh[$key]??null;
            return $result;
        };
        foreach ($requests as $id=>$r) {
            $row=self::candidate($r,false,$exact);
            if ($row && self::inspect($r,$row,false,null,$lookup)['result']!==null) $out[]=(int)$id;
        }
        return $out;
    }
    public static function route(): void
    {
        if (!in_array($_SERVER['REQUEST_METHOD']??'',['GET','HEAD'],true)||is_admin()||wp_doing_ajax()||wp_doing_cron()|| (defined('REST_REQUEST')&&REST_REQUEST)||is_preview()||is_feed()||is_trackback()||is_robots()||get_query_var('sitemap')) return;
        foreach (['is_checkout','is_cart','is_account_page','is_wc_endpoint_url'] as $guard) if (function_exists($guard)&&$guard()) return;
        $uri=$_SERVER['REQUEST_URI']??'';
        if (!is_string($uri)||!($r=RedirectRule::request(wp_unslash($uri)))||RedirectRule::protected($r)||!self::active()) return;
        try {$result=self::decision($r,is_404());} catch (\Throwable $e) {return;}
        if (!$result) return;
        if ($result['code']>=400) {
            status_header($result['code']); nocache_headers(); header('Content-Type: text/plain; charset=UTF-8');
            if (($_SERVER['REQUEST_METHOD']??'')!=='HEAD') echo $result['code']===410?'Gone':'Unavailable For Legal Reasons';
            exit;
        }
        // Destination is administrator-authored and validated; never derived from Host or a query parameter.
        if (wp_redirect($result['url'],$result['code'],'Xenios SEO')) exit;
    }
    /** Validate without writing. Additive import has a unique DB constraint as a final race fence. */
    public static function prepare(array $input,int $id=0,string $owner='',int $ownerId=0): array
    {
        $row=RedirectRule::normalize($input)+['id'=>$id,'owner_kind'=>$owner,'owner_id'=>$ownerId];
        $existing=self::byKey($row['source_key']);
        if ($existing && (int)$existing['id']!==$id) throw new \InvalidArgumentException('A rule with this matching source already exists.');
        if ($row['enabled']&&$row['match_type']!=='exact') {
            global $wpdb; $count=$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.self::table()." WHERE enabled=1 AND match_type<>'exact' AND id<>%d",$id));
            if ($wpdb->last_error!==''||$count===null) throw new \RuntimeException('Unable to count pattern rules.');
            if ((int)$count>=self::MAX_PATTERNS) throw new \InvalidArgumentException('Enabled pattern limit reached ('.self::MAX_PATTERNS.').');
        }
        $warning='';
        if ($row['enabled']&&$row['match_type']==='exact') {
            [$path,$query]=array_pad(explode('?',$row['source'],2),2,'');
            $inspection=self::inspect(['path'=>$path,'query'=>$query],$row,false,$row);
            if ($inspection['result']===null) throw new \InvalidArgumentException($inspection['issue']);
            $warning=$inspection['issue'];
        }
        return ['row'=>$row,'warning'=>$warning];
    }
    public static function store(array $row): int
    {
        global $wpdb; $id=(int)$row['id'];unset($row['id']);
        $formats=['%s','%s','%d','%d','%d','%d','%s','%s','%s','%d'];
        // Explicit column/format order, not request array order.
        $data=[];foreach (['source','match_type','ignore_case','forward_query','enabled','code','destination','source_key','owner_kind','owner_id'] as $k) $data[$k]=$row[$k];
        $ok=$id?$wpdb->update(self::table(),$data,['id'=>$id],$formats,['%d']):$wpdb->insert(self::table(),$data,$formats);
        if ($ok===false) throw new \RuntimeException('Redirect write failed (possibly a conflicting concurrent save).');
        if ($id && $ok===0) {
            $saved=self::get($id);
            foreach ($data as $key=>$value) if (!$saved || (string)$saved[$key]!==(string)$value) throw new \RuntimeException('Redirect write could not be verified. Reload the rule.');
        }
        self::clear();return $id?: (int)$wpdb->insert_id;
    }
    public static function remove(int $id): void
    {
        global $wpdb;
        if ($wpdb->delete(self::table(),['id'=>$id],['%d'])===false) throw new \RuntimeException('Redirect deletion failed.');
        self::clear();
    }
    public static function automatic(): bool { return self::active()&&self::settings()['automatic']; }
    private static function before(string $kind,int $id,?string $tax=null): void
    {
        if (!self::automatic()) return;
        $key=self::table().':'.$kind.':'.$id;
        unset(self::$before[$key]);
        $url=self::ownerUrl($kind,$id,$tax);
        if ($url!==null) self::$before[$key]=$url;
    }
    private static function after(string $kind,int $id,?string $tax=null): void
    {
        $key=self::table().':'.$kind.':'.$id;
        $old=self::$before[$key]??null;unset(self::$before[$key]);
        if (!$old||!self::automatic()) return;
        $new=self::ownerUrl($kind,$id,$tax);
        if (!$new||Sitemap::sameUrl($old,$new)) return;
        try {
            $previous=RedirectRule::local($old);$current=RedirectRule::local($new);
            if (!$previous||!$current||RedirectRule::protected($previous)) return;
            // A reverted URL is reclaimed. Remove only an alias owned by this object.
            $reclaimed=self::byKey(RedirectRule::key('exact',$current['path'].($current['query']!==''?'?'.$current['query']:''),false));
            if ($reclaimed && $reclaimed['owner_kind']===$kind && (int)$reclaimed['owner_id']===$id) self::remove((int)$reclaimed['id']);
            if (self::find($previous,false)) return; // manual rule takes precedence
            $prepared=self::prepare(['source'=>$old,'destination'=>$new,'match_type'=>'exact','code'=>301,'enabled'=>true,'forward_query'=>true],0,$kind,$id);
            self::store($prepared['row']);
        } catch (\Throwable $e) { /* A redirect failure must never prevent an ordinary content save. */ }
    }
    public static function beforePost(int $id): void { self::before('post',$id); }
    public static function afterPost(int $id,$post,bool $update,$before): void { if ($update) self::after('post',$id); }
    public static function beforeTerm(int $id,string $taxonomy): void { self::before('term',$id,$taxonomy); }
    public static function afterTerm(int $id,int $ttId,string $taxonomy): void { self::after('term',$id,$taxonomy); }

    public static function pageRows(string $search,string $status,int $page): array
    {
        global $wpdb; $where=' WHERE 1=1';$table=self::table();
        if ($status==='enabled'||$status==='disabled') $where.=' AND enabled='.($status==='enabled'?'1':'0');
        if ($search!=='') {$like='%'.$wpdb->esc_like($search).'%';$where.=$wpdb->prepare(' AND (source LIKE %s OR destination LIKE %s)',$like,$like);}
        $count=$wpdb->get_var('SELECT COUNT(*) FROM '.$table.$where);
        if ($wpdb->last_error!==''||$count===null) throw new \RuntimeException('Redirect list could not be read.');
        $pages=max(1,(int)ceil((int)$count/50));$page=min(max(1,$page),$pages);
        return ['rows'=>self::read($wpdb->prepare('SELECT * FROM '.$table.$where.' ORDER BY id DESC LIMIT 50 OFFSET %d',($page-1)*50)),'count'=>(int)$count,'page'=>$page,'pages'=>$pages];
    }
    /** Admin chain analysis only: indexed cursor paging and a conservative query-rule guard. */
    public static function chainRows(int $cursor,int $limit): array
    {
        global $wpdb;
        return self::read($wpdb->prepare('SELECT * FROM '.self::table().' WHERE id>%d ORDER BY id ASC LIMIT %d',$cursor,min(50,max(1,$limit))));
    }
    public static function hasQueryRules(): bool
    {
        return (bool)self::read('SELECT id FROM '.self::table()." WHERE enabled=1 AND match_type='exact' AND LOCATE('?',source)>0 LIMIT 1");
    }
    /** Compare the original source row on write, not just its ID. */
    public static function replaceDestination(array $old,string $destination): bool
    {
        global $wpdb;
        $where=[];$values=[$destination];
        foreach (['id'=>'%d','source'=>'%s','source_key'=>'%s','match_type'=>'%s','ignore_case'=>'%d','forward_query'=>'%d','enabled'=>'%d','code'=>'%d','destination'=>'%s','owner_kind'=>'%s','owner_id'=>'%d'] as $key=>$format) {
            // MySQL/MariaDB text collations may consider /Case/ and /case/
            // equal. An optimistic comparison must compare the original bytes.
            $where[]=($format==='%s'?'BINARY ':'').$key.'='.$format;
            $values[]=$old[$key];
        }
        $result=$wpdb->query($wpdb->prepare('UPDATE '.self::table().' SET destination=%s WHERE '.implode(' AND ',$where),$values));
        if ($result===false) throw new \RuntimeException('Redirect optimization failed.');
        self::clear();return $result===1;
    }
    public static function exportBatch(int $cursor): array
    {
        global $wpdb;return self::read($wpdb->prepare('SELECT * FROM '.self::table().' WHERE id>%d ORDER BY id ASC LIMIT 250',$cursor));
    }
}
