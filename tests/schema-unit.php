<?php
// Independent unit checks for the mapping engine, including raw ACF-shaped fixtures.
if (PHP_SAPI !== 'cli') { exit(2); }
define('ABSPATH', __DIR__);
require __DIR__ . '/assertions.php';
require dirname(__DIR__) . '/includes/Schema/bootstrap.php';
require dirname(__DIR__) . '/includes/Meta.php';
use XeniosSEO\Schema\Core\{Config, SchemaRegistry, MappingRepository, MappingTransfer, SchemaManager, Renderer, SourceResolver, ValueNormalizer};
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
function apply_filters($name,$value,...$args) {
    if ($name==='xseo_schema_public_post_meta') { return ['public_price']; }
    if ($name==='xseo_schema_classes' && isset($GLOBALS['registry_filter'])) { return ($GLOBALS['registry_filter'])($value); }
    return $value;
}
function wp_strip_all_tags($s) { return strip_tags($s); }
function wp_json_encode($value,$flags=0) { return json_encode($value,$flags); }
function get_option($key,$default=false) { return $GLOBALS['options'][$key]??$default; }
function update_option($key,$value,$autoload) { if (empty($GLOBALS['fail_schema_write'])) { $GLOBALS['options'][$key]=$value; $GLOBALS['autoload']=$autoload; } }
function delete_option($key) { if (empty($GLOBALS['fail_schema_write'])) { unset($GLOBALS['options'][$key]); } }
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
function get_field($key,$object,$format) { if ($format!==false) { throw new RuntimeException('formatted ACF must not be requested'); } $GLOBALS['field_reads'][]=$key; $GLOBALS['acf_read_objects'][]=[$key,$object]; return $GLOBALS['acf_by_object'][$object][$key]??$GLOBALS['acf_values'][$key]??null; }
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
$t->same('2024-02-29',SchemaDate::fromMixed('2024-02-29')->value(),'Native date picker leap date accepted');
$t->same('2026-11-12',SchemaDateTime::fromMixed('2026-11-12')->value(),'Native date/time picker date-only accepted');
$t->same('2026-11-12T09:15:00+02:00',SchemaDateTime::fromMixed('2026-11-12T09:15:00+02:00')->value(),'Native date/time picker explicit offset preserved');
$t->same('2026-11-12T09:15:00+00:00',SchemaDateTime::fromMixed('2026-11-12T09:15:00Z')->value(),'Native date/time picker UTC accepted');
$t->same('00:30:00',SchemaTime::fromMixed('00:30')->value(),'Native time picker minute precision accepted');
$t->same('18:30:45',SchemaTime::fromMixed('18:30:45')->value(),'Native time picker second precision accepted');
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
// Enum choices are declared by the schema blueprint, not hardcoded by the editor.
$availabilityClass=\XeniosSEO\Schema\Enums\ItemAvailability::class;
$currencyClass=\XeniosSEO\Schema\Enums\Currency::class;
$offerSchema=new \XeniosSEO\Schema\Schemas\Offer();
$offerFields=array_column($offerSchema::blueprint()->fields,null,'key');
$availabilityMembers=['BackOrder','Discontinued','InStock','InStoreOnly','LimitedAvailability','MadeToOrder','OnlineOnly','OutOfStock','PreOrder','PreSale','Reserved','SoldOut'];
$t->same($availabilityClass,$offerFields['availability']->enumeration,'Availability uses Schema.org enum in blueprint');
$t->same(array_map(fn($member)=>'https://schema.org/'.$member,$availabilityMembers),array_keys($offerFields['availability']->toArray()['choices']),'All 12 ItemAvailability choices exported');
$t->same('In Stock',$offerFields['availability']->toArray()['choices']['https://schema.org/InStock'],'Human-readable availability option');
$t->same($currencyClass,$offerFields['priceCurrency']->enumeration,'Price currency uses existing supported currency enum');
$t->same('EUR',$offerFields['priceCurrency']->toArray()['choices']['EUR'],'Currency dropdown includes EUR');
$t->same(count($currencyClass::cases()),count($offerFields['priceCurrency']->toArray()['choices']),'All supported currency codes exported');
$nestedOffer=array_column(array_column(\XeniosSEO\Schema\Schemas\Product::blueprint()->toArray()['fields'],null,'key')['offers']['children'],null,'key');
$t->same($offerFields['availability']->toArray()['choices'],$nestedOffer['availability']['choices'],'Nested Product Offer exports the same enum');
$resolver=new \XeniosSEO\Schema\Core\MappingResolver();
$resolveOffer=fn($availability,$currency='EUR')=>$resolver->resolve(['price'=>$static(55),'priceCurrency'=>$static($currency),'availability'=>$static($availability)],$offerSchema::blueprint()->fields,$context,fn()=>null);
foreach($availabilityMembers as $member) {
    $url='https://schema.org/'.$member;
    $t->same($url,$resolveOffer($member)['availability']??null,'Short enum member normalizes: '.$member);
}
$t->same('https://schema.org/InStock',$resolveOffer('http://schema.org/InStock')['availability']??null,'Legacy HTTP URI normalized to HTTPS');
$t->same('https://schema.org/InStock',$resolveOffer('https://schema.org/InStock')['availability']??null,'Canonical URI preserved');
$t->same('EUR',$resolveOffer('InStock','eur')['priceCurrency']??null,'Lowercase currency normalized');
foreach(['https://example.test/InStock','https://schema.org/NotAValue','', ['InStock'],false] as $invalid) {
    $t->check(!isset($resolveOffer($invalid)['availability']),'Invalid availability omitted: '.json_encode($invalid));
}
$t->check(!isset($resolveOffer('InStock','XYZ')['priceCurrency']),'Unsupported currency omitted');
$t->same('https://schema.org/Reserved',$offerSchema->assemble(['price'=>55,'priceCurrency'=>'EUR','availability'=>'Reserved'])['availability']??null,'Direct Offer assembly uses validated enum');
$t->check(!isset($offerSchema->assemble(['price'=>55,'priceCurrency'=>'EUR','availability'=>'invalid'])['availability']),'Invalid optional availability does not suppress Offer');
$GLOBALS['acf']['tour_availability']=['key'=>'field_availability','type'=>'select'];
$GLOBALS['acf_values']['field_availability']='PreOrder';
$enumProduct=$product;$enumProduct['fields']['offers']['children']['availability']=$source('acf_field','tour_availability');
$enumProduct['fields']['offers']['children']['priceCurrency']=$static('eur');
$enumNode=SchemaManager::graph(Config::mappings([$org,$enumProduct]),$context)[1];
$t->same('https://schema.org/PreOrder',$enumNode['offers']['availability']??null,'Dynamic ACF availability resolves to canonical member');
$t->same('EUR',$enumNode['offers']['priceCurrency']??null,'Dynamic mapping does not alter currency validation');
$enumProduct['fields']['offers']['children']['availability']=$static('http://schema.org/PreSale');
$enumSaved=Config::mappings([$enumProduct]);
$t->same('http://schema.org/PreSale',$enumSaved[$enumProduct['id']]['fields']['offers']['children']['availability']['source']['value'],'Legacy static enum payload preserved without migration');
$t->same('https://schema.org/PreSale',SchemaManager::graph($enumSaved,$context)[0]['offers']['availability']??null,'Legacy enum payload renders canonical value');
// Native picker writes the existing static representation: attachment IDs or URL/ID lists.
$mediaOrg=$org;$mediaOrg['fields']['logo']=$static('10');
$mediaProduct=$product;$mediaProduct['fields']['image']=$static(['10','https://example.test/second.jpg','10','99']);
$mediaNodes=SchemaManager::graph(Config::mappings([$mediaOrg,$mediaProduct]),$context);
$t->same('https://example.test/image.jpg',$mediaNodes[0]['logo']??null,'Selected static logo ID resolves to attachment URL');
$t->same(['https://example.test/image.jpg','https://example.test/second.jpg'],$mediaNodes[1]['image']??null,'Static image list resolves IDs, retains URLs, skips missing IDs and duplicates');
$mediaOrg['fields']['logo']=$static('99');
$t->check(!isset(SchemaManager::graph(Config::mappings([$mediaOrg]),$context)[0]['logo']),'Deleted or missing static image omitted');
$mediaOrg['fields']['logo']=$static('https://example.test/manual-logo.png');
$t->same('https://example.test/manual-logo.png',SchemaManager::graph(Config::mappings([$mediaOrg]),$context)[0]['logo']??null,'Manual static image URL remains supported');
// AggregateRating is a reusable nested module, not a new root mapping.
$ratingSchema = new \XeniosSEO\Schema\Schemas\AggregateRating();
$productFields = array_column(SchemaRegistry::get('product')::blueprint()->toArray()['fields'], null, 'key');
$t->check(SchemaRegistry::get('aggregate_rating') instanceof \XeniosSEO\Schema\Schemas\AggregateRating && ! isset(SchemaRegistry::selectableLabels()['aggregate_rating']), 'AggregateRating registered as nested-only module');
$t->same('aggregate_rating', $productFields['aggregateRating']['schema'], 'Product exposes typed AggregateRating object');
$t->same(['ratingValue','ratingCount','reviewCount','bestRating','worstRating'], array_column($productFields['aggregateRating']['children'],'key'), 'Five rating fields exported to editor');
$t->same(['number','integer','integer','number','number'],array_column($productFields['aggregateRating']['children'],'type'),'Rating fields export correct numeric types');
$expectedRating = ['@type'=>'AggregateRating','ratingValue'=>4.8,'reviewCount'=>125];
$ratingMapping = ['mode'=>'object','children'=>['ratingValue'=>$static('4.8'),'reviewCount'=>$static('125')]];
$ratedProduct = $product;
$ratedProduct['fields']['aggregateRating'] = $ratingMapping;
$ratingGraph = fn(array $mapping) => SchemaManager::graph(Config::mappings([$mapping]),$context)[0] ?? [];
$ratingNode = $ratingGraph($ratedProduct);
$t->same($expectedRating,$ratingNode['aggregateRating']??null,'Mapped Product emits nested numeric rating and integer review count');
$t->same('55.50',$ratingNode['offers']['price']??null,'Rating preserves existing Offer');
$t->check(!isset($ratingNode['aggregateRating']['bestRating']) && !isset($ratingNode['aggregateRating']['worstRating']) && !isset($ratingNode['aggregateRating']['itemReviewed']),'No invented scale fields or redundant reviewed item');
$t->check(!isset($ratingGraph($product)['aggregateRating']),'Existing Product mappings do not acquire ratings automatically');
$ratingOnly = $ratedProduct; unset($ratingOnly['fields']['offers']);
$t->same($expectedRating,$ratingGraph($ratingOnly)['aggregateRating']??null,'Valid rating permits a Product without offers');
$t->check(!isset($ratingGraph($ratingOnly)['offers']),'Missing Offer not fabricated');
$invalidOfferWithRating = $ratedProduct; $invalidOfferWithRating['fields']['offers']['children']['price']=$static('-10');
$t->check(isset($ratingGraph($invalidOfferWithRating)['aggregateRating']) && !isset($ratingGraph($invalidOfferWithRating)['offers']),'Valid rating survives invalid Offer');
foreach ([null,'',0,-1,'1.5','invalid',true, '999999999999999999999999999999'] as $badCount) {
    $invalidRating = $ratedProduct;
    $invalidRating['fields']['aggregateRating']['children']['reviewCount']=$static($badCount);
    $node=$ratingGraph($invalidRating);
    $t->check(isset($node['offers']) && !isset($node['aggregateRating']),'Invalid or empty count omits rating: '.json_encode($badCount));
    unset($invalidRating['fields']['offers']);
    $t->same([],$ratingGraph($invalidRating),'No valid Offer or rating suppresses Product: '.json_encode($badCount));
}
foreach ([null,'',0,5.1,-1,'bad',true] as $badRating) {
    $invalidRating=$ratedProduct;
    $invalidRating['fields']['aggregateRating']['children']['ratingValue']=$static($badRating);
    $node=$ratingGraph($invalidRating);
    $t->check(isset($node['offers']) && !isset($node['aggregateRating']),'Invalid or out-of-range rating omitted: '.json_encode($badRating));
}
$customScale = $ratingOnly;
$customScale['fields']['aggregateRating']['children'] = ['ratingValue'=>$static('8,9'),'ratingCount'=>$static('62'),'bestRating'=>$static('10'),'worstRating'=>$static('0'),'reviewCount'=>$static('0')];
$t->same(['@type'=>'AggregateRating','ratingValue'=>8.9,'ratingCount'=>62,'reviewCount'=>0,'bestRating'=>10.0,'worstRating'=>0.0],$ratingGraph($customScale)['aggregateRating']??null,'RatingCount and custom numeric scale supported, including zero reviews');
$customScale['fields']['aggregateRating']['children']['bestRating']=$static('0');
$t->same([],$ratingGraph($customScale),'Invalid equal scale bounds suppress rating-only Product');
$t->same(null,$ratingSchema->assemble(['ratingValue'=>INF,'reviewCount'=>12]),'Nonfinite rating rejected');
$t->same(null,$ratingSchema->assemble(['ratingValue'=>4.8,'ratingCount'=>1.2]),'Fractional direct count rejected');
$t->same(null,$ratingSchema->assemble(['ratingValue'=>4.8,'reviewCount'=>0]),'Zero total ratings rejected');
$GLOBALS['acf']['tour_rating']=['key'=>'field_tour_rating','type'=>'number'];
$GLOBALS['acf']['tour_rating_count']=['key'=>'field_tour_rating_count','type'=>'number'];
$GLOBALS['acf_values']['field_tour_rating']='4.7';
$GLOBALS['acf_values']['field_tour_rating_count']='86';
$dynamicRating=$ratedProduct;
$dynamicRating['fields']['aggregateRating']['children']=['ratingValue'=>$source('acf_field','tour_rating'),'ratingCount'=>$source('acf_field','tour_rating_count')];
$t->same(['@type'=>'AggregateRating','ratingValue'=>4.7,'ratingCount'=>86],$ratingGraph($dynamicRating)['aggregateRating']??null,'Raw ACF rating and count resolve dynamically');
$GLOBALS['acf_values']['field_tour_rating_count']='';
$t->check(isset($ratingGraph($dynamicRating)['offers']) && !isset($ratingGraph($dynamicRating)['aggregateRating']),'Empty ACF count omits only rating');
$normalizer = new ValueNormalizer();
$t->same(null,$normalizer->normalize('1.00000000000000000001','integer'),'Fractional decimal string cannot round into integer');
$t->same(null,$normalizer->normalize('2.5','integer'),'Integer normalization never silently truncates fractional counts');
$t->same(PHP_INT_MAX,$normalizer->normalize((string)PHP_INT_MAX,'integer'),'Exact maximum integer count preserved');
$t->same(null,$normalizer->normalize((string)PHP_INT_MAX.'0','integer'),'Overflowing integer count rejected');
$t->same(12,$normalizer->normalize('0012','integer'),'Leading zero integer string accepted');
$t->same(12,$normalizer->normalize('12.0','integer'),'Integral decimal count accepted');
$t->same(null,$normalizer->normalize(true,'number'),'Boolean not treated as numeric rating');
// Load native media only where a schema editor is actually rendered.
define('XSEO_URL','https://example.test/plugin/');define('XSEO_VERSION','1.4.0');define('XSEO_DIR',dirname(__DIR__).'/');
function current_user_can($cap) { return $GLOBALS['schema_can_manage']??true; }
function get_current_screen() { return $GLOBALS['schema_screen']??null; }
function get_post_type_object($type) { return (object)['public'=>$type==='tour']; }
function get_taxonomy($tax) { return (object)['public'=>$tax==='destination']; }
function is_taxonomy_viewable($tax) { return $tax->public; }
function wp_unslash($value) { return $value; }
function wp_enqueue_media() { $GLOBALS['schema_assets'][]='media'; }
function wp_enqueue_script($handle,$src,$deps,$version,$footer) { $GLOBALS['schema_assets'][]=[$handle,$deps]; }
function wp_enqueue_style($handle,$src,$deps,$version) { $GLOBALS['schema_assets'][]=$handle; }
function add_menu_page($title,$menu,$cap,$slug,$callback,$icon) { $GLOBALS['xseo_test_menu'][]=[$title,$menu,$cap,$slug,$callback,$icon];return 'toplevel_page_'.$slug; }
function add_submenu_page($parent,$title,$menu,$cap,$slug,$callback='') { $GLOBALS['xseo_test_submenu'][]=[$parent,$title,$menu,$cap,$slug,$callback];return $parent===$slug?'toplevel_page_'.$slug:'xenios-seo_page_'.$slug; }
function add_action($hook,$callback,$priority=10,$args=1) { $GLOBALS['xseo_test_actions'][]=[$hook,$callback,$priority,$args]; }
function add_meta_box($id,$title,$callback,$screen,$context,$priority,$args) { $GLOBALS['xseo_test_boxes'][]=[$id,$title,$callback,$screen,$context,$priority,$args]; }
foreach (['AdminUI','Migration','RedirectAdmin','SitemapAdmin','Admin'] as $class) require_once XSEO_DIR.'includes/'.$class.'.php';
$schemaAssets=\XeniosSEO\Schema\Admin::class;
\XeniosSEO\Admin::init();$schemaAssets::init();
$hooks=array_column($GLOBALS['xseo_test_actions'],0);
$t->same(1,count(array_filter($hooks,fn($hook)=>$hook==='add_meta_boxes')),'Only one post metabox registration hook');
$t->same(1,count(array_filter($hooks,fn($hook)=>$hook==='current_screen')),'Only one term editor registration hook');
$t->check(!in_array('enqueue_block_editor_assets',$hooks,true),'No duplicate Gutenberg sidebar registration');
\XeniosSEO\Admin::add_settings_page();
$t->same(['Xenios SEO — Schema Mappings','Xenios SEO','manage_options','xenios-seo-schema'],array_slice($GLOBALS['xseo_test_menu'][0],0,4),'Primary Xenios SEO menu opens Schema Mappings');
$icon=$GLOBALS['xseo_test_menu'][0][5];
$t->same('data:image/svg+xml;base64,'.base64_encode(file_get_contents(XSEO_DIR.'assets/menu-icon.svg')),$icon,'Menu uses supplied packaged SVG');
$t->same(['Schema Mappings','Redirect Rules','Import / Export','Settings'],array_column($GLOBALS['xseo_test_submenu'],2),'Exact submenu labels and order');
$t->same(['xenios-seo-schema','xenios-seo-redirects','xenios-seo-transfer','xenios-seo'],array_column($GLOBALS['xseo_test_submenu'],4),'Retain existing canonical page slugs');
$t->same(array_fill(0,4,'xenios-seo-schema'),array_column($GLOBALS['xseo_test_submenu'],0),'All four submenus share the parent');
\XeniosSEO\Admin::add_metabox('tour',new WP_Post());
\XeniosSEO\Admin::add_metabox('private',new WP_Post());
$t->same(['xseo_meta'],array_column($GLOBALS['xseo_test_boxes'],0),'One native box for public content; no private box');
$t->same(['__block_editor_compatible_meta_box'=>true],$GLOBALS['xseo_test_boxes'][0][6],'Native unified metabox is Gutenberg compatible');
$assetCheck=function($hook,$query,$screen=null,$can=true)use($schemaAssets){$_GET=$query;$GLOBALS['schema_screen']=$screen;$GLOBALS['schema_can_manage']=$can;$GLOBALS['schema_assets']=[];$schemaAssets::assets($hook);return $GLOBALS['schema_assets'];};
$expectedAssets=['media',['xseo-schema-admin',['media-editor']],'xseo-schema-admin'];
$t->same(['xseo-schema-admin'],$assetCheck('toplevel_page_xenios-seo-schema',[]),'Schema list does not load media or mapping JS');
$t->same(['xseo-schema-admin'],$assetCheck('toplevel_page_xenios-seo-schema',['view'=>'add']),'Schema type selection does not load media');
$t->same($expectedAssets,$assetCheck('toplevel_page_xenios-seo-schema',['view'=>'add','schema'=>'organization']),'New mapping editor loads native media and script dependency');
$t->same($expectedAssets,$assetCheck('toplevel_page_xenios-seo-schema',['view'=>'edit']),'Existing mapping editor loads native media');
$t->same($expectedAssets,$assetCheck('post.php',[],(object)['base'=>'post','post_type'=>'tour']),'Post override editor loads native media');
$t->same($expectedAssets,$assetCheck('term.php',[],(object)['base'=>'term','taxonomy'=>'destination']),'Term override editor loads native media');
$t->same([],$assetCheck('post.php',[],(object)['base'=>'post','post_type'=>'private']),'Private post screens do not load schema media');
$t->same([],$assetCheck('toplevel_page_xenios-seo-schema',['view'=>'edit'],null,false),'Unauthorized user receives no schema assets');
$GLOBALS['schema_can_manage']=true;
$uiAssets=function($hook,$query) {$_GET=$query;$GLOBALS['schema_assets']=[];\XeniosSEO\Admin::enqueue_admin_style($hook);return $GLOBALS['schema_assets'];};
$t->same(['xseo-admin-ui',['xseo-admin-ui',[]]],$uiAssets('toplevel_page_xenios-seo-schema',[]),'Shared UI assets only on Xenios pages');
$t->same([],$uiAssets('plugins.php',[]),'Shared UI assets never load on unrelated admin screens');
$t->same([],$uiAssets('post.php',[]),'Shared admin-page UI does not load on the post editor');
$t->same('seo',\XeniosSEO\AdminUI::tab(\XeniosSEO\AdminUI::SETTINGS_TABS,'seo'),'Unknown or missing setting tab falls back to SEO');
$_GET=['tab'=>'crawl'];$t->same('crawl',\XeniosSEO\Admin::settingsTab(),'Crawl tab selected');
$_GET=['tab'=>['redirects']];$t->same('seo',\XeniosSEO\Admin::settingsTab(),'Array tab rejected');
$_GET=[];
// v1.2: exercise the actual registry, configuration, resolution and graph assembly.
$object = fn($children) => ['mode'=>'object','children'=>$children];
$items = fn($rows) => ['mode'=>'items','items'=>$rows];
$reference = fn($id) => ['mode'=>'reference','reference'=>$id];
$familyGraph = fn($records) => array_column(SchemaManager::graph(Config::mappings($records),$context), null, '@type');
$requiredBusiness = ['name'=>$static('Business'), 'address'=>$object(['streetAddress'=>$static('10 Main Street'),'addressLocality'=>$static('Kalambaka'),'addressRegion'=>$static('Thessaly'),'postalCode'=>$static('42200'),'addressCountry'=>$static('GR')])];
$hours = ['dayOfWeek'=>$static(['Monday','http://schema.org/Tuesday','https://schema.org/Sunday']), 'opens'=>$static('18:00'),'closes'=>$static('01:30')];
$reviewFields = ['author'=>$object(['name'=>$static('Reviewer'),'@type'=>$static('Person'),'url'=>$static('https://example.test/reviewer')]), 'reviewRating'=>$object(['ratingValue'=>$static('4.5')]),'datePublished'=>$static('2026-11-01'),'reviewBody'=>$static('A real review.')];
$businessFields = $requiredBusiness + [
    'logo'=>$static('10'), 'image'=>$static(['10','https://example.test/restaurant.jpg']), 'telephone'=>$static('+30 24320 12345'),
    'email'=>$static('hello@example.test'),'alternateName'=>$static('Other name'),'legalName'=>$static('Legal name'),'description'=>$static('Business description'),
    'url'=>$static('https://example.test/restaurant'),'sameAs'=>$static(['https://example.test/social']),
    'contactPoint'=>$items([['telephone'=>$static('+30 24320 12346'),'email'=>$static('contact@example.test'),'contactType'=>$static('reservations')]]),
    'foundingDate'=>$static('2020-01-02'),'duns'=>$static('001234567'),'globalLocationNumber'=>$static('0123456789012'),'iso6523Code'=>$static('0060:001234567'),'leiCode'=>$static('TESTCODE'),'naics'=>$static('721110'),'taxID'=>$static('012345678'),'vatID'=>$static('EL012345678'),
    'numberOfEmployees'=>$object(['minValue'=>$static('5'),'maxValue'=>$static('15')]),
    'geo'=>$object(['latitude'=>$static('39.71234'),'longitude'=>$static('21.62345')]),
    'openingHoursSpecification'=>$items([$hours,['validFrom'=>$static('2026-12-01'),'validThrough'=>$static('2026-12-31'),'opens'=>$static('00:00'),'closes'=>$static('00:00')]]),
    'priceRange'=>$static('€€'), 'menu'=>$static('https://example.test/menu'),'servesCuisine'=>$static(['Greek','Mediterranean']),
    'department'=>$items([['name'=>$static('Business cafe'),'address'=>$requiredBusiness['address'],'openingHoursSpecification'=>$object($hours)]]),
    'aggregateRating'=>$object(['ratingValue'=>$static('4.8'),'reviewCount'=>$static('25')]),'review'=>$items([$reviewFields]),
];
$businessSlugs=['local_business'=>'LocalBusiness','travel_agency'=>'TravelAgency','restaurant'=>'Restaurant','lodging_business'=>'LodgingBusiness','hotel'=>'Hotel'];
foreach ($businessSlugs as $slug=>$type) {
    $node=$familyGraph([$mapping('business-001',$slug,$businessFields)])[$type]??[];
    $t->same($type,$node['@type']??null,$type.' renders correct subtype');
    foreach (array_keys($businessFields) as $key) { $t->check(isset($node[$key]),$type.' renders '.$key); }
    $t->same('PostalAddress',$node['address']['@type']??null,$type.' typed address');
    $t->same('OpeningHoursSpecification',$node['openingHoursSpecification'][0]['@type']??null,$type.' typed opening hours');
    $t->same(['https://schema.org/Monday','https://schema.org/Tuesday','https://schema.org/Sunday'],$node['openingHoursSpecification'][0]['dayOfWeek']??null,$type.' normalizes multiple days');
    $t->same('01:30:00',$node['openingHoursSpecification'][0]['closes']??null,$type.' overnight closing preserved');
    $t->same('2026-12-31',$node['openingHoursSpecification'][1]['validThrough']??null,$type.' seasonal closure');
    $t->same('LocalBusiness',$node['department'][0]['@type']??null,$type.' department uses local business');
    $t->same(25,$node['aggregateRating']['reviewCount']??null,$type.' nested aggregate rating');
    $t->same(4.5,$node['review'][0]['reviewRating']['ratingValue']??null,$type.' nested review rating');
    $t->check(!isset($node['review'][0]['itemReviewed']),$type.' review inherits parent item');
    $t->same([],$familyGraph([$mapping('business-001',$slug,['name'=>$static('No address')])]),$type.' missing address suppressed');
    $t->same([],$familyGraph([$mapping('business-001',$slug,['name'=>$static('No address'),'address'=>$object([])])]),$type.' empty address suppressed');
}
// Product.brand accepts a nested Brand or a reference to an Organization subtype.
$brandField=array_column(\XeniosSEO\Schema\Schemas\Product::blueprint()->toArray()['fields'],null,'key')['brand'];
$t->check(in_array('organization',$brandField['referenceSchemas'],true),'Product brand editor exposes Organization');
$t->check(!in_array('person',$brandField['referenceSchemas'],true),'Product brand editor excludes unrelated schema types');
$t->check(!in_array('product',$brandField['referenceSchemas'],true),'Product brand editor excludes Product');
$brandProduct=$product;
$brandProduct['fields']['brand']=$reference('org-00001');
foreach (['organization'=>'Organization']+$businessSlugs as $slug=>$type) {
    $brandTarget=$mapping('org-00001',$slug,$requiredBusiness);
    $brandGraph=$familyGraph([$brandProduct,$brandTarget]);
    $t->check(in_array($slug,$brandField['referenceSchemas'],true),'Product brand editor exposes '.$type);
    $t->same(['@id'=>$brandGraph[$type]['@id']??null],$brandGraph['Product']['brand']??null,'Product brand references '.$type);
    $t->same($brandGraph['Product']['brand'],$brandGraph['Product']['offers']['seller']??null,'Brand and seller share the same '.$type.' identity');
}
$brandTarget=$mapping('org-00001','travel_agency',$requiredBusiness);
$brandConfig=Config::mappings([$brandProduct,$brandTarget]);
$brandPreview=\XeniosSEO\Schema\Core\Preview::generate($brandConfig,MappingRepository::revision($brandConfig),'edit',$brandProduct['id'],[$brandProduct],$context,[]);
$brandStatus=array_column($brandPreview['status'],null,'name');
$t->same([], $brandStatus[$brandProduct['id']]['messages']??null,'Valid brand reference does not trigger preview omission');
$t->same(SchemaManager::graph(MappingRepository::effective($brandConfig,[],$context),$context),$brandPreview['graph']['@graph'],'Brand preview and frontend graph agree');
$brandTarget['enabled']=false;
$disabledBrandNodes=array_column(SchemaManager::graph(MappingRepository::effective(Config::mappings([$brandProduct,$brandTarget]),[],$context),$context),null,'@type');
$t->check(isset($disabledBrandNodes['Product'])&&!isset($disabledBrandNodes['Product']['brand'])&&!isset($disabledBrandNodes['TravelAgency']),'Disabled brand reference omitted without losing Product');
$badBrand=$familyGraph([$brandProduct,$mapping('org-00001','person',['name'=>$static('Person')])]);
$t->check(isset($badBrand['Product'])&&!isset($badBrand['Product']['brand']),'Incompatible brand reference omitted');
$invalidBrand=$familyGraph([$brandProduct,$mapping('org-00001','travel_agency',['name'=>$static('Incomplete agency')])]);
$t->check(isset($invalidBrand['Product'])&&!isset($invalidBrand['Product']['brand']),'Invalid brand target omitted');
$nestedBrand=$product;$nestedBrand['fields']['brand']=$object(['name'=>$static('Visit Meteora'),'logo'=>$static('10')]);
$t->same(['@type'=>'Brand','name'=>'Visit Meteora','logo'=>'https://example.test/image.jpg'],$familyGraph([$nestedBrand,$org])['Product']['brand']??null,'Existing nested Brand unchanged');
$nestedBrand['fields']['brand']=$object(['logo'=>$static('10')]);
$t->check(!isset($familyGraph([$nestedBrand,$org])['Product']['brand']),'Incomplete nested Brand remains omitted');
$hotel=$familyGraph([$mapping('hotel-0001','hotel',$requiredBusiness+['checkinTime'=>$static('15:00'),'checkoutTime'=>$static('11:00'),'petsAllowed'=>$static(false),'starRating'=>$object(['ratingValue'=>$static('5')])])])['Hotel']??[];
$t->same('15:00:00',$hotel['checkinTime']??null,'Hotel checkinTime');
$t->same('11:00:00',$hotel['checkoutTime']??null,'Hotel checkoutTime');
$t->same(false,$hotel['petsAllowed']??null,'Hotel false boolean retained');
$t->same(5.0,$hotel['starRating']['ratingValue']??null,'Hotel official star rating');
$invalidBusiness=$requiredBusiness+['openingHoursSpecification'=>$items([['dayOfWeek'=>$static(['Bogus']),'opens'=>$static('09:00'),'closes'=>$static('18:00')]]),'geo'=>$object(['latitude'=>$static('100'),'longitude'=>$static('21')]),'priceRange'=>$static(str_repeat('X',100)),'review'=>$object(['author'=>$object(['name'=>$static('Missing rating')])])];
$node=$familyGraph([$mapping('business-001','local_business',$invalidBusiness)])['LocalBusiness']??[];
$t->check(isset($node['name'])&&!isset($node['openingHoursSpecification'])&&!isset($node['geo'])&&!isset($node['priceRange'])&&!isset($node['review']),'Invalid optional business fields omitted without suppressing business');
$dayFields=array_column(\XeniosSEO\Schema\Schemas\OpeningHoursSpecification::blueprint()->toArray()['fields'],null,'key');
$t->same(7,count($dayFields['dayOfWeek']['choices']),'All seven day choices exposed');
$t->same('text_list',$dayFields['dayOfWeek']['type'],'DayOfWeek is multi-value field');
$GLOBALS['acf']['business_days']=['key'=>'field_business_days','type'=>'checkbox'];
$GLOBALS['acf_values']['field_business_days']=['Wednesday','Friday'];
$dynamicHours=$hours;$dynamicHours['dayOfWeek']=$source('acf_field','business_days');
$dynamicBusiness=$familyGraph([$mapping('business-001','local_business',$requiredBusiness+['openingHoursSpecification'=>$object($dynamicHours)])])['LocalBusiness']??[];
$t->same(['https://schema.org/Wednesday','https://schema.org/Friday'],$dynamicBusiness['openingHoursSpecification']['dayOfWeek']??null,'ACF checkbox array resolves days');
$node=$familyGraph([$mapping('org-extra1','organization',['name'=>$static('Organization'),'address'=>$items([['addressLocality'=>$static('Athens')],['addressLocality'=>$static('Trikala')]]),'numberOfEmployees'=>$object(['value'=>$static('25')])])])['Organization']??[];
$t->same(2,count($node['address']??[]),'Organization supports multiple addresses');
$t->same(25,$node['numberOfEmployees']['value']??null,'Organization exact employee count');
$t->same(null,(new \XeniosSEO\Schema\Schemas\QuantitativeValue())->assemble(['minValue'=>10,'maxValue'=>5]),'Inverted employee range rejected');
$t->same(null,(new \XeniosSEO\Schema\Schemas\QuantitativeValue())->assemble(['value'=>4,'minValue'=>5]),'Conflicting employee count rejected');
$authorFields=['name'=>$static('Writer'),'@type'=>$static('Person'),'url'=>$static('https://example.test/writer'),'sameAs'=>$static(['https://example.test/profile']),'jobTitle'=>$static('Editor')];
$articleFields=['headline'=>$static('An article'),'image'=>$static(['10']),'datePublished'=>$static('2026-11-10T08:30:00+02:00'),'dateModified'=>$static('2026-11-11T10:15:00+02:00'),'author'=>$items([$authorFields,['name'=>$static('News agency'),'@type'=>$static('Organization'),'url'=>$static('https://example.test/agency')]]),'publisher'=>$reference('business-001'),'mainEntityOfPage'=>$object(['name'=>$static('The page'),'url'=>$static('https://example.test/article')]),'description'=>$static('Description'),'url'=>$static('https://example.test/article'),'articleBody'=>$static('Body'),'articleSection'=>$static(['Travel']),'inLanguage'=>$static('en'),'keywords'=>$static(['Greece','Meteora'])];
foreach (['article'=>'Article','blog_posting'=>'BlogPosting','news_article'=>'NewsArticle'] as $slug=>$type) {
    $node=$familyGraph([$mapping('article-001',$slug,$articleFields),$mapping('business-001','travel_agency',$requiredBusiness)])[$type]??[];
    $t->same($type,$node['@type']??null,$type.' correct type');
    foreach (array_keys($articleFields) as $key) { $t->check(isset($node[$key]),$type.' renders '.$key); }
    $t->same('2026-11-10T08:30:00+02:00',$node['datePublished']??null,$type.' publication timezone preserved');
    $t->same(['Person','Organization'],array_column($node['author']??[],'@type'),$type.' mixed authors');
    $t->same('https://example.test/profile',$node['author'][0]['sameAs'][0]??null,$type.' author sameAs');
    $t->same(['@id'=>'https://example.test/#xseo-business-001'],$node['publisher']??null,$type.' publisher can reference Organization subtype');
}
$legacy=$mapping('legacy-blog','blog_posting',['headline'=>$static('Old blog'),'author'=>$object(['name'=>$static('Old author'),'url'=>$static('https://example.test/old')]),'datePublished'=>$static('2026-11-01')]);
$t->same($legacy,Config::mappings([$legacy])['legacy-blog'],'Existing BlogPosting mapping round-trips without migration');
$node=$familyGraph([$legacy])['BlogPosting']??[];
$t->same(['@type'=>'Person','name'=>'Old author','url'=>'https://example.test/old'],$node['author']??null,'Legacy single author object retained');
$t->same('2026-11-01',$node['datePublished']??null,'Legacy date-only value retained');
$legacy['fields']['author']=$reference('author-001');
$node=$familyGraph([$legacy,$mapping('author-001','person',['name'=>$static('Existing author')])])['BlogPosting']??[];
$t->same(['@id'=>'https://example.test/#xseo-author-001'],$node['author']??null,'Legacy author reference retained');
$t->same([], $familyGraph([$mapping('article-001','article',[])]),'Empty Article suppressed');
$t->check(isset($familyGraph([$mapping('article-001','article',['headline'=>$static('Headline only')])])['Article']),'Article does not require author when unavailable');
$breadcrumbs=['itemListElement'=>$items([['name'=>$static('Home'),'item'=>$static('https://example.test/')],['name'=>$static('Tours'),'item'=>$static('https://example.test/tours/')],['name'=>$static('Tour')]])];
$node=$familyGraph([$mapping('breadcrumb1','breadcrumb_list',$breadcrumbs)])['BreadcrumbList']??[];
$t->same([1,2,3],array_column($node['itemListElement']??[],'position'),'Breadcrumb positions generated from order');
$t->same('https://example.test/tours/',$node['itemListElement'][1]['item']??null,'Breadcrumb item is URL not url key');
$t->check(isset($node['itemListElement'][2])&&!isset($node['itemListElement'][2]['item']),'Last breadcrumb URL may be omitted');
$badCrumbs=$breadcrumbs;unset($badCrumbs['itemListElement']['items'][0]['item']);
$t->same([],$familyGraph([$mapping('breadcrumb1','breadcrumb_list',$badCrumbs)]),'Non-final breadcrumb requires URL');
$badCrumbs=$breadcrumbs;$badCrumbs['itemListElement']['items'][1]['position']=$static(3);
$t->same([],$familyGraph([$mapping('breadcrumb1','breadcrumb_list',$badCrumbs)]),'Nonsequential position rejected');
$badCrumbs=$breadcrumbs;$badCrumbs['itemListElement']['items']=array_slice($badCrumbs['itemListElement']['items'],0,1);
$t->same([],$familyGraph([$mapping('breadcrumb1','breadcrumb_list',$badCrumbs)]),'Single breadcrumb rejected');
$reviewRoot=$mapping('review-0001','review',$reviewFields+['itemReviewed'=>$object(['@type'=>$static('Book'),'name'=>$static('Book name')])]);
$node=$familyGraph([$reviewRoot])['Review']??[];
$t->same(['@type'=>'Book','name'=>'Book name'],$node['itemReviewed']??null,'Standalone review uses typed named item');
$t->same('2026-11-01',$node['datePublished']??null,'Review date');
$t->same('A real review.',$node['reviewBody']??null,'Review body');
$reviewRoot['fields']['itemReviewed']=$reference('business-001');
$node=$familyGraph([$reviewRoot,$mapping('business-001','restaurant',$requiredBusiness)])['Review']??[];
$t->same(['@id'=>'https://example.test/#xseo-business-001'],$node['itemReviewed']??null,'Standalone Review may reference business subtype');
$reviewRoot['fields']['itemReviewed']=$reference('article-001');
$t->check(!isset($familyGraph([$reviewRoot,$mapping('article-001','article',['headline'=>$static('Article')])])['Review']),'Review rejects incompatible reference');
$reviewRoot['fields']['itemReviewed']=$object(['@type'=>$static('Unsupported'),'name'=>$static('Name')]);
$t->same([],$familyGraph([$reviewRoot]),'Unsupported reviewed item type rejected');
$ratingClass=new \XeniosSEO\Schema\Schemas\Rating();
$t->same('6 / 10',$ratingClass->assemble(['ratingValue'=>'6/10'])['ratingValue']??null,'Fraction review rating supported');
$t->same('60%',$ratingClass->assemble(['ratingValue'=>'60%'])['ratingValue']??null,'Percentage review rating supported');
$t->same(null,$ratingClass->assemble(['ratingValue'=>'101%']),'Out of range percent rejected');
$t->same(null,$ratingClass->assemble(['ratingValue'=>'1/0']),'Zero denominator rejected');
$t->same(8.0,$ratingClass->assemble(['ratingValue'=>8,'bestRating'=>10,'worstRating'=>0])['ratingValue']??null,'Custom review rating scale');
$t->same(null,(new \XeniosSEO\Schema\Schemas\NestedReview())->assemble(['author'=>['name'=>str_repeat('x',100)],'reviewRating'=>['ratingValue'=>4]]),'Overlong reviewer rejected');
$productReview=$mapping('product-rev','product',['name'=>$static('Reviewed product'),'review'=>$items([$reviewFields])]);
$node=$familyGraph([$productReview])['Product']??[];
$t->same(4.5,$node['review'][0]['reviewRating']['ratingValue']??null,'Product renders with Review alone');
$t->check(!isset($node['offers'])&&!isset($node['aggregateRating']),'No fabricated product offer/rating count');
$service=$familyGraph([$mapping('service-001','service',['name'=>$static('Guided tour'),'serviceType'=>$static('Guided tours'),'areaServed'=>$static(['Meteora','Greece']),'provider'=>$reference('business-001'),'offers'=>$object(['price'=>$static('59'),'priceCurrency'=>$static('EUR')])]),$mapping('business-001','travel_agency',$requiredBusiness)])['Service']??[];
$t->same(['Meteora','Greece'],$service['areaServed']??null,'Service areas supported');
$t->same(['@id'=>'https://example.test/#xseo-business-001'],$service['provider']??null,'Service provider accepts TravelAgency reference');
$t->same('59.00',$service['offers']['price']??null,'Service nested Offer');
// Real exported blueprints include all new root choices and serialize without cycles.
$blueprints=[];
foreach (SchemaRegistry::adminSelectable() as $class) { $blueprints[$class::slug()]=$class::blueprint()->toArray(); }
foreach (array_merge(array_keys($businessSlugs),['article','blog_posting','news_article','breadcrumb_list','service','review']) as $slug) { $t->check(isset($blueprints[$slug]),'Editor exposes '.$slug); }
$t->check(strlen(json_encode($blueprints,JSON_THROW_ON_ERROR))<1500000,'All editor blueprints serialize with bounded department depth');


