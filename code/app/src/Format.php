<?php
declare(strict_types=1);

namespace Banner;

/** Display helpers. Mirrored in assets/banner.js (fmt*). Integer maths only. */
final class Format
{
    public static function money(int $cents, string $symbol = '$'): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);
        return $sign . $symbol . number_format(intdiv($cents, 100)) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Hundredths as "12", "12.5" or "12.25". */
    public static function hundredths(int $h): string
    {
        $s = intdiv($h, 100) . '.' . str_pad((string) ($h % 100), 2, '0', STR_PAD_LEFT);
        return rtrim(rtrim($s, '0'), '.');
    }

    public static function areaUnit(string $units): string
    {
        return $units === 'metric' ? 'm²' : 'ft²';
    }

    public static function lengthUnit(string $units): string
    {
        return $units === 'metric' ? 'm' : 'ft';
    }

    /** in² → ft², cm² → m², to 2 decimals. */
    public static function area(int $area, string $units): string
    {
        $div = $units === 'metric' ? 10000 : 144;
        return self::hundredths(Pricing::divRound($area * 100, $div)) . ' ' . self::areaUnit($units);
    }

    public static function length(int $len, string $units): string
    {
        $div = $units === 'metric' ? 100 : 12;
        return self::hundredths(Pricing::divRound($len * 100, $div)) . ' ' . self::lengthUnit($units);
    }

    /** 246 in → 20' 6"; 150 cm → 150 cm. */
    public static function size(int $v, string $units): string
    {
        if ($units === 'metric') {
            return $v . ' cm';
        }
        return intdiv($v, 12) . "' " . ($v % 12) . '"';
    }

    /** Short size for buttons: 72 in → 6', 78 in → 6'6", 150 cm → 150. */
    public static function short(int $v, string $units): string
    {
        if ($units === 'metric') {
            return (string) $v;
        }
        return intdiv($v, 12) . "'" . ($v % 12 === 0 ? '' : ($v % 12) . '"');
    }

    /** Button label for a popular size: 6' x 3', or 300 x 100 cm. */
    public static function preset(int $w, int $h, string $units): string
    {
        return self::short($w, $units) . ' x ' . self::short($h, $units) . ($units === 'metric' ? ' cm' : '');
    }

    /** The grey box line: 240" x 120" = 200 ft², or 300 x 100 cm = 3 m². */
    public static function dims(int $w, int $h, string $units): string
    {
        if ($units === 'metric') {
            return $w . ' x ' . $h . ' cm = ' . self::area($w * $h, $units);
        }
        return $w . '" x ' . $h . '" = ' . self::area($w * $h, $units);
    }
}
