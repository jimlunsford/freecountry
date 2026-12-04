<?php

declare(strict_types=1);

namespace FreeCountry\Tests\Unit\Controller;

use FreeCountry\Controller\Form;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FormTest extends TestCase
{
    public function testAWholeNumberIsRead(): void
    {
        self::assertSame(20, Form::number('20'));
        self::assertSame(0, Form::number('0'));
        self::assertSame(5, Form::number(' 5 '), 'Spaces around it are fine.');
        self::assertSame(7, Form::number('007'));
        self::assertSame(999999999999999999, Form::number('999999999999999999'), '18 digits.');
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function notNumbers(): iterable
    {
        yield 'missing' => [null];
        yield 'empty' => [''];
        yield 'spaces' => ['   '];
        yield 'a word' => ['lots'];
        yield 'below 0' => ['-5'];
        yield 'a plus sign' => ['+5'];
        yield 'a point' => ['2.5'];
        yield 'a comma' => ['1,000'];
        yield 'an exponent' => ['1e3'];
        yield 'hex' => ['0x10'];
        yield 'two numbers' => ['5 5'];
        yield '19 digits' => ['1000000000000000000'];
        yield 'a digit from another script' => ["\u{0665}"];
    }

    #[DataProvider('notNumbers')]
    public function testAnythingElseIsNotANumber(?string $value): void
    {
        self::assertNull(Form::number($value));
    }
}
