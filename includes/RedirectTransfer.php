<?php
declare(strict_types=1);
namespace XeniosSEO;
if (! defined('ABSPATH')) exit;

/** Additive, stateless import of existing Rank Math rows and portable CSV. */
final class RedirectTransfer
{
    const BATCH=10;
    const SOURCE_BUDGET=100;
    const MAX_CSV_BYTES=2097152;
    const MAX_CSV_ROWS=1000;
    const COLUMNS=['source','match_type','destination','code','enabled','ignore_case','forward_query'];

    public static function report(): array {return ['counts'=>['records'=>0,'ready'=>0,'imported'=>0,'unchanged'=>0,'conflicts'=>0,'skipped'=>0,'invalid'=>0],'issues'=>[]];}
    private static function issue(array &$report,string $label,string $message,string $kind='invalid'): void
    {
        $report['counts'][$kind]++;
        if (count($report['issues'])<500) $report['issues'][]=$label.': '.$message;
    }
    private static function same(array $a,array $b): bool
    {
        foreach (array_merge(self::COLUMNS,['source_key']) as $key) {
            // Old absolute rules may be equivalent to newly imported relative destinations.
            if ($key==='destination'&&str_starts_with((string)$b[$key],'/')&&(string)$a[$key]===home_url((string)$b[$key])) continue;
            if ((string)$a[$key]!== (string)$b[$key]) return false;
        }
        return ($a['owner_kind']??'')===($b['owner_kind']??'');
    }
    public static function importRule(array $input,bool $apply,array &$report,array &$seen,string $label): bool
    {
        try {
            $row=RedirectRule::normalize($input)+['owner_kind'=>'','owner_id'=>0];
            $existing=$seen[$row['source_key']]??Redirects::byKey($row['source_key']);
            if ($existing) {
                if (self::same($existing,$row)) {$report['counts']['unchanged']++;return true;}
                self::issue($report,$label,'Matching source already exists; existing rule preserved.','conflicts');
                return false;
            }
            $prepared=Redirects::prepare($input);
            if ($apply) {Redirects::store($prepared['row']);$report['counts']['imported']++;}
            else $report['counts']['ready']++;
            $seen[$row['source_key']]=$row;
            if ($prepared['warning']!==''&&count($report['issues'])<500) $report['issues'][]=$label.': '.$prepared['warning'];
            return true;
        } catch (\InvalidArgumentException $e) {self::issue($report,$label,$e->getMessage());return false;}
        // DB failure aborts the batch; no false successful migration reports.
    }

