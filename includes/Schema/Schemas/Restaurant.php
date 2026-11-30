<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Enums\FieldValueType as T;

final class Restaurant extends LocalBusiness
{
    public static function slug(): string { return 'restaurant'; }
    public static function type(): string { return 'Restaurant'; }
    protected static function fields(): array
    {
        return [...parent::fields(), static::field('acceptsReservations', 'Accepts reservations', T::Boolean)];
    }
}
