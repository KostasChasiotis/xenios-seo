<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\ValueObjects;

/**
 * Validated schema price value.
 *
 * This object extracts and normalizes numeric prices but does not make
 * assumptions about currency.
 */
final class SchemaPrice
{
	public function __construct(
		private readonly float $value,
	) {
		if (! is_finite($value) || $value < 0) {
			throw new \InvalidArgumentException('Schema price cannot be negative.');
		}
	}

	/**
	 * Safely create a price value object from mixed input.
	 */
	public static function fromMixed(mixed $value): ?self
	{
		if (is_int($value) || is_float($value)) {
			try {
				return new self((float) $value);
			} catch (\InvalidArgumentException) {
				return null;
			}
		}

		if (! is_scalar($value)) {
			return null;
		}

		$text = wp_strip_all_tags((string) $value);
		$text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		$text = str_replace(',', '.', $text);

		if (! preg_match('/^\d+(?:\.\d+)?$/D', trim($text), $matches)) {
			return null;
		}

		try {
			return new self((float) $matches[0]);
		} catch (\InvalidArgumentException) {
			return null;
		}
	}

	public function value(): string
	{
		return number_format($this->value, 2, '.', '');
	}

	public function float(): float
	{
		return $this->value;
	}
}
