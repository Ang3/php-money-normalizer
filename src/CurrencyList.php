<?php

/*
 * This file is part of package ang3/php-money-normalizer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\Normalizer\Money;

use Money\Currencies;
use Money\Currencies\BitcoinCurrencies;
use Money\Currencies\CryptoCurrencies;
use Money\Currencies\ISOCurrencies;

/**
 * A list of currencies of moneyphp/money.
 */
enum CurrencyList: string
{
    /**
     * The ISO 4217 currencies.
     */
    case Iso = 'iso';

    /**
     * Bitcoin (XBT).
     */
    case Bitcoin = 'bitcoin';

    /**
     * The crypto currencies known by moneyphp/money.
     */
    case Crypto = 'crypto';

    public function currencies(): Currencies
    {
        return match ($this) {
            self::Iso => new ISOCurrencies(),
            self::Bitcoin => new BitcoinCurrencies(),
            self::Crypto => new CryptoCurrencies(),
        };
    }
}
