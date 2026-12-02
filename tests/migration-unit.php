<?php
// Independent, dependency-free tests of migration planning, batch persistence and crawl controls.
define('ABSPATH', __DIR__);
if (! function_exists('mb_substr')) { function mb_substr($text,$start,$length=null,$encoding='UTF-8') { return iconv_substr($text,$start,$length,$encoding); } }
if (! function_exists('mb_strlen')) { function mb_strlen($text,$encoding='UTF-8') { return iconv_strlen($text,$encoding); } }
require __DIR__ . '/assertions.php';
require dirname(__DIR__).'/includes/Meta.php';
require dirname(__DIR__).'/includes/Frontend.php';
require dirname(__DIR__).'/includes/Compat.php';
require dirname(__DIR__).'/includes/Crawl.php';
require dirname(__DIR__).'/includes/Migration.php';
use XeniosSEO\{Meta, Migration, Crawl};
$t = new XseoTests();
function wp_strip_all_tags($s) { return strip_tags($s); }
function esc_html($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function esc_attr($s) { return esc_html($s); }
function checked($value,$expected=true,$echo=true) { $result=$value==$expected?'checked="checked"':'';if($echo)echo $result;return $result; }

function esc_url_raw($s,$protocols=[]) { return $s; }
function wp_parse_url($s,$component=-1) { return parse_url($s,$component); }
function get_bloginfo($key) { return $key==='name' ? 'Xenios Test' : 'Tagline'; }
function get_post_field($key,$id,$context='display') { return $GLOBALS['posts'][$id]->$key ?? ''; }
function strip_shortcodes($s) { return str_replace('[demo]','',$s); }
function wp_attachment_is_image($id) { return $id===42; }
function wp_slash($value) { return addslashes($value); }
function get_option($key,$default=false) { $GLOBALS['option_reads'][]=$key; return $GLOBALS['options'][$key] ?? $default; }
function update_option($key,$value,$autoload=null) { $GLOBALS['writes']++; $GLOBALS['options'][$key]=$value; return true; }
function current_user_can($cap,$id=0) { return $GLOBALS['admin'] && $id!==99; }
function is_wp_error($v) { return false; }
function get_post_types($args) { return ['post','page','attachment','tour']; }
function get_taxonomies($args) { return ['category','hidden']; }
function get_taxonomy($tax) { return (object)['public'=>$tax!=='hidden']; }
function is_taxonomy_viewable($type) { return $type->public; }
function get_post($id) { return $GLOBALS['posts'][$id] ?? null; }
function get_term($id) { return $GLOBALS['terms'][$id] ?? null; }
function metadata_exists($kind,$id,$key) { $GLOBALS['meta_reads'][]=$key; return array_key_exists($key,$GLOBALS['metadata'][$kind][$id]??[]); }
function get_metadata($kind,$id,$key,$single) { $GLOBALS['meta_reads'][]=$key; return $GLOBALS['metadata'][$kind][$id][$key]??''; }
function get_post_meta($id,$key='',$single=false) { if ($key==='') throw new RuntimeException('Unexpected full metadata enumeration'); return $key===''?$GLOBALS['metadata']['post'][$id]??[]:get_metadata('post',$id,$key,$single); }
function add_metadata($kind,$id,$key,$value,$unique) { if (metadata_exists($kind,$id,$key)) return false; $GLOBALS['writes']++; $GLOBALS['metadata'][$kind][$id][$key]=is_string($value)?stripslashes($value):$value; return 1; }
function is_admin() { return $GLOBALS['is_admin']; }
function add_filter($hook,$callback,$priority=10,$args=1) { $GLOBALS['hooks'][]=['add',$hook,$callback,$priority]; }
function add_action($hook,$callback,$priority=10,$args=1) { add_filter($hook,$callback,$priority,$args); }
function remove_action($hook,$callback,$priority=10) { $GLOBALS['hooks'][]=['remove',$hook,$callback,$priority]; }
function home_url($path='') { return 'https://example.test/site/'; }
function get_rest_url() { return 'https://example.test/site/wp-json/'; }
class WP_Post { public function __construct(public int $ID,public string $post_type='post',public string $post_title='Tour',public string $post_excerpt='Excerpt',public string $post_content='Body') {} }
class WP_Term { public function __construct(public int $term_id,public string $taxonomy='category',public string $name='Meteora',public string $description='Description') {} }
class WPDBDouble {
    public string $posts='wp_posts', $term_taxonomy='wp_term_taxonomy', $last_error='';
    public array $args=[];
    function prepare($sql,$args) { $this->args=$args; return $sql; }
    function get_col($sql) { $ids=array_keys(str_contains($sql,'wp_posts')?$GLOBALS['posts']:$GLOBALS['terms']); return array_slice(array_values(array_filter($ids,fn($id)=>$id>$this->args[0])),0,Migration::BATCH); }
}
$GLOBALS['wpdb']=new WPDBDouble();
$GLOBALS['wp_rewrite']=new class { public string $search_base='search'; function using_permalinks(){return true;} function using_index_permalinks(){return false;} };
$GLOBALS['admin']=true;$GLOBALS['writes']=0;$GLOBALS['is_admin']=false;$GLOBALS['hooks']=[];
$GLOBALS['posts']=[1=>new WP_Post(1),2=>new WP_Post(2),3=>new WP_Post(3),99=>new WP_Post(99)];
$GLOBALS['terms']=[5=>new WP_Term(5),6=>new WP_Term(6)];
$GLOBALS['metadata']=['post'=>[1=>['_yoast_wpseo_title'=>'%%title%% %%sep%% %%sitename%%','_yoast_wpseo_metadesc'=>'Some \\ text','_yoast_wpseo_canonical'=>'https://example.test/site/tour/','_yoast_wpseo_meta-robots-noindex'=>'1','_yoast_wpseo_opengraph-title'=>'Other title',Meta::KEY_TITLE=>'Existing'],2=>['rank_math_title'=>'%title% %sep% %sitename%','rank_math_description'=>'%customfield(foo)%','rank_math_robots'=>['noindex','nofollow'],'rank_math_schema_Article'=>['name'=>'Example']],3=>['_yoast_wpseo_opengraph-title'=>'Ignore','rank_math_facebook_title'=>'Ignore','rank_math_schema_Article'=>['name'=>'Ignore'],'rank_math_seo_score'=>80],99=>['_yoast_wpseo_title'=>'Denied']], 'term'=>[5=>['rank_math_title'=>'%term% %separator% %sitename%','rank_math_robots'=>['index']],6=>['rank_math_facebook_image'=>'Ignore']]];
$GLOBALS['options']=['wpseo_titles'=>['separator'=>'sc-ndash'],'wpseo_taxonomy_meta'=>['category'=>[5=>['wpseo_title'=>'%%term_title%% %%sep%% %%sitename%%','wpseo_desc'=>'A term','wpseo_noindex'=>'noindex'],6=>['wpseo_opengraph-image'=>'Ignore']]],'wpseo_social'=>['og_default_image_id'=>'42'],'rank-math-options-titles'=>['title_separator'=>'|','open_graph_image_id'=>42]];
$t->same([],Crawl::sanitize(null),'Invalid crawl settings fail closed');
$t->same(['shortlink'=>true,'robots_rest'=>true],Crawl::sanitize(['shortlink'=>'1','robots_rest'=>true,'emoji'=>false,'feed_global'=>['1'],'unknown'=>'1','rsd'=>'yes']),'Only whitelisted enabled toggles persist');
Crawl::init();$t->same([], $GLOBALS['hooks'],'Default cleanup installs no hooks');$t->same(0,$GLOBALS['writes'],'Default cleanup writes nothing');
$GLOBALS['options'][Crawl::OPTION]=['shortlink'=>true,'rest_discovery'=>true,'rsd'=>true,'oembed'=>true,'generator'=>true,'pingback'=>true,'powered_by'=>true,'emoji'=>true,'feed_global'=>true,'robots_rest'=>true,'bot_gpt'=>true];
Crawl::init();
$t->check(in_array(['remove','wp_head','rest_output_link_wp_head',10],$GLOBALS['hooks'],true),'REST discovery link removed, not REST API');
$t->check(in_array(['remove','template_redirect','rest_output_link_header',11],$GLOBALS['hooks'],true),'REST discovery header removed');
$t->check(in_array(['remove','wp_head','wp_shortlink_wp_head',10],$GLOBALS['hooks'],true),'Shortlink discovery removed');
$t->check(in_array(['add','template_redirect',[Crawl::class,'blockFeed'],0],$GLOBALS['hooks'],true),'Feed block only on frontend template redirect');
$t->check(!array_filter($GLOBALS['hooks'],fn($h)=>str_contains($h[1],'rest_authentication')||str_contains($h[1],'query_vars')||str_contains($h[1],'redirect_canonical')),'No API disabling or query parameter rewrite hook');
$t->same(0,$GLOBALS['writes'],'Opt-in cleanup writes nothing at runtime');
ob_start();Crawl::renderSettings();$crawlMarkup=ob_get_clean();
$t->same(count(Crawl::groups())-1,substr_count($crawlMarkup,'<hr>'),'Crawl settings groups have horizontal dividers only between groups');
$t->same(count(Crawl::groups()),substr_count($crawlMarkup,'class="xseo-crawl-group"'),'Crawl field groups retain semantic fieldsets');
$t->check(str_contains($crawlMarkup,'name="xseo_crawl[_present]"')&&str_contains($crawlMarkup,'name="xseo_crawl[shortlink]" value="1" checked="checked"'),'Crawl presentation preserves save marker and checked field');
$t->same(0,$GLOBALS['writes'],'Rendering crawl settings does not persist data');

$t->same(['Link'=>'keep'],Crawl::headers(['x-PINGBACK'=>'remove','Link'=>'keep']),'Pingback header only removed');
foreach (['global','comments','post_comments','author','post_type','category','tag','taxonomy','search'] as $kind) {
    $t->same(true,Crawl::feedDisabled(['feed_'.$kind=>true],$kind,'rss2'),'Granular feed block: '.$kind);
    $t->same(false,Crawl::feedDisabled(['feed_'.$kind=>true],$kind==='global'?'comments':'global','rss2'),'Granular feed isolation: '.$kind);
    $t->same(true,Crawl::feedDisabled(['feed_atom_rdf'=>true],$kind,'atom'),'Atom block: '.$kind);
    $t->same(true,Crawl::feedDisabled(['feed_atom_rdf'=>true],$kind,'rdf'),'RDF block: '.$kind);
    $t->same(false,Crawl::feedDisabled(['feed_atom_rdf'=>true],$kind,'rss2'),'RSS preserved: '.$kind);
}
$t->same(['/site/wp-json/','/site/wp-json$','/site/*?rest_route=','/site/*&rest_route=','/site/search/','/site/*?s=','/site/*&s='],Crawl::robotsRules(['robots_rest'=>true,'robots_search'=>true],'https://example.test/site/','https://example.test/site/wp-json/','search'),'Scoped pretty REST and search rules');
$t->same(['/*?rest_route=','/*&rest_route=','/*?s=','/*&s='],Crawl::robotsRules(['robots_rest'=>true,'robots_search'=>true],'https://example.test/','https://example.test/?rest_route=/',''),'Plain permalink query rules never disallow root');
$t->same([],Crawl::robotsRules([],'https://example.test/','https://example.test/wp-json/','search'),'No robots rules by default');
$robots=Crawl::robots("User-agent: *\nDisallow: /wp-admin/\n",true);
$t->check(str_contains($robots,'User-agent: GPTBot' . "\nDisallow: /") && str_contains($robots,'Disallow: /wp-admin/'),'Bot-specific group preserves existing core directives');
$t->same('private',Crawl::robots('private',false),'Private site robots left alone');
$GLOBALS['is_admin']=true;$GLOBALS['hooks']=[];Crawl::init();$t->same([],$GLOBALS['hooks'],'No cleanup hooks in wp-admin');$GLOBALS['is_admin']=false;
$t->same('Title – Site',Migration::expand('yoast','%%title%% %%sep%% %%sitename%%',['title'=>'Title','sep'=>'–','sitename'=>'Site']),'Yoast replacements');
$t->same('Title | Site',Migration::expand('rankmath','%title% %sep% %sitename%',['title'=>'Title','sep'=>'|','sitename'=>'Site']),'Rank Math replacements');
$t->same('Save 10% today',Migration::expand('rankmath','Save 10% today',[]),'Literal percent preserved');
$t->same(null,Migration::expand('yoast','%%cf_secret%%',['title'=>'Title']),'Unknown Yoast variable rejected');
$t->same(null,Migration::expand('rankmath','%customfield(secret)%',[]),'Unknown Rank Math function variable rejected');
$t->same(null,Migration::expand('yoast','%%broken',[]),'Malformed Yoast variable rejected');
$reason=null;
$t->same(null,Migration::expand('yoast',str_repeat('%%title%%',7000),['title'=>str_repeat('x',65000)],$reason),'Repeated legacy variable cannot expand without a bound');
$t->same('expanded value exceeds migration size limit',$reason,'Oversized expansion reports its actual cause');
$t->same(null,Migration::expand('rankmath',str_repeat('x',60000).'%title%',['title'=>str_repeat('a',10000)],$reason),'Literal plus replacement bytes checked together');
$t->same(['title'=>'expanded value exceeds migration size limit'],Migration::plan('rankmath','post','post',['title'=>str_repeat('%title%',4000)],['title'=>str_repeat('a',100)],[])['issues'],'Oversized import field is reported without truncation or saving');
$t->same('Ordinary title',Migration::expand('rankmath','%title%',['title'=>'Ordinary title'],$reason),'Normal replacement still succeeds after oversized input');
$t->same(null,$reason,'Successful expansion clears prior diagnostic');

$t->same([true,false],Migration::indexing('yoast','post','page','1',[]),'Yoast explicit noindex');
$t->same([false,false],Migration::indexing('yoast','post','page','2',['noindex-page'=>true]),'Yoast explicit index overrides inherited noindex');
$t->same([true,false],Migration::indexing('yoast','term','category','default',['noindex-tax-category'=>true]),'Yoast inherited term noindex');
$t->same([true,false],Migration::indexing('rankmath','post','tour',null,['pt_tour_custom_robots'=>'on','pt_tour_robots'=>['noindex']]),'Rank Math inherited post type noindex');
$t->same([false,false],Migration::indexing('rankmath','term','category',['index'],['robots_global'=>['noindex']]),'Rank Math explicit index overrides global');
$t->same([true,false],Migration::indexing('rankmath','post','tour',['noindex','nofollow'],[]),'Noindex retained, unrelated nofollow ignored');
$t->same([false,false],Migration::indexing('rankmath','post','tour',['nofollow'],[]),'Nofollow alone does not generate a migration issue');
$t->same([null,true],Migration::indexing('rankmath','post','tour',['index','noindex'],[]),'Contradictory robots rejected');
$t->same([null,true],Migration::indexing('rankmath','post','tour',[['noindex']],[]),'Malformed robots rejected');
$plan=Migration::plan('yoast','post','post',['title'=>str_repeat('a',301),'canonical'=>'javascript:alert(1)','description'=>'<b>Safe</b>','robots'=>'1','opengraph-title'=>'Different'],[],[]);
$t->same([Meta::KEY_DESCRIPTION=>'Safe',Meta::KEY_NOINDEX=>true],$plan['values'],'Only valid convertible fields retained');
$t->same(['title','canonical'],array_keys($plan['issues']),'Only invalid supported fields reported');
$t->same(['values'=>[],'issues'=>[]],Migration::plan('rankmath','post','post',['structured data'=>true,'facebook_title'=>'Ignore','robots'=>['nofollow']],[],[]),'Unrelated source data and directives produce no values or warnings');
$t->same(['noindex'=>'invalid or contradictory indexing directives'],Migration::plan('rankmath','post','post',['robots'=>['index','noindex']],[],[])['issues'],'Real indexing conflict remains visible');
$t->same(['title'=>'_yoast_wpseo_title','description'=>'_yoast_wpseo_metadesc','canonical'=>'_yoast_wpseo_canonical','robots'=>'_yoast_wpseo_meta-robots-noindex'],Migration::sourceKeys('yoast','post'),'Yoast post reads exactly four keys');
$t->same(['title'=>'wpseo_title','description'=>'wpseo_desc','canonical'=>'wpseo_canonical','robots'=>'wpseo_noindex'],Migration::sourceKeys('yoast','term'),'Yoast term reads exactly four keys');
foreach (['post','term'] as $kind) $t->same(['title'=>'rank_math_title','description'=>'rank_math_description','canonical'=>'rank_math_canonical_url','robots'=>'rank_math_robots'],Migration::sourceKeys('rankmath',$kind),'Rank Math '.$kind.' reads exactly four keys');
$GLOBALS['meta_reads']=[];$GLOBALS['option_reads']=[];
$initial=$GLOBALS['metadata'];$optInitial=$GLOBALS['options'];
$dry=Migration::batch('yoast',false,'post',0);
$t->same(3,$dry['counts']['ready'],'Dry run finds missing description, canonical and noindex');
$t->same(1,$dry['counts']['conflict'],'Existing Xenios title detected');
$t->same(0,$dry['counts']['review'],'Custom social field silently ignored');
$t->same(2,$dry['counts']['skipped'],'Objects with no supported source metadata counted as skipped');
$t->same(1,$dry['counts']['denied'],'Per-content edit capability enforced');
$t->same($initial,$GLOBALS['metadata'],'Dry run leaves all metadata unchanged');
$t->same($optInitial,$GLOBALS['options'],'Dry run leaves all options unchanged');
$t->same(0,$GLOBALS['writes'],'Dry run performs no writes');
foreach (['yoast','rankmath'] as $provider) {
    try { Migration::batch($provider,true,'site',0); $t->check(false,'Site import rejected'); }
    catch (InvalidArgumentException $e) { $t->check(true,'Site import rejected for '.$provider); }
}
$t->same(0,$GLOBALS['writes'],'Rejected site imports do not write');
$t->same(false,get_option(Meta::OPTION_THUMBNAIL),'Fallback remains unset');
$actual=Migration::batch('yoast',true,'post',0);
$t->same(3,$actual['counts']['imported'],'Missing Yoast fields imported');
$t->same('Existing',get_metadata('post',1,Meta::KEY_TITLE,true),'Existing Xenios field preserved');
$t->same('Some \\ text',get_metadata('post',1,Meta::KEY_DESCRIPTION,true),'Literal backslash preserved');
$t->same($initial['post'][1]['_yoast_wpseo_metadesc'],get_metadata('post',1,'_yoast_wpseo_metadesc',true),'Source metadata preserved');
$t->same(0,Migration::batch('yoast',true,'post',0)['counts']['imported'],'Repeated metadata import idempotent');
$yoastTerms=Migration::batch('yoast',true,'term',0);
$t->same(3,$yoastTerms['counts']['imported'],'Yoast option-based term fields imported');
$t->same(1,$yoastTerms['counts']['skipped'],'Yoast term with only social data skipped');
$t->same([],$yoastTerms['details'],'Yoast term social fields do not produce warnings');
$t->same('Meteora – Xenios Test',get_metadata('term',5,Meta::KEY_TITLE,true),'Yoast term variable expansion');
$rank=Migration::batch('rankmath',true,'post',0);
$t->same(2,$rank['counts']['imported'],'Rank Math title and noindex imported');
$t->same(1,$rank['counts']['review'],'Only unresolved description variable reported');
$t->same(2,$rank['counts']['skipped'],'Rank Math skips unrelated-only posts');
$t->check(!str_contains(implode(' ',$rank['details']),'structured data') && !str_contains(implode(' ',$rank['details']),'nofollow') && !str_contains(implode(' ',$rank['details']),'facebook'),'No unrelated Rank Math warnings');
$t->same('Tour | Xenios Test',get_metadata('post',2,Meta::KEY_TITLE,true),'Rank Math title variables resolved');
$t->same(false,metadata_exists('post',2,Meta::KEY_DESCRIPTION),'Unsupported variable never copied literally');
$rankTerms=Migration::batch('rankmath',false,'term',0);
$t->same(2,$rankTerms['counts']['conflict'],'Rank Math term title and explicit index conflict with existing Xenios values');
$t->same(1,$rankTerms['counts']['skipped'],'Rank Math term with only social data skipped');
$t->same(0,$rankTerms['counts']['review'],'Rank Math term social fields ignored');
$t->same($optInitial,$GLOBALS['options'],'Both importers preserve all global options');
$t->same($initial['post'][3],$GLOBALS['metadata']['post'][3],'Unrelated-only post untouched');
$t->same($initial['term'][6],$GLOBALS['metadata']['term'][6],'Unrelated-only term untouched');
$allowedReads=array_merge(array_values(Migration::sourceKeys('yoast','post')),array_values(Migration::sourceKeys('rankmath','post')),[Meta::KEY_TITLE,Meta::KEY_DESCRIPTION,Meta::KEY_CANONICAL,Meta::KEY_NOINDEX]);
$t->same([],array_values(array_diff($GLOBALS['meta_reads'],$allowedReads)),'Importer does not request unrelated metadata keys');
$t->same([],array_values(array_diff($GLOBALS['option_reads'],['wpseo_titles','wpseo_taxonomy_meta','rank-math-options-titles',Meta::OPTION_THUMBNAIL])),'Importer does not request separate social or unrelated options');
$t->same([Meta::KEY_NOINDEX=>true],Migration::plan('yoast','post','post',[],[],['noindex-post'=>true])['values'],'Inherited noindex preserved without other saved metadata');
$t->same([Meta::KEY_NOINDEX=>true],Migration::plan('rankmath','post','post',[],[],['robots_global'=>['noindex','nofollow']])['values'],'Rank Math global noindex preserved without importing other directives');
$t->same(0,Migration::batch('yoast',true,'post',99)['counts']['scanned'],'Cursor excludes completed records');
$GLOBALS['admin']=false;try { Migration::batch('yoast',true,'post',0);$t->check(false,'Nonadmin denied'); } catch (RuntimeException $e) { $t->check(true,'Nonadmin denied'); }
$t->finish();
