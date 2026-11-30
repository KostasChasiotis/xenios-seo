<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

final class Hotel extends LodgingBusiness
{
    public static function slug(): string { return 'hotel'; }
    public static function type(): string { return 'Hotel'; }
}