// Versioned central mapping transfer: round-trip, safe defaults and atomic validation.
$transferBefore = MappingRepository::all();
$transferInput = $all;
$transferInput['org-00001']['fields']['logo'] = $static('10');
$transferInput['prod-0001']['fields']['image'] = $static(['10','https://example.test/manual.jpg']);
$transferInput['trip-0002']['fields']['name'] = $static('10','post_title');
$transferInput['prod-0001']['fields']['offers']['children']['price'] = $static(75.0);
$transferInput = Config::mappings($transferInput);
$transferJson = MappingTransfer::export($transferInput);
$transferDoc = json_decode($transferJson,true,48,JSON_THROW_ON_ERROR);
$t->same(MappingTransfer::FORMAT,$transferDoc['format'],'Transfer has named JSON format');
$t->same(1,$transferDoc['version'],'Transfer has explicit version');
$t->same(array_values($transferInput),$transferDoc['mappings'],'Export retains exact definitions, disabled records, numeric types and IDs');
$t->same(['format','version','mappings'],array_keys($transferDoc),'Export contains only central definitions');
$t->same($transferBefore,MappingRepository::all(),'Export does not write configuration');
$planTransfer = fn($current,$json,$retain=false) => MappingTransfer::plan($current,MappingRepository::revision($current),$json,$retain);
$transferPlan = $planTransfer([], $transferJson);
$t->same(9,$transferPlan['added'],'All mappings imported to empty configuration');
$t->same(0,$transferPlan['skipped'],'Fresh import has no skipped mappings');
$t->same(3,$transferPlan['reset'],'Site-specific static values counted');
$t->same(array_keys($transferInput),array_keys($transferPlan['mappings']),'Stable mapping identifiers and ordering retained');
$t->same([],array_filter($transferPlan['mappings'],fn($m)=>$m['enabled']),'New mappings disabled by default');
$t->same('', $transferPlan['mappings']['org-00001']['fields']['logo']['source']['value'],'Single image ID cleared by default');
$t->same(['https://example.test/manual.jpg'], $transferPlan['mappings']['prod-0001']['fields']['image']['source']['value'],'Mixed static image list retains manual URL and removes ID');
$t->same('', $transferPlan['mappings']['trip-0002']['fields']['name']['source']['value'],'Static post-ID transformer cleared');
$t->same(75.0,$transferPlan['mappings']['prod-0001']['fields']['offers']['children']['price']['source']['value'],'Ordinary numeric price preserved');
$t->same($transferInput['prod-0001']['fields']['offers']['children']['seller'],$transferPlan['mappings']['prod-0001']['fields']['offers']['children']['seller'],'Nested reference preserved');
$t->same($transferInput['faq-00001']['fields'],$transferPlan['mappings']['faq-00001']['fields'],'ACF repeater and nested mappings preserved');
$t->same($transferInput['trip-0001']['fields'],$transferPlan['mappings']['trip-0001']['fields'],'Nested dynamic relationship transform preserved');
$t->same('tour',$transferPlan['mappings']['prod-0001']['target'],'Scope target retained');
$t->same($transferBefore,MappingRepository::all(),'Import planning is read-only');
$portableEnabled=$transferPlan['mappings']; foreach($portableEnabled as &$m){if($m['id']!=='disabled1'){$m['enabled']=true;}} unset($m);
$transferNodes=array_column(SchemaManager::graph(MappingRepository::effective($portableEnabled,[],$context),$context),null,'@id');
$t->same(['@id'=>$orgId],$transferNodes[$prodId]['offers']['seller']??null,'Imported Product reference resolves after review and enable');
$t->same('75.00',$transferNodes[$prodId]['offers']['price']??null,'Imported Product price resolves');
$t->same([],MappingRepository::effective($transferPlan['mappings'],[],$context),'Disabled imports cannot emit schemas');
$repeat=$planTransfer($transferPlan['mappings'],$transferJson);
$t->same(0,$repeat['added'],'Repeating transfer does not create duplicate mappings');
$t->same(9,$repeat['skipped'],'Repeat recognizes portable definitions');
$t->same($transferPlan['mappings'],$repeat['mappings'],'Repeat leaves configuration unchanged');
$keepPlan=$planTransfer([],$transferJson,true);
$t->same(0,$keepPlan['reset'],'Explicit same-database mode retains IDs');
$expected=$transferInput;foreach($expected as &$m){$m['enabled']=false;}unset($m);
$t->same($expected,$keepPlan['mappings'],'Same-database import preserves all field values');
$existing=Config::mappings([$mapping('other-0001','person',['name'=>$static('Existing')]),$transferInput['org-00001']]);
$merge=$planTransfer($existing,$transferJson);
$t->same(8,$merge['added'],'Import merges missing IDs only');
$t->same(1,$merge['skipped'],'Identical existing mapping skipped before portable resets');
$t->same($existing['org-00001'],$merge['mappings']['org-00001'],'Existing enabled mapping and static media unchanged');
$t->same($existing['other-0001'],$merge['mappings']['other-0001'],'Unrelated mapping preserved');
$reordered=$existing; $reordered['org-00001']['fields']=array_reverse($reordered['org-00001']['fields'],true);$reordered['org-00001']['enabled']=false;
$t->same(1,$planTransfer($reordered,$transferJson)['skipped'],'Field key order and enabled state do not cause conflict');
$portableUrl=$mapping('url-00001','organization',['name'=>$static('URL test'),'logo'=>$static('https://example.test/logo.png')]);
$urlPlan=$planTransfer([],MappingTransfer::export(Config::mappings([$portableUrl])));
$t->same('https://example.test/logo.png',$urlPlan['mappings']['url-00001']['fields']['logo']['source']['value'],'Explicit static image URL preserved');
$nestedImage=$mapping('nested-img','local_business',['name'=>$static('Business'),'department'=>$items([['name'=>$static('Department'),'image'=>$static(['10'])]])]);
$nestedPlan=$planTransfer([],MappingTransfer::export(Config::mappings([$nestedImage])));
$t->same([], $nestedPlan['mappings']['nested-img']['fields']['department']['items'][0]['image']['source']['value'],'Static media reset within manual object list');
$transferEmpty=$planTransfer($existing,MappingTransfer::export([]));
$t->same($existing,$transferEmpty['mappings'],'Empty export is a non-destructive no-op');
$rejectTransfer=function($fn,$label)use($t){try{$fn();$t->check(false,$label);}catch(InvalidArgumentException|RuntimeException|JsonException $e){$t->check(true,$label);}};
$conflict=$existing;$conflict['org-00001']['name']='Different business';
$rejectTransfer(fn()=>$planTransfer($conflict,$transferJson),'Different definition with same ID rejects complete import');
$rejectTransfer(fn()=>MappingTransfer::plan($existing,MappingRepository::revision([]),$transferJson),'Stale import revision rejected');
$rejectTransfer(fn()=>$planTransfer([],'not json'),'Malformed JSON rejected');
$rejectTransfer(fn()=>$planTransfer([],'[]'),'Unversioned JSON rejected');
$badDoc=$transferDoc;$badDoc['version']=2;
$rejectTransfer(fn()=>$planTransfer([],json_encode($badDoc)),'Unknown transfer version rejected');
$badDoc=$transferDoc;$badDoc['mappings'][]=$badDoc['mappings'][0];
$rejectTransfer(fn()=>$planTransfer([],json_encode($badDoc)),'Duplicate mapping IDs rejected');
$badDoc=$transferDoc;$badDoc['mappings'][0]['schema']='unknown_schema';
$rejectTransfer(fn()=>$planTransfer([],json_encode($badDoc)),'Unknown schema module rejected');
$badDoc=$transferDoc;$badDoc['mappings'][0]['fields']['name']=$source('site_option','secret');
$rejectTransfer(fn()=>$planTransfer([],json_encode($badDoc)),'Import reuses restricted-source validation');
$badDoc=$transferDoc;$badDoc['mappings'][0]['fields']['unknown']=$static('bad');
$rejectTransfer(fn()=>$planTransfer([],json_encode($badDoc)),'Unknown properties rejected before write');
$rejectTransfer(fn()=>$planTransfer([],str_repeat(' ',MappingTransfer::MAX_BYTES+1)),'Oversized file rejected before decoding');
$hundred=[];for($i=0;$i<100;$i++){$record=$mapping(sprintf('mapping-%03d',$i),'person',['name'=>$static('Example')]);$hundred[$record['id']]=$record;}
$rejectTransfer(fn()=>$planTransfer($hundred,$transferJson),'Merged mapping count limit enforced');
$big=$mapping('large-0001','person',['name'=>$static(str_repeat('x',300000))]);
$big2=$big;$big2['id']='large-0002';
$rejectTransfer(fn()=>$planTransfer(Config::mappings([$big]),MappingTransfer::export(Config::mappings([$big2]))),'Merged byte limit enforced');
$rejectTransfer(fn()=>MappingTransfer::export([$big,$big2]),'Oversized export rejected');
$t->same($transferBefore,MappingRepository::all(),'Rejected transfers leave stored configuration unchanged');


