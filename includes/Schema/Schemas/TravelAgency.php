<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

final class TravelAgency extends LocalBusiness
{
    public static function slug(): string { return 'travel_agency'; }
    public static function type(): string { return 'TravelAgency'; }
}
