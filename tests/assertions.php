<?php

final class XseoTests
{
    private $passed = 0;
    private $failed = 0;

    public function check($condition, string $label): void
    {
        if ($condition) {
            ++$this->passed;
            echo "PASS: $label\n";
        } else {
            ++$this->failed;
            echo "FAIL: $label\n";
        }
    }

    public function same($expected, $actual, string $label): void
    {
        $this->check($expected === $actual, $label);
        if ($expected !== $actual) {
            echo '  Expected: ' . var_export($expected, true) . "\n  Actual: " . var_export($actual, true) . "\n";
        }
    }

    public function finish(): void
    {
        printf("\n%d passed, %d failed.\n", $this->passed, $this->failed);
        exit($this->failed ? 1 : 0);
    }
}