// Preview uses the existing revision, validation, effective mapping and graph pipeline.
$preview = \XeniosSEO\Schema\Core\Preview::class;
$previewRevision = MappingRepository::revision($all);
$previewBefore = $GLOBALS['options'];
$previewLocalBefore = $GLOBALS['local'] ?? [];
$previewGraph = fn($record,$ctx=null,$overrides=[]) => $preview::generate($all,$previewRevision,'edit',$record['id'],[$record],$ctx??$context,$overrides);
$samplePreview=$previewGraph($all['prod-0001']);
$t->same(SchemaManager::graph(MappingRepository::effective($all,[],$context),$context),$samplePreview['graph']['@graph'],'Preview graph equals actual schema engine output');
$t->same($prodId,$samplePreview['selected'],'Preview identifies selected mapping by stable graph ID');
$unsaved=$product;$unsaved['fields']['name']=$static('Unsaved tour name');
$unsaved['fields']['offers']['children']['availability']=$static('invalid-availability');
$unsavedResult=$previewGraph($unsaved);
$previewNodes=array_column($unsavedResult['graph']['@graph'],null,'@id');
$t->same('Unsaved tour name',$previewNodes[$prodId]['name'],'Unsaved mapping value appears in preview');
$t->same(['@id'=>$orgId],$previewNodes[$prodId]['offers']['seller'],'Preview keeps effective graph references');
$previewStatus=array_column($unsavedResult['status'],null,'name');
$t->check(str_contains(implode(' ',$previewStatus['prod-0001']['messages']),'offers.availability'),'Nested invalid value reported as omitted');
$invalid=$product;unset($invalid['fields']['name']);
$invalidResult=$previewGraph($invalid);$invalidStatus=array_column($invalidResult['status'],null,'name');
$t->same(null,$invalidResult['selected'],'Invalid required field omits selected node');
$t->check(in_array('Product requires a name.',$invalidStatus['prod-0001']['messages'],true),'Preview returns actual schema validation errors');
$off=$product;$off['enabled']=false;
$disabledResult=$previewGraph($off);$disabledStatus=array_column($disabledResult['status'],null,'name');
$t->same(null,$disabledResult['selected'],'Disabled unsaved mapping omitted');
$t->check(str_contains($disabledStatus['prod-0001']['messages'][0],'disabled'),'Disabled mapping reason reported');
$scopeResult=$previewGraph($product,$context3);$scopeStatus=array_column($scopeResult['status'],null,'name');
$t->check(str_contains($scopeStatus['prod-0001']['messages'][0],'scope'),'Inapplicable sample scope reported');
$localResult=$previewGraph($unsaved,$context,['prod-0001'=>['action'=>'disable']]);
$t->same(null,$localResult['selected'],'Saved local disable respected');
$replacement=$product;$replacement['fields']['name']=$static('Local override');
$localResult=$previewGraph($unsaved,$context,Config::overrides(['prod-0001'=>['action'=>'replace','mapping'=>$replacement]],$all));
$t->same('Local override',array_column($localResult['graph']['@graph'],null,'@id')[$prodId]['name'],'Saved local replacement respected');
$t->check(str_contains(implode(' ',array_column($localResult['status'],null,'name')['prod-0001']['messages']),'local replacement'),'Local replacement notice explains ignored central edit');
$newPreview=$mapping('preview-new1','person',['name'=>$static('New unsaved schema')]);
$newResult=$preview::generate($all,$previewRevision,'add','preview-new1',[$newPreview],$context,[]);
$t->check(isset(array_column($newResult['graph']['@graph'],null,'@id')[$newResult['selected']]),'Unsaved new mapping can preview before first save');
$rejectTransfer(fn()=>$preview::generate($all,'stale','edit',$product['id'],[$product],$context,[]),'Stale central revision rejected by preview');
$rejectTransfer(fn()=>$preview::generate($all,$previewRevision,'delete',$product['id'],[],$context,[]),'Preview rejects delete operations');
$rejectTransfer(fn()=>$preview::generate($all,$previewRevision,'edit',$product['id'],[$product,$org],$context,[]),'Preview rejects modifying unrelated mappings');
$restricted=$product;$restricted['fields']['name']=$source('site_option','secret');
$rejectTransfer(fn()=>$previewGraph($restricted),'Preview uses restricted-source validation');
$t->same($previewBefore,$GLOBALS['options'],'Preview attempts do not alter options');
$t->same($previewLocalBefore,$GLOBALS['local']??[],'Preview attempts do not alter local override metadata');

