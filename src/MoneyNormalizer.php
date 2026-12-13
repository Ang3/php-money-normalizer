<?php

/*
 * This file is part of package ang3/php-money-normalizer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\Normalizer\Money;

use Ang3\Component\Normalizer\AbstractNormalizer;
use Ang3\Component\Normalizer\Exception\NormalizationException;
use Ang3\Component\Normalizer\Number\DecimalSeparator;
use Ang3\Component\Normalizer\Number\NumberNormalizer;
use Ang3\Component\Normalizer\Number\NumberOutput;
use Ang3\Component\Normalizer\Number\Rounding;
use Ang3\Component\Normalizer\OnInvalid;
use Ang3\Component\Normalizer\Text\StringHelper;
use Money\Currencies;
use Money\Currencies\AggregateCurrencies;
use Money\Currencies\BitcoinCurrencies;
use Money\Currencies\CryptoCurrencies;
use Money\Currencies\ISOCurrencies;
use Money\Currency;
use Money\Money;

/**
 * Normalizes an amount and its currency into a Money object of moneyphp/money, exactly: the amount is parsed on its
 * digits by the number normalizer (any notation: "1 234,56 €", "(12.50)", "12.50-"...), never through a float, and must
 * fit the decimals of its currency.
 *
 * The currency is detected in the value ("12,50 €", "EUR 12.50", "0.5 BTC") when $detect is enabled, else it is
 * $currency; a detected currency which differs from $currency is an error. To read the currency of each amount in
 * another column of a dataset, give $currency from that column (e.g. "parameters_from_fields" in the ETL engine).
 *
 * Errors: "invalid_amount", with the reason: "invalid_number", "missing_currency", "unknown_currency" (unknown or not
 * accepted), "currency_mismatch" or "too_precise".
 */
final class MoneyNormalizer extends AbstractNormalizer
{
    public const SYMBOLS = ['€' => 'EUR', '$' => 'USD', '£' => 'GBP', '¥' => 'JPY'];

    public const CURRENCY_LISTS = ['iso', 'bitcoin', 'crypto'];

    /**
     * Currencies of the symbols shared by several currencies: with $currency, such a symbol is read in $currency (e.g.
     * "$12" in CAD).
     */
    private const AMBIGUOUS_SYMBOL_CURRENCIES = ['USD', 'JPY', 'GBP'];

    private readonly Currencies $currencyList;

    private readonly NumberNormalizer $numbers;

    /**
     * Number normalizers rounding to the decimals of the currencies, by number of decimals.
     *
     * @var array<int, NumberNormalizer>
     */
    private array $roundings = [];

    /**
     * @var array<string, true>
     */
    private array $acceptedCodes = [];

    /**
     * Bounds of the amounts, as decimal strings, checked after the rounding to the decimals of the currency.
     */
    private readonly ?string $min;
    private readonly ?string $max;

    /**
     * Currencies of the symbols detected in the values, among the currency lists.
     *
     * @var array<string, string>
     */
    private array $detectedSymbols = [];

