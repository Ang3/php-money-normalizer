<?php

/*
 * This file is part of package ang3/php-money-normalizer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\Normalizer\Money\Tests;

use Ang3\Component\Normalizer\Exception\InvalidParameterException;
use Ang3\Component\Normalizer\Exception\NormalizationException;
use Ang3\Component\Normalizer\Money\CurrencyList;
use Ang3\Component\Normalizer\Money\MoneyFormat;
use Ang3\Component\Normalizer\Money\MoneyNormalizer;
use Ang3\Component\Normalizer\Number\DecimalSeparator;
use Ang3\Component\Normalizer\Number\Rounding;
use Ang3\Component\Normalizer\OnInvalid;
use Money\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MoneyNormalizerTest extends TestCase
{
    /**
     * @return iterable<string, array{\Closure(): MoneyNormalizer, mixed, mixed}>
     */
    public static function provideValues(): iterable
    {
        $array = static fn (mixed ...$arguments): \Closure => static fn (): MoneyNormalizer => new MoneyNormalizer(...$arguments, format: MoneyFormat::Array);

        yield 'plain amount' => [$array(currency: 'EUR'), '1234.5', ['amount' => '123450', 'currency' => 'EUR']];
        yield 'French notation with symbol' => [$array(decimalSeparator: DecimalSeparator::Comma), "1\u{202F}234,56\u{00A0}€", ['amount' => '123456', 'currency' => 'EUR']];
        yield 'code before' => [$array(), 'EUR 12.50', ['amount' => '1250', 'currency' => 'EUR']];
        yield 'code after, lower case' => [$array(), '12.50 usd', ['amount' => '1250', 'currency' => 'USD']];
        yield 'parentheses negative' => [$array(currency: 'EUR', allowParentheses: true), '(12.50)', ['amount' => '-1250', 'currency' => 'EUR']];
        yield 'trailing minus' => [$array(currency: 'EUR', allowTrailingMinus: true), '12.50-', ['amount' => '-1250', 'currency' => 'EUR']];
        yield 'yen without decimals' => [$array(currency: 'JPY', thousandsSeparators: [',']), '¥1,500', ['amount' => '1500', 'currency' => 'JPY']];
        yield 'dinar with 3 decimals' => [$array(), '1.234 TND', ['amount' => '1234', 'currency' => 'TND']];
        yield 'integer' => [$array(currency: 'EUR'), 1999, ['amount' => '199900', 'currency' => 'EUR']];
        yield 'float' => [$array(currency: 'EUR'), 19.99, ['amount' => '1999', 'currency' => 'EUR']];
        yield 'bitcoin' => [$array(currencies: [CurrencyList::Iso, CurrencyList::Bitcoin]), '0.00012345 XBT', ['amount' => '12345', 'currency' => 'XBT']];
        yield 'crypto' => [$array(currencies: [CurrencyList::Crypto]), '1.5 ETH', ['amount' => '150000000', 'currency' => 'ETH']];
        yield 'rounding' => [$array(currency: 'EUR', rounding: Rounding::HalfUp), '1.235', ['amount' => '124', 'currency' => 'EUR']];
        yield 'spreadsheet float artifact rounded' => [$array(currency: 'EUR', rounding: Rounding::HalfUp), '12.349999999999', ['amount' => '1235', 'currency' => 'EUR']];
        yield 'truncation' => [$array(currency: 'EUR', decimalSeparator: DecimalSeparator::Comma, rounding: Rounding::Down), '12,349', ['amount' => '1234', 'currency' => 'EUR']];
        yield 'minor units' => [static fn (): MoneyNormalizer => new MoneyNormalizer(currency: 'EUR', format: MoneyFormat::Minor), '12.5', 1250];
        yield 'decimal' => [static fn (): MoneyNormalizer => new MoneyNormalizer(currency: 'EUR', format: MoneyFormat::Decimal), '12.5', '12.50'];
        yield 'negative decimal below one' => [static fn (): MoneyNormalizer => new MoneyNormalizer(currency: 'EUR', format: MoneyFormat::Decimal), '-0.05', '-0.05'];
        yield 'decimal without subunit' => [static fn (): MoneyNormalizer => new MoneyNormalizer(currency: 'JPY', format: MoneyFormat::Decimal), '1500', '1500'];
        yield 'beyond the int range stays exact' => [static fn (): MoneyNormalizer => new MoneyNormalizer(currency: 'EUR', format: MoneyFormat::Minor), '123456789012345678901.23', '12345678901234567890123'];
        yield 'blank' => [static fn (): MoneyNormalizer => new MoneyNormalizer(currency: 'EUR'), "\u{00A0}", null];
        yield 'invalid to null' => [static fn (): MoneyNormalizer => new MoneyNormalizer(currency: 'EUR', onInvalid: OnInvalid::Null), 'abc', null];
    }

    /**
     * @param \Closure(): MoneyNormalizer $normalizer
     */
    #[DataProvider('provideValues')]
    public function testValues(\Closure $normalizer, mixed $value, mixed $expected): void
    {
        self::assertSame($expected, $normalizer()->normalize($value));
    }

    public function testMoneyObject(): void
    {
        $money = (new MoneyNormalizer(decimalSeparator: DecimalSeparator::Comma))->normalize('19,99 €');

        self::assertInstanceOf(Money::class, $money);
        self::assertTrue($money->equals(Money::EUR(1999)));
    }

    /**
     * @return iterable<string, array{MoneyNormalizer, mixed, string}>
     */
    public static function provideErrors(): iterable
    {
        yield 'too precise' => [new MoneyNormalizer(currency: 'EUR'), '1.234', 'too_precise'];
        yield 'no currency' => [new MoneyNormalizer(), '12.50', 'missing_currency'];
        yield 'currency mismatch' => [new MoneyNormalizer(currency: 'EUR'), '12.50 USD', 'currency_mismatch'];
        yield 'not accepted' => [new MoneyNormalizer(accepted: ['EUR']), '12.50 USD', 'unknown_currency'];
        yield 'not an amount' => [new MoneyNormalizer(currency: 'EUR'), 'twelve', 'invalid_number'];
        yield 'negative refused' => [new MoneyNormalizer(currency: 'EUR', allowNegative: false), '-1', 'invalid_number'];
        yield 'parentheses not allowed by default' => [new MoneyNormalizer(currency: 'EUR'), '(12.50)', 'invalid_number'];
        yield 'trailing minus not allowed by default' => [new MoneyNormalizer(currency: 'EUR'), '12.50-', 'invalid_number'];
        yield 'above max' => [new MoneyNormalizer(currency: 'EUR', max: 999), '1000', 'invalid_number'];
    }

    #[DataProvider('provideErrors')]
    public function testErrors(MoneyNormalizer $normalizer, mixed $value, string $reason): void
    {
        try {
            $normalizer->normalize($value);
            self::fail('The normalization was expected to fail.');
        } catch (NormalizationException $exception) {
            self::assertSame('invalid_amount', $exception->errorCode());
            self::assertSame(MoneyNormalizer::class, $exception->normalizer());
            self::assertSame($reason, $exception->reason());
        }
    }

    public function testFindingsOfTheReview(): void
    {
        // Another symbol than the detected or expected currency is never dropped
        foreach ([
            [new MoneyNormalizer(currency: 'EUR'), '12 ₹', 'invalid_number'],
            [new MoneyNormalizer(symbols: ['€' => 'EUR']), '£12', 'ambiguous_currency'],
            [new MoneyNormalizer(), '$12', 'ambiguous_currency'],
            [new MoneyNormalizer(), '12 ¥', 'ambiguous_currency'],
            [new MoneyNormalizer(currency: 'USD', symbols: ['$' => 'CAD']), '$12', 'currency_mismatch'],
            [new MoneyNormalizer(), '€12 USD', 'invalid_number'],
            [new MoneyNormalizer(currency: 'USD', detect: false), '12 €', 'invalid_number'],
            [new MoneyNormalizer(currency: 'EUR'), true, 'invalid_number'],
            [new MoneyNormalizer(currency: 'EUR', accepted: ['EUR']), Money::USD(100), 'currency_mismatch'],
            [new MoneyNormalizer(format: MoneyFormat::Decimal), new Money(1, new \Money\Currency('XBT')), 'unknown_currency'],
            [new MoneyNormalizer(currency: 'EUR', max: 999.99), '1000.00', 'invalid_number'],
        ] as [$normalizer, $value, $reason]) {
            try {
                $normalizer->normalize($value);
                self::fail(sprintf('The value was expected to be rejected (%s).', $reason));
            } catch (NormalizationException $exception) {
                self::assertSame($reason, $exception->reason());
            }
        }

        // A value in Windows-1252, a Money object kept exact, a shared symbol read in the expected currency
        self::assertSame(['amount' => '1200', 'currency' => 'EUR'], (new MoneyNormalizer(format: MoneyFormat::Array))->normalize("12 \x80"));
        self::assertSame('12.50', (new MoneyNormalizer(decimalSeparator: DecimalSeparator::Comma, format: MoneyFormat::Decimal))->normalize(Money::EUR(1250)));
        self::assertSame(['amount' => '1200', 'currency' => 'CAD'], (new MoneyNormalizer(currency: 'CAD', format: MoneyFormat::Array))->normalize('$12'));
        // The currency of the ambiguous symbols given for a source, or their most common reading
        self::assertSame(['amount' => '1200', 'currency' => 'AUD'], (new MoneyNormalizer(symbols: ['$' => 'AUD'], format: MoneyFormat::Array))->normalize('$12'));
        self::assertSame(['amount' => '1200', 'currency' => 'USD'], (new MoneyNormalizer(symbols: [...MoneyNormalizer::SYMBOLS, ...MoneyNormalizer::AMBIGUOUS_SYMBOLS], format: MoneyFormat::Array))->normalize('$12'));

        // The bounds apply to the amount rounded to the decimals of the currency
        self::assertSame('999.99', (new MoneyNormalizer(currency: 'EUR', rounding: Rounding::HalfUp, max: 999.99, format: MoneyFormat::Decimal))->normalize('999.994'));
    }

    public function testTheExpectedCurrencyMustBeAccepted(): void
    {
        $this->expectException(InvalidParameterException::class);

        new MoneyNormalizer(currency: 'USD', accepted: ['EUR']);
    }

    public function testInvalidParameters(): void
    {
        foreach ([
            'currency' => static fn (): MoneyNormalizer => new MoneyNormalizer(currency: 'XYZ'),
            'currencies[0]' => static fn (): MoneyNormalizer => new MoneyNormalizer(currencies: ['fiat']),
            'currencies' => static fn (): MoneyNormalizer => new MoneyNormalizer(currencies: []),
            'accepted[1]' => static fn (): MoneyNormalizer => new MoneyNormalizer(accepted: ['EUR', 'ETH']),
            'symbols.$' => static fn (): MoneyNormalizer => new MoneyNormalizer(symbols: ['$' => 'XYZ']),
            'max' => static fn (): MoneyNormalizer => new MoneyNormalizer(min: 10, max: 1),
        ] as $path => $create) {
            try {
                $create();
                self::fail(sprintf('The parameter "%s" was expected to be invalid.', $path));
            } catch (InvalidParameterException $exception) {
                self::assertSame($path, $exception->path());
            }
        }
    }
}
