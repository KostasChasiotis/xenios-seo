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
 * Defines and assembles a Schema.org Organization node.
 */
final class Organization extends Schema
{
	public static function slug(): string
	{
		return 'organization';
	}

	public static function type(): string
	{
		return 'Organization';
	}

	public static function label(): string
	{
		return __('Organization', 'xenios-seo');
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
					google: Importance::Recommended,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'url',
					label: __('URL', 'xenios-seo'),
					type: FieldValueType::Url,
					google: Importance::Recommended,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'logo',
					label: __('Logo', 'xenios-seo'),
					type: FieldValueType::Image,
					google: Importance::Recommended,
					schemaorg: Importance::Optional,
					placement: FieldPlacement::Secondary
				),
			]
		);
	}

	public function validate(array $data): array
	{
		$errors = [];

		if ($this->cleanText($data['name'] ?? '') === '') {
			$errors[] = 'Organization requires a name.';
		}

		return $errors;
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

		foreach (['url', 'logo'] as $key) {
			$value = $this->cleanText($data[$key] ?? '');

			if ($value !== '') {
				$node[$key] = $value;
			}
		}

		if (! empty($data['sameAs']) && is_array($data['sameAs'])) { $node['sameAs'] = array_values($data['sameAs']); }
        return $node;
	}
}