// v1.3: new schema families use the real configuration, resolver and graph.
$eventFields=['name'=>$static('Meteora festival'),'startDate'=>$static('2027-05-01T18:00:00+03:00'),'endDate'=>$static('2027-05-02T01:00:00+03:00'),
    'location'=>$object(['name'=>$static('Venue'),'address'=>$requiredBusiness['address']]),'image'=>$static(['10']),
    'eventStatus'=>$static('EventRescheduled'),'previousStartDate'=>$static('2027-04-30'),'organizer'=>$reference('org-00001'),
    'offers'=>$items([['name'=>$static('Free entry'),'price'=>$static(0),'priceCurrency'=>$static('EUR'),'availability'=>$static('InStock'),'validFrom'=>$static('2027-01-01')],['url'=>$static('https://example.test/tickets'),'validFrom'=>$static('2027-02-01')]]),
    'performer'=>$items([['@type'=>$static('PerformingGroup'),'name'=>$static('The band')],['name'=>$static('Solo artist')]])];
$eventRecord=$mapping('event-0001','event',$eventFields);
$eventNode=$familyGraph([$org,$eventRecord])['Event']??[];
$t->same('2027-05-01T18:00:00+03:00',$eventNode['startDate']??null,'Event preserves start timezone');
$t->same('2027-05-02T01:00:00+03:00',$eventNode['endDate']??null,'Event overnight end');
$t->same('2027-04-30',$eventNode['previousStartDate']??null,'Rescheduled event previous date');
$t->same('https://schema.org/EventRescheduled',$eventNode['eventStatus']??null,'Event status enum');
$t->same('PostalAddress',$eventNode['location']['address']['@type']??null,'Event nested physical venue');
$t->same(['@id'=>$orgId],$eventNode['organizer']??null,'Event organizer reference');
$t->same('0.00',$eventNode['offers'][0]['price']??null,'Free event price zero retained');
$t->same('https://schema.org/InStock',$eventNode['offers'][0]['availability']??null,'Ticket availability enum');
$t->same('2027-02-01',$eventNode['offers'][1]['validFrom']??null,'Future ticket sale without known price');
$t->check(!isset($eventNode['offers'][1]['price']),'Future ticket price not invented');
$t->same(['PerformingGroup','Person'],array_column($eventNode['performer']??[],'@type'),'Event performer types');
$badEvent=$eventRecord;unset($badEvent['fields']['location']);$t->check(!isset($familyGraph([$badEvent])['Event']),'Event missing venue suppressed');
$badEvent=$eventRecord;$badEvent['fields']['endDate']=$static('2027-01-01');$t->check(!isset($familyGraph([$badEvent])['Event']),'Event end before start suppressed');
$scheduled=$eventRecord;$scheduled['fields']['eventStatus']=$static('EventScheduled');$t->check(!isset($familyGraph([$scheduled])['Event']['previousStartDate']),'Previous date only emitted for rescheduling');
$badTicket=$eventRecord;$badTicket['fields']['offers']=$object(['price'=>$static(-1),'priceCurrency'=>$static('EUR')]);$t->check(!isset($familyGraph([$badTicket])['Event']['offers']),'Invalid ticket omitted without losing event');

