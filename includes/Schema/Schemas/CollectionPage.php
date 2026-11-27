<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Schemas;
final class CollectionPage extends WebSite
{
    public static function slug(): string { return 'collection_page'; }
    public static function type(): string { return 'CollectionPage'; }
    public static function label(): string { return 'CollectionPage'; }
}
