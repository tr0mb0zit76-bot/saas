<?php

namespace App\Support;

use Collator;
use Locale;

final class CountryDictionary
{
    /**
     * Current ISO 3166-1 alpha-2 codes. Obsolete ICU aliases are omitted so
     * one country does not appear twice under the same Russian name.
     */
    private const CODES = 'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS XK YE YT ZA ZM ZW';

    /** @var list<array{value: string, label: string}>|null */
    private static ?array $options = null;

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        if (self::$options !== null) {
            return self::$options;
        }

        $rows = [];

        foreach (explode(' ', self::CODES) as $code) {
            $label = Locale::getDisplayRegion('-'.$code, 'ru');

            if (! is_string($label) || $label === '' || $label === $code) {
                $label = $code;
            }

            $rows[] = ['value' => $code, 'label' => $label];
        }

        $collator = class_exists(Collator::class) ? new Collator('ru_RU') : null;

        usort($rows, function (array $left, array $right) use ($collator): int {
            if ($left['value'] === 'RU') {
                return -1;
            }

            if ($right['value'] === 'RU') {
                return 1;
            }

            if ($collator instanceof Collator) {
                return $collator->compare($left['label'], $right['label']) ?: strcmp($left['value'], $right['value']);
            }

            return strcmp($left['label'], $right['label']);
        });

        return self::$options = $rows;
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_column(self::options(), 'value');
    }

    public static function isKnown(?string $code): bool
    {
        $normalized = strtoupper(trim((string) $code));

        return $normalized !== '' && in_array($normalized, self::codes(), true);
    }
}