$videoFields=['name'=>$static('Tour film'),'thumbnailUrl'=>$static(['10']),'uploadDate'=>$static('2026-11-30T10:00:00+02:00'),'description'=>$static('Film about Meteora'),
    'embedUrl'=>$static('https://example.test/embed/1'),'contentUrl'=>$static('https://example.test/movie.mp4'),'creator'=>$reference('org-00001'),'duration'=>$static('PT1M30S'),
    'expires'=>$static('2028-01-01'),'regionsAllowed'=>$static(['GR','us']),'interactionStatistic'=>$items([['interactionType'=>$static('WatchAction'),'userInteractionCount'=>$static(0)],['interactionType'=>$static('https://schema.org/LikeAction'),'userInteractionCount'=>$static(50)]]),
    'publication'=>$object(['isLiveBroadcast'=>$static(true),'startDate'=>$static('2026-11-30T09:00:00+02:00'),'endDate'=>$static('2026-11-30T10:00:00+02:00')]),
    'hasPart'=>$items([['name'=>$static('Intro'),'startOffset'=>$static(0),'endOffset'=>$static(15),'url'=>$static('https://example.test/watch?t=0')],['name'=>$static('Repeat'),'startOffset'=>$static(0),'url'=>$static('https://example.test/watch?t=0')],['name'=>$static('Tour'),'startOffset'=>$static(15),'url'=>$static('https://example.test/watch?t=15')]])];
