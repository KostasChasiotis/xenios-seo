<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\Core;

use DateTimeImmutable;
use XeniosSEO\Schema\Enums\ValueTransformer;
use XeniosSEO\Schema\ValueObjects\SchemaCurrency;
use XeniosSEO\Schema\ValueObjects\SchemaDate;
use XeniosSEO\Schema\ValueObjects\SchemaDateTime;
use XeniosSEO\Schema\ValueObjects\SchemaPrice;
use XeniosSEO\Schema\ValueObjects\SchemaTime;
use XeniosSEO\Schema\ValueObjects\SchemaUrl;
use WP_Post;

/**
 * Normalizes raw mapped source values into schema-ready values.
 *
 * This class keeps value-shape concerns out of both SourceResolver and
 * individual schema classes.
 */
final class ValueNormalizer
{
    public const MAX_VALUE_BYTES = 262144;
    public const MAX_LIST_ITEMS = 250;
	/**
	 * Normalize a raw value using the requested transformer.
	 *
	 * @param mixed $value
	 * @param string|null $transform
	 * @return mixed
	 */
	public function normalize(mixed $value, ?string $transform): mixed
	{
        if (is_string($value) && strlen($value) > self::MAX_VALUE_BYTES) { return null; }
		$transformer = ValueTransformer::tryFrom((string) ($transform ?: ValueTransformer::None->value));

		return match ($transformer) {
			ValueTransformer::Text => $this->cleanText($value),
			ValueTransformer::CleanHtml => $this->cleanHtml($value),
			ValueTransformer::Number => $this->toNumber($value),
			ValueTransformer::Integer => $this->toInteger($value),
			ValueTransformer::Boolean => $this->toBoolean($value),
			ValueTransformer::Url => $this->toUrl($value),
			ValueTransformer::ImageUrl => $this->toImageUrl($value),
			ValueTransformer::ImageUrls => $this->toImageUrls($value),
			ValueTransformer::PostUrl => $this->toPostUrl($value),
			ValueTransformer::PostTitle => $this->toPostTitle($value),
			ValueTransformer::Date => $this->toDate($value),
			ValueTransformer::DateW3C => $this->toDateW3C($value),
			ValueTransformer::Time => $this->toTime($value),
			ValueTransformer::Currency => $this->toCurrency($value),
			ValueTransformer::Price => $this->toPrice($value),
			ValueTransformer::None, null => $value,
		};
	}

	/**
	 * Convert scalar-ish input to clean plain text.
	 */
	private function cleanText(mixed $value): string
	{
		if (! is_scalar($value)) {
			return '';
		}

		$text = wp_strip_all_tags((string) $value);
		$text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$text = preg_replace('/\s+/', ' ', $text);

		return trim((string) $text);
	}

	/**
	 * Convert HTML/WYSIWYG input to clean readable text.
	 */
	private function cleanHtml(mixed $value): string
	{
		return $this->cleanText($value);
	}

	/**
	 * Extract a numeric value from raw input.
	 */
	private function toNumber(mixed $value): ?float
	{
		if (is_int($value) || is_float($value)) {
			return is_finite((float) $value) ? (float) $value : null;
		}

		if (! is_string($value)) { return null; }
		$text = $this->cleanText($value);

		if ($text === '') {
			return null;
		}

		$normalized = str_replace(',', '.', $text);

		if (! preg_match('/^[+-]?\d+(?:\.\d+)?$/D', $normalized, $matches)) {
			return null;
		}

		return is_finite((float) $matches[0]) ? (float) $matches[0] : null;
	}

	/**
	 * Convert raw input to integer.
	 */
	private function toInteger(mixed $value): ?int
	{
		if (is_int($value)) { return $value; }
		// Preserve exact integer strings without a lossy float round trip.
		if (is_string($value)) {
			if (! preg_match('/^([+-]?)(\d+)(?:[.,]0+)?$/D', $this->cleanText($value), $parts)) { return null; }
			$digits = ltrim($parts[2], '0');
			$integer = ($parts[1] === '-' ? '-' : '') . ($digits === '' ? '0' : $digits);
			$parsed = filter_var($integer, FILTER_VALIDATE_INT);
			return $parsed === false ? null : $parsed;
		}
		$number = $this->toNumber($value);
		if ($number === null || floor($number) !== $number || $number < (float) PHP_INT_MIN || $number >= -(float) PHP_INT_MIN) {
			return null;
		}
		return (int) $number;
	}

