<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Core\ValueNormalizer;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;

final class Event extends DefinedSchema
{
    public static function slug(): string { return 'event'; }
    public static function type(): string { return 'Event'; }
    protected static function fields(): array
    {
        return [
            static::field('name', 'Event name', T::Text, I::Required),
            static::field('startDate', 'Start date', T::DateTime, I::Required),
            static::child('location', 'Venue', Place::class, I::Required),
            static::field('description', 'Description', T::Text, I::Recommended),
            static::field('endDate', 'End date', T::DateTime, I::Recommended),
            static::field('previousStartDate', 'Previous start date', T::DateTime, I::Recommended),
            static::field('eventStatus', 'Event status', T::Url, I::Recommended, \XeniosSEO\Schema\Enums\EventStatusType::class),
            static::field('eventAttendanceMode', 'Attendance mode', T::Url, I::Optional, \XeniosSEO\Schema\Enums\EventAttendanceMode::class),
            static::field('image', 'Images', T::ImageList, I::Recommended),
            static::child('offers', 'Ticket offers', EventOffer::class, I::Recommended, list: true, single: true),
            static::child('organizer', 'Organizer', Author::class, I::Recommended),
            static::child('performer', 'Performers', Performer::class, I::Recommended, list: true, single: true),
            static::field('url', 'URL', T::Url), static::field('isAccessibleForFree', 'Free admission', T::Boolean),
        ];
    }
    public function validate(array $data): array
    {
        $errors = [];
        $n = new ValueNormalizer();
        if ($this->cleanText($data['name'] ?? '') === '') { $errors[] = 'Event requires a name.'; }
        $start = $n->normalize($data['startDate'] ?? null, 'date_w3c');
        if ($start === null || $start === '') { $errors[] = 'Event requires a valid start date.'; }
        if (!is_array($data['location'] ?? null) || (new Place())->validate($data['location']) !== []) { $errors[] = 'Event requires a physical venue address.'; }
        $end = $n->normalize($data['endDate'] ?? null, 'date_w3c');
        if ($start && $end && strtotime($end) < strtotime($start)) { $errors[] = 'Event end date precedes its start date.'; }
        return $errors;
    }
    public function assemble(array $data): ?array
    {
        $node = parent::assemble($data);
        if ($node !== null && ($node['eventStatus'] ?? '') !== 'https://schema.org/EventRescheduled') { unset($node['previousStartDate']); }
        return $node;
    }
}
