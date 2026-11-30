<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Enums\FieldValueType as T;
use XeniosSEO\Schema\Enums\Importance as I;
use XeniosSEO\Schema\Enums\{Currency, EventTicketAvailability};
use XeniosSEO\Schema\ValueObjects\{SchemaPrice, SchemaCurrency};

/** Event tickets can advertise future sales before a price is known. */
final class EventOffer extends DefinedSchema
{
    public static function slug(): string { return 'event_offer'; }
    public static function type(): string { return 'Offer'; }
    public static function isAdminSelectable(): bool { return false; }
    protected static function fields(): array
    {
        return [static::field('price', 'Ticket price (0 for free admission)', T::Number, I::Recommended),
            static::field('priceCurrency', 'Price currency', T::Text, I::Recommended, Currency::class),
            static::field('availability', 'Ticket availability', T::Url, I::Recommended, EventTicketAvailability::class),
            static::field('validFrom', 'Ticket sales start', T::DateTime, I::Recommended),
            static::field('url', 'Ticket purchase URL', T::Url, I::Recommended),
            static::field('name', 'Ticket type'), static::child('seller', 'Seller', Organization::class)];
    }
    public function validate(array $data): array
    {
        if (isset($data['price']) && (SchemaPrice::fromMixed($data['price']) === null || SchemaCurrency::fromMixed($data['priceCurrency'] ?? null) === null)) {
            return ['Ticket price requires a nonnegative price and currency.'];
        }
        return [];
    }
    public function assemble(array $data): ?array
    {
        $node = parent::assemble($data);
        if ($node === null) { return null; }
        if (isset($node['price'])) { $node['price'] = SchemaPrice::fromMixed($data['price'])->value(); }
        else { unset($node['priceCurrency']); }
        return count($node) > 1 ? $node : null;
    }
}
