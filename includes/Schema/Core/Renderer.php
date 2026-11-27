<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Core;

final class Renderer
{
    public static function markup(array $nodes): string {
        if ($nodes === []) { return ''; }
        $json = wp_json_encode(['@context' => 'https://schema.org', '@graph' => array_values($nodes)], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        return is_string($json) ? '<script type="application/ld+json" class="xseo-schema">' . $json . '</script>' . "\n" : '';
    }
}