	/**
	 * Convert raw input to boolean.
	 */
	private function toBoolean(mixed $value): ?bool
	{
		if (is_bool($value)) {
			return $value;
		}

		if (is_numeric($value)) {
            $number = (float) $value;
            return $number === 1.0 ? true : ($number === 0.0 ? false : null);
		}

		$text = strtolower($this->cleanText($value));

		if (in_array($text, ['1', 'true', 'yes', 'on'], true)) {
			return true;
		}

		if (in_array($text, ['0', 'false', 'no', 'off'], true)) {
			return false;
		}

		return null;
	}

	/**
	 * Convert an attachment ID or ACF image array to an image URL.
	 */
	private function toImageUrl(mixed $value): string
	{
		if (is_numeric($value)) {
			$url = wp_get_attachment_image_url((int) $value, 'full');

			return $this->toUrl($url);
		}

		if (is_array($value)) {
			if (! empty($value['url']) && is_string($value['url'])) {
				return $this->toUrl($value['url']);
			}

			if (! empty($value['ID']) && is_numeric($value['ID']) && (int) $value['ID'] > 0) {
				$url = wp_get_attachment_image_url((int) $value['ID'], 'full');

				return $this->toUrl($url);
			}

			if (! empty($value['id']) && is_numeric($value['id']) && (int) $value['id'] > 0) {
				$url = wp_get_attachment_image_url((int) $value['id'], 'full');

				return $this->toUrl($url);
			}
		}

		return $this->toUrl($value);
	}

	/**
	 * Convert gallery-like values into a list of image URLs.
	 *
	 * Supports:
	 * - ACF gallery arrays
	 * - arrays of attachment IDs
	 * - arrays of image arrays
	 * - a single image value
	 *
	 * @return array<int, string>
	 */
	private function toImageUrls(mixed $value): array
	{
		if (! is_array($value) || isset($value['url']) || isset($value['ID']) || isset($value['id'])) {
			$url = $this->toImageUrl($value);

			return $url !== '' ? [$url] : [];
		}

		$urls = [];

		foreach (array_slice($value, 0, self::MAX_LIST_ITEMS) as $item) {
			$url = $this->toImageUrl($item);

			if ($url !== '') {
				$urls[] = $url;
			}
		}

		return array_values(array_unique($urls));
	}

	/**
	 * Convert a post ID, WP_Post, or ACF post object value to a permalink.
	 */
	private function toPostUrl(mixed $value): string
	{
		$post = $this->toPost($value);

		if (! $post instanceof WP_Post) {
			return '';
		}

		$url = get_permalink($post);

		return is_string($url) ? $url : '';
	}

	/**
	 * Convert a post ID, WP_Post, or ACF post object value to a title.
	 */
	private function toPostTitle(mixed $value): string
	{
		$post = $this->toPost($value);

		if (! $post instanceof WP_Post) {
			return '';
		}

		return $this->cleanText(get_the_title($post));
	}

	/**
	 * Normalize post-like values.
	 */
	private function toPost(mixed $value): ?WP_Post
	{
		if ($value instanceof WP_Post) {
			return is_post_publicly_viewable($value) && $value->post_password === '' ? $value : null;
		}

		if (is_numeric($value) && (int) $value > 0) {
			$post = get_post((int) $value);

			return $post instanceof WP_Post && is_post_publicly_viewable($post) && $post->post_password === '' ? $post : null;
		}

		if (is_array($value)) {
			if (! empty($value['ID']) && is_numeric($value['ID']) && (int) $value['ID'] > 0) {
				$post = get_post((int) $value['ID']);

				return $post instanceof WP_Post && is_post_publicly_viewable($post) && $post->post_password === '' ? $post : null;
			}

			if (! empty($value['id']) && is_numeric($value['id']) && (int) $value['id'] > 0) {
				$post = get_post((int) $value['id']);

				return $post instanceof WP_Post && is_post_publicly_viewable($post) && $post->post_password === '' ? $post : null;
			}
		}

		return null;
	}

	private function toUrl(mixed $value): string
	{
		$url = SchemaUrl::fromMixed($value);

		return $url?->value() ?? '';
	}

	private function toDate(mixed $value): string
	{
		$date = SchemaDate::fromMixed($value);

		return $date?->value() ?? '';
	}

	private function toDateW3C(mixed $value): string
	{
		$date = SchemaDateTime::fromMixed($value);

		return $date?->value() ?? '';
	}

	private function toTime(mixed $value): string
	{
		$time = SchemaTime::fromMixed($value);

		return $time?->value() ?? '';
	}

	private function toCurrency(mixed $value): string
	{
		$currency = SchemaCurrency::fromMixed($value);

		return $currency?->value() ?? '';
	}

	private function toPrice(mixed $value): string
	{
		$price = SchemaPrice::fromMixed($value);

		return $price?->value() ?? '';
	}
}