$videoRecord=$mapping('video-0001','video_object',$videoFields);
$videoNode=$familyGraph([$org,$videoRecord])['VideoObject']??[];
$t->same(['https://example.test/image.jpg'],$videoNode['thumbnailUrl']??null,'Video thumbnail uses media ID');
$t->same('2026-11-30T10:00:00+02:00',$videoNode['uploadDate']??null,'Video upload timestamp');
$t->same(['@id'=>$orgId],$videoNode['creator']??null,'Video creator reference');
$t->same('PT1M30S',$videoNode['duration']??null,'ISO duration retained');
$t->same(['GR','US'],$videoNode['regionsAllowed']??null,'Video country code list');
$t->same(['@type'=>'WatchAction'],$videoNode['interactionStatistic'][0]['interactionType']??null,'Video action is nested Action');
$t->same(0,$videoNode['interactionStatistic'][0]['userInteractionCount']??null,'Zero views retained');
$t->same(['@type'=>'LikeAction'],$videoNode['interactionStatistic'][1]['interactionType']??null,'Full action URL normalized');
$t->same(true,$videoNode['publication']['isLiveBroadcast']??null,'Live broadcast boolean');
$t->same([0.0,15.0],array_column($videoNode['hasPart']??[],'startOffset'),'Duplicate chapter offsets omitted');
$seekVideo=$videoRecord;unset($seekVideo['fields']['hasPart']);$seekVideo['fields']['potentialAction']=$object(['target'=>$static('https://example.test/watch?t={seek_to_second_number}'),'startOffset-input'=>$static('required name=seek_to_second_number')]);
$t->same('https://example.test/watch?t={seek_to_second_number}',$familyGraph([$seekVideo])['VideoObject']['potentialAction']['target']??null,'Video seek template retains braces');
$badSeek=$seekVideo;$badSeek['fields']['potentialAction']['children']['target']=$static('javascript:{seek_to_second_number}');$t->check(!isset($familyGraph([$badSeek])['VideoObject']['potentialAction']),'Invalid seek URL omitted');
$badVideo=$videoRecord;unset($badVideo['fields']['uploadDate']);$t->check(!isset($familyGraph([$badVideo])['VideoObject']),'Video missing required date suppressed');
$badVideo=$videoRecord;$badVideo['fields']['duration']=$static('tomorrow');$t->check(!isset($familyGraph([$badVideo])['VideoObject']['duration']),'Invalid duration omitted');
$badVideo=$videoRecord;$badVideo['fields']['ineligibleRegion']=$static(['FR']);$t->check(!isset($familyGraph([$badVideo])['VideoObject']),'Contradictory video region rules rejected');

$rentalFields=['name'=>$static('Villa'),'identifier'=>$static('villa-unique-001'),'image'=>$static(['10','https://example.test/villa.jpg']),'address'=>$requiredBusiness['address'],
    'latitude'=>$static('39.70001'),'longitude'=>$static('21.60001'),'brand'=>$object(['name'=>$static('Villa brand')]),'additionalType'=>$static('Villa'),
    'checkinTime'=>$static('15:00'),'checkoutTime'=>$static('11:00'),'knowsLanguage'=>$static(['en','el']),
    'containsPlace'=>$object(['occupancy'=>$object(['value'=>$static(5)]),'additionalType'=>$static('EntirePlace'),'numberOfBathroomsTotal'=>$static('2.5'),'numberOfBedrooms'=>$static(3),'numberOfRooms'=>$static(4),
        'bed'=>$items([['numberOfBeds'=>$static(2),'typeOfBed'=>$static('Queen')]]),'floorSize'=>$object(['value'=>$static(80.5),'unitCode'=>$static('MTK')]),
        'amenityFeature'=>$items([['name'=>$static('wifi'),'value'=>$static(true)],['name'=>$static('pool'),'value'=>$static(false)],['name'=>$static('internetType'),'value'=>$static('Free')],['name'=>$static('licenseNum'),'value'=>$static('GR123')],['name'=>$static('parkingType'),'value'=>$static('invalid')]]),
        'petsAllowed'=>$static(false),'smokingAllowed'=>$static(false)]),
    'review'=>$object($reviewFields+['contentReferenceTime'=>$static('2026-10-01')]),'aggregateRating'=>$object(['ratingValue'=>$static(4.8),'ratingCount'=>$static(20)])];
$rentalRecord=$mapping('rental-001','vacation_rental',$rentalFields);
$rentalNode=$familyGraph([$rentalRecord])['VacationRental']??[];
$t->same('villa-unique-001',$rentalNode['identifier']??null,'Rental stable identifier');
$t->same(39.70001,$rentalNode['latitude']??null,'Rental direct coordinates');
$t->same(5,$rentalNode['containsPlace']['occupancy']['value']??null,'Rental maximum occupancy');
$t->same('EntirePlace',$rentalNode['containsPlace']['additionalType']??null,'Rental room enum');
$t->same(2.5,$rentalNode['containsPlace']['numberOfBathroomsTotal']??null,'Rental fractional bathrooms');
$t->same('Queen',$rentalNode['containsPlace']['bed'][0]['typeOfBed']??null,'Rental nested bed');
$t->same(['@type'=>'QuantitativeValue','value'=>80.5,'unitCode'=>'MTK'],$rentalNode['containsPlace']['floorSize']??null,'Rental floor area');
$t->same([true,false,'Free','GR123'],array_column($rentalNode['containsPlace']['amenityFeature']??[],'value'),'Rental amenities preserve booleans and details, omit invalid');
$t->same(false,$rentalNode['containsPlace']['petsAllowed']??null,'Rental false policy retained');
$t->same('2026-10-01',$rentalNode['review']['contentReferenceTime']??null,'Rental review stay date');
$t->same('15:00:00',$rentalNode['checkinTime']??null,'Rental check-in time');
$t->same(20,$rentalNode['aggregateRating']['ratingCount']??null,'Rental aggregate rating');
$badRental=$rentalRecord;$badRental['fields']['containsPlace']['children']['occupancy']['children']['value']=$static(0);$t->check(!isset($familyGraph([$badRental])['VacationRental']),'Rental missing positive occupancy suppressed');
$badRental=$rentalRecord;$badRental['fields']['latitude']=$static(91);$t->check(!isset($familyGraph([$badRental])['VacationRental']),'Rental invalid coordinates suppressed');
$geoRental=$rentalRecord;$geoRental['fields']['geo']=$object(['latitude'=>$static(39.70002),'longitude'=>$static(21.60002)]);$geoNode=$familyGraph([$geoRental])['VacationRental']??[];
$t->same(39.70002,$geoNode['geo']['latitude']??null,'Rental nested geo alternative');$t->check(!isset($geoNode['latitude']),'Rental avoids duplicate coordinate pairs');
$badRental=$rentalRecord;unset($badRental['fields']['review']['children']['datePublished']);$t->check(!isset($familyGraph([$badRental])['VacationRental']['review']),'Rental review without publication date omitted');
$t->check(SchemaRegistry::accepts('organization','vacation_rental')&&SchemaRegistry::accepts('lodging_business','vacation_rental'),'VacationRental inherits organization and lodging compatibility');

$destAttraction=$mapping('attraction-new','tourist_attraction',['name'=>$static('Monastery')]);
$destRecord=$mapping('dest-00001','tourist_destination',['name'=>$static('Meteora'),'touristType'=>$static(['Hikers','Families']),'includesAttraction'=>$reference('attraction-new'),'geo'=>$object(['latitude'=>$static(39.7),'longitude'=>$static(21.6)])]);
$destNodes=$familyGraph([$destRecord,$destAttraction]);$t->same(['Hikers','Families'],$destNodes['TouristDestination']['touristType']??null,'Destination audience list');
$t->same(['@id'=>$destNodes['TouristAttraction']['@id']??'missing'],$destNodes['TouristDestination']['includesAttraction']??null,'Destination attraction explicit reference');
$destRecord['fields']['includesAttraction']=$items([['name'=>$static('A')],['name'=>$static('B')]]);$t->same(['A','B'],array_column($familyGraph([$destRecord])['TouristDestination']['includesAttraction']??[],'name'),'Destination multiple nested attractions');
$profileFields=['mainEntity'=>$object(['@type'=>$static('Person'),'alternateName'=>$static('Guide handle'),'image'=>$static(['10']),'identifier'=>$static('guide-1'),'sameAs'=>$static(['https://example.test/guide']),
    'interactionStatistic'=>$object(['interactionType'=>$static('FollowAction'),'userInteractionCount'=>$static(50)]),'agentInteractionStatistic'=>$object(['interactionType'=>$static('WriteAction'),'userInteractionCount'=>$static(4)])]),'dateCreated'=>$static('2026-01-01'),'dateModified'=>$static('2026-11-30')];
$profileRecord=$mapping('profile-001','profile_page',$profileFields);$profileNode=$familyGraph([$profileRecord])['ProfilePage']??[];
$t->same('Person',$profileNode['mainEntity']['@type']??null,'Profile nested Person');$t->same('Guide handle',$profileNode['mainEntity']['alternateName']??null,'Profile accepts alternate name only');
$t->same('2026-01-01',$profileNode['dateCreated']??null,'Profile creation date');
$t->same(50,$profileNode['mainEntity']['interactionStatistic']['userInteractionCount']??null,'Profile received interactions');
$t->same(['@type'=>'WriteAction'],$profileNode['mainEntity']['agentInteractionStatistic']['interactionType']??null,'Profile performed interactions');
$profileRecord['fields']['mainEntity']=$reference('org-00001');$t->same(['@id'=>$orgId],$familyGraph([$profileRecord,$org])['ProfilePage']['mainEntity']??null,'Profile references existing organization');
$profileRecord['fields']['mainEntity']=$object(['description'=>$static('Missing name')]);$t->check(!isset($familyGraph([$profileRecord])['ProfilePage']),'Unnamed profile omitted');
foreach (['event','video_object','vacation_rental','tourist_destination','profile_page'] as $slug) {
    $t->check(isset(SchemaRegistry::selectableLabels()[$slug]),'New root available in editor: '.$slug);
}
$allNewBlueprints=[];foreach (SchemaRegistry::adminSelectable() as $class) {$allNewBlueprints[$class::slug()]=$class::blueprint()->toArray();}
$t->check(strlen(json_encode($allNewBlueprints,JSON_THROW_ON_ERROR))<2000000,'Expanded blueprints serialize without recursion');
$eventBlueprint=array_column($allNewBlueprints['event']['fields'],null,'key');
$t->same('datetime',$eventBlueprint['startDate']['type'],'Event date picker type');
$t->same(5,count($eventBlueprint['eventStatus']['choices']),'Event status static dropdown');
$t->same('image_list',array_column($allNewBlueprints['video_object']['fields'],null,'key')['thumbnailUrl']['type'],'Video thumbnail media picker');
$allNew=Config::mappings([$eventRecord,$videoRecord,$rentalRecord,$destRecord,$mapping('profile-001','profile_page',$profileFields)]);
$t->same($allNew,Config::mappings(json_decode(MappingTransfer::export($allNew),true)['mappings']),'All new mappings transfer without losing definitions');

