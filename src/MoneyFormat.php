<?php

/*
 * This file is part of package ang3/php-money-normalizer
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Ang3\Component\Normalizer\Money;

/**
 * Form of the normalized amount.
 */
enum MoneyFormat: string
{
    /**
     * A Money object of moneyphp/money.
     */
    case Money = 'money';

    /**
     * The amount in minor units: an int, or a numeric string beyond the int range.
     */
    case Minor = 'minor';

    /**
     * An exact decimal string, e.g. "1234.50".
     */
    case Decimal = 'decimal';

    /**
     * ["amount" => "123450", "currency" => "EUR"].
     */
    case Array = 'array';
}
