<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Enums\FieldValueType as T;

class LodgingBusiness extends LocalBusiness
{
    public static function slug(): string { return 'lodging_business'; }
    public static function type(): string { return 'LodgingBusiness'; }
    protected static function fields(): array
    {
        return [...parent::fields(), static::field('checkinTime', 'Check-in time', T::Time), static::field('checkoutTime', 'Check-out time', T::Time), static::field('petsAllowed', 'Pets allowed', T::Boolean), static::child('starRating', 'Official star rating', Rating::class)];
    }
}