// Hardening regressions: numeric ID keys, registry invalidation, source privacy, resource limits and persistence.
$numeric=$mapping('12345678','organization',['name'=>$static('Numeric ID')]);
$numericConfig=Config::mappings([$numeric]);
$t->same('https://example.test/#xseo-12345678',SchemaManager::graph($numericConfig,$context)[0]['@id']??null,'Numeric string mapping ID does not crash graph');
$numericOverrides=Config::overrides(['12345678'=>['action'=>'disable']],$numericConfig);
$t->same([],MappingRepository::effective($numericConfig,$numericOverrides,$context),'Numeric override key can disable inherited mapping');
$t->same([],MappingRepository::effective([['enabled'=>true,'scope'=>'global']],['invalid01'=>['action'=>'add','mapping'=>['schema'=>'person']]],$context),'Malformed stored mapping records ignored');
$numericRefs=SchemaRegistry::referenceSlugs('organization');
$t->check(in_array('travel_agency',$numericRefs,true),'Registry initially includes TravelAgency');
$GLOBALS['registry_filter']=static fn($classes)=>array_values(array_filter($classes,static fn($class)=>$class!==\XeniosSEO\Schema\Schemas\TravelAgency::class));
$t->same(null,SchemaRegistry::get('travel_agency'),'Registry cache respects removed extension class');
$t->check(!in_array('travel_agency',SchemaRegistry::referenceSlugs('organization'),true),'Reference choices invalidate when class list changes');
unset($GLOBALS['registry_filter']);
$t->same($numericRefs,SchemaRegistry::referenceSlugs('organization'),'Registry choices recover when filter is removed');
$t->check(SchemaRegistry::get('organization')!==SchemaRegistry::get('organization'),'Registry does not reuse schema instances');
$GLOBALS['acf']['flex']=['key'=>'field_flex','type'=>'flexible_content','layouts'=>[
    ['name'=>'public_section','sub_fields'=>[['name'=>'label','key'=>'field_label','type'=>'text'],['name'=>'password','key'=>'field_password','type'=>'password'],['name'=>'group','key'=>'field_group','type'=>'group','sub_fields'=>[['name'=>'secret','key'=>'field_nested_password','type'=>'password'],['name'=>'visible','key'=>'field_visible','type'=>'text']]]]],
]];
$GLOBALS['acf_values']['field_flex']=[['acf_fc_layout'=>'public_section','field_label'=>'Visible','field_password'=>'secret','field_group'=>['field_nested_password'=>'secret','field_visible'=>'Public'],'undeclared'=>'secret'],['acf_fc_layout'=>'unknown_layout','secret'=>'secret']];
$flexResolver=new SourceResolver();
$flex=fn($path)=>$flexResolver->resolve(['type'=>'acf_field','field'=>'flex','path'=>$path],$context);
$t->same('Visible',$flex('0.label'),'Flexible layout exposes declared public field names');
$t->same('Visible',$flex('0.field_label'),'Legacy flexible layout raw-key paths still work');
$t->same('Public',$flex('0.field_group.field_visible'),'Nested flexible raw-key paths preserved');
foreach (['0.password','0.field_password','0.group.secret','0.field_group.field_nested_password','0.undeclared','1.secret'] as $path) { $t->same(null,$flex($path),'Flexible layout blocks password or undeclared data: '.$path); }
$GLOBALS['acf']['clone_without_definitions']=['key'=>'field_clone','type'=>'clone'];$GLOBALS['acf_values']['field_clone']=['private'=>'secret'];
$t->same(null,$flexResolver->resolve(['type'=>'acf_field','field'=>'clone_without_definitions','path'=>'private'],$context),'Clone without field definitions fails closed');
$t->same(null,(new ValueNormalizer())->normalize(2,'boolean'),'Out-of-range numeric boolean not treated as false');
$t->same(null,(new ValueNormalizer())->normalize('1.9','boolean'),'Fractional numeric boolean not coerced to true');
$t->same(false,(new ValueNormalizer())->normalize(0,'boolean'),'Real false-valued amenity remains valid');
$GLOBALS['acf']['large_value']=['key'=>'field_large','type'=>'text'];$GLOBALS['acf_values']['field_large']=str_repeat('x',ValueNormalizer::MAX_VALUE_BYTES+1);
$oversized=$mapping('large-0001','organization',['name'=>$source('acf_field','large_value')]);
$diagnostics=[];$diagnose=static function($id,$messages)use(&$diagnostics){$diagnostics[$id]=$messages;};
$bounded=SchemaManager::graph(Config::mappings([$oversized,$numeric]),$context,$diagnose);
$t->same(['Numeric ID'],array_column($bounded,'name'),'Oversized dynamic source omits its own mapping while preserving valid next mapping');
$t->check(str_contains(implode(' ',$diagnostics['large-0001']??[]),'byte limit'),'Preview reports dynamic source byte limit');
$largeUrls=array_map(static fn($i)=>'https://example.test/'.$i,range(1,ValueNormalizer::MAX_LIST_ITEMS+10));
$listRecord=$mapping('list-00001','organization',['name'=>$static('Large list'),'sameAs'=>$static($largeUrls)]);
$t->same(ValueNormalizer::MAX_LIST_ITEMS,count(SchemaManager::graph(Config::mappings([$listRecord]),$context)[0]['sameAs']??[]),'Scalar URL list is capped');
// HTML hex escaping can expand a source string substantially; graph budget is measured after escaping.
$largeGraph=[];
for($i=1;$i<=12;$i++){ $largeGraph[]=$mapping('large-node-'.$i,'organization',['name'=>$static('Large '.$i),'description'=>$static(str_repeat('&',200000))]); }
$largeGraph[]=$mapping('after-large','tourist_trip',['name'=>$static('Valid trip'),'provider'=>['mode'=>'reference','reference'=>'large-node-12']]);
$diagnostics=[];$bounded=SchemaManager::graph(Config::mappings($largeGraph),$context,$diagnose);
$t->check(strlen(Renderer::markup($bounded))<=Renderer::MAX_GRAPH_BYTES+100 && count($bounded)<count($largeGraph),'Encoded frontend graph is bounded');
$t->check(str_contains(json_encode($diagnostics),'output limit'),'Graph overflow is reported by preview diagnostics');
$tripAfter=array_column($bounded,null,'@type')['TouristTrip']??[];
$t->check(($tripAfter['name']??null)==='Valid trip' && !isset($tripAfter['provider']),'Reference to graph-budget-omitted node is not emitted while independent trip survives');
$t->same('',Renderer::markup([['@type'=>'Organization','name'=>str_repeat('&',Renderer::MAX_GRAPH_BYTES)]]),'Renderer refuses direct oversized output');
$oversizedOverride=$mapping('oversize-local','organization',['name'=>$static(str_repeat('x',Config::MAX_BYTES))]);
try { Config::overrides(['oversize-local'=>['action'=>'add','mapping'=>$oversizedOverride]],[]);$t->check(false,'Normalized local size limit enforced'); }
catch(InvalidArgumentException $e) { $t->check(true,'Normalized local size limit enforced'); }
MappingRepository::save($numericConfig);
$GLOBALS['fail_schema_write']=true;
try { MappingRepository::save($all);$t->check(false,'Failed central write is not reported as success'); }catch(RuntimeException $e){$t->check(true,'Failed central write is not reported as success');}
try { MappingRepository::save([]);$t->check(false,'Failed central delete is not reported as success'); }catch(RuntimeException $e){$t->check(true,'Failed central delete is not reported as success');}
$t->same($numericConfig,MappingRepository::all(),'Failed storage operation leaves existing mappings unchanged');
MappingRepository::save($numericConfig); // No-op is valid even if WP returns false.
$t->same($numericConfig,MappingRepository::all(),'Unchanged mapping save succeeds');
unset($GLOBALS['fail_schema_write']);
MappingRepository::save([]);
function update_post_meta($id,$key,$value) { if (empty($GLOBALS['fail_local_write'])) { $GLOBALS['local']=$value; } }
function update_term_meta($id,$key,$value) { if (empty($GLOBALS['fail_local_write'])) { $GLOBALS['term_local']=$value; } }
function delete_post_meta($id,$key) { if (empty($GLOBALS['fail_local_write'])) { unset($GLOBALS['local']); } }
function delete_term_meta($id,$key) { if (empty($GLOBALS['fail_local_write'])) { unset($GLOBALS['term_local']); } }
function metadata_exists($kind,$id,$key) { return isset($GLOBALS[$kind==='post'?'local':'term_local']); }
foreach ([new WP_Post(),new WP_Term()] as $obj) {
    MappingRepository::saveLocal($obj,$numericOverrides);
    $t->same($numericOverrides,MappingRepository::local($obj),'Local override save verified');
    $GLOBALS['fail_local_write']=true;
    try { MappingRepository::saveLocal($obj,[]);$t->check(false,'Failed local clear rejected'); }catch(RuntimeException $e){$t->check(true,'Failed local clear rejected');}
    try { MappingRepository::saveLocal($obj,["12345678"=>["action"=>"replace","mapping"=>$numeric]]);$t->check(false,'Failed local update rejected'); }catch(RuntimeException $e){$t->check(true,'Failed local update rejected');}
    unset($GLOBALS['fail_local_write']);
    MappingRepository::saveLocal($obj,[]);
    $t->same([],MappingRepository::local($obj),'Local clearing preserves sparse storage');
}
// ACF Google Map adapters resolve independent nested nodes through the existing engine.
$mapSource = static fn($type, $field) => ['mode'=>'acf_google_map','source'=>['type'=>$type,'field'=>$field]];
$addressMap = ['street_name'=>'<b>Patriarchou Dimitriou</b>', 'street_number'=>'2', 'city'=>'Kalambaka', 'state'=>'Thessaly', 'post_code'=>'04220', 'country_short'=>'gr', 'country'=>'Greece', 'lat'=>39.7, 'lng'=>21.6, 'address'=>'Formatted address', 'name'=>'Not the street', '@id'=>'untrusted'];
$geoMap = ['lat'=>'40.1234','lng'=>0,'city'=>'Another city'];
$GLOBALS['acf']['address_map'] = ['key'=>'field_address_map','type'=>'google_map'];
$GLOBALS['acf']['geo_map'] = ['key'=>'field_geo_map','type'=>'google_map'];
$GLOBALS['acf']['not_map'] = ['key'=>'field_not_map','type'=>'text'];
$GLOBALS['acf_values']['field_address_map']=$addressMap;
$GLOBALS['acf_values']['field_geo_map']=$geoMap;
$GLOBALS['acf_values']['field_not_map']=$addressMap;
$locationMapping=$mapping('map-00001','tourist_attraction',['name'=>$static('A place'),'address'=>$mapSource('acf_field','address_map'),'geo'=>$mapSource('acf_field','geo_map')],'post_type','tour');
$locationConfig=Config::mappings([$locationMapping]);
$t->same($locationMapping,$locationConfig['map-00001'],'Map adapter sources round trip independently');
// The real WordPress integration fixture supplies the same keys in a different
// order. Validation must yield the identical canonical record and sources.
$reorderedLocation = ['id'=>$locationMapping['id'], 'schema'=>$locationMapping['schema'], 'name'=>$locationMapping['name'], 'fields'=>$locationMapping['fields'], 'scope'=>$locationMapping['scope'], 'target'=>$locationMapping['target'], 'enabled'=>$locationMapping['enabled']];
$t->same($locationConfig, Config::mappings([$reorderedLocation]), 'Unordered map adapter input normalizes to the same mapping configuration');
$locationNode=SchemaManager::graph($locationConfig,$context)[0];
$expectedAddress=['@type'=>'PostalAddress','streetAddress'=>'Patriarchou Dimitriou 2','addressLocality'=>'Kalambaka','addressRegion'=>'Thessaly','postalCode'=>'04220','addressCountry'=>'GR'];
$t->same($expectedAddress,$locationNode['address']??null,'PostalAddress extracts only declared components and preserves postal code zeros');
$t->same(['@type'=>'GeoCoordinates','latitude'=>40.1234,'longitude'=>0.0],$locationNode['geo']??null,'Coordinates independently use a different ACF field and preserve zero');
$addressOnly=$locationMapping;unset($addressOnly['fields']['geo']);
$geoOnly=$locationMapping;unset($geoOnly['fields']['address']);
$t->check(!isset(SchemaManager::graph(Config::mappings([$addressOnly]),$context)[0]['geo']),'Address adapter never creates geo automatically');
$t->check(!isset(SchemaManager::graph(Config::mappings([$geoOnly]),$context)[0]['address']),'Geo adapter never creates address automatically');
$shared=$locationMapping;$shared['fields']['geo']=$mapSource('acf_field','address_map');
$GLOBALS['field_reads']=[];$sharedNode=SchemaManager::graph(Config::mappings([$shared]),$context)[0];
$t->same(['field_address_map'],$GLOBALS['field_reads'],'Two explicitly selected identical map sources share a request-local read');
$t->same(39.7,$sharedNode['geo']['latitude']??null,'Selecting the same field explicitly also works');
$business=$locationMapping;$business['schema']='local_business';
$t->same($expectedAddress,SchemaManager::graph(Config::mappings([$business]),$context)[0]['address']??null,'LocalBusiness accepts automatically mapped required address');
$mapOrg=$mapping('map-org01','organization',['name'=>$static('Mapped organization'),'address'=>$mapSource('acf_option_field','address_map')]);
$GLOBALS['acf_by_object']['option']['field_address_map']=['street_name'=>'Office Street','city'=>'Office City','country'=>'Greece'];
$GLOBALS['acf_read_objects']=[];
$orgMapNode=SchemaManager::graph(Config::mappings([$mapOrg]),$context)[0];
$t->same(['@type'=>'PostalAddress','streetAddress'=>'Office Street','addressLocality'=>'Office City','addressCountry'=>'Greece'],$orgMapNode['address']??null,'Organization allowSingle address uses explicit ACF options source');
$t->same([['field_address_map','option']],$GLOBALS['acf_read_objects'],'Options map reads default ACF options storage only');
$t->same('https://example.test/#xseo-map-org01',$orgMapNode['@id'],'Global options map preserves site-wide schema identity');
$termMap=$locationMapping;$termMap['scope']='taxonomy';$termMap['target']='destination';
$GLOBALS['acf_by_object']['term_7']['field_address_map']=['city'=>'Term city','country_short'=>'GR'];
$mapTermContext=array_replace($context,['kind'=>'term','post'=>null,'term'=>new WP_Term()]);
$GLOBALS['acf_read_objects']=[];$termNode=SchemaManager::graph(Config::mappings([$termMap]),$mapTermContext)[0];
$t->same('Term city',$termNode['address']['addressLocality']??null,'Taxonomy maps resolve term ACF values');
$t->same([['field_address_map','term_7'],['field_geo_map','term_7']],$GLOBALS['acf_read_objects'],'Each taxonomy map uses the selected term');
$partial=$addressMap;
foreach (['street_name','street_number','city','state','country_short','post_code'] as $key) { unset($partial[$key]); }
$partial['street_name_short']='Road';$partial['state_short']='TH';
$GLOBALS['acf_values']['field_address_map']=$partial;
$t->same(['@type'=>'PostalAddress','streetAddress'=>'Road','addressRegion'=>'TH','addressCountry'=>'Greece'],SchemaManager::graph($locationConfig,$context)[0]['address']??null,'Partial map uses available short forms and omits missing components');
$GLOBALS['acf_values']['field_address_map']=['address'=>'Legacy, formatted address','lat'=>39.7,'lng'=>21.6];
$t->check(!isset(SchemaManager::graph($locationConfig,$context)[0]['address']),'Legacy map does not fabricate address components from formatted text');
$t->same([],SchemaManager::graph(Config::mappings([$business]),$context),'Required address still uses parent validation');
$GLOBALS['acf_values']['field_address_map']=['city'=>['invalid'],'state'=>false,'country_short'=>'invalid','street_number'=>'5','post_code'=>'0'];
$t->same(['@type'=>'PostalAddress','postalCode'=>'0'],SchemaManager::graph($locationConfig,$context)[0]['address']??null,'Malformed components ignored without dropping valid zero postal code');
$GLOBALS['acf_values']['field_address_map']=$addressMap;
foreach ([null, false, 'not a map', ['lat'=>0], ['lat'=>0,'lng'=>181], ['lat'=>91,'lng'=>0], ['lat'=>NAN,'lng'=>0], ['lat'=>0,'lng'=>INF], ['lat'=>true,'lng'=>0], ['lat'=>[],'lng'=>0]] as $i=>$badMap) {
    $GLOBALS['acf_values']['field_geo_map']=$badMap;
    $node=SchemaManager::graph($locationConfig,$context)[0];
    $t->check(!isset($node['geo']) && isset($node['address']),'Invalid/missing coordinates omitted without affecting address (case '.$i.')');
}
$GLOBALS['acf_values']['field_geo_map']=['lat'=>0,'lng'=>'0'];
$t->same(['@type'=>'GeoCoordinates','latitude'=>0.0,'longitude'=>0.0],SchemaManager::graph($locationConfig,$context)[0]['geo']??null,'Both zero coordinates are valid');
$GLOBALS['acf_values']['field_geo_map']=$geoMap;
foreach (['not_map','secret','missing_map'] as $fieldName) {
    $invalidMap=$locationMapping;$invalidMap['fields']['address']=$mapSource('acf_field',$fieldName);
    $GLOBALS['field_reads']=[];$node=SchemaManager::graph(Config::mappings([$invalidMap]),$context)[0];
    $t->check(!isset($node['address']) && $GLOBALS['field_reads']===['field_geo_map'],'Unregistered, password or wrong ACF type is not read: '.$fieldName);
}
$invalidOption=$mapOrg;$invalidOption['fields']['address']=$mapSource('acf_option_field','not_map');
$t->check(!isset(SchemaManager::graph(Config::mappings([$invalidOption]),$context)[0]['address']),'Options adapter also rejects non-map fields');
$t->same(null,(new SourceResolver())->resolve(['type'=>'acf_option_field','field'=>'address_map'],$context),'Options source is not available to ordinary scalar mappings');
// Nested repeater object fields use their own selected subfields from filtered raw rows.
$GLOBALS['acf']['map_repeater']=['key'=>'field_map_repeater','type'=>'repeater','sub_fields'=>[
    ['key'=>'field_department_name','name'=>'name','type'=>'text'], ['key'=>'field_address_row','name'=>'address_map','type'=>'google_map'],
    ['key'=>'field_geo_row','name'=>'geo_map','type'=>'google_map'], ['key'=>'field_private_map','name'=>'private_map','type'=>'password']]];
