<?php

declare(strict_types=1);

namespace XeniosSEO\Schema\ValueObjects;

use XeniosSEO\Schema\Enums\Currency;

final class SchemaCurrency
{
    public function __construct(
        private readonly Currency $value,
    ) {}

    public static function fromMixed(mixed $value): ?self
    {
        if (! is_scalar($value)) {
            return null;
        }

        $currency = Currency::tryFrom(strtoupper(trim((string) $value)));

        return $currency instanceof Currency ? new self($currency) : null;
    }

    public function value(): string
    {
        return $this->value->value;
    }
}
