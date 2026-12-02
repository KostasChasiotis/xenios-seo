<?php
declare(strict_types=1);
namespace XeniosSEO;
if (! defined('ABSPATH')) exit;

/** Pure, bounded URL/rule validation. Paths are relative to the site's home URL. */
final class RedirectRule
{
    const TYPES = ['exact','start','end','contains','regex'];
    const CODES = [301,302,307,308,410,451];
    const MAX_URL = 4096;
    const MAX_PATTERN = 512;

    private static function text($v, int $max): string
    {
        if (! is_string($v) || strlen($v) > $max || preg_match('/[\x00-\x20\x7f]/', $v) || ! preg_match('//u', $v)) throw new \InvalidArgumentException('Invalid URL or pattern length/characters.');
        return $v;
    }

    /** Decode unreserved characters and UTF-8 bytes only. Never decode separators. */
    public static function path(string $path): ?string
    {
        if (strlen($path) > self::MAX_URL || preg_match('/[\x00-\x20\x7f\\\\?#]|%(?![0-9a-f]{2})|%(?:0[0-9a-f]|1[0-9a-f]|7f|5c)/i', $path)) return null;
        if (str_starts_with($path,'//')) return null;
        $path = preg_replace_callback('/%([0-9a-f]{2})/i', static function ($m) {
            $c = chr(hexdec($m[1]));
            return ord($c) >= 128 || preg_match('/^[a-z0-9._~-]$/iD', $c) ? $c : strtoupper($m[0]);
        }, $path);
        if (! is_string($path) || ! preg_match('//u',$path)) return null;
        $path = trim($path,'/');
        foreach (explode('/',$path) as $segment) if ($segment === '.' || $segment === '..') return null;
        return $path;
    }

    private static function query(string $query): bool
    {
        return strlen($query) <= self::MAX_URL && ! preg_match('/[\x00-\x20\x7f\\\\#]|%(?![0-9a-f]{2})|%(?:0[0-9a-f]|1[0-9a-f]|7f|5c)/i',$query) && (bool) preg_match('//u',$query);
    }

    /** Root-relative request-target, not a Host-header-derived URL. */
    public static function request(string $uri): ?array
    {
        if (strlen($uri) > self::MAX_URL || ! str_starts_with($uri,'/') || str_starts_with($uri,'//') || str_contains($uri,'#')) return null;
        [$path,$query] = array_pad(explode('?',$uri,2),2,'');
        $path = self::path($path);
        $base = self::path((string)(wp_parse_url(home_url('/'),PHP_URL_PATH) ?? ''));
        if ($path === null || $base === null || ! self::query($query)) return null;
        if ($base !== '') {
            if ($path === $base) $path = '';
            elseif (str_starts_with($path,$base.'/')) $path = substr($path,strlen($base)+1);
            else return null;
        }
        return ['path'=>$path,'query'=>$query];
    }

    /** PHP folds dots and spaces in top-level parameter names, strips leading
     * spaces and interprets bracket notation as arrays. Also protect malformed
     * bracket forms conservatively; e.g. access[token becomes access_token. */
    private static function queryKeys(string $field): array
    {
        $key = ltrim(urldecode(explode('=', $field, 2)[0]), ' ');
        $bracket = strpos($key, '[');
        $root = str_replace(['.', ' '], '_', $bracket === false ? $key : substr($key, 0, $bracket));
        if ($bracket !== false && strpos($key, ']', $bracket + 1) === false) {
            return array_unique([$root, str_replace(['.', ' ', '['], '_', $key)]);
        }
        return [$root];
    }

    /** Match the configured PHP query separators, retaining raw field values. */
    private static function queryFields(string $query): array
    {
        if ($query==='') return [];
        static $pattern;
        $pattern ??= '/[' . preg_quote('&' . (string) ini_get('arg_separator.input'), '/') . ']/';
        return preg_split($pattern, $query) ?: [];
    }

