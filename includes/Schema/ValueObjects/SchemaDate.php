<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\ValueObjects;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Validated Schema.org date value.
 *
 * Schema.org date values generally use ISO 8601 date format. The default
 * output is `Y-m-d`, while still allowing custom DateTime format strings.
 */
final class SchemaDate
{
	public function __construct(
		private readonly DateTimeInterface $value,
		private readonly string $format = 'Y-m-d',
	) {}

	/**
	 * Safely create a date value object from mixed input.
	 */
	public static function fromMixed(mixed $value, string $format = 'Y-m-d'): ?self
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
            $date = new DateTimeImmutable($text);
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
