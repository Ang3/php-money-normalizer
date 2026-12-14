# Money normalizer

> 🇫🇷 [Version française](../fr/index.md)

`MoneyNormalizer` turns an amount and its currency into a `Money` object, exactly: the amount is parsed on its digits by
the `NumberNormalizer` of ang3/php-normalizer (any notation), never through a float, and must fit the decimals of its
currency (2 for EUR, 0 for JPY, 3 for TND, 8 for BTC...).

## Currency

The currency is **detected** in the value — a code before or after the amount (`EUR 12.50`, `0.5 btc`) or a symbol
(`12,50 €`) — when `$detect` is enabled, else it is `$currency`. A detected currency which differs from `$currency` is
an error (`currency_mismatch`): an amount is never silently read in another currency. A symbol which is not the detected
currency is an error too (`12 ₹` with `$currency: 'EUR'`).

A symbol shared by several currencies (`$`: dollars of the United States, Canada, Australia, Mexico…; `£`; `¥`: yen and
yuan) is **never guessed**: it is read in `$currency` when it is given (`$12` with `$currency: 'CAD'`), else in the
currency `$symbols` gives it (`symbols: ['$' => 'AUD']`), else it is an error (`ambiguous_currency`).
`MoneyNormalizer::AMBIGUOUS_SYMBOLS` holds their most common reading (`$` USD, `£` GBP, `¥` JPY), for the sources
using it: `symbols: [...MoneyNormalizer::SYMBOLS, ...MoneyNormalizer::AMBIGUOUS_SYMBOLS]`.

A `Money` object goes through the same checks (expected and accepted currencies, currency lists, bounds). A value badly
encoded is read as Windows-1252, its symbol included.

## Decimals

An amount must fit the decimals of its currency (2 for EUR, 0 for JPY, 3 for TND, 8 for BTC). By default, more decimals
are an error (`too_precise`): rounding an amount silently changes it. When the source is known to give more decimals,
choose the rounding explicitly:

```php
use Ang3\Component\Normalizer\Number\Rounding;

// "12.345" → 12.35 €: half away from zero
new MoneyNormalizer(currency: 'EUR', rounding: Rounding::HalfUp);
// "12,349" → 12.34 €: truncation, toward zero
new MoneyNormalizer(currency: 'EUR', decimalSeparator: DecimalSeparator::Comma, rounding: Rounding::Down);
```

`HalfEven` (banker's rounding) and `Up` (away from zero) are also available.

For spreadsheet exports, prefer `HalfUp` to truncation: the extra decimals usually come from floating point artifacts
(`12.349999999999` for 12.35), which `HalfUp` reads back as 12.35 while `Down` would give 12.34.

## Parameters

| Parameter              | Type                    | Default             | Description                                                              |
|------------------------|-------------------------|---------------------|--------------------------------------------------------------------------|
| `$currency`            | `?string`               | `null`              | Currency of the amounts without detected currency.                       |
| `$detect`              | `bool`                  | `true`              | Detect a currency code or symbol in the values.                          |
| `$currencies`          | `list<CurrencyList>`    | `[CurrencyList::Iso]` | Currency lists: `Iso` (ISO 4217), `Bitcoin` (XBT), `Crypto` (moneyphp). |
| `$accepted`            | `list<string>`          | `[]`                | Accepted currencies (all when empty).                                    |
| `$symbols`             | `array<string, string>` | `€` EUR             | Currency of the symbols detected in the values, ambiguous ones included (see above). |
| `$rounding`            | `Rounding`              | `Error`             | More decimals than the currency: `Error`, `HalfUp`, `HalfEven`, `Down`, `Up`. |
| `$decimalSeparator`    | `DecimalSeparator`      | `Dot`               | `Dot`, `Comma` or `Auto` (see the number normalizer).                    |
| `$thousandsSeparators` | `list<string>`          | `[]`                | Thousands separators.                                                    |
| `$allowNegative`       | `bool`                  | `true`              | Accept negative amounts.                                                 |
| `$allowParentheses`    | `bool`                  | `false`             | Accept `(12.50)` as -12.50 (accounting notation: accounting statements, "Accounting" format of spreadsheets). |
| `$allowTrailingMinus`  | `bool`                  | `false`             | Accept `12.50-` as -12.50 (minus sign after the amount, exports of some ERP). |
| `$min`, `$max`         | `int\|float\|null`      | `null`              | Bounds of the amount (major units), after the rounding to the decimals of the currency. |
| `$format`              | `MoneyFormat`           | `Money`             | `Money` (object), `Minor` (int in minor units, or a numeric string beyond the int range), `Decimal` (`"1234.50"`) or `Array` (`["amount" => "123450", "currency" => "EUR"]`). |
| `$onInvalid`           | `OnInvalid`             | `Error`             | `Error`, `Null` or `Pass`.                                               |

## Errors

`invalid_amount`, with the `reason`:

| `reason`            | Meaning                                                           |
|---------------------|-------------------------------------------------------------------|
| `invalid_number`    | Not an amount, negative when refused, out of bounds.              |
| `missing_currency`  | No currency detected and no `$currency`.                          |
| `ambiguous_currency` | A symbol shared by several currencies (`$`, `£`, `¥`), without `$currency` nor `$symbols` giving its currency. |
| `unknown_currency`  | A currency not accepted.                                          |
| `currency_mismatch` | The detected currency differs from `$currency`.                   |
| `too_precise`       | More decimals than the currency, with `Rounding::Error`.          |