    /** Prevent routing on login, REST, sitemap, payment, and other operational URLs. */
    public static function protected(array $r): bool
    {
        $p = strtolower($r['path']);
        // Do not redirect the bare homepage (native sitemap's synthetic home entry).
        if ($p === '' && $r['query'] === '') return true;
        $decoded = rawurldecode($p);
        if (preg_match('~(?:^|/)(?:wp-admin|wp-json|wp-content|wp-includes|wp-login\.php|wp-cron\.php|xmlrpc\.php|wp-signup\.php|wp-activate\.php|checkout|cart|my-account|order-pay|order-received|wc-api)(?:/|$)~i',$decoded)
            || preg_match('~(?:^|/)(?:robots\.txt|favicon\.ico|(?:wp-)?sitemap[^/]*\.(?:xml|xsl))$~i',$decoded)) return true;
        if ($r['query']==='') return false;
        // Also recognize semicolon separators even when the local PHP setup
        // only accepts ampersands (intermediaries may parse them differently).
        foreach (preg_split('/;/', $r['query']) as $part) foreach (self::queryFields($part) as $field) {
            foreach (self::queryKeys($field) as $key) {
                if (in_array(strtolower($key),['rest_route','sitemap','sitemap-subtype','sitemap-stylesheet','preview','preview_id','preview_nonce','_wpnonce','nonce','action','wc-ajax','wc-api','add-to-cart','pay_for_order','order-pay','order-received','key','token','access_token','auth','password','redirect_to','oauth_token','code','state'],true)) return true;
            }
        }
        return false;
    }

