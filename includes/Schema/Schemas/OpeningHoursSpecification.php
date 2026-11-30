<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;
use XeniosSEO\Schema\Enums\DayOfWeek;
use XeniosSEO\Schema\ValueObjects\SchemaTime;
use XeniosSEO\Schema\ValueObjects\SchemaDate;
use XeniosSEO\Schema\ValueObjects\EnumValue;

final class OpeningHoursSpecification extends DefinedSchema
{
    public static function slug(): string { return 'opening_hours_specification'; }
    public static function type(): string { return 'OpeningHoursSpecification'; }
    public static function isAdminSelectable(): bool { return false; }
    protected static function fields(): array
    {
        return [
            static::field('dayOfWeek', 'Days of week', T::TextList, I::Recommended, DayOfWeek::class),
            static::field('opens', 'Opens', T::Time, I::Recommended),
            static::field('closes', 'Closes', T::Time, I::Recommended, description: 'Overnight hours can close earlier than the opening time (e.g. 18:00 to 01:00).'),
            static::field('validFrom', 'Valid from', T::Date, I::Recommended),
            static::field('validThrough', 'Valid through', T::Date, I::Recommended),
        ];
    }
    public function validate(array $data): array
    {
        $days = $data['dayOfWeek'] ?? [];
        $days = is_array($days) ? $days : [$days];
        $from = SchemaDate::fromMixed($data['validFrom'] ?? null)?->value();
        $through = SchemaDate::fromMixed($data['validThrough'] ?? null)?->value();
        if (! SchemaTime::fromMixed($data['opens'] ?? null) || ! SchemaTime::fromMixed($data['closes'] ?? null)) { return ['Opening hours require both times.']; }
        if (($from && $through && $from > $through) || ($days === [] && ! ($from && $through))) { return ['Opening hours require days or a valid dated period.']; }
        foreach ($days as $day) { if (EnumValue::normalize(DayOfWeek::class, $day) === null) { return ['Invalid day.']; } }
        return [];
    }
}