$GLOBALS['acf_values']['field_map_repeater']=[['field_department_name'=>'Branch One','field_address_row'=>['city'=>'One'],'field_geo_row'=>['lat'=>1,'lng'=>2],'field_private_map'=>$addressMap],['field_department_name'=>'Branch Two','field_address_row'=>['city'=>'Two'],'field_geo_row'=>['lat'=>3,'lng'=>4],'field_private_map'=>$addressMap]];
$branch=$business;$branch['fields']['department']=['mode'=>'foreach','source'=>['type'=>'acf_repeater','field'=>'map_repeater'],'children'=>['name'=>$source('acf_sub_field','name'),'address'=>$mapSource('acf_sub_field','address_map'),'geo'=>$mapSource('acf_sub_field','geo_map')]];
$branchNode=SchemaManager::graph(Config::mappings([$branch]),$context)[0];
$t->same('One',$branchNode['department'][0]['address']['addressLocality']??null,'Nested repeater address uses first row');
$t->same(4.0,$branchNode['department'][1]['geo']['longitude']??null,'Nested repeater geo uses second row');
$branch['fields']['department']['children']['geo']=$mapSource('acf_sub_field','private_map');
$t->check(!isset(SchemaManager::graph(Config::mappings([$branch]),$context)[0]['department'][0]['geo']),'Password subfield cannot become a map adapter source');
// Validation, transfer, local override, and unsaved preview share the adapter mode.
$badConfigs=[];
$invalid=$locationMapping;$invalid['fields']['name']=$mapSource('acf_field','address_map');$badConfigs[]=$invalid;
$invalid=$product;$invalid['fields']['offers']=$mapSource('acf_field','address_map');$badConfigs[]=$invalid;
$invalid=$locationMapping;$invalid['fields']['address']=$mapSource('static','address_map');$badConfigs[]=$invalid;
$invalid=$locationMapping;$invalid['fields']['address']['source']['path']='city';$badConfigs[]=$invalid;
$invalid=$locationMapping;$invalid['fields']['name']=$source('acf_option_field','address_map');$badConfigs[]=$invalid;
foreach ($badConfigs as $i=>$invalid) {
    try { Config::mappings([$invalid]);$t->check(false,'Invalid adapter config rejected ('.$i.')'); } catch(InvalidArgumentException $e) { $t->check(true,'Invalid adapter config rejected ('.$i.')'); }
}
$adapterPlan=MappingTransfer::plan([],MappingRepository::revision([]),MappingTransfer::export($locationConfig));
$t->same($locationMapping['fields'],$adapterPlan['mappings']['map-00001']['fields'],'Export/import retains independent ACF selectors');
$t->same(false,$adapterPlan['mappings']['map-00001']['enabled'],'Imported adapter mapping remains disabled for review');
$t->same(0,$adapterPlan['reset'],'Adapter selectors are not mistaken for media IDs');
$adapterLocal=Config::overrides(['map-00001'=>['action'=>'replace','mapping'=>$locationMapping]],$locationConfig);
$t->same($locationMapping['fields'],$adapterLocal['map-00001']['mapping']['fields'],'Local replacement retains adapter configuration');
$optionsBefore=$GLOBALS['options'];
$preview=\XeniosSEO\Schema\Core\Preview::generate($locationConfig,MappingRepository::revision($locationConfig),'edit','map-00001',[$locationMapping],$context,[]);
$t->same(SchemaManager::graph($locationConfig,$context),$preview['graph']['@graph'],'Preview emits same adapter graph as frontend');
$t->same($optionsBefore,$GLOBALS['options'],'Adapter preview does not persist data');
$fields=array_column((new \XeniosSEO\Schema\Schemas\TouristAttraction())::blueprint()->toArray()['fields'],null,'key');
$t->check(isset($fields['address']['objectAdapters']['acf_google_map'],$fields['geo']['objectAdapters']['acf_google_map'])&&!isset($fields['name']['objectAdapters']),'Blueprint exposes adapter only on supported typed objects');
$t->finish();