    private static function origin(array $p): ?array
    {
        $scheme = strtolower((string)($p['scheme']??'')); $host = strtolower((string)($p['host']??''));
        if (! in_array($scheme,['http','https'],true) || $host === '' || isset($p['user']) || isset($p['pass'])) return null;
        if (! filter_var(trim($host,'[]'),FILTER_VALIDATE_IP) && ! preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.?$/iD',$host)) return null;
        $port = $p['port']??null;
        if ($port !== null && ($port < 1 || $port > 65535)) return null;
        // HTTP and HTTPS on their default ports are the same site's routes.
        if ($port === ($scheme==='https'?443:80)) $port = null;
        return [$host,$port];
    }

    public static function local(string $url): ?array
    {
        $parts = wp_parse_url($url); $home = wp_parse_url(home_url('/'));
        if (! is_array($parts) || ! is_array($home) || self::origin($parts) === null || self::origin($parts) !== self::origin($home)) return null;
        return self::request(($parts['path']??'/') . (isset($parts['query']) ? '?'.$parts['query'] : ''));
    }

    private static function target(string $value, bool $template = false): string
    {
        self::text($value,self::MAX_URL);
        if ($value === '' || str_contains($value,'\\') || preg_match('/%(?:0[0-9a-f]|1[0-9a-f]|7f|5c)|%(?![0-9a-f]{2})/i',$value) || str_starts_with($value,'//')) throw new \InvalidArgumentException('Destination must be a safe HTTP(S) URL or a site-relative path.');
        $probe = $template ? preg_replace('/\$(?:\{[0-9]{1,2}\}|[0-9]{1,2})/','x',$value) : $value;
        // WordPress strips unsafe raw punctuation from Location. Reject it instead of
        // inspecting one URL and emitting a different one; percent encoding is supported.
        if (preg_match('/[<>\"\x27{}|^`$]/',$probe)) throw new \InvalidArgumentException('Percent-encode special destination URL characters.');
        if (str_starts_with($probe,'/')) $probe = home_url($probe);
        $p = wp_parse_url($probe);
        if (! is_array($p) || self::origin($p) === null || self::path($p['path']??'/') === null || ! self::query($p['query']??'')) throw new \InvalidArgumentException('Invalid HTTP(S) destination.');
        // Captures may not supply or change the destination authority.
        if ($template && ! str_starts_with($value,'/') && preg_match('~^https?://[^/?#]*\$~i',$value)) throw new \InvalidArgumentException('Regex captures cannot appear in the destination hostname.');
        return $value;
    }

    /** Explicit migration base, never inferred from request headers or domain names. */
    public static function importBase(string $value): string
    {
        $value=trim($value);
        if ($value==='') return '';
        self::target($value);
        $p=wp_parse_url($value);
        if (!is_array($p)||self::origin($p)===null||isset($p['query'])||isset($p['fragment'])) throw new \InvalidArgumentException('Enter the original site home URL (HTTP or HTTPS), without a query or fragment.');
        return rtrim($value,'/');
    }

    /** A validated origin key for manual migration review; default ports share a key. */
    public static function reviewOrigin(string $url): ?string
    {
        $parts=wp_parse_url($url);
        if (!is_array($parts)||($origin=self::origin($parts))===null) return null;
        return ($origin[1]===null?'https':strtolower($parts['scheme'])).'://'.$origin[0].($origin[1]===null?'':':'.$origin[1]);
    }

    /** Recognize only the agreed staging.<production> convention, with the same base path and port. */
    public static function stagingBase(): string
    {
        $parts=wp_parse_url(home_url('/'));
        if (!is_array($parts)||($origin=self::origin($parts))===null||filter_var(trim($origin[0],'[]'),FILTER_VALIDATE_IP)) return '';
        $host=$origin[0];
        if (!str_contains($host,'.')) return '';
        $other=str_starts_with($host,'staging.')?substr($host,8):'staging.'.$host;
        if (!str_contains($other,'.')) return '';
        return strtolower($parts['scheme']).'://'.$other.(isset($parts['port'])?':'.$parts['port']:'').rtrim($parts['path']??'','/');
    }

    /** Strip only an explicitly matching origin and site base path, preserving raw URL suffixes. */
    public static function relativeDestination(string $value,string $base,bool $template=false): ?string
    {
        if (!preg_match('~^https?://~i',$value)) return null;
        self::target($value,$template);
        $p=wp_parse_url($value);$b=wp_parse_url($base);
        if (!is_array($p)||!is_array($b)||self::origin($p)!==self::origin($b)) return null;
        $basePath=rtrim($b['path']??'','/');$path=$p['path']??'/';
        if ($basePath!=='') {
            if ($path===$basePath) $path='/';
            elseif (str_starts_with($path,$basePath.'/')) $path=substr($path,strlen($basePath));
            else return null;
        }
        if ($path==='') $path='/';
        // A path that becomes protocol-relative after removing the base cannot be stored safely.
        if (str_starts_with($path,'//')) return null;
        $relative=$path.(isset($p['query'])?'?'.$p['query']:'').(isset($p['fragment'])?'#'.$p['fragment']:'');
        return self::target($relative,$template);
    }

    public static function regex(string $source, bool $ignore): string
    {
        if (strlen($source) > self::MAX_PATTERN || str_contains($source,'(*') || str_contains($source,'~') || preg_match('/[\x00-\x1f\x7f]/',$source)) throw new \InvalidArgumentException('Regex is too long or contains unsupported PCRE directives or delimiter (~).');
        static $compiled=[];
        $key=($ignore?'1':'0').$source;
        if (isset($compiled[$key])) return $compiled[$key];
        $regex = '~(*NO_JIT)(*LIMIT_MATCH=10000)(*LIMIT_DEPTH=100)(*LIMIT_HEAP=256)'.$source.'~u'.($ignore?'i':'');
        if (@preg_match($regex,'') === false) throw new \InvalidArgumentException('Invalid regular expression.');
        if (count($compiled)>=512) $compiled=[];
        return $compiled[$key]=$regex;
    }

    /** One source per row; normalized identity excludes destination and enabled state. */
    public static function normalize(array $input): array
    {
        $type = $input['match_type']??'exact';
        if (! in_array($type,self::TYPES,true)) throw new \InvalidArgumentException('Unknown match type.');
        $source = self::text(trim(is_string($input['source']??null)?$input['source']:''),$type==='exact'?self::MAX_URL:self::MAX_PATTERN);
        if ($source === '') throw new \InvalidArgumentException('Source is required.');
        $ignore = in_array($input['ignore_case']??false,[true,1,'1'],true);
        $forward = in_array($input['forward_query']??false,[true,1,'1'],true);
        $enabled = in_array($input['enabled']??true,[true,1,'1'],true);
        $code = filter_var($input['code']??301,FILTER_VALIDATE_INT);
        if (! in_array($code,self::CODES,true)) throw new \InvalidArgumentException('Unknown HTTP status.');
        if ($type === 'regex') self::regex($source,$ignore);
        elseif ($type === 'exact') {
            if (preg_match('~^https?://~i',$source)) {
                if (str_contains($source,'#') || ! ($request = self::local($source))) throw new \InvalidArgumentException('Source URL must belong to this site, without a fragment.');
            } else {
                if (str_contains($source,'#') || str_starts_with($source,'//') || preg_match('~^[a-z][a-z0-9+.-]*:~i',$source)) throw new \InvalidArgumentException('Source must be a site-relative path.');
                [$path,$query] = array_pad(explode('?',$source,2),2,'');
                $path = self::path($path);
                if ($path === null || ! self::query($query)) throw new \InvalidArgumentException('Invalid source path or query.');
                $request = ['path'=>$path,'query'=>$query];
            }
            if (self::protected($request)) throw new \InvalidArgumentException('Homepage and operational URLs cannot be redirected.');
            $source = $request['path'].($request['query']!==''?'?'.$request['query']:'');
        } else {
            $source = self::path($source);
            if ($source === null || $source === '') throw new \InvalidArgumentException('Pattern must be a nonempty path (no query or fragment).');
        }
        $destination = '';
        if ($code < 400) {
            $destination = self::target(trim(is_string($input['destination']??null)?$input['destination']:''),$type==='regex');
            // Store local destinations relative to the site's home URL, not a deployment hostname.
            $destination=self::relativeDestination($destination,home_url('/'),$type==='regex')??$destination;
            // Forwarding query strings across origins is intentionally unsupported.
            if ($forward && ! str_starts_with($destination,'/') && self::local($destination) === null) throw new \InvalidArgumentException('Query forwarding is only allowed to this site.');
        } else $forward = false;
        return ['source'=>$source,'match_type'=>$type,'ignore_case'=>(int)$ignore,'forward_query'=>(int)$forward,'enabled'=>(int)$enabled,'code'=>$code,'destination'=>$destination,'source_key'=>self::key($type,$source,$ignore)];
    }

    public static function key(string $type,string $source,bool $ignore): string
    {
        return hash('sha256',$type."\0".($ignore?'1':'0')."\0".($ignore&&$type!=='regex'?strtolower($source):$source));
    }

    /** Query-specific exact match wins over path-only; sensitive over insensitive. */
    public static function keys(array $r): array
    {
        $sources = $r['query'] !== '' ? [$r['path'].'?'.$r['query'],$r['path']] : [$r['path']];
        $keys = [];
        foreach ($sources as $s) foreach ([false,true] as $ignore) $keys[] = self::key('exact',$s,$ignore);
        return $keys;
    }

    public static function matches(array $rule,array $r): ?array
    {
        $type = $rule['match_type']; $source = $rule['source']; $ignore = (bool)$rule['ignore_case'];
        $path = $r['path'];
        if ($type==='regex') {
            try { $regex=self::regex($source,$ignore); } catch (\InvalidArgumentException $e) { return null; }
            return @preg_match($regex,$path,$m)===1?$m:null;
        }
        if ($type==='exact' && str_contains($source,'?')) $path.='?'.$r['query'];
        if ($ignore) {$source=strtolower($source);$path=strtolower($path);}
        $match=match($type){'exact'=>$path===$source,'start'=>str_starts_with($path,$source),'end'=>str_ends_with($path,$source),'contains'=>str_contains($path,$source),default=>false};
        return $match?[]:null;
    }

    public static function destination(array $rule,array $r,array $captures): ?string
    {
        if ((int)$rule['code']>=400) return '';
        $url=$rule['destination'];
        if ($rule['match_type']==='regex') $url=preg_replace_callback('/\$(?:\{([0-9]{1,2})\}|([0-9]{1,2}))/',static fn($m)=>(string)($captures[(int)($m[1]!==''?$m[1]:$m[2])]??''),$url);
        try { self::target($url); } catch (\InvalidArgumentException $e) { return null; }
        if (str_starts_with($url,'/')) $url=home_url($url);
        if ($rule['forward_query'] && $r['query']!=='') {
            if (self::local($url)===null || self::protected($r)) return null;
            // Legacy absolute destinations can still use HTTP on an HTTPS site.
            // Do not leak incoming data across a scheme change. The redirect
            // remains usable, with only its explicitly authored parameters.
            if (strtolower((string)wp_parse_url($url,PHP_URL_SCHEME)) !== strtolower((string)wp_parse_url(home_url('/'),PHP_URL_SCHEME))) return $url;
            // Explicit destination parameters win, including PHP-normalized
            // names and entire array families (foo[], foo[bar], foo).
            [$before,$fragment]=array_pad(explode('#',$url,2),2,null);
            $existing=wp_parse_url($before,PHP_URL_QUERY)??'';
            $keys=[];
            foreach (self::queryFields($existing) as $field) foreach (self::queryKeys($field) as $key) $keys[$key]=true;
            $fields=array_filter(self::queryFields($r['query']),static function ($field) use ($keys) {
                if ($field==='') return false;
                foreach (self::queryKeys($field) as $key) if (isset($keys[$key])) return false;
                return true;
            });
            if ($fields) $before.=(str_contains($before,'?')?'&':'?').implode('&',$fields);
            $url=$before.($fragment!==null?'#'.$fragment:'');
        }
        try { return self::target($url); } catch (\InvalidArgumentException $e) { return null; }
    }
}
