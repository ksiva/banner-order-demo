<?php
declare(strict_types=1);

namespace Banner;

/**
 * The price engine. Pure functions: no database, no request.
 *
 * Money is integer cents everywhere. Sizes are whole base units:
 * inches when units = imperial (rates per ft², lengths per ft),
 * centimetres when units = metric (rates per m², lengths per m).
 * assets/banner.js mirrors this file line for line; tests/run.php
 * checks both give the same cents on every test case.
 */
final class Pricing
{
    public const CHARGE_TYPES = ['free', 'flat', 'per_length', 'per_piece', 'per_area'];
    public const EDGES = ['all', 'top_bottom', 'left_right', 'top', 'corners', 'none'];

    /** Base units per display unit: 12 in per ft, 100 cm per m. */
    public static function perUnit(string $units): int
    {
        return $units === 'metric' ? 100 : 12;
    }

    /** a / b rounded half up, for a >= 0, b > 0. */
    public static function divRound(int $a, int $b): int
    {
        return intdiv(2 * $a + $b, 2 * $b);
    }

    /** Total length of the chosen edges, in base units. */
    public static function edgeLength(string $edges, int $w, int $h): int
    {
        return match ($edges) {
            'all' => 2 * $w + 2 * $h,
            'top_bottom' => 2 * $w,
            'left_right' => 2 * $h,
            'top' => $w,
            default => 0,
        };
    }

    /** Pieces (eyelets/grommets) on the chosen edges, one at each corner and at most `spacing` apart. */
    public static function pieceCount(string $edges, int $w, int $h, int $spacing): int
    {
        if ($edges === 'corners') {
            return 4;
        }
        if ($spacing <= 0) {
            return 0;
        }
        $along = static fn (int $len): int => intdiv($len + $spacing - 1, $spacing); // ceil(len / spacing)
        return match ($edges) {
            'all' => 2 * $along($w) + 2 * $along($h),
            'top_bottom' => 2 * ($along($w) + 1),
            'left_right' => 2 * ($along($h) + 1),
            'top' => $along($w) + 1,
            default => 0,
        };
    }

    /** "18oz. Blockout Vinyl" or "A, B or C" for the materials a choice is limited to. */
    public static function materialNames(array $cfg, array $ids): string
    {
        $names = [];
        foreach ($cfg['materials'] as $m) {
            if (in_array($m['id'], $ids, true)) {
                $names[] = $m['name'];
            }
        }
        $last = array_pop($names);
        return $names === [] ? (string) $last : implode(', ', $names) . ' or ' . $last;
    }

    /**
     * Price one configuration.
     *
     * @param array $cfg   from Store::config(): units, limits, min_price_cents, materials, groups
     * @param array $in    width, height (base units, int), material (id), options [groupId => optionId], qty
     * @return array{ok:bool, errors:array<string,string>, lines:list<array{label:string,detail:string,cents:int}>,
     *               area:int, unit_cents:int, total_cents:int, qty:int}
     */
    public static function quote(array $cfg, array $in): array
    {
        $errors = [];
        $units = $cfg['units'];
        $per = self::perUnit($units);
        $lim = $cfg['limits'];

        $w = $in['width'];
        $h = $in['height'];
        $qty = $in['qty'];

        if (!is_int($w) || $w < $lim['min_w'] || $w > $lim['max_w']) {
            $errors['width'] = 'Width must be between ' . Format::size($lim['min_w'], $units) . ' and ' . Format::size($lim['max_w'], $units) . '.';
        }
        if (!is_int($h) || $h < $lim['min_h'] || $h > $lim['max_h']) {
            $errors['height'] = 'Height must be between ' . Format::size($lim['min_h'], $units) . ' and ' . Format::size($lim['max_h'], $units) . '.';
        }
        if (!is_int($qty) || $qty < 1 || $qty > 999) {
            $errors['qty'] = 'Quantity must be 1 to 999.';
        }

        $material = null;
        foreach ($cfg['materials'] as $m) {
            if ($m['id'] === $in['material']) {
                $material = $m;
            }
        }
        if ($material === null) {
            $errors['material'] = 'Please choose a material.';
        }

        $chosen = [];
        foreach ($cfg['groups'] as $g) {
            $optId = $in['options'][$g['id']] ?? null;
            $found = null;
            foreach ($g['options'] as $o) {
                if ($o['id'] === $optId) {
                    $found = $o;
                }
            }
            if ($found === null) {
                $errors['group_' . $g['id']] = 'Please choose ' . strtolower($g['name']) . '.';
                continue;
            }
            $only = $found['only_materials'] ?? [];
            if ($material !== null && $only !== [] && !in_array($material['id'], $only, true)) {
                $errors['group_' . $g['id']] = $found['label'] . ' is available on ' . self::materialNames($cfg, $only) . ' only.';
                continue;
            }
            $chosen[] = [$g, $found];
        }

        $empty = ['ok' => false, 'errors' => $errors, 'lines' => [], 'area' => 0, 'unit_cents' => 0, 'total_cents' => 0, 'qty' => is_int($qty) ? $qty : 1];
        if ($errors !== []) {
            return $empty;
        }

        $area = $w * $h; // in² or cm²
        $areaDiv = $per * $per;
        $lines = [];
        $lines[] = [
            'label' => $material['name'],
            'detail' => Format::area($area, $units) . ' × ' . Format::money($material['rate_cents'], $cfg['currency']) . '/' . Format::areaUnit($units),
            'cents' => self::divRound($material['rate_cents'] * $area, $areaDiv),
        ];

        foreach ($chosen as [$g, $o]) {
            $amt = $o['amount_cents'];
            $money = Format::money($amt, $cfg['currency']);
            switch ($o['charge_type']) {
                case 'flat':
                    $cents = $amt;
                    $detail = 'per banner';
                    break;
                case 'per_length':
                    $len = self::edgeLength($o['edges'], $w, $h);
                    $cents = self::divRound($amt * $len, $per);
                    $detail = Format::length($len, $units) . ' × ' . $money . '/' . Format::lengthUnit($units);
                    break;
                case 'per_piece':
                    $n = self::pieceCount($o['edges'], $w, $h, $o['spacing']);
                    $cents = $amt * $n;
                    $detail = $n . ' × ' . $money;
                    break;
                case 'per_area':
                    $cents = self::divRound($amt * $area, $areaDiv);
                    $detail = Format::area($area, $units) . ' × ' . $money . '/' . Format::areaUnit($units);
                    break;
                default: // free
                    $cents = 0;
                    $detail = 'included';
            }
            $lines[] = ['label' => $g['name'] . ': ' . $o['label'], 'detail' => $detail, 'cents' => $cents];
        }

        $unit = 0;
        foreach ($lines as $l) {
            $unit += $l['cents'];
        }
        if ($unit < $cfg['min_price_cents']) {
            $lines[] = ['label' => 'Minimum price top-up', 'detail' => 'minimum ' . Format::money($cfg['min_price_cents'], $cfg['currency']) . ' per banner', 'cents' => $cfg['min_price_cents'] - $unit];
            $unit = $cfg['min_price_cents'];
        }

        return ['ok' => true, 'errors' => [], 'lines' => $lines, 'area' => $area, 'unit_cents' => $unit, 'total_cents' => $unit * $qty, 'qty' => $qty];
    }
}
