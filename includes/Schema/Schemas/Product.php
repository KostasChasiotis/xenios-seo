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
 * Defines and assembles a Schema.org Product node.
 */
final class Product extends Schema
{
	public static function slug(): string
	{
		return 'product';
	}

	public static function type(): string
	{
		return 'Product';
	}

	public static function label(): string
	{
		return __('Product', 'xenios-seo');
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
					key: 'name',
					label: __('Name', 'xenios-seo'),
					type: FieldValueType::Text,
					google: Importance::Required,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'description',
					label: __('Description', 'xenios-seo'),
					type: FieldValueType::Text,
					google: Importance::Recommended,
					schemaorg: Importance::Optional,
					placement: FieldPlacement::Primary
				),
				new SchemaField(
					key: 'image',
					label: __('Images', 'xenios-seo'),
					type: FieldValueType::ImageList,
					google: Importance::Recommended,
					schemaorg: Importance::Optional,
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
				new SchemaField(
					key: 'brand',
					label: __('Brand', 'xenios-seo'),
					type: FieldValueType::Object,
					google: Importance::Recommended,
					schemaorg: Importance::Optional,
					placement: FieldPlacement::Primary,
					schema: Brand::slug(),
					children: Brand::blueprint()->fields,
					description: __('Map a Brand object or reference an Organization, including a LocalBusiness subtype, when it is the product brand.', 'xenios-seo')
				),
				new SchemaField(
					key: 'offers',
					label: __('Offer', 'xenios-seo'),
					type: FieldValueType::Object,
					google: Importance::Recommended,
					schemaorg: Importance::Recommended,
					placement: FieldPlacement::Primary,
					schema: Offer::slug(),
					children: Offer::blueprint()->fields,
					description: __('Product snippets require a valid Offer, Review or Aggregate Rating in this plugin. Merchant listings require an Offer.', 'xenios-seo')
				),
				new SchemaField(
					key: 'aggregateRating',
					label: __('Aggregate Rating', 'xenios-seo'),
					type: FieldValueType::Object,
					google: Importance::Recommended,
					schemaorg: Importance::Optional,
					placement: FieldPlacement::Primary,
					schema: AggregateRating::slug(),
					children: AggregateRating::blueprint()->fields,
					description: __('Optional product-specific rating summary. Map only genuine ratings visible on this page.', 'xenios-seo')
				),
				new SchemaField('review', 'Reviews', FieldValueType::ObjectList, Importance::Recommended, Importance::Optional,
                    schema: NestedReview::slug(), loopable: true, children: NestedReview::blueprint()->fields, allowSingle: true),
			]
		);
	}

	public function validate(array $data): array
	{
		$errors = [];

		if ($this->cleanText($data['name'] ?? '') === '') {
			$errors[] = 'Product requires a name.';
		}

		if (! $this->validNested(new Offer(), $data['offers'] ?? null)
			&& ! $this->validNested(new AggregateRating(), $data['aggregateRating'] ?? null) && $this->reviews($data) === []) {
			$errors[] = 'Product requires a valid Offer, Review or AggregateRating.';
		}

		return $errors;
	}

	private function reviews(array $data): array
    {
        $reviews = $data['review'] ?? [];
        if (! is_array($reviews)) { return []; }
        if (! array_is_list($reviews)) { $reviews = [$reviews]; }
        $valid = [];
        foreach ($reviews as $review) {
            if (is_array($review) && ($node = (new NestedReview())->assemble($review)) !== null) { $valid[] = $node; }
        }
        return $valid;
    }

    private function validNested(Schema $schema, mixed $value): bool
	{
		return is_array($value) && $schema->validate($value) === [];
	}

	public function assemble(array $data): ?array
	{
		if ($this->validate($data) !== []) {
			return null;
		}

		$node = [
			'@context' => 'https://schema.org',
			'@type'    => self::type(),
			'name'     => $this->cleanText($data['name']),
		];

		foreach (['offers' => new Offer(), 'aggregateRating' => new AggregateRating()] as $key => $schema) {
			if ($this->validNested($schema, $data[$key] ?? null)) {
				$child = $this->nested($schema, $data[$key]);
				if ($child !== null) { $node[$key] = $child; }
			}
		}
		if (($reviews = $this->reviews($data)) !== []) { $node['review'] = $reviews; }
        if (! isset($node['offers']) && ! isset($node['aggregateRating']) && ! isset($node['review'])) { return null; }

		foreach (['description', 'url'] as $key) {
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

		if (! empty($data['brand']) && is_array($data['brand'])) {
			$brand = $this->nested(new Brand(), $data['brand']);

			if ($brand !== null) {
				$node['brand'] = $brand;
			}
		}

		return $node;
	}
}
