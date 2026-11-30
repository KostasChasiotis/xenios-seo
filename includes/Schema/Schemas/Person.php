<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Schemas;

use XeniosSEO\Schema\Core\Schema;
use XeniosSEO\Schema\Core\SchemaBlueprint;
use XeniosSEO\Schema\Core\SchemaField;
use XeniosSEO\Schema\Enums\FieldPlacement;
use XeniosSEO\Schema\Enums\FieldValueType;
use XeniosSEO\Schema\Enums\Importance;

/**
 * Defines and assembles a Schema.org Person node.
 */
final class Person extends Schema
{
	public static function slug(): string
	{
		return 'person';
	}

	public static function type(): string
	{
		return 'Person';
	}

	public static function label(): string
	{
		return __('Person', 'xenios-seo');
	}

	public static function isAdminSelectable(): bool
	{
		return true;
	}

	public static function blueprint(): SchemaBlueprint
	{
		return new SchemaBlueprint(
			slug: self::slug(),
			type: self::type(),
			label: self::label(),
			adminSelectable: true,
			fields: [
                new SchemaField('sameAs', 'Social profile URLs', FieldValueType::UrlList, Importance::Recommended, Importance::Optional, FieldPlacement::Secondary),
				new SchemaField(
					key: 'name',
					label: __('Name', 'xenios-seo'),
					type: FieldValueType::Text,
					google: Importance::Required,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'url',
					label: __('URL', 'xenios-seo'),
					type: FieldValueType::Url,
					google: Importance::Recommended,
					schemaorg: Importance::Optional,
					placement: FieldPlacement::Primary
				),
                new SchemaField('jobTitle', 'Job title', FieldValueType::Text, Importance::Optional, Importance::Optional),
                new SchemaField('honorificPrefix', 'Honorific prefix', FieldValueType::Text, Importance::Optional, Importance::Optional),
                new SchemaField('honorificSuffix', 'Honorific suffix', FieldValueType::Text, Importance::Optional, Importance::Optional),
			]
		);
	}

	public function validate(array $data): array
	{
		return $this->cleanText($data['name'] ?? '') === ''
			? ['Person requires a name.']
			: [];
	}

	public function assemble(array $data): ?array
	{
		if ($this->validate($data) !== []) {
			return null;
		}

		$node = [
			'@type' => self::type(),
			'name'  => $this->cleanText($data['name']),
		];

		$url = $this->cleanText($data['url'] ?? '');

		if ($url !== '') {
			$node['url'] = $url;
		}

		foreach (['jobTitle', 'honorificPrefix', 'honorificSuffix'] as $key) {
            if (($value = $this->cleanText($data[$key] ?? '')) !== '') { $node[$key] = $value; }
        }
        if (! empty($data['sameAs']) && is_array($data['sameAs'])) { $node['sameAs'] = array_values($data['sameAs']); }
        return $node;
	}
}
