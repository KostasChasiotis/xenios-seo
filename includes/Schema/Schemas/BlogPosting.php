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
 * Defines and assembles a Schema.org BlogPosting node.
 */
final class BlogPosting extends Schema
{
	public static function slug(): string
	{
		return 'blog_posting';
	}

	public static function type(): string
	{
		return 'BlogPosting';
	}

	public static function label(): string
	{
		return __('BlogPosting', 'xenios-seo');
	}

	public static function blueprint(): SchemaBlueprint
	{
		return new SchemaBlueprint(
			slug: self::slug(),
			type: self::type(),
			label: self::label(),
			adminSelectable: true,
			fields: [
				new SchemaField(
					key: 'headline',
					label: __('Headline', 'xenios-seo'),
					type: FieldValueType::Text,
					google: Importance::Required,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'mainEntityOfPage',
					label: __('Main Entity Of Page', 'xenios-seo'),
					type: FieldValueType::Object,
					google: Importance::Recommended,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary,
					schema: WebPage::slug(),
					children: WebPage::blueprint()->fields
				),
				new SchemaField(
					key: 'image',
					label: __('Image', 'xenios-seo'),
					type: FieldValueType::ImageList,
					google: Importance::Recommended,
					schemaorg: Importance::Optional,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'datePublished',
					label: __('Date Published', 'xenios-seo'),
					type: FieldValueType::Date,
					google: Importance::Recommended,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'dateModified',
					label: __('Date Modified', 'xenios-seo'),
					type: FieldValueType::Date,
					google: Importance::Recommended,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'author',
					label: __('Author', 'xenios-seo'),
					type: FieldValueType::Object,
					google: Importance::Required,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary,
					schema: Person::slug(),
					children: Person::blueprint()->fields
				),
				new SchemaField(
					key: 'publisher',
					label: __('Publisher', 'xenios-seo'),
					type: FieldValueType::Object,
					google: Importance::Recommended,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary,
					schema: Organization::slug(),
					children: Organization::blueprint()->fields
				),
				new SchemaField(
					key: 'description',
					label: __('Description', 'xenios-seo'),
					type: FieldValueType::Text,
					google: Importance::Recommended,
					schemaorg: Importance::Optional,
					placement: FieldPlacement::Secondary
				),
				new SchemaField(
					key: 'url',
					label: __('URL', 'xenios-seo'),
					type: FieldValueType::Url,
					google: Importance::Optional,
					schemaorg: Importance::Optional,
					placement: FieldPlacement::Secondary
				),
			]
		);
	}

	public function validate(array $data): array
	{
		$errors = [];

		if ($this->cleanText($data['headline'] ?? '') === '') {
			$errors[] = 'BlogPosting requires headline.';
		}

		if (empty($data['author']) || ! is_array($data['author'])) {
			$errors[] = 'BlogPosting requires author.';
		} else {
			foreach ((new Person())->validate($data['author']) as $error) {
				$errors[] = 'Author: ' . $error;
			}
		}

		return $errors;
	}

	public function assemble(array $data): ?array
	{
		if ($this->validate($data) !== []) {
			return null;
		}

		$node = [
			'@context' => 'https://schema.org',
			'@type'    => self::type(),
			'headline' => $this->cleanText($data['headline']),
		];

		foreach (['description', 'url', 'datePublished', 'dateModified'] as $key) {
			$value = $this->cleanText($data[$key] ?? '');

			if ($value !== '') {
				$node[$key] = $value;
			}
		}

		if (! empty($data['image'])) {
			$images = is_array($data['image']) ? array_values(array_filter($data['image'])) : [$data['image']];
			$images = array_values(array_filter(array_map([$this, 'cleanText'], $images)));

			if ($images !== []) {
				$node['image'] = $images;
			}
		}

		if (! empty($data['mainEntityOfPage']) && is_array($data['mainEntityOfPage'])) {
			$page = $this->nested(new WebPage(), $data['mainEntityOfPage']);

			if ($page !== null) {
				$node['mainEntityOfPage'] = $page;
			}
		}

		if (! empty($data['author']) && is_array($data['author'])) {
			$author = $this->nested(new Person(), $data['author']);

			if ($author !== null) {
				$node['author'] = $author;
			}
		}

		if (! empty($data['publisher']) && is_array($data['publisher'])) {
			$publisher = $this->nested(new Organization(), $data['publisher']);

			if ($publisher !== null) {
				$node['publisher'] = $publisher;
			}
		}

		return $node;
	}
}
