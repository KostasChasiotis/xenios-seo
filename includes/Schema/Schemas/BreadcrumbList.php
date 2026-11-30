<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\DefinedSchema;
use XeniosSEO\Schema\Enums\Importance as I;

final class BreadcrumbList extends DefinedSchema
{
    public static function slug(): string { return 'breadcrumb_list'; }
    public static function type(): string { return 'BreadcrumbList'; }
    protected static function fields(): array
    {
        return [static::child('itemListElement', 'Breadcrumbs', BreadcrumbItem::class, I::Required, list: true)];
    }
    private function trail(array $data): ?array
    {
        $items = $data['itemListElement'] ?? null;
        if (! is_array($items) || count($items) < 2) { return null; }
        $result = [];
        foreach (array_values($items) as $i => $item) {
            if (! is_array($item)) { return null; }
            $item['position'] ??= $i + 1;
            $node = (new BreadcrumbItem())->assemble($item);
            if ($node === null || $node['position'] !== $i + 1 || ($i < count($items) - 1 && ! isset($node['item']))) { return null; }
            $result[] = $node;
        }
        return $result;
    }
    public function validate(array $data): array { return $this->trail($data) === null ? ['BreadcrumbList requires at least two complete, ordered breadcrumbs.'] : []; }
    public function assemble(array $data): ?array
    {
        $trail = $this->trail($data);
        return $trail === null ? null : ['@type' => static::type(), 'itemListElement' => $trail];
    }
}
