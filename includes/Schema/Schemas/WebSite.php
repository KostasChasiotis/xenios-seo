<?php
declare(strict_types=1);
namespace XeniosSEO\Schema\Schemas;
use XeniosSEO\Schema\Core\{Schema, SchemaBlueprint, SchemaField};
use XeniosSEO\Schema\Enums\{FieldValueType as T, Importance as I};

class WebSite extends Schema
{
    public static function slug(): string { return 'web_site'; }
    public static function type(): string { return 'WebSite'; }
    public static function label(): string { return 'WebSite'; }
    public static function blueprint(): SchemaBlueprint {
        return new SchemaBlueprint(static::slug(), static::type(), static::label(), true, [
            new SchemaField('name', 'Name', T::Text, I::Required, I::Recommended),
            new SchemaField('url', 'URL', T::Url, I::Required, I::Recommended),
            new SchemaField('description', 'Description', T::Text, I::Optional, I::Optional),
        ]);
    }
    public function validate(array $data): array {
        return $this->cleanText($data['name'] ?? '') !== '' && \XeniosSEO\Schema\ValueObjects\SchemaUrl::fromMixed($data['url'] ?? null) ? [] : [static::type() . ' requires name and URL.'];
    }
    public function assemble(array $data): ?array {
        if ($this->validate($data)) { return null; }
        $node = ['@type' => static::type(), 'name' => $this->cleanText($data['name']), 'url' => $data['url']];
        if ($this->cleanText($data['description'] ?? '') !== '') { $node['description'] = $this->cleanText($data['description']); }
        return $node;
    }
}
