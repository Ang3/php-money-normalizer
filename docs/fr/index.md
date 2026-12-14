# Normaliseur de montants

> 🇬🇧 [English version](../en/index.md)

`MoneyNormalizer` transforme un montant et sa devise en objet `Money`, de façon exacte : le montant est lu sur ses
chiffres par le `NumberNormalizer` de ang3/php-normalizer (toute notation), jamais via un flottant, et doit respecter les
décimales de sa devise (2 pour EUR, 0 pour JPY, 3 pour TND, 8 pour BTC…).

## Devise

La devise est **détectée** dans la valeur — un code avant ou après le montant (`EUR 12.50`, `0.5 btc`) ou un symbole
(`12,50 €`) — quand `$detect` est activé, sinon c'est `$currency`. Une devise détectée différente de `$currency` est une
erreur (`currency_mismatch`) : un montant n'est jamais lu en silence dans une autre devise. Un symbole qui n'est pas celui
de la devise détectée est aussi une erreur (`12 ₹` avec `$currency: 'EUR'`).

Un symbole partagé par plusieurs devises (`$` : dollars des États-Unis, du Canada, d'Australie, du Mexique… ; `£` ; `¥` :
yen et yuan) n'est **jamais deviné** : il est lu dans `$currency` quand elle est donnée (`$12` avec `$currency: 'CAD'`),
sinon dans la devise que lui donne `$symbols` (`symbols: ['$' => 'AUD']`), sinon c'est une erreur (`ambiguous_currency`).
`MoneyNormalizer::AMBIGUOUS_SYMBOLS` contient leur lecture la plus courante (`$` USD, `£` GBP, `¥` JPY), pour les sources
qui la suivent : `symbols: [...MoneyNormalizer::SYMBOLS, ...MoneyNormalizer::AMBIGUOUS_SYMBOLS]`.

Un objet `Money` passe par les mêmes contrôles (devises attendue et acceptées, listes de devises, bornes). Une valeur mal
encodée est lue en Windows-1252, symbole compris.

## Décimales

Un montant doit respecter les décimales de sa devise (2 pour EUR, 0 pour JPY, 3 pour TND, 8 pour BTC). Par défaut, des
décimales en trop sont une erreur (`too_precise`) : arrondir un montant le modifie en silence. Quand la source est
connue pour donner plus de décimales, choisissez l'arrondi explicitement :

```php
use Ang3\Component\Normalizer\Number\Rounding;

// "12.345" → 12,35 € : demi à l'opposé de zéro
new MoneyNormalizer(currency: 'EUR', rounding: Rounding::HalfUp);
// "12,349" → 12,34 € : troncature, vers zéro
new MoneyNormalizer(currency: 'EUR', decimalSeparator: DecimalSeparator::Comma, rounding: Rounding::Down);
```

`HalfEven` (arrondi bancaire) et `Up` (à l'opposé de zéro) sont aussi disponibles.

Pour les exports de tableur, préférez `HalfUp` à la troncature : les décimales en trop viennent en général d'artefacts de
calcul en virgule flottante (`12.349999999999` pour 12,35), que `HalfUp` ramène à 12,35 alors que `Down` donnerait 12,34.

## Paramètres

| Paramètre              | Type                    | Défaut              | Description                                                              |
|------------------------|-------------------------|---------------------|--------------------------------------------------------------------------|
| `$currency`            | `?string`               | `null`              | Devise des montants sans devise détectée.                                |
| `$detect`              | `bool`                  | `true`              | Détecter un code ou un symbole de devise dans les valeurs.               |
| `$currencies`          | `list<CurrencyList>`    | `[CurrencyList::Iso]` | Listes de devises : `Iso` (ISO 4217), `Bitcoin` (XBT), `Crypto` (moneyphp). |
| `$accepted`            | `list<string>`          | `[]`                | Devises acceptées (toutes quand vide).                                   |
| `$symbols`             | `array<string, string>` | `€` EUR             | Devise des symboles détectés dans les valeurs, ambigus compris (voir plus haut). |
| `$rounding`            | `Rounding`              | `Error`             | Plus de décimales que la devise : `Error`, `HalfUp`, `HalfEven`, `Down`, `Up`. |
| `$decimalSeparator`    | `DecimalSeparator`      | `Dot`               | `Dot`, `Comma` ou `Auto` (voir le normaliseur de nombres).               |
| `$thousandsSeparators` | `list<string>`          | `[]`                | Séparateurs de milliers.                                                 |
| `$allowNegative`       | `bool`                  | `true`              | Accepter les montants négatifs.                                          |
| `$allowParentheses`    | `bool`                  | `false`             | Accepter `(12.50)` comme -12.50 (notation comptable : états financiers, format « Comptabilité » des tableurs). |
| `$allowTrailingMinus`  | `bool`                  | `false`             | Accepter `12.50-` comme -12.50 (signe moins après le montant, exports de certains ERP). |
| `$min`, `$max`         | `int\|float\|null`      | `null`              | Bornes du montant (unités principales), après l'arrondi aux décimales de la devise. |
| `$format`              | `MoneyFormat`           | `Money`             | `Money` (objet), `Minor` (entier en centimes, ou chaîne numérique au-delà des entiers), `Decimal` (`"1234.50"`) ou `Array` (`["amount" => "123450", "currency" => "EUR"]`). |
| `$onInvalid`           | `OnInvalid`             | `Error`             | `Error`, `Null` ou `Pass`.                                               |

## Erreurs

`invalid_amount`, avec le motif `reason` :

| `reason`            | Signification                                                     |
|---------------------|-------------------------------------------------------------------|
| `invalid_number`    | Pas un montant, négatif refusé, hors bornes.                      |
| `missing_currency`  | Aucune devise détectée et pas de `$currency`.                     |
| `ambiguous_currency` | Un symbole partagé par plusieurs devises (`$`, `£`, `¥`), sans `$currency` ni `$symbols` qui donne sa devise. |
| `unknown_currency`  | Une devise non acceptée.                                          |
| `currency_mismatch` | La devise détectée diffère de `$currency`.                        |
| `too_precise`       | Plus de décimales que la devise, avec `Rounding::Error`.          |