    /**
     * @param list<string>          $currencies          currency lists: "iso" (ISO 4217), "bitcoin" (XBT), "crypto"
     * @param list<string>          $accepted            accepted currency codes (all when empty)
     * @param array<string, string> $symbols             currency of the symbols detected in the values
     * @param list<string>          $thousandsSeparators see the number normalizer
     */
    public function __construct(
        private readonly ?string $currency = null,
        private readonly bool $detect = true,
        private readonly array $currencies = ['iso'],
        array $accepted = [],
        array $symbols = self::SYMBOLS,
        private readonly Rounding $rounding = Rounding::Error,
        DecimalSeparator $decimalSeparator = DecimalSeparator::Dot,
        array $thousandsSeparators = [],
        bool $allowNegative = true,
        int|float|null $min = null,
        int|float|null $max = null,
        private readonly MoneyFormat $format = MoneyFormat::Money,
        private readonly OnInvalid $onInvalid = OnInvalid::Error,
    ) {
        self::assertStringList('currencies', $currencies);
        self::assertStringList('accepted', $accepted);
        self::assertStringMap('symbols', $symbols);
        self::check([] !== $currencies, 'currencies', 'At least one currency list is required.');

        foreach ($currencies as $index => $list) {
            self::check(\in_array($list, self::CURRENCY_LISTS, true), 'currencies', sprintf('The currency list must be one of "%s".', implode('", "', self::CURRENCY_LISTS)), sprintf('currencies[%d]', $index));
        }

        $this->currencyList = new AggregateCurrencies(array_map(static fn (string $list): Currencies => match ($list) {
            'bitcoin' => new BitcoinCurrencies(),
            'crypto' => new CryptoCurrencies(),
            default => new ISOCurrencies(),
        }, $currencies));

        self::check(null === $currency || $this->exists($currency), 'currency', sprintf('The currency "%s" is unknown.', (string) $currency));

        foreach ($accepted as $index => $code) {
            self::check($this->exists($code), 'accepted', sprintf('The currency "%s" is unknown.', $code), sprintf('accepted[%d]', $index));
            $this->acceptedCodes[strtoupper($code)] = true;
        }

        foreach ($symbols as $symbol => $code) {
            if ($this->exists($code)) {
                $this->detectedSymbols[(string) $symbol] = strtoupper($code);
            } else {
                // The default symbols follow the currency lists; the given ones must exist
                self::check(self::SYMBOLS === $symbols, 'symbols', sprintf('The currency "%s" is unknown.', $code), sprintf('symbols.%s', $symbol));
            }
        }

        // The currency is removed by the detection; the other symbols are removed by the number normalizer
        // The detected currency is removed by detect(): any other symbol left is an error, never silently dropped
        $this->numbers = new NumberNormalizer(
            decimalSeparator: $decimalSeparator,
            thousandsSeparators: $thousandsSeparators,
            stripCurrencySymbols: false,
            currencyCodes: [],
            allowNegative: $allowNegative,
            output: NumberOutput::String,
        );
        self::check(null === $min || null === $max || $min <= $max, 'max', 'The maximum must be greater than or equal to the minimum.');
        self::check(null === $currency || [] === $this->acceptedCodes || isset($this->acceptedCodes[strtoupper($currency)]), 'currency', sprintf('The currency "%s" is not accepted.', (string) $currency));
        $this->min = null === $min ? null : self::toDecimalString($min);
        $this->max = null === $max ? null : self::toDecimalString($max);
    }

    public function normalize(mixed $value): mixed
    {
        if (null === $value) {
            return null;
        }

        if (\is_bool($value)) {
            return $this->reject($value, 'invalid_number', 'a boolean is not an amount');
        }

        // A Money object goes through the same checks as a written amount: currency, accepted currencies, bounds
        if ($value instanceof Money) {
            $code = $value->getCurrency()->getCode();

            if (!$this->exists($code)) {
                return $this->reject($value, 'unknown_currency', sprintf('the currency "%s" is unknown', $code));
            }

            // Already exact: never read again as a written number
            [$amount, $detected, $decimal] = [null, $code, self::toDecimal($value->getAmount(), $this->currencyList->subunitFor($value->getCurrency()))];
        } else {
            $decimal = null;
            $string = $this->stringify($value);

            // A value badly encoded (e.g. Windows-1252) is read, so that its currency symbol is detected
            if (!StringHelper::isUtf8($string)) {
                $string = StringHelper::convertToUtf8($string, 'Windows-1252') ?? StringHelper::stripInvalidUtf8($string);
            }

            $amount = \is_int($value) || \is_float($value) ? $value : trim(StringHelper::normalizeSpaces($string));

            if ('' === $amount) {
                return null;
            }

            [$amount, $detected, $bySymbol] = \is_string($amount) && $this->detect ? $this->detect($amount) : [$amount, null, false];

            // A symbol shared by several currencies ("$", "¥", "£") is read in the expected currency
            if ($bySymbol && null !== $this->currency && \in_array($detected, self::AMBIGUOUS_SYMBOL_CURRENCIES, true)) {
                $detected = strtoupper($this->currency);
            }
        }

        $expected = null === $this->currency ? null : strtoupper($this->currency);

        if (null !== $detected && null !== $expected && $detected !== $expected) {
            return $this->reject($value, 'currency_mismatch', sprintf('the amount is in %s, %s expected', $detected, $expected));
        }

        $code = $detected ?? $expected;

        if (null === $code || '' === $code) {
            return $this->reject($value, 'missing_currency', 'no currency');
        }

        $currency = new Currency($code);

        if ([] !== $this->acceptedCodes && !isset($this->acceptedCodes[$code])) {
            return $this->reject($value, 'unknown_currency', sprintf('the currency "%s" is not accepted', $code));
        }

        $subunit = $this->currencyList->subunitFor($currency);

        if (null === $decimal) {
            try {
                $decimal = $this->numbers->normalize($amount);
            } catch (NormalizationException $e) {
                return $this->reject($value, 'invalid_number', rtrim($e->getMessage(), '.'));
            }
        }

        if (!\is_string($decimal)) {
            return null;
        }

        if (\strlen(explode('.', $decimal.'.')[1]) > $subunit) {
            if (Rounding::Error === $this->rounding) {
                return $this->reject($value, 'too_precise', sprintf('%s has at most %d decimals', $code, $subunit));
            }

            // Rounding a clean decimal string cannot fail
            $rounded = ($this->roundings[$subunit] ??= new NumberNormalizer(precision: $subunit, rounding: $this->rounding, output: NumberOutput::String))->normalize($decimal);
            \assert(\is_string($rounded));
            $decimal = $rounded;
        }

        \assert(is_numeric($decimal));

        if (null !== $this->min && bccomp($decimal, $this->min, $subunit + 1) < 0) {
            return $this->reject($value, 'invalid_number', sprintf('the amount must be greater than or equal to %s', $this->min));
        }

        if (null !== $this->max && bccomp($decimal, $this->max, $subunit + 1) > 0) {
            return $this->reject($value, 'invalid_number', sprintf('the amount must be lower than or equal to %s', $this->max));
        }

        return $this->format(new Money(self::toMinorUnits($decimal, $subunit), $currency));
    }

