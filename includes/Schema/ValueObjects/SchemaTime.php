<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\ValueObjects;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Validated Schema.org time value.
 *
 * Uses `H:i:s` by default, while allowing custom DateTime format strings.
 */
final class SchemaTime
{
	public function __construct(
		private readonly DateTimeInterface $value,
		private readonly string $format = 'H:i:s',
	) {}

	/**
	 * Safely create a time value object from mixed input.
	 */
	public static function fromMixed(mixed $value, string $format = 'H:i:s'): ?self
	{
		if ($value instanceof DateTimeInterface) {
			return new self($value, $format);
		}

		if (! is_scalar($value)) {
			return null;
		}

		$text = strtolower(trim((string) $value));
		$text = preg_replace('/\s+/', '', $text);

		if (! is_string($text) || $text === '') {
			return null;
		}

		foreach (['g:ia', 'h:ia', 'H:i:s', 'H:i'] as $inputFormat) {
			$dateTime = DateTimeImmutable::createFromFormat('!' . $inputFormat, $text);

			 $errors = DateTimeImmutable::getLastErrors();
            if ($dateTime instanceof DateTimeImmutable && (! $errors || (! $errors['warning_count'] && ! $errors['error_count']))) {
				return new self($dateTime, $format);
			}
		}

        return null;
	}

	public function value(): string
	{
		return $this->value->format($this->format);
	}
}
