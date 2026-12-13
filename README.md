PHP Money Normalizer
====================

[![CI](https://github.com/Ang3/php-money-normalizer/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Ang3/php-money-normalizer/actions/workflows/ci.yml)
[![PHP Version Require](https://poser.pugx.org/ang3/php-money-normalizer/require/php)](https://packagist.org/packages/ang3/php-money-normalizer)
[![Latest Stable Version](https://poser.pugx.org/ang3/php-money-normalizer/v/stable)](https://packagist.org/packages/ang3/php-money-normalizer)
[![Latest Unstable Version](https://poser.pugx.org/ang3/php-money-normalizer/v/unstable)](https://packagist.org/packages/ang3/php-money-normalizer)
[![Total Downloads](https://poser.pugx.org/ang3/php-money-normalizer/downloads)](https://packagist.org/packages/ang3/php-money-normalizer)
[![License](https://poser.pugx.org/ang3/php-money-normalizer/license)](https://packagist.org/packages/ang3/php-money-normalizer)

A [normalizer](https://github.com/Ang3/php-normalizer) of **amounts with their currency** into exact money values of
[moneyphp/money](https://github.com/moneyphp/money): fiat currencies (ISO 4217) and crypto currencies, with the decimals
of each currency, from dirty notations ("1 234,56 €", "EUR 12.50", "(12.50)", "0.5 BTC").

Installation
------------

```bash
composer require ang3/php-money-normalizer
```

Requires PHP >= 8.2 and the `bcmath` extension (moneyphp/money).

Usage
-----

```php
use Ang3\Component\Normalizer\Money\MoneyNormalizer;
use Ang3\Component\Normalizer\Number\DecimalSeparator;

$money = new MoneyNormalizer(currency: 'EUR', decimalSeparator: DecimalSeparator::Comma);
$money->normalize('1 234,56 €'); // Money::EUR(123456)
$money->normalize('1,234');      // error: EUR has at most 2 decimals
```

In a pipeline of the [PHP ETL Engine](https://github.com/Ang3/php-etl-engine), register it with
`ang3/php-etl-normalizer-transformer`, and read the currency of each row with `parameters_from_fields`:

```php
NormalizerTransformers::register($builder, ['money' => MoneyNormalizer::class]);

new ComponentMetadata('money', ['currency' => 'EUR', 'parameters_from_fields' => ['currency' => 'Currency']]);
```

Documentation
-------------

  * 🇬🇧 [English](docs/en/index.md)
  * 🇫🇷 [Français](docs/fr/index.md)
