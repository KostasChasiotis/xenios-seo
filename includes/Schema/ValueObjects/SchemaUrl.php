<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\ValueObjects;

/**
 * Validated Schema.org URL value.
 *
 * This object does not try to repair malformed URLs. The input must already
 * be a valid absolute URL.
 */
final class SchemaUrl
{
	private string $value;

	public function __construct(string $value)
	{
		$value = trim($value);

		if (filter_var($value, FILTER_VALIDATE_URL) === false || ! in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true) || parse_url($value, PHP_URL_USER) !== null || preg_match('/[\x00-\x20\x7f]/', $value) || str_contains($value, '\\')) {
			throw new \InvalidArgumentException('Invalid schema URL.');
		}

		$this->value = $value;
	}

	/**
	 * Safely create a URL value object from mixed input.
	 */
	public static function fromMixed(mixed $value): ?self
	{
		if (! is_scalar($value)) {
			return null;
		}

		try {
			return new self((string) $value);
		} catch (\InvalidArgumentException) {
			return null;
		}
	}

	public function value(): string
	{
		return $this->value;
	}
}
