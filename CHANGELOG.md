# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html). Until 1.0, minor versions may contain breaking changes.

## [0.2.0] - Unreleased

### Changed

- The currency lists are a list of `CurrencyList` enums (`CurrencyList::Iso`, `Bitcoin`, `Crypto`), which replaces
  `MoneyNormalizer::CURRENCY_LISTS`.
- The accounting notations of negative amounts, `(12.50)` and `12.50-`, are disabled by default, as in
  `ang3/php-normalizer` 0.2; the new `$allowParentheses` and `$allowTrailingMinus` parameters enable them.
- The symbols shared by several currencies (`$`, `£`, `¥`) are never guessed: without `$currency`, nor a currency
  given by `$symbols`, they are an error with the new `ambiguous_currency` reason, instead of being read as USD, GBP and
  JPY. `$symbols` only holds `€` by default; `MoneyNormalizer::AMBIGUOUS_SYMBOLS` keeps the most common readings.
- Requires `ang3/php-normalizer` 0.2, whose number normalizer no longer strips the currencies: any currency symbol which
  is not the detected one is an invalid number.

## [0.1.0] - 2026-12-14

First release: `MoneyNormalizer`, exact amounts with their currency (detected, given or read on each row), fiat or
crypto, checked against the decimals of the currency, as Money objects (moneyphp/money).

[0.2.0]: https://github.com/Ang3/php-money-normalizer/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/Ang3/php-money-normalizer/releases/tag/v0.1.0
