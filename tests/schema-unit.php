<?php
// Independent unit checks for the mapping engine, including raw ACF-shaped fixtures.
if (PHP_SAPI !== 'cli') { exit(2); }
define('ABSPATH', __DIR__);
require __DIR__ . '/assertions.php';
require dirname(__DIR__) . '/includes/Schema/bootstrap.php';
require dirname(__DIR__) . '/includes/Meta.php';
use XeniosSEO\Schema\Core\{Config, SchemaRegistry, MappingRepository, SchemaManager, Renderer, SourceResolver, ValueNormalizer};
use XeniosSEO\Schema\ValueObjects\{SchemaUrl, SchemaPrice, SchemaDate, SchemaDateTime, SchemaTime};
class WP_Post { public function __construct(public int $ID = 1, public string $post_type = 'tour', public string $post_password = '', public int $post_author = 1) {} }
class WP_Term { public int $term_id = 7; public string $taxonomy = 'destination'; public string $name = 'Meteora'; public string $description = 'Monasteries'; }
$GLOBALS['options'] = ['blogname' => 'Visit Meteora', 'secret' => 'private'];
$GLOBALS['post_fields'] = ['post_title' => 'Tour &amp; trip', 'post_excerpt' => 'A tour'];
$GLOBALS['field_reads'] = [];
$GLOBALS['acf'] = [
    'tour_faq' => ['key'=>'field_faq','type'=>'repeater','sub_fields'=>[
        ['key'=>'field_q','name'=>'question','type'=>'text'], ['key'=>'field_a','name'=>'answer','type'=>'wysiwyg'], ['key'=>'field_private','name'=>'password','type'=>'password'],
    ]],
    'tour_price' => ['key'=>'field_price','type'=>'number'],
    'tour_route' => ['key'=>'field_route','type'=>'repeater','sub_fields'=>[['key'=>'field_stop','name'=>'stop','type'=>'text'],['key'=>'field_place','name'=>'place','type'=>'post_object']]],
    'secret' => ['key'=>'field_secret','type'=>'password'],
];
$GLOBALS['acf_values'] = ['field_faq'=>[['field_q'=>'Where?', 'field_a'=>'<p>Meteora</p>', 'field_private'=>'secret'],['field_q'=>'When?', 'field_a'=>'Daily']], 'field_price'=>'55.50', 'field_route'=>[['field_stop'=>'Monastery','field_place'=>1],['field_stop'=>'Village','field_place'=>2]], 'field_secret'=>'secret'];
function __($s,$d) { return $s; }
function apply_filters($name,$value,...$args) { return $name==='xseo_schema_public_post_meta' ? ['public_price'] : $value; }
function wp_strip_all_tags($s) { return strip_tags($s); }
function wp_json_encode($value,$flags=0) { return json_encode($value,$flags); }
function get_option($key,$default=false) { return $GLOBALS['options'][$key]??$default; }
function update_option($key,$value,$autoload) { $GLOBALS['options'][$key]=$value; $GLOBALS['autoload']=$autoload; }
function delete_option($key) { unset($GLOBALS['options'][$key]); }
function wp_slash($value) { return $value; }
function get_post_meta($id,$key,$single) { return $key==='public_price'?'20':($key===MappingRepository::META?($GLOBALS['local']??[]):'secret'); }
function get_term_meta($id,$key,$single) { return $GLOBALS['term_local']??[]; }
function get_post_field($key,$id,$context) { return $GLOBALS['post_fields'][$key]??''; }
function get_post($id) { return new WP_Post($id,'tour',$id===2?'protected':''); }
function is_post_publicly_viewable($post) { return $post->ID!==3; }
function get_permalink($post) { return 'https://example.test/tour-' . ($post instanceof WP_Post?$post->ID:$post).'/'; }
function get_the_title($post) { return 'Related tour '.$post->ID; }
function home_url($path='') { return 'https://example.test/'; }
function get_field_object($selector,$object,$format,$load) { return $GLOBALS['acf'][$selector]??null; }
function get_field($key,$object,$format) { if ($format!==false) { throw new RuntimeException('formatted ACF must not be requested'); } $GLOBALS['field_reads'][]=$key; return $GLOBALS['acf_values'][$key]??null; }
function get_post_thumbnail_id($id) { return 10; }
function wp_get_attachment_image_url($id,$size) { return $id===10?'https://example.test/image.jpg':false; }
function get_term_link($term) { return 'https://example.test/destination/meteora/'; }
function is_wp_error($v) { return false; }
function strip_shortcodes($s) { return $s; }
$t = new XseoTests();
$static = fn($v,$transform='none') => ['mode'=>'value','source'=>['type'=>'static','value'=>$v],'transform'=>$transform];
$source = fn($type,$field='',$transform='none') => ['mode'=>'value','source'=>['type'=>$type,'field'=>$field],'transform'=>$transform];
$mapping = fn($id,$schema,$fields,$scope='global',$target='') => ['id'=>$id,'name'=>$id,'schema'=>$schema,'scope'=>$scope,'target'=>$target,'enabled'=>true,'fields'=>$fields];
$context=['kind'=>'post','post'=>new WP_Post(),'term'=>null,'url'=>'https://example.test/tour-1/','identity'=>'https://example.test/tour-1/','title'=>'Tour SEO','description'=>'SEO description','front'=>false];
$org=$mapping('org-00001','organization',['name'=>$source('site_option','blogname'),'url'=>$source('site_option','home'),'sameAs'=>$static(['https://example.test/social','javascript:alert(1)'])]);
$offer=['mode'=>'object','children'=>['price'=>$source('acf_field','tour_price'),'priceCurrency'=>$static('EUR'),'seller'=>['mode'=>'reference','reference'=>'org-00001']]];
$product=$mapping('prod-0001','product',['name'=>$source('post_field','post_title'),'description'=>$source('seo','description'),'image'=>$source('seo','image'),'offers'=>$offer],'post_type','tour');
$trip=$mapping('trip-0001','tourist_trip',['name'=>$static('Meteora trip'),'provider'=>['mode'=>'reference','reference'=>'org-00001'],'itinerary'=>['mode'=>'object','children'=>['itemListElement'=>['mode'=>'foreach','source'=>['type'=>'acf_repeater','field'=>'tour_route'],'children'=>['name'=>$source('acf_sub_field','stop'),'position'=>$source('loop_index'),'url'=>$source('acf_sub_field','place','post_url')]]]]],'post_type','tour');
$faq=$mapping('faq-00001','faq_page',['mainEntity'=>['mode'=>'foreach','source'=>['type'=>'acf_repeater','field'=>'tour_faq'],'children'=>['name'=>$source('acf_sub_field','question'),'acceptedAnswer'=>['mode'=>'object','children'=>['text'=>$source('acf_sub_field','answer')]]]]],'post_type','tour');
$other=$mapping('trip-0002','tourist_trip',['name'=>$static('Second trip')],'post_type','tour');
$term=$mapping('term-0001','tourist_attraction',['name'=>$source('term_field','name')],'taxonomy','destination');
$index=$mapping('index-001','collection_page',['name'=>$static('Journal'),'url'=>$source('seo','url')],'posts_index');
$home=$mapping('home-0001','web_site',['name'=>$source('site_option','blogname'),'url'=>$source('site_option','home')],'homepage');
$disabled=$mapping('disabled1','person',['name'=>$static('not shown')]);$disabled['enabled']=false;
$all=Config::mappings([$org,$product,$trip,$faq,$other,$term,$index,$home,$disabled]);
$t->check(isset(SchemaRegistry::selectableLabels()['tourist_trip'],SchemaRegistry::selectableLabels()['organization']), 'TouristTrip and Organization registered as root schemas');
$t->same(9,count($all),'Independent mapping identities');
$t->same([],MappingRepository::all(),'No schema option created by reads');
MappingRepository::save($all);$t->same(false,$GLOBALS['autoload'],'Schema mappings explicitly non-autoloaded');
$t->same($all,MappingRepository::all(),'Mapping configuration round-trips');
$effective=MappingRepository::effective($all,[],$context);
$t->same(['org-00001','prod-0001','trip-0001','faq-00001','trip-0002'],array_keys($effective),'Only matching enabled mappings selected');
$nodes=SchemaManager::graph($effective,$context);$byId=array_column($nodes,null,'@id');
$t->same(5,count($nodes),'All five matching nodes rendered');
$orgId='https://example.test/#xseo-org-00001';$prodId=$context['identity'].'#xseo-prod-0001';$tripId=$context['identity'].'#xseo-trip-0001';$faqId=$context['identity'].'#xseo-faq-00001';
$t->same('Visit Meteora',$byId[$orgId]['name']??null,'Global organization resolves site identity');
$t->same(['https://example.test/social'],$byId[$orgId]['sameAs']??null,'Invalid profile URLs removed');
$t->same('Tour & trip',$byId[$prodId]['name']??null,'Post title is plain text');
$t->same('SEO description',$byId[$prodId]['description']??null,'SEO description source');
$t->same(['https://example.test/image.jpg'],$byId[$prodId]['image']??null,'Featured image normalizes to list');
$t->same('55.50',$byId[$prodId]['offers']['price']??null,'ACF price normalized');
$t->same(['@id'=>$orgId],$byId[$prodId]['offers']['seller']??null,'Nested seller references active organization');
$t->same(['@id'=>$orgId],$byId[$tripId]['provider']??null,'Trip provider uses global stable ID');
$t->same([1,2],array_column($byId[$tripId]['itinerary']['itemListElement']??[],'position'),'Repeater itinerary positions are one-based');
$t->check(!isset($byId[$tripId]['itinerary']['itemListElement'][1]['url']),'Related protected post URL not exposed');
$t->same('Meteora',$byId[$faqId]['mainEntity'][0]['acceptedAnswer']['text']??null,'ACF raw repeater keys normalized to subfield names');
$t->same(2,count($byId[$faqId]['mainEntity']??[]),'FAQ loops over all questions');
$t->same(2,count(array_filter($nodes,fn($n)=>$n['@type']==='TouristTrip')),'Two instances of same schema coexist');
$t->same(['field_price','field_route','field_faq'],$GLOBALS['field_reads'],'Only matching ACF data read; no formatting');
$context2=$context;$context2['identity']='https://example.test/tour-2/';
$t->same($orgId,SchemaManager::graph($effective,$context2)[0]['@id'],'Global entity identity stable across pages');
$context3=['kind'=>'term','term'=>new WP_Term(),'post'=>null,'url'=>'https://example.test/destination/meteora/','identity'=>'https://example.test/destination/meteora/'];
$t->same(['org-00001','term-0001'],array_keys(MappingRepository::effective($all,[],$context3)),'Taxonomy rules do not use loop posts');
$t->same('Meteora',SchemaManager::graph(MappingRepository::effective($all,[],$context3),$context3)[1]['name'],'Term fields resolve correctly');
$idx=['kind'=>'index','post'=>null,'term'=>null,'front'=>true,'url'=>home_url('/'),'identity'=>home_url('/')];
$t->same(['org-00001','index-001','home-0001'],array_keys(MappingRepository::effective($all,[],$idx)),'Posts index and homepage scopes');
$replacement=$trip;$replacement['fields']['name']=$static('Replacement');
$local=Config::overrides(['prod-0001'=>['action'=>'disable'],'trip-0001'=>['action'=>'replace','mapping'=>$replacement],'extra-001'=>['action'=>'add','mapping'=>$mapping('extra-001','person',['name'=>$static('Guide')])]],$all);
$effective=MappingRepository::effective($all,$local,$context);$nodes=SchemaManager::graph($effective,$context);
$t->check(!isset($effective['prod-0001']),'Local disable removes one inherited schema');
$t->same('Replacement',array_column($nodes,null,'@id')[$tripId]['name']??null,'Local field replacement keeps mapping identity');
$t->check(isset($effective['extra-001']),'Local independent schema added');
$t->check(!isset(MappingRepository::effective($all,[],$context)['extra-001']),'Local schema does not affect other content');
$t->same([],Config::overrides(['missing01'=>['action'=>'disable']],$all),'Removed inherited mapping overrides cleaned');
$bad=$product;$bad['fields']['offers']['children']['price']=$static('-50');
$t->same([],SchemaManager::graph(Config::mappings([$bad]),$context),'Invalid negative price suppresses Product');
$bad=$product;$bad['fields']['offers']['children']['priceCurrency']=$static('INVALID');
$t->same([],SchemaManager::graph(Config::mappings([$bad]),$context),'Invalid currency suppresses Product');
$manual=$faq;$manual['fields']['mainEntity']=['mode'=>'items','items'=>[['name'=>$static('Question'),'acceptedAnswer'=>['mode'=>'object','children'=>['text'=>$static('Answer')]]]]];
$t->same('Answer',SchemaManager::graph(Config::mappings([$manual]),$context)[0]['mainEntity'][0]['acceptedAnswer']['text'],'Manual object lists supported');
$bad=$org;$bad['fields']['name']=$source('site_option','secret');
try {Config::mappings([$bad]);$t->check(false,'Private option rejected');}catch(InvalidArgumentException $e){$t->check(true,'Private option rejected');}
$bad=$org;$bad['fields']['name']=$source('author_field','user_email');
try {Config::mappings([$bad]);$t->check(false,'Private author field rejected');}catch(InvalidArgumentException $e){$t->check(true,'Private author field rejected');}
$bad=$org;$bad['fields']['unregistered']=$static('no');
try {Config::mappings([$bad]);$t->check(false,'Unknown blueprint property rejected');}catch(InvalidArgumentException $e){$t->check(true,'Unknown blueprint property rejected');}
try {Config::mappings([$org,$org]);$t->check(false,'Duplicate IDs rejected');}catch(InvalidArgumentException $e){$t->check(true,'Duplicate IDs rejected');}
$r=new SourceResolver();
$t->same(null,$r->resolve(['type'=>'plugin_option','field'=>'secret'],$context),'Arbitrary plugin option source blocked');
$t->same(null,$r->resolve(['type'=>'site_option','field'=>'secret'],$context),'Restricted site option blocked at runtime');
$t->same(null,$r->resolve(['type'=>'post_meta','field'=>'private'],$context),'Non-allowlisted metadata blocked');
$t->same('20',$r->resolve(['type'=>'post_meta','field'=>'public_price'],$context),'Explicitly allowlisted metadata resolved');
$t->same(null,$r->resolve(['type'=>'acf_field','field'=>'unregistered'],$context),'Unregistered ACF field blocked');
$t->same(null,$r->resolve(['type'=>'acf_field','field'=>'secret'],$context),'Password ACF field blocked');
$t->same(null,$r->resolve(['type'=>'acf_field','field'=>'tour_faq','path'=>'0.password'],$context),'Nested ACF password blocked');
$t->same(null,SchemaUrl::fromMixed('ftp://example.test/a'),'Non-HTTP URL rejected');
$t->same(null,SchemaUrl::fromMixed('https://user:pass@example.test/a'),'URL credentials rejected');
$t->same(null,SchemaPrice::fromMixed('-10'),'Negative price rejected');
$t->same(null,SchemaDate::fromMixed('2026-02-31'),'Invalid date rejected');
$t->same('2026-11-27',SchemaDate::fromMixed('20261127')->value(),'ACF compact date supported');
$t->same(null,SchemaDateTime::fromMixed(''),'Blank date-time not fabricated');
$t->same(null,SchemaTime::fromMixed('25:00'),'Invalid time rejected');
$t->same(-3.5,(new ValueNormalizer())->normalize('-3.5','number'),'Negative coordinates preserved');
$t->same('',(new ValueNormalizer())->normalize(3,'post_url'),'Nonpublic linked post URL rejected');
$t->same('',(new ValueNormalizer())->normalize(2,'post_title'),'Protected linked post title rejected');
$t->same('',(new ValueNormalizer())->normalize(0,'post_url'),'Zero ID does not select loop post');
$t->same('',Renderer::markup([]),'No markup without valid nodes');
$html=Renderer::markup([['@type'=>'Organization','name'=>'</script><script>alert(1)</script>']]);
$t->same(1,substr_count($html,'</script>'),'JSON-LD cannot terminate its own script tag');
$t->check(str_contains($html,'\\u003C'),'Dangerous HTML chars escaped in JSON-LD');
MappingRepository::save([]);$t->same([],MappingRepository::all(),'Empty mapping collection removes option');
$landmarkTrip=$trip;
$landmarkTrip['fields']['itinerary']['children']['itemListElement']['children']['item']=['mode'=>'object','schema'=>'tourist_attraction','children'=>['name'=>$source('acf_sub_field','place','post_title'),'url'=>$source('acf_sub_field','place','post_url')]];
$landmarkNodes=SchemaManager::graph(Config::mappings([$org,$landmarkTrip]),$context);
$landmarkItems=$landmarkNodes[1]['itinerary']['itemListElement'];
$t->same('TouristAttraction',$landmarkItems[0]['item']['@type']??null,'Itinerary supports nested typed TouristAttraction');
$t->same('Related tour 1',$landmarkItems[0]['item']['name']??null,'Nested landmark uses public linked post title');
$t->check(!isset($landmarkItems[1]['item']),'Protected related landmark omitted');
$archiveMapping=$mapping('arch-0001','collection_page',['name'=>$static('Tours'),'url'=>$source('seo','url')],'post_type_archive','tour');
$archiveContext=['kind'=>'post_type_archive','archive_type'=>'tour','post'=>null,'term'=>null,'url'=>'https://example.test/tours/','identity'=>'https://example.test/tours/'];
$t->same(['arch-0001'],array_keys(MappingRepository::effective(Config::mappings([$archiveMapping]),[],$archiveContext)),'Post-type archive matching');
$dynamicOrg=$org;$dynamicOrg['fields']['name']=$source('seo','title');
$t->same($context['identity'].'#xseo-org-00001',SchemaManager::graph(Config::mappings([$dynamicOrg]),$context)[0]['@id'],'Context-dependent global template uses page-specific identity');
$disabledOrg=$org;$disabledOrg['enabled']=false;
$withoutOrg=SchemaManager::graph(MappingRepository::effective(Config::mappings([$disabledOrg,$trip]),[],$context),$context);
$t->check(count($withoutOrg)===1 && !isset($withoutOrg[0]['provider']),'Disabled reference is omitted, not dangling');
// Single-record editor operations must not rewrite unrelated mappings or identities.
$rev=MappingRepository::revision($all);
$edited=$all['org-00001'];$edited['name']='New organization label';
$changed=MappingRepository::revise($all,$rev,'edit','org-00001',[$edited]);
$t->same($edited,$changed['org-00001'],'Single mapping edit preserves identity');
$t->same(array_diff_key($all,['org-00001'=>true]),array_diff_key($changed,['org-00001'=>true]),'Editing leaves all unrelated mappings unchanged');
$t->same(array_keys($all),array_keys($changed),'Editing preserves mapping order');
$t->same($all['prod-0001']['fields']['offers']['children']['seller'],$changed['prod-0001']['fields']['offers']['children']['seller'],'Existing mapping references preserved');
$added=MappingRepository::revise($all,$rev,'add','arch-0001',[$archiveMapping]);
$t->same($all,array_diff_key($added,['arch-0001'=>true]),'Adding does not change existing mappings');
$t->same($archiveMapping,$added['arch-0001'],'New mapping appended');
$t->same($all,MappingRepository::revise($added,MappingRepository::revision($added),'delete','arch-0001'),'Deleting removes only selected mapping');
$t->same([],MappingRepository::revise(['org-00001'=>$all['org-00001']],MappingRepository::revision(['org-00001'=>$all['org-00001']]),'delete','org-00001'),'Last mapping can be deleted');
$reject=function($current,$revision,$operation,$id,$payload,$label)use($t){try{MappingRepository::revise($current,$revision,$operation,$id,$payload);$t->check(false,$label);}catch(InvalidArgumentException|RuntimeException|JsonException $e){$t->check(true,$label);}};
$reject($changed,$rev,'edit','org-00001',[$edited],'Stale edit rejected');
$reject($changed,$rev,'delete','org-00001',[],'Stale delete rejected');
$reject($all,$rev,'edit','org-00001',[$edited,$all['prod-0001']],'Multi-record edit rejected');
$reject($all,$rev,'edit','org-00001',[$all['prod-0001']],'Different submitted mapping ID rejected');
$reject($all,$rev,'add','org-00001',[$edited],'Duplicate add rejected');
$reject($all,$rev,'edit','arch-0001',[$archiveMapping],'Nonexistent edit rejected');
$reject($all,$rev,'delete','arch-0001',[],'Nonexistent delete rejected');
$wrongType=$edited;$wrongType['schema']='person';$wrongType['fields']=[];
$reject($all,$rev,'edit','org-00001',[$wrongType],'Changing existing schema type rejected');
$reject($all,$rev,'unknown','org-00001',[],'Unknown operation rejected');
$many=[];for($i=0;$i<100;$i++){$key=sprintf('mapping-%03d',$i);$many[$key]=$mapping($key,'person',[]);}
$reject($many,MappingRepository::revision($many),'add','arch-0001',[$archiveMapping],'Collection mapping count limit retained');
$large=$archiveMapping;$large['fields']['name']=$static(str_repeat('x',Config::MAX_BYTES));
$reject($all,$rev,'add','arch-0001',[$large],'Aggregate configuration size limit retained');
$t->finish();
