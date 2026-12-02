<?php
if (PHP_SAPI!=='cli') exit(2);
require __DIR__.'/assertions.php';
define('ABSPATH',__DIR__.'/');define('ARRAY_A','ARRAY_A');
foreach (['Meta','Compat','Sitemap','RedirectRule','Redirects','RedirectTransfer','RedirectChain'] as $class) require dirname(__DIR__).'/includes/'.$class.'.php';
use XeniosSEO\{RedirectRule as R,Redirects as D,RedirectTransfer as T,RedirectChain as C};
$t=new XseoTests();
$GLOBALS['home']='https://example.test';$GLOBALS['options']=[D::VERSION_OPTION=>'1'];$GLOBALS['posts']=[];$GLOBALS['terms']=[];
function home_url($path=''){return rtrim($GLOBALS['home'],'/').($path!==''?'/'.ltrim($path,'/'):'');}
function wp_parse_url($url,$component=-1){return parse_url($url,$component);}
function get_option($key,$default=false){return $GLOBALS['options'][$key]??$default;}
function get_post($id){return $GLOBALS['posts'][$id]??null;}
function get_permalink($p){return (is_object($p)?$p:get_post($p))->url;}
function is_post_publicly_viewable($p){return $p->post_type!=='secret'&&$p->post_status==='publish';}
function get_term($id,$tax=''){return $GLOBALS['terms'][$id]??null;}
function get_term_link($term,$tax=''){return (is_object($term)?$term:get_term($term,$tax))->url;}
function get_taxonomy($tax){return (object)['public'=>$tax!=='secret'];}
function is_taxonomy_viewable($tax){return $tax->public;}
function is_wp_error($v){return false;}
function add_action(...$args){}
function _prime_post_caches($ids,$terms,$meta){$GLOBALS['primed'][]=['post',$ids,$terms,$meta];}
function _prime_term_caches($ids,$meta){$GLOBALS['primed'][]=['term',$ids,$meta];}
class RedirectDbDouble {
    public string $prefix='wp_',$last_error='',$posts='wp_posts',$postmeta='wp_postmeta',$term_taxonomy='wp_term_taxonomy',$termmeta='wp_termmeta',$term_relationships='wp_term_relationships'; public int $insert_id=0,$writes=0,$reads=0;public bool $forceZeroUpdate=false;public array $rows=[],$rank=[];
    function prepare($sql,...$args){if(count($args)===1&&is_array($args[0]))$args=$args[0];$i=0;return preg_replace_callback('/%[sd]/',function($m)use(&$i,$args){$arg=$args[$i++];return $m[0]==='%d'?(string)(int)$arg:"'".str_replace("'","''",(string)$arg)."'";},$sql);}
    function esc_like($s){return $s;}
    function get_results($sql,$mode=ARRAY_A){$this->reads++;$this->last_error='';$rows=array_values($this->rows);
        if(str_contains($sql,'rank_math_redirections')){preg_match('/id>(\d+)/',$sql,$m);return array_slice(array_values(array_filter($this->rank,fn($r)=>$r['id']>(int)$m[1])),0,T::BATCH);}
        if(preg_match('/WHERE id=(\d+)/',$sql,$m))return isset($this->rows[(int)$m[1]])?[$this->rows[(int)$m[1]]]:[];
        if(preg_match("/WHERE source_key='([0-9a-f]{64})'/",$sql,$m))return array_values(array_filter($rows,fn($r)=>$r['source_key']===$m[1]));
        if(str_contains($sql,'source_key IN')){preg_match_all("/'([0-9a-f]{64})'/",$sql,$m);return array_values(array_filter($rows,fn($r)=>$r['enabled']&&in_array($r['source_key'],$m[1],true)));}
        if(str_contains($sql,"match_type<>'exact'"))return array_values(array_filter($rows,fn($r)=>$r['enabled']&&$r['match_type']!=='exact'));
        if(str_contains($sql,"owner_kind=''"))return array_values(array_filter($rows,fn($r)=>$r['enabled']&&$r['owner_kind']===''));
        if(str_contains($sql,"LOCATE('?',source)"))return array_slice(array_values(array_filter($rows,fn($r)=>$r['enabled']&&$r['match_type']==='exact'&&str_contains($r['source'],'?'))),0,1);
        if(preg_match('/id>(\d+)/',$sql,$m)){preg_match('/LIMIT (\d+)/',$sql,$limit);return array_slice(array_values(array_filter($rows,fn($r)=>$r['id']>(int)$m[1])),0,(int)($limit[1]??250));}
        throw new RuntimeException('Unexpected SQL: '.$sql);
    }
    public array $candidateSql=[],$candidateIds=[];
    function get_col($sql){$this->reads++;$this->last_error='';$this->candidateSql[]=$sql;if(str_contains($sql,'INNER JOIN '.$this->postmeta)||str_contains($sql,'INNER JOIN '.$this->termmeta))return [];if(str_contains($sql,'SELECT p.ID')||str_contains($sql,'SELECT tt.term_id'))return $this->candidateIds;throw new RuntimeException('Unexpected column SQL: '.$sql);}
    function get_var($sql){if(str_contains($sql,'SHOW TABLES LIKE'))return T::rankMathTable();if(str_contains($sql,'COUNT(*)')){preg_match('/id<>(\d+)/',$sql,$m);return count(array_filter($this->rows,fn($r)=>$r['enabled']&&$r['match_type']!=='exact'&&$r['id']!==(int)($m[1]??0)));}throw new RuntimeException($sql);}
    function insert($table,$row,$formats){foreach($this->rows as $old)if($old['source_key']===$row['source_key'])return false;$id=++$this->insert_id;$this->rows[$id]=['id'=>$id]+$row;$this->writes++;return 1;}
    function update($table,$row,$where,$formats,$whereFormats){if($this->forceZeroUpdate)return 0;if(!isset($this->rows[$where['id']]))return 0;$existing=$this->rows[$where['id']];foreach($where as $key=>$value)if((string)$existing[$key]!==(string)$value)return 0;$this->rows[$where['id']]=array_replace($existing,$row);$this->writes++;return 1;}
    function query($sql){
        if(!preg_match("/^UPDATE [a-z_]+ SET destination='((?:''|[^'])*)' WHERE (.+)$/s",$sql,$m))throw new RuntimeException('Unexpected write SQL: '.$sql);
        preg_match_all("/(?:^| AND )(BINARY )?([a-z_]+)=(?:'((?:''|[^'])*)'|(\\d+))(?= AND |$)/s",$m[2],$fields,PREG_SET_ORDER|PREG_UNMATCHED_AS_NULL);
        if(count($fields)!==11)throw new RuntimeException('Incomplete optimistic comparison.');
        $where=[];foreach($fields as $f){if($f[3]!==null&&$f[1]!=='BINARY ')throw new RuntimeException('Text comparison must be binary.');$where[$f[2]]=$f[3]!==null?str_replace("''","'",$f[3]):(int)$f[4];}
        return $this->update('wp_xseo_redirects',['destination'=>str_replace("''","'",$m[1])],$where,[],[]);
    }
    function delete($table,$where,$formats){unset($this->rows[$where['id']]);$this->writes++;return 1;}
}
$GLOBALS['wpdb']=new RedirectDbDouble();
function rule($source,$destination='/new/',$extra=[]){return $extra+['source'=>$source,'destination'=>$destination,'code'=>301,'enabled'=>true,'match_type'=>'exact','ignore_case'=>false,'forward_query'=>false];}
function saveRule($source,$destination='/new/',$extra=[]){return D::store(D::prepare(rule($source,$destination,$extra))['row']);}
function checkDecision($uri,$auto=false){return D::decision(R::request($uri),$auto);}
function invalid(callable $fn):bool{try{$fn();return false;}catch(InvalidArgumentException $e){return true;}}
$t->same(['path'=>'old','query'=>'utm=x'],R::request('/old/?utm=x'),'Normalize path and retain raw query');
$t->same('old',R::normalize(rule('https://example.test/old/'))['source'],'Same-site absolute source normalized');
$t->same('αβ',R::request('/%CE%B1%CE%B2/')['path'],'Percent encoded Greek path matches Unicode');
$t->same('x%2Fy',R::request('/x%2fy')['path'],'Encoded separators preserved');
$t->same('x~y',R::request('/x%7Ey')['path'],'Unreserved bytes normalized');
$GLOBALS['home']='https://example.test/sub';$t->same(['path'=>'old','query'=>'x=1'],R::request('/sub/old?x=1'),'Subdirectory stripped only on segment boundary');$t->same(null,R::request('/submarine/old'),'Other subdirectory does not match');$t->same('old',R::normalize(rule('https://example.test/sub/old'))['source'],'Absolute subdirectory source normalized');$t->same('https://example.test/sub/new/',R::destination(R::normalize(rule('/old/')),['path'=>'old','query'=>''],[]),'Local destination relative to site home');$GLOBALS['home']='https://example.test';
foreach(['//evil.test/path','/bad%0d%0a','/bad%5c','/bad\\path','/a/../b','/bad%zz','/bad#x','/foo bar'] as $uri)$t->same(null,R::request($uri),'Reject ambiguous request '.$uri);
foreach(['/','/wp-login.php','/wp-json/wp/v2/posts','/wp-admin/a','/checkout/order-pay/1?key=x','/some?%5Fwpnonce=x','/some?add-to-cart=1','/robots.txt','/wp-sitemap-posts-post-1.xml','/some?rest_route=/x','/some?key=secret'] as $uri)$t->check(R::protected(R::request($uri)),'Protect route '.$uri);
// PHP variable-name normalization must not bypass operational query guards.
foreach (['+key','%20key','%20redirect.to','access[token','%20_wpnonce','%20rest.route','nonce%5Bvalue%5D'] as $name) {
    parse_str($name.'=value',$parsed);
    $t->check(R::protected(R::request('/some?'.$name.'=value')),'Protect PHP-normalized query name '.$name);
}
$t->same(false,R::protected(R::request('/some?%20utm.source=example')),'Unrelated normalized marketing key is not protected');
$merge=R::normalize(rule('/old','/new/?fixed_value=1&filter%5Ba%5D=original#part',['forward_query'=>true]));
$t->same('https://example.test/new/?fixed_value=1&filter%5Ba%5D=original&utm=x#part',R::destination($merge,R::request('/old?fixed.value=2&+fixed_value=3&filter%5Bb%5D=other&filter=override&utm=x'),[]),'Explicit query roots win over dotted, spaced and array aliases');
$legacy=R::normalize(rule('/old','/new/?fixed=1',['forward_query'=>true]));$legacy['destination']='http://example.test/new/?fixed=1';
$t->same('http://example.test/new/?fixed=1',R::destination($legacy,R::request('/old?utm=x'),[]),'Legacy HTTP destination does not receive HTTPS request parameters');
foreach(['javascript:alert(1)','//evil.test/x','https://user:pass@example.test/x','https://foo.test/%0aLocation:evil','/../wp-admin','https://example.test:0/x','https://bad host/x','/x\\evil','/o<ld','/literal/$1'] as $url)$t->check(invalid(fn()=>R::normalize(rule('/old',$url))),'Reject unsafe destination '.$url);
$t->same('/new/%2f/?fixed=a%20b#part',R::normalize(rule('/old','https://example.test/new/%2f/?fixed=a%20b#part'))['destination'],'Same-site destination preserves raw path, query and fragment');
$t->same('https://external.test/new/',R::normalize(rule('/old','https://external.test/new/'))['destination'],'External absolute destination retained');
$t->same('https://example.test:8443/new/',R::normalize(rule('/old','https://example.test:8443/new/'))['destination'],'Different port remains external');
$t->same('/new/',R::normalize(rule('/old','http://example.test/new/'))['destination'],'Default-port HTTP and HTTPS same-site destination is portable');
$GLOBALS['home']='https://example.test/site';
$t->same('/new/?x=1#p',R::normalize(rule('/old','https://example.test/site/new/?x=1#p'))['destination'],'Same-site subdirectory stripped on segment boundary');
$t->same('https://example.test/site-other/new',R::normalize(rule('/old','https://example.test/site-other/new'))['destination'],'Similar subdirectory is not converted');
$t->same('https://example.test/site//other/new',R::normalize(rule('/old','https://example.test/site//other/new'))['destination'],'Double slash after site base is not converted to a protocol-relative target');
$GLOBALS['home']='https://example.test';
foreach (['/relative','//evil.test','https://user:pass@example.test','https://example.test/path?x=1','https://example.test/#part','https://example.test:0','https://example.test/../x','https://example.test/%0a'] as $base) $t->check(invalid(fn()=>R::importBase($base)),'Reject invalid original site URL '.$base);
$t->same('https://production.test/sub',R::importBase(' https://production.test/sub/ '),'Validate explicit original site base');
$t->check(invalid(fn()=>R::normalize(rule('/old','https://external.test/a',['forward_query'=>true]))),'No external query forwarding');
$t->check(invalid(fn()=>R::normalize(rule('https://external.test/x'))),'Reject external source');
$t->check(invalid(fn()=>R::normalize(rule('/old','/new',['code'=>200]))),'Reject unsupported HTTP code');
$t->check(invalid(fn()=>R::normalize(rule('(*LIMIT_MATCH=1000000)foo','/new',['match_type'=>'regex']))),'Reject user PCRE directives');
$t->check(invalid(fn()=>R::normalize(rule('([','/new',['match_type'=>'regex']))),'Reject malformed regex');
$t->check(invalid(fn()=>R::normalize(rule('^(.+)$','https://$1.example.test/',['match_type'=>'regex']))),'No captures in destination authority');
$t->same('',R::normalize(rule('/deleted','javascript:ignored',['code'=>410]))['destination'],'Gone rule has no destination');
$t->same(false,D::settings()['automatic'],'Automatic aliases off by default');
$t->same(true,D::active(),'Ready engine enabled by default');
$id=saveRule('/old/','/new/?fixed=1#section',['forward_query'=>true]);
$t->same('https://example.test/new/?fixed=1&utm=x#section',checkDecision('/old/?fixed=2&utm=x')['url'],'Preserve query without overriding fixed destination parameters or fragment');
$t->same('https://example.test/new/?fixed=1#section',checkDecision('/old')['url'],'Exact rule accepts trailing slash variants');
$t->same(null,checkDecision('/OLD'),'Exact match case sensitive by default');
$ci=saveRule('/Insensitive','/target/',['ignore_case'=>true]);$t->same('https://example.test/target/',checkDecision('/INSENSITIVE')['url'],'Case-insensitive exact match');
$q=saveRule('/old?utm=x','/query-target/');$t->same('https://example.test/query-target/',checkDecision('/old?utm=x')['url'],'Exact query-specific rule wins');
$t->same('https://example.test/new/?fixed=1&utm=y#section',checkDecision('/old?utm=y')['url'],'Path-only rule fallback');
$t->check(invalid(fn()=>D::prepare(rule('/old','/different'))),'Unique source blocks overwrite');
$t->check(invalid(fn()=>D::prepare(rule('/self/','/self'))),'Slash-only self-loop blocked');
$a=saveRule('/loop-a','/loop-b');$t->check(invalid(fn()=>D::prepare(rule('/loop-b','/loop-a'))),'Prospective two-rule loop blocked');
$b=saveRule('/chain-b','/chain-end');$prep=D::prepare(rule('/chain-a','/chain-b'));$t->check(str_contains($prep['warning'],'chain'),'Detect existing chain at save');$ch=D::store($prep['row']);$t->same('https://example.test/chain-b',checkDecision('/chain-a')['url'],'Do not collapse explicitly configured chain');
$pattern=saveRule('^legacy/(.+)$','/modern/$1',['match_type'=>'regex','code'=>308]);$t->same(['code'=>308,'url'=>'https://example.test/modern/folder/item','id'=>$pattern],checkDecision('/legacy/folder/item/'),'Regex captures and 308');
$start=saveRule('legacy','/fallback',['match_type'=>'start']);$exact=saveRule('/legacy/exact','/exact-target');$t->same('https://example.test/exact-target',checkDecision('/legacy/exact')['url'],'Exact rules precede patterns');
$end=saveRule('obsolete','/archive',['match_type'=>'end']);$t->same('https://example.test/archive',checkDecision('/news/obsolete')['url'],'Suffix match');
$contains=saveRule('retired','/archive',['match_type'=>'contains']);$t->same('https://example.test/archive',checkDecision('/news/retired/item')['url'],'Contains match');
$gone=saveRule('/gone','',['code'=>410]);$t->same(['code'=>410,'url'=>'','id'=>$gone],checkDecision('/gone'),'410 is a terminal result');
$legal=saveRule('/legal','',['code'=>451]);$t->same(451,checkDecision('/legal')['code'],'451 preserved for Rank Math migration');
$disabled=saveRule('/disabled','/new',['enabled'=>false]);$t->same(null,checkDecision('/disabled'),'Disabled rule never matches');
$external=saveRule('/external','https://external.test/page');$t->same('https://external.test/page',checkDecision('/external?utm=abc')['url'],'Explicit external destination drops incoming query');
$wild=saveRule('^cyclic/(.*)$','/cyclic/$1',['match_type'=>'regex']);$t->same(null,checkDecision('/cyclic/value'),'Runtime blocks pattern self-loop');
$t->same(null,checkDecision('/old?key=secret'),'Protected queries bypass even explicit rules');
$t->same([1,3],D::redirectedUrls([1=>'https://example.test/old/',2=>'https://example.test/never/',3=>'https://example.test/legacy/item/',4=>'https://example.test/cyclic/value/']),'Sitemap batch finds exact and pattern matches but excludes blocked loops');
$writes=$GLOBALS['wpdb']->writes;checkDecision('/old');D::redirectedUrls([1=>'https://example.test/old']);$t->same($writes,$GLOBALS['wpdb']->writes,'Frontend lookup and sitemap match do not write');
$GLOBALS['posts'][101]=(object)['post_status'=>'publish','post_password'=>'','post_type'=>'page','url'=>'https://example.test/auto-one/'];
D::beforePost(101);$GLOBALS['posts'][101]->url='https://example.test/auto-two/';D::afterPost(101,$GLOBALS['posts'][101],true,null);$t->same(null,checkDecision('/auto-one',true),'Opt-in disabled: no automatic alias');
$GLOBALS['options'][D::OPTION]=['enabled'=>true,'automatic'=>true];D::beforePost(101);$GLOBALS['posts'][101]->url='https://example.test/auto-three/';D::afterPost(101,$GLOBALS['posts'][101],true,null);$t->same(null,checkDecision('/auto-two'),'Auto aliases not applied to valid content');$t->same('https://example.test/auto-three/',checkDecision('/auto-two',true)['url'],'404 alias follows published page');
D::beforePost(101);$GLOBALS['posts'][101]->url='https://example.test/auto-four/';D::afterPost(101,$GLOBALS['posts'][101],true,null);$t->same('https://example.test/auto-four/',checkDecision('/auto-two',true)['url'],'Earlier alias directly follows latest URL');$t->same('https://example.test/auto-four/',checkDecision('/auto-three',true)['url'],'New alias created');
D::beforePost(101);$GLOBALS['posts'][101]->url='https://example.test/auto-two/';D::afterPost(101,$GLOBALS['posts'][101],true,null);$t->same(null,checkDecision('/auto-two',true),'Reclaimed alias removed on revert');$t->same('https://example.test/auto-two/',checkDecision('/auto-four',true)['url'],'Reverted object still resolves history');
$GLOBALS['posts'][101]->post_status='draft';$t->same(null,checkDecision('/auto-three',true),'Aliases do not expose draft targets');
$GLOBALS['posts'][101]->post_status='publish';$manual=saveRule('^auto-three$','/manual',['match_type'=>'regex']);$t->same('https://example.test/manual',checkDecision('/auto-three',true)['url'],'Manual pattern wins over automatic exact alias');
$GLOBALS['terms'][201]=(object)['taxonomy'=>'category','url'=>'https://example.test/category/before/'];D::beforeTerm(201,'category');$GLOBALS['terms'][201]->url='https://example.test/category/after/';D::afterTerm(201,201,'category');$t->same('https://example.test/category/after/',checkDecision('/category/before',true)['url'],'Public term alias supported');
$t->same([],D::redirectedUrls([1=>'https://example.test/auto-four/']),'404-only automatic alias does not remove live sitemap URL');
$GLOBALS['options'][D::OPTION]=['enabled'=>false,'automatic'=>true];$t->same(false,D::active(),'Global toggle disables engine');$GLOBALS['options'][D::OPTION]=['enabled'=>true,'automatic'=>false];
$rankSources=[['pattern'=>'rank-one','comparison'=>'exact','ignore'=>'case'],['pattern'=>'rank-prefix','comparison'=>'start','ignore'=>'']];
$GLOBALS['wpdb']->rank=[['id'=>1,'sources'=>serialize($rankSources),'url_to'=>'https://example.test/rank-target/','header_code'=>'301','status'=>'active'],['id'=>2,'sources'=>serialize([['pattern'=>'rank-gone','comparison'=>'exact']]),'url_to'=>'','header_code'=>'410','status'=>'inactive'],['id'=>3,'sources'=>serialize([['pattern'=>'trash','comparison'=>'exact']]),'url_to'=>'/new','header_code'=>'301','status'=>'trashed']];
$writes=$GLOBALS['wpdb']->writes;$dry=T::rankMathBatch(false,0);$t->same(3,$dry['counts']['ready'],'Rank Math multiple sources split in dry run');$t->same(1,$dry['counts']['skipped'],'Trashed source skipped');$t->same($writes,$GLOBALS['wpdb']->writes,'Rank Math dry run read-only');$apply=T::rankMathBatch(true,0);$t->same(3,$apply['counts']['imported'],'Rank Math rules imported');$t->same(3,T::rankMathBatch(true,0)['counts']['unchanged'],'Repeated Rank Math import idempotent');$t->same('https://example.test/rank-target/?utm=x',checkDecision('/RANK-ONE?utm=x')['url'],'Rank Math case flag and same-site query forwarding');$t->same(null,checkDecision('/rank-gone'),'Inactive Rank Math rule stays disabled');
$rankKey=R::key('exact','rank-one',true);
$t->same('/rank-target/',D::byKey($rankKey)['destination']??null,'Imported case-insensitive current-site destination is relative');
$t->same(1,D::byKey($rankKey)['ignore_case']??null,'Rank Math case-insensitive rule stored under correct key');
$t->same(null,D::byKey(R::key('exact','rank-one',false)),'Case-sensitive lookup is a different identity');
$converted=T::rankMathRule(['header_code'=>'301','url_to'=>'https://example.test/new/\\1','status'=>'active'],['pattern'=>'^old/(.*)$','comparison'=>'regex']);$t->same('/new/$1',$converted['input']['destination'],'Rank Math regex replacement converted to portable destination');
$t->check(invalid(fn()=>T::rankMathRule(['header_code'=>'301','url_to'=>'/new','status'=>'active'],['pattern'=>'old/(.*)','comparison'=>'regex'])),'Incompatible unanchored Rank Math regex reported');
$t->check(invalid(fn()=>T::rankMathSources(serialize((object)['pattern'=>'x']))),'Serialized objects rejected');
$converted=T::rankMathRule(['header_code'=>301,'url_to'=>'https://external.test/page','status'=>'active'],['pattern'=>'legacy-external','comparison'=>'exact']);$t->check(!$converted['input']['forward_query']&&$converted['notice']!=='','External Rank Math forwarding disabled with notice');
// Production-to-staging migration, explicit base only. Preserve suffixes and aggregate notices.
$prod='https://production.test/sub';$sources=[['pattern'=>'portable-old','comparison'=>'exact'],['pattern'=>'https://production.test/sub/full-source/?ref=1','comparison'=>'exact']];
$GLOBALS['wpdb']->rank=[['id'=>6,'sources'=>serialize($sources),'url_to'=>$prod.'/target/?fixed=1#part','header_code'=>301,'status'=>'active'],['id'=>7,'sources'=>serialize([['pattern'=>'external-one','comparison'=>'exact'],['pattern'=>'external-two','comparison'=>'exact']]),'url_to'=>'https://other.test/target/','header_code'=>301,'status'=>'active'],['id'=>8,'sources'=>serialize([['pattern'=>'outside-base','comparison'=>'exact']]),'url_to'=>'https://production.test/submarine/target','header_code'=>302,'status'=>'active']];
$writes=$GLOBALS['wpdb']->writes;$dry=T::rankMathBatch(false,0,0,$prod);$t->same(5,$dry['counts']['ready'],'Explicit production base allows migration of both source forms');$t->same(2,$dry['counts']['portable_destinations'],'Absolute destinations recognized as portable');$t->same(3,$dry['counts']['external_query_disabled'],'External warning aggregated across sources');$t->same([],$dry['issues'],'No repeated external warning lines');$t->same($writes,$GLOBALS['wpdb']->writes,'Production-base dry run read-only');
$apply=T::rankMathBatch(true,0,0,$prod);$t->same(5,$apply['counts']['imported'],'All compatible production and external rules imported');
$t->same('/target/?fixed=1#part',D::byKey(R::key('exact','portable-old',false))['destination'],'Stored destination is portable');
$t->same('https://example.test/target/?fixed=1&utm=x#part',checkDecision('/portable-old?utm=x')['url'],'Production redirect resolves on staging and forwards query');
$t->same('https://example.test/target/?fixed=1&ref=1#part',checkDecision('/full-source?ref=1')['url'],'Original absolute exact source normalized');
$t->same('https://other.test/target/',checkDecision('/external-one?utm=x')['url'],'External destination remains absolute and does not forward');
$t->same('https://production.test/submarine/target',checkDecision('/outside-base?utm=x')['url'],'Only paths within declared original site converted');
$t->same(5,T::rankMathBatch(true,0,0,$prod)['counts']['unchanged'],'Portable migration repeat-safe');
$GLOBALS['home']='https://production.test/sub';$t->same('https://production.test/sub/target/?fixed=1&utm=x#part',checkDecision('/sub/portable-old?utm=x')['url'],'Moving the stored rule to production follows the new home URL');$GLOBALS['home']='https://example.test';
$converted=T::rankMathRule(['header_code'=>301,'url_to'=>$prod.'/new/\\1?x=1#part','status'=>'active'],['pattern'=>'^old/(.*)$','comparison'=>'regex'],$prod);$t->same('/new/$1?x=1#part',$converted['input']['destination'],'Production regex capture and URL suffix preserved');
$converted=T::rankMathRule(['header_code'=>301,'url_to'=>'https://production.test.evil/sub/new','status'=>'active'],['pattern'=>'similar-host','comparison'=>'exact'],$prod);$t->check(!$converted['input']['forward_query']&&!$converted['portable'],'Similar hostname is not trusted');
$converted=T::rankMathRule(['header_code'=>301,'url_to'=>$prod.'/new','status'=>'active'],['pattern'=>'unconfigured','comparison'=>'exact']);$t->check(!$converted['input']['forward_query']&&!$converted['portable'],'No inference of production host without explicit base');
$t->check(invalid(fn()=>T::rankMathBatch(false,0,0,'https://production.test/?x=1')),'Invalid base rejected before import');
// Older equivalent absolute same-site rules stay unchanged; production-host conflicts are not overwritten.
$old=saveRule('/old-absolute','/old-absolute-target/',['forward_query'=>true]);$GLOBALS['wpdb']->rows[$old]['destination']='https://example.test/old-absolute-target/';D::clear();
$report=T::report();$seen=[];T::importRule(rule('/old-absolute','/old-absolute-target/',['forward_query'=>true]),true,$report,$seen,'Legacy same-site');$t->same(1,$report['counts']['unchanged'],'Equivalent legacy absolute same-site rule not a conflict');$t->same('https://example.test/old-absolute-target/',$GLOBALS['wpdb']->rows[$old]['destination'],'Legacy record not silently rewritten');
$old=saveRule('/old-external',$prod.'/legacy');$report=T::report();$seen=[];T::importRule(rule('/old-external','/legacy',['forward_query'=>true]),true,$report,$seen,'Legacy production rule');$t->same(1,$report['counts']['conflicts'],'Previously imported absolute production rule remains a conflict');$t->same($prod.'/legacy',$GLOBALS['wpdb']->rows[$old]['destination'],'Conflicting previously imported rule preserved');
$many=[];for($i=0;$i<101;$i++)$many[]=['pattern'=>'bulk-'.$i,'comparison'=>'exact'];$GLOBALS['wpdb']->rank=[['id'=>5,'sources'=>serialize($many),'url_to'=>'https://external.test/done','header_code'=>301,'status'=>'active']];$batch=T::rankMathBatch(false,0);$t->same(100,$batch['counts']['ready'],'Bounded migration source budget');$t->same(100,$batch['offset'],'Resume inside a multi-source record');$next=T::rankMathBatch(false,$batch['cursor'],$batch['offset']);$t->same(1,$next['counts']['ready'],'Remaining source processed on next request');$t->same(0,$next['counts']['records'],'Resumed record counted only once');$t->same(100,$batch['counts']['external_query_disabled'],'External warning count in first batch');$t->same(1,$next['counts']['external_query_disabled'],'External warning count in resumed batch');$t->same([],$batch['issues'],'Large external batch does not fill report with repeated notices');
$csv=fopen('php://temp','w+');fputcsv($csv,T::COLUMNS,',','"','');fputcsv($csv,['/csv-old','exact','/csv-new','302','1','0','0'],',','"','');rewind($csv);$rows=T::parseCsv($csv);fclose($csv);$t->same(1,T::importCsv($rows,false)['counts']['ready'],'CSV dry run');$t->same(1,T::importCsv($rows,true)['counts']['imported'],'CSV import');$t->same(302,checkDecision('/csv-old')['code'],'CSV status preserved');$t->same(1,T::importCsv($rows,true)['counts']['unchanged'],'CSV repeat safe');
foreach(['=SUM(A1)','+test','-test','@test',"'test",'normal','/path'] as $value)$t->same($value,T::csvUnescape(T::csvEscape($value)),'Spreadsheet-safe reversible CSV cell '.$value);
$t->same("'=SUM(A1)",T::csvEscape('=SUM(A1)'),'CSV formula text escaped');
// Automatic domain recognition and explicitly approved review origins.
$GLOBALS['home']='https://staging.example.test/sub';
$t->same('https://example.test/sub',R::stagingBase(),'Recognized production counterpart preserves subdirectory');
$rm=['header_code'=>301,'url_to'=>'https://example.test/sub/new/?x=1#part','status'=>'active'];
$src=['pattern'=>'https://example.test/sub/old','comparison'=>'exact'];
$converted=T::rankMathRule($rm,$src);
$t->same('/new/?x=1#part',$converted['input']['destination'],'Production destination automatically relative on staging');
$t->same('/old',$converted['input']['source'],'Production source automatically relative on staging');
$t->same(null,$converted['review'],'Recognized site does not require domain review');
$t->same(true,$converted['input']['forward_query'],'Recognized internal query forwarding preserved');
$GLOBALS['home']='https://example.test/sub';
$converted=T::rankMathRule(['header_code'=>301,'url_to'=>'https://staging.example.test/sub/done','status'=>'active'],['pattern'=>'a','comparison'=>'exact']);
$t->same('/done',$converted['input']['destination'],'Staging counterpart recognized on production');
$GLOBALS['home']='https://example.test';
$rm=['header_code'=>301,'url_to'=>'http://other.test/folder/new/?x=1#part','status'=>'active'];$src=['pattern'=>'domain-old','comparison'=>'exact'];
$converted=T::rankMathRule($rm,$src);$t->same($rm['url_to'],$converted['input']['destination'],'Unfamiliar destination remains absolute by default');
$t->same('https://other.test',$converted['review']['origin'],'HTTP/HTTPS default ports grouped for manual review');
$t->same('/folder/new/?x=1#part',$converted['review']['relative'],'Review shows exact relative proposal');
$t->same(false,$converted['input']['forward_query'],'Unapproved external forwarding stays disabled');
$approved=T::approvedOrigins('["https://other.test"]');$converted=T::rankMathRule($rm,$src,'',$approved);
$t->same('/folder/new/?x=1#part',$converted['input']['destination'],'Explicitly approved origin converted');
$t->same(true,$converted['input']['forward_query'],'Approved internal forwarding preserved');
foreach (['["https://other.test/path"]','["https://other.test?x=1"]','["https://user:pass@other.test"]','["*"]','{}','[null]'] as $bad) $t->check(invalid(fn()=>T::approvedOrigins($bad)),'Reject invalid domain approval '.$bad);
$converted=T::rankMathRule(['header_code'=>301,'url_to'=>'https://other.test:8443/path','status'=>'active'],$src,'',$approved);
$t->same('https://other.test:8443/path',$converted['input']['destination'],'Approval does not include unrelated ports');
$converted=T::rankMathRule(['header_code'=>301,'url_to'=>'https://other.test.evil/path','status'=>'active'],$src,'',$approved);
$t->same('https://other.test.evil/path',$converted['input']['destination'],'Approval never matches similar hostnames');
$batch=T::rankMathBatch(false,0);$t->same(100,$batch['domains']['https://external.test']['count'],'Unknown domains grouped by source count across batch');
$approvedBatch=T::rankMathBatch(false,0,0,'',['https://external.test']);$t->same(100,$approvedBatch['counts']['portable_destinations'],'Approved origins counted as portable');$t->same(0,$approvedBatch['counts']['external_query_disabled'],'Approved internal destinations do not trigger external notices');
// Isolated chain review fixtures; analysis is read-only and writes are explicit.
$GLOBALS['wpdb']=new RedirectDbDouble();D::clear();
$chainC=saveRule('/review-c/','/review-end/');$chainB=saveRule('/review-b/','/review-c/');$chainA=saveRule('/review-a/','/review-b/');
$before=$GLOBALS['wpdb']->writes;$plan=C::review(D::get($chainA));
$t->same(true,$plan['safe'],'Consistent permanent exact chain can be shortened');$t->same(3,$plan['hops'],'Complete chain traced');$t->same('/review-end/',$plan['target'],'Optimization target is final relative URL');
$t->same($before,$GLOBALS['wpdb']->writes,'Chain review is read-only');
$t->same(false,C::optimize($chainA,str_repeat('0',64)),'Stale plan rejected');
$t->same(true,C::optimize($chainA,$plan['revision']),'Explicit optimization applies');
$t->same('https://example.test/review-end/',checkDecision('/review-a/')['url'],'Optimized rule resolves directly to final destination');
$t->same('/review-c/',D::get($chainB)['destination'],'Other chain records remain unchanged');
$t->same(false,C::optimize($chainA,$plan['revision']),'Repeat stale optimization rejected');
$forwardB=saveRule('/forward-b/','/forward-end/',['forward_query'=>true]);$forwardA=saveRule('/forward-a/','/forward-b/',['forward_query'=>true]);$plan=C::review(D::get($forwardA));
$t->same(true,$plan['safe'],'Uniform forwarded query can be preserved with no query-specific rules');
$query=saveRule('/forward-b?utm=x','/other-target/');$t->same(false,C::review(D::get($forwardA))['safe'],'Query-specific alternatives prevent shortening forwarded chains');
$t->same(false,C::optimize($forwardA,$plan['revision']),'New query-specific rule invalidates previous plan');
$mixB=saveRule('/mix-b/','/mix-end/',['code'=>302]);$mixA=saveRule('/mix-a/','/mix-b/');$t->same(false,C::review(D::get($mixA))['safe'],'Mixed codes require manual review');
$extB=saveRule('/external-b/','https://outside.test/end/');$extA=saveRule('/external-a/','/external-b/');$t->same(false,C::review(D::get($extA))['safe'],'External final destination requires manual review');
$legacyB=saveRule('/legacy-b/','/legacy-end/');$legacyA=saveRule('/legacy-a/','/legacy-b/');$GLOBALS['wpdb']->rows[$legacyB]['destination']='http://example.test/legacy-end/';D::clear();
$t->same(false,C::review(D::get($legacyA))['safe'],'Legacy absolute scheme changes require manual review');
$regex=saveRule('^review-pattern/(.*)$','/fixed/$1',['match_type'=>'regex']);$regexA=saveRule('/pattern-a/','/review-pattern/b/');$t->same(false,C::review(D::get($regexA))['safe'],'Pattern chain is not optimized');
$t->same(null,C::review(D::get($regex)),'Pattern root requires a concrete URL sample');
$loopA=saveRule('/review-loop-a/','/review-loop-b/');$loopB=saveRule('/review-loop-b/','/other/');$GLOBALS['wpdb']->rows[$loopB]['destination']='/review-loop-a/';D::clear();
$t->same(true,C::review(D::get($loopA))['error'],'Existing loop flagged as error');
$scan=C::batch(0);$t->check($scan['done']&&count($scan['items'])>=5,'Batch discovers chains and loops');$t->same(1,$scan['patterns'],'Pattern rules counted separately');
// Local cost regression: 100 sources share one terminal URL. Verify actual
// indexed read counts, not timing from a database double.
$GLOBALS['wpdb']=new RedirectDbDouble();D::clear();
$urls=[];for($i=1;$i<=100;$i++){saveRule('/bulk-cost-'.$i.'/','/shared-terminal/');$urls[$i]='https://example.test/bulk-cost-'.$i.'/';}
D::clear();$db=$GLOBALS['wpdb'];$reads=$db->reads;
$t->same(range(1,100),D::redirectedUrls($urls),'Batched redirects preserve all eligible exclusions');
$t->same(3,$db->reads-$reads,'Shared terminal uses one indexed miss plus one batch and one pattern read');
$urls[101]='https://example.test/shared-terminal/';D::clear();$reads=$db->reads;
$t->same(range(1,100),D::redirectedUrls($urls),'Terminal in initial batch stays included');
$t->same(2,$db->reads-$reads,'Initial batch miss reused for terminal chain checks');
// A separate scan observes new rules, never a stale memo from an earlier batch.
$terminal=saveRule('/shared-terminal/','/elsewhere/');$t->same(range(1,101),D::redirectedUrls($urls),'Next batch observes newly stored terminal redirect');
$row=D::get($terminal);$db->forceZeroUpdate=true;
$t->same($terminal,D::store($row),'Verified unchanged zero-row update is valid');
try {D::store(array_replace($row,['destination'=>'/different/']));$t->check(false,'Unverified zero-row write fails');}catch(RuntimeException $e){$t->check(true,'Unverified zero-row write fails');}
$db->forceZeroUpdate=false;
// Case changes are real changes to URL paths, even with a CI DB collation.
$db->rows[$terminal]['destination']='/Elsewhere/';
$t->same(false,D::replaceDestination($row,'/optimized/'),'Byte-exact optimistic write rejects case-only destination changes');
$t->same('/Elsewhere/',D::get($terminal)['destination'],'Newer destination remains untouched');
// Validate the real sitemap scan builds the same eligibility predicates as
// provider counts and avoids eagerly loading every candidate's metadata.
$GLOBALS['options'][XeniosSEO\Sitemap::OPTION]=['filters'=>['post'=>['mode'=>'include','terms'=>[11]]]];
$GLOBALS['posts']=[1=>(object)['url'=>'https://example.test/bulk-cost-1/']];$db->candidateIds=[1];$GLOBALS['primed']=[];
XeniosSEO\Sitemap::clearCanonicalCache();$args=XeniosSEO\Sitemap::postArgs([],'post');
$t->same([1],$args[XeniosSEO\Sitemap::QUERY]['canonical'],'Redirect exclusion computed for eligible post candidates');
$sql=end($db->candidateSql);
$t->check(str_contains($sql,'NOT EXISTS')&&str_contains($sql,'_xseo_noindex')&&str_contains($sql,'_xseo_sitemap_exclude')&&str_contains($sql,'term_id IN (11)'),'Redirect scan filters flags and selected taxonomy in SQL');
$t->same([['post',[1],true,false]],$GLOBALS['primed'],'Redirect scan primes post objects and terms without bulk post metadata');
$GLOBALS['options'][XeniosSEO\Sitemap::OPTION]['filters']['post']['terms']=[12];$args=XeniosSEO\Sitemap::postArgs([],'post');
$t->check(str_contains(end($db->candidateSql),'term_id IN (12)'),'Changed taxonomy settings invalidate scan memo');
$GLOBALS['terms']=[1=>(object)['url'=>'https://example.test/bulk-cost-1/']];$GLOBALS['primed']=[];
$args=XeniosSEO\Sitemap::termArgs([],'category');
$t->same([1],$args[XeniosSEO\Sitemap::QUERY]['canonical'],'Redirect exclusion computed for term candidates');
$t->check(str_contains(end($db->candidateSql),'tt.term_id')&&str_contains(end($db->candidateSql),'_xseo_noindex'),'Term scan filters indexing flags');
$t->same([['term',[1],false]],$GLOBALS['primed'],'Redirect scan primes term objects without bulk term metadata');
// Installer requires an actual full unique source identity index; matching
// index names alone do not prove duplicate-safe imports.
$indexes=[];foreach(['PRIMARY'=>[0,['id']],'source_key'=>[0,['source_key']],'enabled_match'=>[1,['enabled','match_type','id']],'enabled_owner'=>[1,['enabled','owner_kind']],'owner'=>[1,['owner_kind','owner_id']]] as $name=>[$nonUnique,$columns])foreach($columns as $i=>$column)$indexes[]=['Key_name'=>$name,'Non_unique'=>(string)$nonUnique,'Seq_in_index'=>(string)($i+1),'Column_name'=>$column,'Sub_part'=>null];
$t->same(true,D::validIndexes(array_reverse($indexes)),'Full indexes verified independently of SHOW INDEX row order');
$invalid=$indexes;$invalid[1]['Non_unique']='1';$t->same(false,D::validIndexes($invalid),'Nonunique same-named source identity rejected');
$invalid=$indexes;$invalid[1]['Sub_part']='16';$t->same(false,D::validIndexes($invalid),'Prefix-only source identity rejected');
$invalid=$indexes;$invalid[2]['Column_name']='match_type';$t->same(false,D::validIndexes($invalid),'Incorrect index columns rejected');
$invalid=$indexes;array_pop($invalid);$t->same(false,D::validIndexes($invalid),'Incomplete owner index rejected');
$t->finish();
