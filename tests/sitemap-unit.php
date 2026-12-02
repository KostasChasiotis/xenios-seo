<?php
// Query construction, configuration, authorization and canonical candidate tests.
if (PHP_SAPI !== 'cli') exit(2);
require __DIR__ . '/assertions.php';
define('ABSPATH',__DIR__);
foreach (['Meta','Compat','Sitemap','SitemapAdmin'] as $class) require dirname(__DIR__).'/includes/'.$class.'.php';
use XeniosSEO\{Meta,Sitemap,SitemapAdmin};
$t = new XseoTests();
$GLOBALS['options']=['blog_public'=>'1'];
$GLOBALS['metadata']=['post'=>[], 'term'=>[]];
$GLOBALS['hooks']=[];
$GLOBALS['writes']=0;
$GLOBALS['post_types']=['post'=>(object)['name'=>'post','public'=>true,'viewable'=>true], 'page'=>(object)['name'=>'page','public'=>true,'viewable'=>true], 'tour'=>(object)['name'=>'tour','public'=>true,'viewable'=>true], 'attachment'=>(object)['name'=>'attachment','public'=>true,'viewable'=>true], 'secret'=>(object)['name'=>'secret','public'=>true,'viewable'=>false]];
$GLOBALS['taxonomies']=['category'=>(object)['public'=>true,'viewable'=>true], 'destination'=>(object)['public'=>true,'viewable'=>true], 'hidden'=>(object)['public'=>true,'viewable'=>false]];
class WP_Post { function __construct(public int $ID,public string $post_type='post',public string $post_status='publish',public string $post_password='', public string $post_title='Post',public string $post_modified_gmt='2026-11-30 10:11:12') {} }
class WP_Term { function __construct(public int $term_id,public string $taxonomy='category',public string $name='Term') {} }
$GLOBALS['terms']=[11=>new WP_Term(11),12=>new WP_Term(12),13=>new WP_Term(13,'destination'),14=>new WP_Term(14,'hidden'),15=>new WP_Term(15)];
$GLOBALS['posts']=[1=>new WP_Post(1),2=>new WP_Post(2),3=>new WP_Post(3),4=>new WP_Post(4,'page'),5=>new WP_Post(5,'post','draft'),6=>new WP_Post(6,'post','publish','protected'),7=>new WP_Post(7,'secret'),8=>new WP_Post(8)];
function get_query_var($name){return $GLOBALS['query_vars'][$name]??'';}
function nocache_headers(){$GLOBALS['nocache']=true;}
function esc_html__($message,$domain){return $message;}
class SitemapDie extends RuntimeException {}
function wp_die($message,$title,$args){throw new SitemapDie($message,(int)$args['response']);}
function authorRouteStatus($route){$GLOBALS['query_vars']=['sitemap'=>$route];$GLOBALS['nocache']=false;try{Sitemap::blockDisabledAuthors();return 0;}catch(SitemapDie $e){return $e->getCode();}}
function get_option($key,$default=false){return $GLOBALS['options'][$key]??$default;}
function add_filter($hook,$callback,$priority=10,$args=1){$GLOBALS['hooks'][$hook]=[$callback,$priority,$args];}
function add_action($hook,$callback,$priority=10,$args=1){add_filter($hook,$callback,$priority,$args);}
function get_post_types($args,$output='names'){return $GLOBALS['post_types'];}
function get_taxonomies($args,$output='names'){return $GLOBALS['taxonomies'];}
function is_post_type_viewable($type){return $type->viewable;}
function is_taxonomy_viewable($tax){return $tax->viewable;}
function get_post($id){return $GLOBALS['posts'][$id]??null;}
function get_term($id,$taxonomy=''){return $GLOBALS['terms'][$id]??null;}
function is_object_in_taxonomy($type,$tax){return in_array($type==='tour'?$tax:'category',['category'],true) && $type!=='page' && $tax==='category' || $type==='tour' && $tax==='destination';}
function current_user_can($cap,$id=0){return ! in_array($id,[8,15],true);}
function is_post_publicly_viewable($post){return $post->post_status==='publish' && isset(Sitemap::postTypes()[$post->post_type]);}
function get_post_meta($id,$key,$single){return $GLOBALS['metadata']['post'][$id][$key]??'';}
function get_term_meta($id,$key,$single){return $GLOBALS['metadata']['term'][$id][$key]??'';}
function get_permalink($id){return 'https://example.test/post-'.$id.'/';}
function get_term_link($id,$tax){return 'https://example.test/'.$tax.'/'.$id.'/';}
function _prime_post_caches($ids,$terms,$meta){$GLOBALS['primed'][]=['post',$ids];}
function _prime_term_caches($ids,$meta){$GLOBALS['primed'][]=['term',$ids];}
function wp_strip_all_tags($text){return strip_tags($text);}
function esc_url_raw($url,$protocols=[]){return $url;}
function wp_parse_url($url){return parse_url($url);}
function home_url($path=''){return 'https://example.test'.$path;}
function update_metadata($kind,$id,$key,$value){$GLOBALS['writes']++;$GLOBALS['metadata'][$kind][$id][$key]=$value;}
function delete_metadata($kind,$id,$key){$GLOBALS['writes']++;unset($GLOBALS['metadata'][$kind][$id][$key]);}
function get_posts($args){$GLOBALS['search_args']=$args;return array_values($GLOBALS['posts']);}
function get_terms($args){$GLOBALS['search_args']=$args;return array_values($GLOBALS['terms']);}
class QueryDouble { function __construct(private array $args){} function get($key){return $this->args[$key]??null;} }
class SitemapDbDouble {
    public string $posts='wp_posts',$postmeta='wp_postmeta',$termmeta='wp_termmeta',$term_taxonomy='wp_term_taxonomy',$term_relationships='wp_term_relationships',$last_error='';
    public int $reads=0;public array $args=[];public bool $fail=false;
    function prepare($sql,...$args){$this->args=$args;foreach($args as $arg)$sql=preg_replace('/%[sd]/',is_int($arg)?(string)$arg:"'".str_replace("'","''",$arg)."'",$sql,1);return $sql;}
    function get_col($sql){$this->reads++;$this->last_error=$this->fail?'test failure':'';if($this->fail)return null;[$type,$cursor]=$this->args;$post=str_contains($sql,'p.ID');$objects=$post?$GLOBALS['posts']:$GLOBALS['terms'];$ids=[];foreach($objects as $id=>$object){if($id<=$cursor || ($post?$object->post_type!==$type||$object->post_status!=='publish'||$object->post_password!=='':$object->taxonomy!==$type))continue;$value=$GLOBALS['metadata'][$post?'post':'term'][$id][Meta::KEY_CANONICAL]??'';if($value!=='')$ids[]=(string)$id;}return array_slice($ids,0,250);}
}
$GLOBALS['wpdb']=new SitemapDbDouble();
$GLOBALS['wp_rewrite']=new class {public bool $pretty=true;function using_permalinks(){return $this->pretty;}};
$t->same([1,2,3],Sitemap::ids([1,'2',2,3,3.5,'1 OR 1=1',0,-2,[],true,'9999999999999999999999999']),'Only unique positive integer IDs accepted');
$t->same([1,2],Sitemap::ids([1,2,3],2),'ID cap enforced');
$t->same(Sitemap::defaults(),Sitemap::normalize('bad'),'Malformed settings use native defaults');
$t->same(['post','page','tour'],array_keys(Sitemap::postTypes()),'Only public viewable non-attachment post types');
$t->same(['category','destination'],array_keys(Sitemap::taxonomies()),'Only public viewable taxonomies');
$t->same(true,Sitemap::enabled(true),'Native sitemap behavior enabled by default');
$t->same(false,Sitemap::enabled(false),'Cannot override native disabled state');
$GLOBALS['options']['blog_public']='0';$t->same(false,Sitemap::enabled(true),'Private site never re-enabled');$GLOBALS['options']['blog_public']='1';
$GLOBALS['options'][Sitemap::OPTION]=['enabled'=>false];$t->same(false,Sitemap::enabled(true),'Global toggle disables');
$GLOBALS['options'][Sitemap::OPTION]=['disabled_posts'=>['page','invalid name',[]],'disabled_terms'=>['destination'],'authors'=>false,'filters'=>['post'=>['mode'=>'include','terms'=>[11,'12','bad']], 'tour'=>['mode'=>'wrong','terms'=>[12]]]];
$t->same(['post','tour'],array_keys(Sitemap::postTypeFilter(Sitemap::postTypes())),'Hidden post type removed from provider');
$t->same(['category'],array_keys(Sitemap::taxonomyFilter(Sitemap::taxonomies())),'Hidden taxonomy removed from provider');
$t->same(false,Sitemap::provider(new stdClass(),'users'),'Author provider disabled');
$provider=new stdClass();$t->same($provider,Sitemap::provider($provider,'posts'),'Unrelated provider untouched');
$t->same(['mode'=>'include','terms'=>[11,12]],Sitemap::settings()['filters']['post'],'Stored rule normalized');
$t->check(!isset(Sitemap::settings()['filters']['tour']),'Invalid mode ignored');
Sitemap::init();
$t->check(isset($GLOBALS['hooks']['wp_sitemaps_posts_query_args'],$GLOBALS['hooks']['wp_sitemaps_taxonomies_query_args'],$GLOBALS['hooks']['posts_where'],$GLOBALS['hooks']['terms_clauses']),'Native query hooks installed for counts and pages');
$t->same([[Sitemap::class,'blockDisabledAuthors'],0,1],$GLOBALS['hooks']['template_redirect'],'Disabled author route guard registered before core renderer');
$t->same(404,authorRouteStatus('users'),'Disabled author sitemap explicitly returns 404');
$t->same(true,$GLOBALS['nocache'],'Disabled author sitemap response is not cached');
foreach (['','index','posts','taxonomies'] as $route) $t->same(0,authorRouteStatus($route),'Other route left to WordPress: '.$route);
$oldOptions=$GLOBALS['options'][Sitemap::OPTION];$GLOBALS['options'][Sitemap::OPTION]['authors']=true;
$t->same(0,authorRouteStatus('users'),'Enabled author sitemap left to WordPress');
$GLOBALS['options'][Sitemap::OPTION]=$oldOptions;
$t->same(0,$GLOBALS['wpdb']->reads,'Bootstrap and option checks do not scan canonical candidates');
$t->same(' WHERE native',Sitemap::postWhere(' WHERE native',new QueryDouble([])),'Ordinary post query unchanged');
$t->same(['where'=>'native'],Sitemap::termClauses(['where'=>'native'],['category'],[]),'Ordinary taxonomy query unchanged');
$GLOBALS['metadata']['post']=[1=>[Meta::KEY_CANONICAL=>'https://example.test/post-1/'],2=>[Meta::KEY_CANONICAL=>'https://example.test/other/'],3=>[Meta::KEY_CANONICAL=>'bad'],4=>[Meta::KEY_CANONICAL=>'https://external.test/'],6=>[Meta::KEY_CANONICAL=>'https://external.test/']];
$GLOBALS['metadata']['term']=[11=>[Meta::KEY_CANONICAL=>'https://example.test/category/11/'],12=>[Meta::KEY_CANONICAL=>'https://external.test/']];
$pa=Sitemap::postArgs(['native'=>'keep','post__in'=>[1,2,3]],'post');
$t->same([2],$pa[Sitemap::QUERY]['canonical'],'Only valid off-permalink canonical for requested public subtype excluded');
$t->same(['publish'],$pa['post_status'],'Posts must be published');$t->same(false,$pa['has_password'],'Password-protected posts excluded');$t->same(true,$pa['ignore_sticky_posts'],'Sticky ordering cannot break pagination');$t->same('keep',$pa['native'],'Existing arguments retained');
$where=Sitemap::postWhere('native',new QueryDouble($pa));
$t->check(str_contains($where,'NOT EXISTS') && str_contains($where,Meta::KEY_NOINDEX) && str_contains($where,Meta::KEY_SITEMAP_EXCLUDE),'Flag exclusions apply before pagination using NOT EXISTS');
$t->check(str_contains($where,'wp_posts.ID NOT IN (2)') && !str_contains($where,'NOT IN (1,2'),'Canonical exclusions preserve self-canonical and apply even with post__in');
$t->check(str_contains($where,'AND EXISTS (SELECT 1 FROM wp_term_relationships') && str_contains($where,'term_id IN (11,12)'),'Include selected terms by exact direct assignment');
$reads=$GLOBALS['wpdb']->reads;$t->same($pa,Sitemap::postArgs(['native'=>'keep','post__in'=>[1,2,3]],'post'),'Same query configuration reused for count and page');$t->same($reads,$GLOBALS['wpdb']->reads,'Canonical candidate list reused in request');
$GLOBALS['options'][Sitemap::OPTION]=['filters'=>['post'=>['mode'=>'exclude','terms'=>[11]]]];
$t->check(str_contains(Sitemap::postWhere('native',new QueryDouble(Sitemap::postArgs([],'post'))),'AND NOT EXISTS (SELECT 1 FROM wp_term_relationships'),'Exclude any selected term');
$GLOBALS['options'][Sitemap::OPTION]=['filters'=>['post'=>['mode'=>'include','terms'=>[]]]];
$t->check(str_ends_with(Sitemap::postWhere('native',new QueryDouble(Sitemap::postArgs([],'post'))),' AND 1=0'),'Missing include terms fail closed');
$ta=Sitemap::termArgs(['hide_empty'=>true],'category');
$t->same([12],$ta[Sitemap::QUERY]['canonical'],'Term self-canonical retained and other canonical excluded');
$t->same('term_id',$ta['orderby'],'Terms sorted deterministically');$t->same(true,$ta['hide_empty'],'Native nonempty restriction retained');
$clauses=Sitemap::termClauses(['where'=>'native'],['category'],$ta);
$t->check(str_contains($clauses['where'],'t.term_id NOT IN (12)') && str_contains($clauses['where'],'wp_termmeta') && str_contains($clauses['where'],Meta::KEY_NOINDEX),'Term flags and canonicals use same filtered SQL for count and list');
Sitemap::clearCanonicalCache();$GLOBALS['wpdb']->fail=true;$failed=Sitemap::postArgs([],'post');$t->same(null,$failed[Sitemap::QUERY]['canonical'],'Candidate DB failure flagged');$t->check(str_contains(Sitemap::postWhere('native',new QueryDouble($failed)),'AND 1=0'),'Candidate failure omits content rather than leaking it');$GLOBALS['wpdb']->fail=false;Sitemap::clearCanonicalCache();
foreach ([['https://EXAMPLE.test:443/a/','https://example.test/a/',true],['https://example.test','https://example.test/',true],['https://example.test/a','https://example.test/a/',false],['http://example.test/a/','https://example.test/a/',false],['https://example.test/a/?b=1','https://example.test/a/?b=2',false],['invalid','invalid',false]] as [$a,$b,$expected]) $t->same($expected,Sitemap::sameUrl($a,$b),'Canonical equality: '.$a.' vs '.$b);
$t->same(['loc'=>'url','lastmod'=>'2026-11-30T10:11:12+00:00'],Sitemap::postEntry(['loc'=>'url'],get_post(1)),'Real GMT modification timestamp');
$GLOBALS['posts'][1]->post_modified_gmt='0000-00-00 00:00:00';$t->same(['loc'=>'url'],Sitemap::postEntry(['loc'=>'url','lastmod'=>'bad'],get_post(1)),'Unknown modified date omitted');
$GLOBALS['options'][Sitemap::OPTION]=['lastmod'=>false];$t->same(['loc'=>'url'],Sitemap::postEntry(['loc'=>'url','lastmod'=>'date'],get_post(2)),'Lastmod toggle off');
$t->same(['loc'=>'home'],Sitemap::homeEntry(['loc'=>'home','lastmod'=>'guessed']),'No guessed modification time for dynamic homepage');
$t->same('https://example.test/wp-sitemap.xml',Sitemap::indexUrl(),'Native pretty URL');$GLOBALS['wp_rewrite']->pretty=false;$t->same('https://example.test/?sitemap=index',Sitemap::indexUrl(),'Native plain permalink URL');
$input=['enabled'=>'1','lastmod'=>'1','legacy_alias'=>'1','disabled_posts'=>['page','unknown'],'disabled_terms'=>['destination'],'rules'=>['post'=>['mode'=>'include','terms'=>'11,12'],'tour'=>['mode'=>'exclude','terms'=>'13']]];
$valid=SitemapAdmin::validate($input);
$t->same(['page'],$valid['disabled_posts'],'Only registered post types saved');$t->same(['destination'],$valid['disabled_terms'],'Only registered taxonomies saved');$t->same(false,$valid['authors'],'Unchecked author control disabled');$t->same(['mode'=>'exclude','terms'=>[13]],$valid['filters']['tour'],'Taxonomy selection validated for its post type');$t->same($valid,Sitemap::normalize($valid),'Saved settings round trip');
foreach (['','11,11','11,13','14','15','11,xyz','0','999999',implode(',',range(1,251))] as $bad) {try{SitemapAdmin::validate(array_replace($input,['rules'=>['post'=>['mode'=>'include','terms'=>$bad]]]));$t->check(false,'Invalid term selection rejected: '.$bad);}catch(InvalidArgumentException $e){$t->check(true,'Invalid term selection rejected: '.substr($bad,0,40));}}
$t->same([1,2,3],array_column(SitemapAdmin::search('post','post','',false),'id'),'Search filters drafts, protected, nonviewable, wrong type and unauthorized posts');
$t->same([11,12],array_column(SitemapAdmin::search('term','category','',false),'id'),'Search filters wrong taxonomy and unauthorized terms');
SitemapAdmin::search('post','post','3',true);$t->same(3,$GLOBALS['search_args']['p'],'Search accepts numeric ID');$t->same([['key'=>Meta::KEY_SITEMAP_EXCLUDE,'value'=>'1']],$GLOBALS['search_args']['meta_query'],'Excluded-only search uses shared flag');
$t->same(0,$GLOBALS['writes'],'Search, generation and validation never write');
$t->same(true,SitemapAdmin::change('post',1,true)['excluded'],'Post exclusion saved explicitly');$t->same(false,SitemapAdmin::change('post',1,false)['excluded'],'Post restored explicitly');
$t->same(true,SitemapAdmin::change('term',11,true)['excluded'],'Term exclusion saved explicitly');$t->same(false,SitemapAdmin::change('term',11,false)['excluded'],'Term restored explicitly');
foreach ([['post',5],['post',6],['post',7],['post',8],['term',14],['term',15],['term',999],['bad',1]] as [$kind,$id]){try{SitemapAdmin::change($kind,$id,true);$t->check(false,'Denied exclusion '.$kind.' '.$id);}catch(InvalidArgumentException $e){$t->check(true,'Denied exclusion '.$kind.' '.$id);}}
$t->same(4,$GLOBALS['writes'],'No writes for rejected content');
define('RANK_MATH_VERSION','test');
$GLOBALS['options'][Sitemap::OPTION]=['enabled'=>false,'authors'=>false,'disabled_posts'=>['page']];
$t->same(true,Sitemap::enabled(true),'Known SEO provider retains native enabled decision');
$t->same($provider,Sitemap::provider($provider,'users'),'Known SEO provider retains author provider');
$t->same(0,authorRouteStatus('users'),'Known SEO provider retains author sitemap route');
$t->same(Sitemap::postTypes(),Sitemap::postTypeFilter(Sitemap::postTypes()),'Conflict leaves post type list untouched');
$t->same(['native'=>'keep'],Sitemap::postArgs(['native'=>'keep'],'post'),'Conflict leaves native query untouched');
$t->same(['where'=>'native'],Sitemap::termClauses(['where'=>'native'],['category'],$ta),'Conflict leaves existing term SQL unchanged');
$t->finish();
