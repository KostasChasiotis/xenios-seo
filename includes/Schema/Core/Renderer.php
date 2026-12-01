<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Core;

final class Renderer
{
    public const MAX_GRAPH_BYTES = 2097152;
    public static function encode(array $value): string|false {
        return wp_json_encode($value, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
    public static function markup(array $nodes): string {
        if ($nodes === []) { return ''; }
        $json = self::encode(['@context' => 'https://schema.org', '@graph' => array_values($nodes)]);
        return is_string($json) && strlen($json) <= self::MAX_GRAPH_BYTES ? '<script type="application/ld+json" class="xseo-schema">' . $json . '</script>' . "\n" : '';
    }
}
