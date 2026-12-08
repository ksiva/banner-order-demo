<?php
declare(strict_types=1);

namespace Banner;

use PDO;

/**
 * Every database read and write. Prepared statements only.
 * Table names carry the prefix from config.php so the tables sit
 * beside the shop's own tables without clashing.
 */
final class Store
{
    public const SETTING_DEFAULTS = [
        'units' => 'imperial',
        'currency' => '$',
        'min_w' => '12', 'max_w' => '600',
        'min_h' => '12', 'max_h' => '192',
        'min_price_cents' => '0',
        'upload_max_mb' => '50',
        'upload_types' => 'pdf,jpg,jpeg,png,tif,tiff,ai,eps',
        'product_title' => 'Custom Banner',
        // Popular sizes shown as one-tap buttons, in base units (inches or cm): "WxH,WxH".
        'size_presets' => '36x24,48x24,72x36,96x48,120x60,240x120',
    ];

    public function __construct(private PDO $pdo, private string $prefix = 'banner_')
    {
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    private function t(string $name): string
    {
        return $this->prefix . $name;
    }

    // ---- settings -------------------------------------------------------

    /** @return array<string,string> */
    public function settings(): array
    {
        $out = self::SETTING_DEFAULTS;
        foreach ($this->pdo->query('SELECT k, v FROM ' . $this->t('settings')) as $r) {
            $out[$r['k']] = (string) $r['v'];
        }
        return $out;
    }

    public function setSetting(string $k, string $v): void
    {
        $this->pdo->prepare('DELETE FROM ' . $this->t('settings') . ' WHERE k = ?')->execute([$k]);
        $this->pdo->prepare('INSERT INTO ' . $this->t('settings') . ' (k, v) VALUES (?, ?)')->execute([$k, $v]);
    }

    /** Everything the price engine and the order page need, read fresh on every request. */
    public function config(): array
    {
        $s = $this->settings();
        $materials = [];
        foreach ($this->materials(true) as $m) {
            $materials[] = ['id' => (int) $m['id'], 'name' => $m['name'], 'description' => $m['description'], 'rate_cents' => (int) $m['rate_cents']];
        }
        $activeIds = array_column($materials, 'id');
        $groups = [];
        foreach ($this->groups(true) as $g) {
            $opts = [];
            foreach ($this->options((int) $g['id'], true) as $o) {
                $limitedTo = self::idList((string) ($o['only_materials'] ?? ''));
                $only = array_values(array_intersect($limitedTo, $activeIds));
                if ($limitedTo !== [] && $only === []) {
                    continue; // every material it was limited to is off: the choice is not offered
                }
                $opts[] = [
                    'id' => (int) $o['id'], 'label' => $o['label'], 'charge_type' => $o['charge_type'],
                    'amount_cents' => (int) $o['amount_cents'], 'edges' => $o['edges'],
                    'spacing' => (int) $o['spacing'], 'is_default' => (bool) $o['is_default'],
                    'only_materials' => $only,
                ];
            }
            if ($opts !== []) {
                $groups[] = ['id' => (int) $g['id'], 'name' => $g['name'], 'help' => $g['help'], 'advise_area' => (int) ($g['advise_area'] ?? 0), 'options' => $opts];
            }
        }
        $types = array_values(array_filter(array_map('trim', explode(',', strtolower($s['upload_types'])))));
        return [
            'units' => $s['units'] === 'metric' ? 'metric' : 'imperial',
            'currency' => $s['currency'],
            'limits' => ['min_w' => (int) $s['min_w'], 'max_w' => (int) $s['max_w'], 'min_h' => (int) $s['min_h'], 'max_h' => (int) $s['max_h']],
            'min_price_cents' => (int) $s['min_price_cents'],
            'upload' => ['max_mb' => (int) $s['upload_max_mb'], 'types' => $types],
            'product_title' => $s['product_title'],
            'presets' => self::presets((string) $s['size_presets'], (int) $s['min_w'], (int) $s['max_w'], (int) $s['min_h'], (int) $s['max_h']),
            'materials' => $materials,
            'groups' => $groups,
        ];
    }

    /** "2, 5" → [2, 5]: positive ids only, no repeats. @return list<int> */
    public static function idList(string $raw): array
    {
        $ids = [];
        foreach (explode(',', $raw) as $part) {
            if (preg_match('/^\s*(\d{1,9})\s*$/', $part, $m) === 1 && (int) $m[1] > 0) {
                $ids[(int) $m[1]] = true;
            }
        }
        return array_keys($ids);
    }

    /**
     * Stored preset list "36x24,48x24" to [[36,24],[48,24]], keeping only sizes inside the limits (at most 8).
     * @return list<array{0:int,1:int}>
     */
    public static function presets(string $raw, int $minW, int $maxW, int $minH, int $maxH): array
    {
        $out = [];
        foreach (explode(',', $raw) as $item) {
            if (preg_match('/^\s*(\d{1,6})x(\d{1,6})\s*$/', $item, $m) !== 1) {
                continue;
            }
            [$w, $h] = [(int) $m[1], (int) $m[2]];
            if ($w >= $minW && $w <= $maxW && $h >= $minH && $h <= $maxH && count($out) < 8) {
                $out[] = [$w, $h];
            }
        }
        return $out;
    }

    // ---- materials ------------------------------------------------------

    public function materials(bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM ' . $this->t('materials') . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY sort, id';
        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function saveMaterial(?int $id, string $name, string $desc, int $rateCents, int $sort, bool $active): void
    {
        if ($id === null) {
            $this->pdo->prepare('INSERT INTO ' . $this->t('materials') . ' (name, description, rate_cents, sort, active) VALUES (?, ?, ?, ?, ?)')
                ->execute([$name, $desc, $rateCents, $sort, (int) $active]);
            return;
        }
        $this->pdo->prepare('UPDATE ' . $this->t('materials') . ' SET name = ?, description = ?, rate_cents = ?, sort = ?, active = ? WHERE id = ?')
            ->execute([$name, $desc, $rateCents, $sort, (int) $active, $id]);
    }

    public function deleteMaterial(int $id): void
    {
        $this->pdo->prepare('DELETE FROM ' . $this->t('materials') . ' WHERE id = ?')->execute([$id]);
    }

    // ---- finishing ------------------------------------------------------

    public function groups(bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM ' . $this->t('finishing_groups') . ($activeOnly ? ' WHERE active = 1' : '') . ' ORDER BY sort, id';
        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function options(int $groupId, bool $activeOnly = false): array
    {
        $st = $this->pdo->prepare('SELECT * FROM ' . $this->t('finishing_options') . ' WHERE group_id = ?' . ($activeOnly ? ' AND active = 1' : '') . ' ORDER BY sort, id');
        $st->execute([$groupId]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function saveGroup(?int $id, string $name, string $help, int $sort, bool $active, int $adviseArea = 0): int
    {
        if ($id === null) {
            $this->pdo->prepare('INSERT INTO ' . $this->t('finishing_groups') . ' (name, help, sort, active, advise_area) VALUES (?, ?, ?, ?, ?)')
                ->execute([$name, $help, $sort, (int) $active, $adviseArea]);
            return (int) $this->pdo->lastInsertId();
        }
        $this->pdo->prepare('UPDATE ' . $this->t('finishing_groups') . ' SET name = ?, help = ?, sort = ?, active = ?, advise_area = ? WHERE id = ?')
            ->execute([$name, $help, $sort, (int) $active, $adviseArea, $id]);
        return $id;
    }

    public function deleteGroup(int $id): void
    {
        $this->pdo->prepare('DELETE FROM ' . $this->t('finishing_options') . ' WHERE group_id = ?')->execute([$id]);
        $this->pdo->prepare('DELETE FROM ' . $this->t('finishing_groups') . ' WHERE id = ?')->execute([$id]);
    }

    public function saveOption(?int $id, int $groupId, array $o): void
    {
        $only = implode(',', self::idList(implode(',', array_map('strval', $o['only_materials'] ?? []))));
        $vals = [$o['label'], $o['charge_type'], $o['amount_cents'], $o['edges'], $o['spacing'], (int) $o['is_default'], $o['sort'], (int) $o['active'], $only];
        if ($o['is_default']) {
            $this->pdo->prepare('UPDATE ' . $this->t('finishing_options') . ' SET is_default = 0 WHERE group_id = ?')->execute([$groupId]);
        }
        if ($id === null) {
            $this->pdo->prepare('INSERT INTO ' . $this->t('finishing_options') . ' (label, charge_type, amount_cents, edges, spacing, is_default, sort, active, only_materials, group_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([...$vals, $groupId]);
            return;
        }
        $this->pdo->prepare('UPDATE ' . $this->t('finishing_options') . ' SET label = ?, charge_type = ?, amount_cents = ?, edges = ?, spacing = ?, is_default = ?, sort = ?, active = ?, only_materials = ? WHERE id = ? AND group_id = ?')
            ->execute([...$vals, $id, $groupId]);
    }

    public function deleteOption(int $id): void
    {
        $this->pdo->prepare('DELETE FROM ' . $this->t('finishing_options') . ' WHERE id = ?')->execute([$id]);
    }

    // ---- orders ---------------------------------------------------------

    public function saveOrder(array $o): int
    {
        $cols = ['created_at', 'job_name', 'email', 'qty', 'width', 'height', 'units', 'material_name', 'options_json',
            'artwork_file', 'artwork_name', 'artwork_notes', 'unit_cents', 'total_cents', 'status'];
        $sql = 'INSERT INTO ' . $this->t('orders') . ' (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')';
        $this->pdo->prepare($sql)->execute(array_map(static fn ($c) => $o[$c], $cols));
        return (int) $this->pdo->lastInsertId();
    }

    public function orders(int $limit = 100): array
    {
        $st = $this->pdo->prepare('SELECT * FROM ' . $this->t('orders') . ' ORDER BY id DESC LIMIT ' . max(1, min(500, $limit)));
        $st->execute();
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    public function order(int $id): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM ' . $this->t('orders') . ' WHERE id = ?');
        $st->execute([$id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r === false ? null : $r;
    }

    // ---- admin login ----------------------------------------------------

    public function admin(string $username): ?array
    {
        $st = $this->pdo->prepare('SELECT * FROM ' . $this->t('admins') . ' WHERE username = ?');
        $st->execute([$username]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r === false ? null : $r;
    }

    public function setAdmin(string $username, string $password): void
    {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $this->pdo->prepare('DELETE FROM ' . $this->t('admins') . ' WHERE username = ?')->execute([$username]);
        $this->pdo->prepare('INSERT INTO ' . $this->t('admins') . ' (username, password_hash) VALUES (?, ?)')->execute([$username, $hash]);
    }

    public function recentFailures(string $ip, int $sinceTs): int
    {
        $st = $this->pdo->prepare('SELECT COUNT(*) FROM ' . $this->t('login_attempts') . ' WHERE ip = ? AND at > ?');
        $st->execute([$ip, $sinceTs]);
        return (int) $st->fetchColumn();
    }

    public function logFailure(string $ip): void
    {
        $this->pdo->prepare('INSERT INTO ' . $this->t('login_attempts') . ' (ip, at) VALUES (?, ?)')->execute([$ip, time()]);
    }

    public function clearFailures(string $ip): void
    {
        $this->pdo->prepare('DELETE FROM ' . $this->t('login_attempts') . ' WHERE ip = ?')->execute([$ip]);
    }
}
