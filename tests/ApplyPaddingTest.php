<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Iterator;

final class ApplyPaddingTest extends BaseStringSuite
{
    public static function __validData(): Iterator
    {
        yield ['foo bar', 'foo bar', 0];
        yield ['  foo bar', 'foo bar', 2];
        yield ['foo bar  ', 'foo bar', 0, 2];
        yield ['  foo bar  ', 'foo bar', 2, 2];
        yield ['foo bar', 'foo bar', 2, 2, ''];
    }

    #[DataProvider('__validData')]
    public function testStringIsPaddedOnBothSides(string $expected, string $string, int $left = 0, int $right = 0, string $padding = ' '): void
    {
        $utility = $this->utility($string);
        $reflectionClass = new ReflectionClass($utility::class);
        $reflectionMethod = $reflectionClass->getMethod('applyPadding');
        $this->assertEquals($expected, $reflectionMethod->invokeArgs($utility, [$left, $right, $padding])->value());
    }
}
