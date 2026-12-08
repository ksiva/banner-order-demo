<?php
declare(strict_types=1);

namespace Banner;

/** Admin login, flash messages, form parsing and the admin page frame. */
final class Admin
{
    public const MAX_FAILS = 5;
    public const LOCK_SECONDS = 900;

    public static function requireLogin(): string
    {
        App::startSession();
        App::securityHeaders();
        header('Cache-Control: no-store');
        $idle = time() - (int) ($_SESSION['banner_admin_seen'] ?? 0);
        if (empty($_SESSION['banner_admin']) || $idle > 7200) {
            unset($_SESSION['banner_admin']);
            header('Location: login.php');
            exit;
        }
        $_SESSION['banner_admin_seen'] = time();
        return (string) $_SESSION['banner_admin'];
    }

    public static function ip(): string
    {
        // Behind a trusted proxy (e.g. a hosting platform) the visitor's address is in a header the proxy sets.
        $header = (string) (App::config()['proxy_ip_header'] ?? '');
        if ($header !== '' && !empty($_SERVER[$header])) {
            $first = trim(explode(',', (string) $_SERVER[$header])[0]);
            if (filter_var($first, FILTER_VALIDATE_IP) !== false) {
                return $first;
            }
        }
        return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
    }

    /** @return string|null error message, null on success */
    public static function attemptLogin(Store $store, string $user, string $pass): ?string
    {
        $ip = self::ip();
        if ($store->recentFailures($ip, time() - self::LOCK_SECONDS) >= self::MAX_FAILS) {
            return 'Too many wrong attempts. Please wait 15 minutes.';
        }
        $row = $store->admin($user);
        // Verify against a dummy hash when the user does not exist, so timing does not reveal usernames.
        $hash = $row['password_hash'] ?? password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
        if (!password_verify($pass, $hash) || $row === null) {
            $store->logFailure($ip);
            return 'Wrong username or password.';
        }
        $store->clearFailures($ip);
        session_regenerate_id(true);
        $_SESSION['banner_admin'] = $row['username'];
        $_SESSION['banner_admin_seen'] = time();
        unset($_SESSION['banner_csrf']);
        return null;
    }

    public static function flash(?string $msg = null, string $kind = 'ok'): ?array
    {
        App::startSession();
        if ($msg !== null) {
            $_SESSION['banner_flash'] = [$kind, $msg];
            return null;
        }
        $f = $_SESSION['banner_flash'] ?? null;
        unset($_SESSION['banner_flash']);
        return $f;
    }

    /** POST guard: method + CSRF. Sends back with a message on failure. */
    public static function guardPost(): bool
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return false;
        }
        if (!App::checkCsrf()) {
            self::flash('The form expired. Please try again.', 'bad');
            header('Location: ' . strtok((string) $_SERVER['REQUEST_URI'], '?'));
            exit;
        }
        return true;
    }

    /** "0.79" or "12" or "1,250.50" → cents. Null if not a money amount. No floats. */
    public static function cents(mixed $s): ?int
    {
        if (!is_string($s)) {
            return null;
        }
        $s = str_replace([',', ' '], '', trim($s));
        $s = ltrim($s, '$€£₹');
        if (preg_match('/^(\d{1,7})(?:\.(\d{1,2}))?$/', $s, $m) !== 1) {
            return null;
        }
        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    public static function money(int $cents): string
    {
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    public static function text(mixed $s, int $max): string
    {
        return is_string($s) ? mb_substr(trim($s), 0, $max) : '';
    }

    public static function head(string $title, string $active, string $user): void
    {
        $tabs = ['materials.php' => 'Materials', 'finishing.php' => 'Finishing', 'limits.php' => 'Sizes & uploads', 'orders.php' => 'Orders'];
        $base = App::baseUrl();
        $flash = self::flash();
        echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
        echo '<title>' . h($title) . ' · Banner admin</title><link rel="icon" href="data:,"><link rel="stylesheet" href="' . h($base) . 'assets/admin.css"></head><body>';
        echo '<header class="ad-top"><div class="ad-wrap"><b>Banner admin</b><nav>';
        foreach ($tabs as $href => $label) {
            echo '<a href="' . h($href) . '"' . ($href === $active ? ' class="on" aria-current="page"' : '') . '>' . h($label) . '</a>';
        }
        echo '</nav><span class="ad-user"><a href="' . h($base) . 'banner.php" target="_blank" rel="noopener">View order page ↗</a>';
        echo '<form method="post" action="logout.php">' . App::csrfField() . '<button type="submit" class="ad-link">Log out ' . h($user) . '</button></form></span></div></header>';
        echo '<main class="ad-wrap"><h1>' . h($title) . '</h1>';
        if ($flash !== null) {
            echo '<p class="ad-flash ad-flash--' . h($flash[0]) . '" role="status">' . h($flash[1]) . '</p>';
        }
    }

    /**
     * Price tester card: prices a test banner with the values typed on the page, before they are saved.
     * Runs the same price engine as the order page (assets/pricing.js).
     */
    public static function tester(array $cfg): void
    {
        $metric = $cfg['units'] === 'metric';
        $big = $metric ? 'cm' : 'ft';
        $l = $cfg['limits'];
        $w = max($l['min_w'], min($l['max_w'], $metric ? 300 : 240));
        $hgt = max($l['min_h'], min($l['max_h'], $metric ? 100 : 120));
        $field = static function (string $id, int $value, string $unit, string $label): string {
            return '<span class="ad-unit"><input id="' . $id . '" value="' . $value . '" inputmode="numeric" aria-label="' . h($label) . '"><i>' . h($unit) . '</i></span>';
        };
        echo '<aside class="ad-card ad-tester" id="ad-tester" aria-label="Price tester">';
        echo '<div class="ad-tester-head"><b>Price tester</b><small class="adt-live">Uses your unsaved changes</small><small class="adt-saved">Same prices as the order page</small></div>';
        echo '<div class="ad-tester-in"><label>Width<span class="ad-pair">' . $field('adt-w', $metric ? $w : intdiv($w, 12), $big, 'Test width')
            . ($metric ? '' : $field('adt-wi', $w % 12, 'in', 'Test width, inches')) . '</span></label>';
        echo '<label>Height<span class="ad-pair">' . $field('adt-h', $metric ? $hgt : intdiv($hgt, 12), $big, 'Test height')
            . ($metric ? '' : $field('adt-hi', $hgt % 12, 'in', 'Test height, inches')) . '</span></label>';
        echo '<label>Material<select id="adt-material"></select></label><div id="adt-groups" class="adt-groups"></div>';
        echo '<label class="adt-qty">Qty<input id="adt-qty" value="1" inputmode="numeric"></label></div>';
        echo '<div class="ad-tester-out"><table class="adt-lines"><tbody id="adt-lines"></tbody></table>';
        echo '<p class="adt-total">Total <strong id="adt-total" aria-live="polite">—</strong></p><p class="adt-notes" id="adt-notes" role="status"></p></div>';
        echo '</aside>';
        $data = ['units' => $cfg['units'], 'currency' => $cfg['currency'], 'limits' => $cfg['limits'],
            'min_price_cents' => $cfg['min_price_cents'], 'materials' => $cfg['materials'], 'groups' => $cfg['groups']];
        echo '<script type="application/json" id="ad-tester-config">'
            . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . '</script>';
        echo '<script type="module" src="' . h(App::baseUrl()) . 'assets/admin-tester.js"></script>';
    }

    public static function foot(): void
    {
        echo '</main></body></html>';
    }
}
