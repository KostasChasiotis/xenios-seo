<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Core\ValueNormalizer;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;

final class BroadcastEvent extends DefinedSchema
{
    public static function slug(): string { return 'broadcast_event'; }
    public static function type(): string { return 'BroadcastEvent'; }
    public static function isAdminSelectable(): bool { return false; }
    protected static function fields(): array
    {
        return [
            static::field('name', 'Broadcast name'), static::field('isLiveBroadcast', 'Is live broadcast', T::Boolean, I::Required),
            static::field('startDate', 'Broadcast start', T::DateTime, I::Required), static::field('endDate', 'Broadcast end', T::DateTime, I::Recommended),
        ];
    }
    public function validate(array $data): array
    {
        $n = new ValueNormalizer(); $start = $n->normalize($data['startDate'] ?? null, 'date_w3c'); $end = $n->normalize($data['endDate'] ?? null, 'date_w3c');
        return $n->normalize($data['isLiveBroadcast'] ?? null, 'boolean') === true && $start && (!$end || strtotime($end) >= strtotime($start)) ? [] : ['BroadcastEvent requires a live broadcast flag and a valid start date.'];
    }
}