    private function exists(string $code): bool
    {
        return '' !== $code && $this->currencyList->contains(new Currency(strtoupper($code)));
    }

    /**
     * Finds a currency code or symbol at the start or the end of the value.
     *
     * @return array{string, string|null, bool} the amount without the currency, the currency found, and whether it was
     *                                          found by its symbol
     */
    private function detect(string $value): array
    {
        // A code before ("EUR 12.50") or after ("0.5 BTC") the amount
        foreach (['/^([A-Za-z]{3,5})\s*([^A-Za-z].*)$/su' => [1, 2], '/^(.*[^A-Za-z])\s*([A-Za-z]{3,5})$/su' => [2, 1]] as $pattern => [$codeGroup, $amountGroup]) {
            if (1 === preg_match($pattern, $value, $matches) && $this->exists($matches[$codeGroup])) {
                return [trim($matches[$amountGroup]), strtoupper($matches[$codeGroup]), false];
            }
        }

        foreach ($this->detectedSymbols as $symbol => $code) {
            if ('' !== $symbol && str_contains($value, $symbol)) {
                return [trim(str_replace($symbol, '', $value)), $code, true];
            }
        }

        return [$value, null, false];
    }

    /**
     * @return numeric-string
     */
    private static function toMinorUnits(string $decimal, int $subunit): string
    {
        $negative = str_starts_with($decimal, '-');
        [$integer, $fraction] = explode('.', ltrim($decimal, '-').'.');
        $digits = ltrim($integer.str_pad($fraction, $subunit, '0'), '0');

        /** @var numeric-string $minor */
        $minor = '' === $digits ? '0' : ($negative ? '-' : '').$digits;

        return $minor;
    }

    private function format(Money $money): mixed
    {
        $amount = $money->getAmount();

        return match ($this->format) {
            MoneyFormat::Money => $money,
            MoneyFormat::Minor => (string) (int) $amount === $amount ? (int) $amount : $amount,
            MoneyFormat::Decimal => self::toDecimal($amount, $this->currencyList->subunitFor($money->getCurrency())),
            MoneyFormat::Array => ['amount' => $amount, 'currency' => $money->getCurrency()->getCode()],
        };
    }

    private static function toDecimal(string $minor, int $subunit): string
    {
        $negative = str_starts_with($minor, '-');
        $digits = str_pad(ltrim($minor, '-'), $subunit + 1, '0', \STR_PAD_LEFT);
        $decimal = 0 === $subunit ? $digits : substr($digits, 0, -$subunit).'.'.substr($digits, -$subunit);

        return ($negative ? '-' : '').$decimal;
    }

    private function reject(mixed $value, string $reason, string $detail): mixed
    {
        return match ($this->onInvalid) {
            OnInvalid::Null => null,
            OnInvalid::Pass => $value,
            OnInvalid::Error => throw $this->invalid($value, 'invalid_amount', sprintf('The value is not a valid amount: %s.', $detail), ['expected' => 'an amount', 'reason' => $reason]),
        };
    }

    /**
     * @return numeric-string
     */
    private static function toDecimalString(int|float $number): string
    {
        $string = \is_int($number) ? (string) $number : rtrim(rtrim(number_format($number, 14, '.', ''), '0'), '.');

        \assert(is_numeric($string));

        return $string;
    }
}