    public static function rankMathTable(): string {global $wpdb;return $wpdb->prefix.'rank_math_redirections';}
    public static function rankMathAvailable(): bool
    {
        global $wpdb;$table=self::rankMathTable();return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($table)))===$table;
    }
    /** Decode only arrays/scalars, never instantiate source-plugin classes. */
    public static function rankMathSources($raw): array
    {
        if (!is_string($raw)||strlen($raw)>1048576) throw new \InvalidArgumentException('Malformed or oversized source list.');
        $sources=@unserialize($raw,['allowed_classes'=>false,'max_depth'=>8]);
        if (!is_array($sources)||!$sources||count($sources)>250) throw new \InvalidArgumentException('Invalid source list (maximum 250 sources per source record).');
        return $sources;
    }
    public static function rankMathRule(array $record,$source,string $originalBase='',array $approved=[]): array
    {
        if (!is_array($source)||!is_string($source['pattern']??null)) throw new \InvalidArgumentException('Invalid source pattern.');
        $type=$source['comparison']??'exact';
        if (!in_array($type,RedirectRule::TYPES,true)) throw new \InvalidArgumentException('Unsupported Rank Math comparison.');
        $pattern=$source['pattern'];$destination=(string)($record['url_to']??'');
        if ($type==='regex') {
            // Rank Math's matcher unescapes its stored regex. Our matcher substitutes
            // captures into the full destination, so only anchored patterns migrate safely.
            $pattern=stripslashes($pattern);
            if (!str_starts_with($pattern,'^')||!(str_ends_with($pattern,'$')||str_ends_with($pattern,'\\z'))) throw new \InvalidArgumentException('Unanchored regex requires manual review; replacement semantics differ.');
            $destination=preg_replace('/\\\\([0-9]{1,2})/','\$$1',$destination);
        }
        if ($type!=='exact'&&$type!=='regex'&&str_contains($pattern,'?')) throw new \InvalidArgumentException('Query-specific non-exact rule requires manual review.');
        $forward=(int)($record['header_code']??0)<400;
        $portable=false;$review=null;
        $bases=array_values(array_filter([home_url('/'),RedirectRule::stagingBase(),$originalBase]));
        if ($forward) {
            $relative=null;
            foreach ($bases as $base) {
                $relative=RedirectRule::relativeDestination($destination,$base,$type==='regex');
                if ($relative!==null) break;
            }
            if ($relative===null&&!str_starts_with($destination,'/')) {
                $origin=RedirectRule::reviewOrigin($destination);
                if ($origin!==null) {
                    $candidate=RedirectRule::relativeDestination($destination,$origin,$type==='regex');
                    if ($candidate!==null) {
                        $review=['origin'=>$origin,'example'=>$destination,'relative'=>$candidate];
                        if (in_array($origin,$approved,true)) {$relative=$candidate;$bases[]=$origin;}
                    }
                }
            }
            if ($relative!==null) {$destination=$relative;$portable=true;}
        }
        // Absolute exact sources from approved site bases are portable too. Do not rewrite patterns.
        if ($type==='exact'&&preg_match('~^https?://~i',$pattern)&&!str_contains($pattern,'#')&&RedirectRule::local($pattern)===null) {
            foreach ($bases as $base) {
                $relative=RedirectRule::relativeDestination($pattern,$base);
                if ($relative!==null) {$pattern=$relative;break;}
            }
        }
        $external=$forward&&!str_starts_with($destination,'/')&&RedirectRule::local($destination)===null;
        if ($external) $forward=false;
        return ['input'=>['source'=>$pattern,'match_type'=>$type,'destination'=>$destination,'code'=>$record['header_code']??'', 'enabled'=>($record['status']??'')==='active','ignore_case'=>($source['ignore']??'')==='case','forward_query'=>$forward], 'notice'=>$external?'External destination: query forwarding disabled for safety.':'','portable'=>$portable,'review'=>$review];
    }
    /** Only explicit validated origin keys; no wildcard matching or persisted review data. */
    public static function approvedOrigins(string $json): array
    {
        if ($json==='') return [];
        if (strlen($json)>80000) throw new \InvalidArgumentException('Too many destination domains.');
        $items=json_decode($json,false,4);
        if (!is_array($items)||!array_is_list($items)||count($items)>250) throw new \InvalidArgumentException('Invalid domain review selection.');
        foreach ($items as $item) {
            if (!is_string($item)||RedirectRule::reviewOrigin($item)!==$item||RedirectRule::importBase($item)!==$item) throw new \InvalidArgumentException('Invalid destination domain.');
        }
        return array_values(array_unique($items));
    }
    public static function rankMathBatch(bool $apply,int $cursor,int $offset=0,string $originalBase='',array $approved=[]): array
    {
        $originalBase=RedirectRule::importBase($originalBase);
        if (!self::rankMathAvailable()) throw new \RuntimeException('Rank Math redirect table was not found.');
        global $wpdb;
        $rows=$wpdb->get_results($wpdb->prepare('SELECT id,CASE WHEN OCTET_LENGTH(sources)<=1048576 THEN sources ELSE NULL END AS sources,url_to,header_code,status FROM '.self::rankMathTable().' WHERE id>%d ORDER BY id ASC LIMIT '.self::BATCH,$cursor),ARRAY_A);
        if ($wpdb->last_error!==''||!is_array($rows)) throw new \RuntimeException('Unable to read Rank Math redirects.');
        $report=self::report();$report['domains']=[];$report['counts']['portable_destinations']=0;$report['counts']['external_query_disabled']=0;$seen=[];$processed=0;
        foreach ($rows as $record) {
            $id=(int)$record['id'];
            if ($offset===0) $report['counts']['records']++;
            if ($record['status']==='trashed') {$report['counts']['skipped']++;$cursor=$id;$offset=0;continue;}
            if (!in_array($record['status'],['active','inactive'],true)) {self::issue($report,'Rank Math #'.$id,'Unknown redirect status.');$cursor=$id;$offset=0;continue;}
            try {$sources=array_values(self::rankMathSources($record['sources']));}
            catch (\InvalidArgumentException $e) {self::issue($report,'Rank Math #'.$id,$e->getMessage());$cursor=$id;$offset=0;continue;}
            for ($index=$offset;$index<count($sources);$index++) {
                if ($processed>=self::SOURCE_BUDGET) return $report+['cursor'=>$cursor,'offset'=>$index,'done'=>false];
                $processed++;$label='Rank Math #'.$id.' / source '.($index+1);
                try {$converted=self::rankMathRule($record,$sources[$index],$originalBase,$approved);}
                catch (\InvalidArgumentException $e) {self::issue($report,$label,$e->getMessage());continue;}
                if ($converted['review']!==null) {
                    $domain=$converted['review'];$key=$domain['origin'];
                    if (!isset($report['domains'][$key])) $report['domains'][$key]=$domain+['count'=>0];
                    $report['domains'][$key]['count']++;
                }
                if (self::importRule($converted['input'],$apply,$report,$seen,$label)) {
                    if ($converted['portable']) $report['counts']['portable_destinations']++;
                    if ($converted['notice']!=='') $report['counts']['external_query_disabled']++;
                }
            }
            $cursor=$id;$offset=0;
            if ($processed>=self::SOURCE_BUDGET) return $report+['cursor'=>$cursor,'offset'=>0,'done'=>false];
        }
        return $report+['cursor'=>$cursor,'offset'=>0,'done'=>count($rows)<self::BATCH];
    }

    public static function displaySource(array $row): string {return $row['match_type']==='regex'?$row['source']:'/'.$row['source'];}
    /** Spreadsheet-safe CSV cells. Leading apostrophes are escaped reversibly. */
    public static function csvEscape(string $cell): string {return preg_match('/^[\x00-\x20]*[=+@\-\x27]/',$cell)||preg_match('/^[\t\r\n]/',$cell)?"'".$cell:$cell;}
    public static function csvUnescape(string $cell): string {return str_starts_with($cell,"'")&&self::csvEscape(substr($cell,1))===$cell?substr($cell,1):$cell;}
    public static function csvRow(array $row): array
    {
        $row['source']=self::displaySource($row);$row['destination']=Redirects::displayDestination($row);
        if ($row['owner_kind']!==''&&Redirects::ownerUrl($row['owner_kind'],(int)$row['owner_id'])===null) $row['enabled']=0;
        return array_map(static fn($key)=>self::csvEscape((string)$row[$key]),self::COLUMNS);
    }
    /** Parse/validate the entire upload first; a truncated file never partially imports. */
    public static function parseCsv($stream): array
    {
        $header=fgetcsv($stream,0,',','"','');
        if (!is_array($header)) throw new \InvalidArgumentException('CSV is empty.');
        $header[0]=preg_replace('/^\xEF\xBB\xBF/','',(string)$header[0]);
        if (count($header)!==count(self::COLUMNS)||array_diff(self::COLUMNS,$header)||count(array_unique($header))!==count($header)) throw new \InvalidArgumentException('Use the Xenios CSV header: '.implode(', ',self::COLUMNS).'.');
        $rows=[];
        while (($cells=fgetcsv($stream,0,',','"',''))!==false) {
            if ($cells===[null]) continue;
            if (count($cells)!==count($header)||in_array(null,$cells,true)) throw new \InvalidArgumentException('Invalid CSV column count.');
            if (count($rows)>=self::MAX_CSV_ROWS) throw new \InvalidArgumentException('CSV exceeds 1000 rows; split it into smaller files.');
            $rows[]=array_combine($header,array_map([self::class,'csvUnescape'],$cells));
        }
        if (!feof($stream)) throw new \InvalidArgumentException('CSV could not be read completely.');
        return $rows;
    }
    public static function importCsv(array $rows,bool $apply): array
    {
        $report=self::report();$seen=[];
        foreach ($rows as $index=>$row) {
            $report['counts']['records']++;
            if (!in_array($row['enabled'],['0','1'],true)||!in_array($row['ignore_case'],['0','1'],true)||!in_array($row['forward_query'],['0','1'],true)) {self::issue($report,'CSV row '.($index+2),'Boolean fields must be 0 or 1.');continue;}
            self::importRule($row,$apply,$report,$seen,'CSV row '.($index+2));
        }
        return $report;
    }
}
