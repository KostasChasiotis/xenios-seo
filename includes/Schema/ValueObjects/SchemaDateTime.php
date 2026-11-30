<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\ValueObjects;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Validated Schema.org date-time value.
 *
 * Uses DATE_W3C by default, which is ISO-8601 compatible and appropriate for
 * most Schema.org dateTime properties, while still allowing a custom PHP
 * DateTimeInterface::format() string when needed later.
 */
final class SchemaDateTime
{
	public function __construct(
		private readonly DateTimeInterface $value,
		private readonly string $format = DATE_W3C,
	) {}

	/**
	 * Safely create a date-time value object from mixed input.
	 */
	public static function fromMixed(mixed $value, string $format = DATE_W3C): ?self
	{
		if ($value instanceof DateTimeInterface) {
			return new self($value, $format);
		}

		if (! is_scalar($value)) {
			return null;
		}

		try {
			$text = trim((string) $value);
            if (preg_match('/^\d{8}$/D', $text)) { $text = substr($text, 0, 4) . '-' . substr($text, 4, 2) . '-' . substr($text, 6, 2); }
            if (! preg_match('/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2})?(?:Z|[+-]\d{2}:?\d{2})?)?$/D', $text)) { return null; }
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $text)) { $format = 'Y-m-d'; }
            $date = new DateTimeImmutable($text, function_exists('wp_timezone') ? wp_timezone() : new \DateTimeZone('UTC'));
            $errors = DateTimeImmutable::getLastErrors();
            return $errors && ($errors['warning_count'] || $errors['error_count']) ? null : new self($date, $format);
		} catch (\Throwable) {
			return null;
		}
	}

	public function value(): string
	{
		return $this->value->format($this->format);
	}
}
