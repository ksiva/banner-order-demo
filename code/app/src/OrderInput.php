<?php
declare(strict_types=1);

namespace Banner;

/** Turns the posted form (or the page's live quote request) into price-engine input. */
final class OrderInput
{
    public static function int(mixed $v): ?int
    {
        if (is_int($v)) {
            return $v;
        }
        if (!is_string($v)) {
            return null;
        }
        $v = trim($v);
        if ($v === '') {
            return 0;
        }
        return (preg_match('/^\d{1,6}$/', $v) === 1) ? (int) $v : null;
    }

    /**
     * The admin's popular-size list, typed in the shop's units ("6x3, 8x4, 10'6\"x4'" in feet, or "300x100" in cm),
     * to the stored form in base units ("72x36,96x48"). Null when an item can't be read.
     */
    public static function parsePresets(string $text, string $units): ?string
    {
        $text = trim($text);
        if ($text === '') {
            return '';
        }
        // Feet with optional inches after a ' mark (6, 6', 6'6"), or whole cm.
        $dim = $units === 'metric' ? '(\d{1,5})()' : "(\\d{1,3})(?:'\\s*(\\d{1,2})\"?)?'?";
        $out = [];
        foreach (preg_split('/\s*,\s*/', $text) as $item) {
            if (preg_match('/^' . $dim . '\s*[x×X]\s*' . $dim . '$/u', trim($item), $m) !== 1) {
                return null;
            }
            $toBase = static fn (string $a, string $b): int => $units === 'metric' ? (int) $a : (int) $a * 12 + (int) ($b === '' ? 0 : $b);
            if ((($m[2] ?? '') !== '' && (int) $m[2] > 11) || (($m[4] ?? '') !== '' && (int) $m[4] > 11)) {
                return null;
            }
            $out[] = $toBase($m[1], $m[2] ?? '') . 'x' . $toBase($m[3], $m[4] ?? '');
        }
        return count($out) > 8 ? null : implode(',', $out);
    }

    /**
     * @return array{0: array, 1: array<string,string>} [engine input, field errors]
     */
    public static function fromPost(array $p, array $cfg): array
    {
        $errors = [];
        if ($cfg['units'] === 'metric') {
            $w = self::int($p['width_cm'] ?? null);
            $h = self::int($p['height_cm'] ?? null);
            if ($w === null) {
                $errors['width'] = 'Width must be a whole number of cm.';
            }
            if ($h === null) {
                $errors['height'] = 'Height must be a whole number of cm.';
            }
        } else {
            $w = self::feetInches($p['width_ft'] ?? null, $p['width_in'] ?? null);
            $h = self::feetInches($p['height_ft'] ?? null, $p['height_in'] ?? null);
            if ($w === null) {
                $errors['width'] = 'Width: whole feet, and inches from 0 to 11.';
            }
            if ($h === null) {
                $errors['height'] = 'Height: whole feet, and inches from 0 to 11.';
            }
        }

        $options = [];
        foreach ((array) ($p['opt'] ?? []) as $g => $o) {
            $gi = self::int((string) $g);
            $oi = self::int(is_scalar($o) ? (string) $o : null);
            if ($gi !== null && $oi !== null) {
                $options[$gi] = $oi;
            }
        }

        $in = [
            'width' => $w ?? -1,
            'height' => $h ?? -1,
            'material' => self::int(is_scalar($p['material'] ?? null) ? (string) $p['material'] : null) ?? 0,
            'options' => $options,
            'qty' => self::int(is_scalar($p['qty'] ?? null) ? (string) $p['qty'] : null) ?? 0,
        ];
        return [$in, $errors];
    }

    private static function feetInches(mixed $ft, mixed $inch): ?int
    {
        $f = self::int($ft);
        $i = self::int($inch);
        if ($f === null || $i === null || $i > 11) {
            return null;
        }
        return $f * 12 + $i;
    }

    /** Price engine result with the parse errors merged in (parse errors win). */
    public static function quote(array $post, array $cfg): array
    {
        [$in, $parseErrors] = self::fromPost($post, $cfg);
        $q = Pricing::quote($cfg, $in);
        if ($parseErrors !== []) {
            $q['ok'] = false;
            $q['errors'] = $parseErrors + $q['errors'];
            $q['lines'] = [];
            $q['unit_cents'] = 0;
            $q['total_cents'] = 0;
        }
        $q['input'] = $in;
        return $q;
    }
}
