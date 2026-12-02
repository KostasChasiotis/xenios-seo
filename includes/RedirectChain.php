<?php
declare(strict_types=1);
namespace XeniosSEO;
if (! defined('ABSPATH')) exit;

/** Administrator-only, bounded static analysis. Never fetches a destination. */
final class RedirectChain
{
    const BATCH=50;
    const MAX_APPLY=50;

    public static function review(array $first, ?bool $hasQueryRules=null): ?array
    {
        if (!$first['enabled']||$first['owner_kind']!==''||$first['match_type']!=='exact') return null;
        [$path,$query]=array_pad(explode('?',$first['source'],2),2,'');
        $request=['path'=>$path,'query'=>$query];
        if (RedirectRule::protected($request)) return null;
        $chain=[];$steps=['/'.$first['source']];$seen=[$path."\0".$query=>true];
        $row=$first;$safe=in_array((int)$first['code'],[301,308],true)&&$query==='';$issue='';$last='';
        while (true) {
            $chain[]=$row;
            if ($row['match_type']!=='exact'||$row['owner_kind']!==''||str_contains($row['source'],'?')||(int)$row['code']!==(int)$first['code']||(bool)$row['forward_query']!==(bool)$first['forward_query']) $safe=false;
            $captures=RedirectRule::matches($row,$request);
            $last=$captures===null?null:RedirectRule::destination($row,$request,$captures);
            if ($last===null) {$issue='Invalid destination.';$safe=false;break;}
            if ((int)$row['code']>=400) {$steps[]='HTTP '.(int)$row['code'];$safe=false;break;}
            $steps[]=$last;
            if (str_contains($last,'?')||str_contains($last,'#')) $safe=false;
            $local=RedirectRule::local($last);
            if ($local===null) {$safe=false;break;}
            // Legacy absolute URLs may use a different scheme or explicit default port.
            // Shortening must not silently change the URL that the chain emits.
            $relative=RedirectRule::relativeDestination($last,home_url('/'));
            if ($relative===null||home_url($relative)!==$last) $safe=false;
            $fingerprint=$local['path']."\0".$local['query'];
            if (isset($seen[$fingerprint])) {$issue='Redirect loop detected.';$safe=false;break;}
            $seen[$fingerprint]=true;
            $next=Redirects::find($local,false);
            if (!$next) break;
            if (count($chain)>=Redirects::MAX_HOPS) {$issue='Redirect chain exceeds the safe hop limit.';$safe=false;break;}
            $request=$local;$row=$next;
        }
        if (count($chain)<2&&$issue==='') return null;
        if ($safe&&$first['forward_query']&&($hasQueryRules??Redirects::hasQueryRules())) $safe=false;
        $target=$safe&&is_string($last)?RedirectRule::relativeDestination($last,home_url('/')):null;
        $safe=$safe&&$target!==null;
        $revision=hash('sha256',serialize([$chain,$steps,$target,$safe]));
        return ['id'=>(int)$first['id'],'steps'=>$steps,'hops'=>count($chain),'safe'=>$safe,'target'=>$safe?$target:'',
            'revision'=>$revision,'error'=>$issue!=='','message'=>$issue!==''?$issue:($safe?'Safe to shorten.':'Manual review required: mixed status, pattern, query handling, fragment, external destination or temporary redirect.')];
    }

    public static function batch(int $cursor): array
    {
        $rows=Redirects::chainRows($cursor,self::BATCH);$items=[];$patterns=0;$aliases=0;
        $hasQueryRules=Redirects::hasQueryRules();
        foreach ($rows as $row) {
            $cursor=(int)$row['id'];
            if (!$row['enabled']) continue;
            if ($row['owner_kind']!=='') {$aliases++;continue;}
            if ($row['match_type']!=='exact') {$patterns++;continue;}
            if ($result=self::review($row,$hasQueryRules)) $items[]=$result;
        }
        return ['items'=>$items,'scanned'=>count($rows),'patterns'=>$patterns,'aliases'=>$aliases,'cursor'=>$cursor,'done'=>count($rows)<self::BATCH];
    }

    /** Require the reviewed revision; reject changed or no-longer-safe plans. */
    public static function optimize(int $id,string $revision): bool
    {
        $row=Redirects::get($id);
        if (!$row||!preg_match('/^[a-f0-9]{64}$/D',$revision)) return false;
        $plan=self::review($row);
        if (!$plan||!$plan['safe']||!hash_equals($plan['revision'],$revision)) return false;
        $input=$row;$input['destination']=$plan['target'];
        $prepared=Redirects::prepare($input,$id);
        if ($prepared['warning']!=='') return false;
        return Redirects::replaceDestination($row,$prepared['row']['destination']);
    }
}
