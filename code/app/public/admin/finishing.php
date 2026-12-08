<?php
declare(strict_types=1);
require __DIR__ . '/../boot.php';

use Banner\Admin;
use Banner\App;
use Banner\Format;
use Banner\Pricing;
use function Banner\h;

$user = Admin::requireLogin();
$store = App::store();
$cfg = $store->config();
$units = $cfg['units'];
$lu = Format::lengthUnit($units);
$au = Format::areaUnit($units);
$su = $units === 'metric' ? 'cm' : 'in';

$types = [
    'free' => 'Free',
    'flat' => 'Fixed, per banner',
    'per_length' => 'Per ' . $lu . ' of edge',
    'per_piece' => 'Per piece (eyelet)',
    'per_area' => 'Per ' . $au . ' of banner',
];
$allMaterials = $store->materials();
$materialIds = array_map('intval', array_column($allMaterials, 'id'));
$edges = ['none' => '—', 'all' => 'All sides', 'top_bottom' => 'Top & bottom', 'left_right' => 'Left & right', 'top' => 'Top only', 'corners' => '4 corners'];

if (Admin::guardPost()) {
    $action = (string) ($_POST['action'] ?? '');
    $gid = (int) ($_POST['gid'] ?? 0);
    if ($action === 'add_group') {
        $name = Admin::text($_POST['name'] ?? '', 80);
        if ($name === '') {
            Admin::flash('Give the new option group a name, e.g. Eyelets.', 'bad');
        } else {
            $id = $store->saveGroup(null, $name, '', 50, false);
            $store->saveOption(null, $id, ['label' => 'None', 'charge_type' => 'free', 'amount_cents' => 0, 'edges' => 'none', 'spacing' => 0, 'is_default' => true, 'sort' => 1, 'active' => true]);
            Admin::flash('Group "' . $name . '" added, switched off. Add its choices and tick On when ready.');
        }
    } elseif ($action === 'delete_group' && $gid > 0) {
        $store->deleteGroup($gid);
        Admin::flash('Group deleted.');
    } elseif ($action === 'save_group' && $gid > 0) {
        $g = (array) ($_POST['g'] ?? []);
        $name = Admin::text($g['name'] ?? '', 80);
        $problems = [];
        $saves = [];
        $default = (int) ($_POST['default'] ?? 0);
        foreach ((array) ($_POST['o'] ?? []) as $oid => $o) {
            $oid = (int) $oid;
            if (!is_array($o)) {
                continue;
            }
            if (!empty($o['delete'])) {
                $saves[] = ['delete', $oid];
                continue;
            }
            $row = parse_option($o, $oid === $default, $types, $edges, $materialIds, $problems);
            if ($row !== null) {
                $saves[] = ['save', $oid, $row];
            }
        }
        $new = (array) ($_POST['new'] ?? []);
        if (trim((string) ($new['label'] ?? '')) !== '') {
            $row = parse_option($new, false, $types, $edges, $materialIds, $problems);
            if ($row !== null) {
                $saves[] = ['save', null, $row];
            }
        }
        if ($name === '') {
            $problems[] = 'the group needs a name';
        }
        $advise = Banner\OrderInput::int(trim((string) ($g['advise_area'] ?? '0')));
        if ($advise === null) {
            $problems[] = '"Recommend over" must be a whole number (0 = never)';
        }
        if ($problems !== []) {
            Admin::flash('Nothing saved: ' . implode('; ', $problems) . '.', 'bad');
        } else {
            $pdo = $store->pdo();
            $pdo->beginTransaction();
            $store->saveGroup($gid, $name, Admin::text($g['help'] ?? '', 255), (int) ($g['sort'] ?? 0), !empty($g['active']), (int) $advise);
            foreach ($saves as $s) {
                $s[0] === 'delete' ? $store->deleteOption($s[1]) : $store->saveOption($s[1], $gid, $s[2]);
            }
            $pdo->commit();
            Admin::flash($name . ' saved. The order page uses it now.');
        }
    }
    header('Location: finishing.php' . ($gid ? '#g' . $gid : ''), true, 303);
    exit;
}

/** Validate one option row from the form. */
function parse_option(array $o, bool $isDefault, array $types, array $edges, array $materialIds, array &$problems): ?array
{
    $label = Admin::text($o['label'] ?? '', 120);
    $type = (string) ($o['type'] ?? 'free');
    $edge = (string) ($o['edges'] ?? 'none');
    $amount = $type === 'free' ? 0 : Admin::cents($o['amount'] ?? '');
    $spacing = Banner\OrderInput::int((string) ($o['spacing'] ?? '0'));
    if ($label === '' || !isset($types[$type]) || !isset($edges[$edge]) || $amount === null || $spacing === null) {
        $problems[] = ($label ?: 'a choice') . ' has a missing or wrong value';
        return null;
    }
    if (in_array($type, ['per_length', 'per_piece'], true) && $edge === 'none') {
        $problems[] = $label . ': pick which edges it goes on';
        return null;
    }
    if ($type === 'per_piece' && $edge !== 'corners' && $spacing < 1) {
        $problems[] = $label . ': set the spacing between eyelets';
        return null;
    }
    $only = array_values(array_intersect(array_map('intval', array_filter((array) ($o['only'] ?? []), 'is_numeric')), $materialIds));
    if ($only !== [] && $isDefault) {
        $problems[] = $label . ': the pre-selected choice must work with every material';
        return null;
    }
    return ['label' => $label, 'charge_type' => $type, 'amount_cents' => $amount, 'edges' => $edge, 'spacing' => $spacing,
        'is_default' => $isDefault, 'sort' => (int) ($o['sort'] ?? 0), 'active' => !empty($o['active']), 'only_materials' => $only];
}

/** Checkbox list "Only on these materials" for one choice row; none ticked = every material. */
function only_picker(string $prefix, array $only, array $materials): string
{
    $names = [];
    $boxes = '';
    foreach ($materials as $m) {
        $on = in_array((int) $m['id'], $only, true);
        if ($on) {
            $names[] = $m['name'];
        }
        $boxes .= '<label><input type="checkbox" name="' . h($prefix) . '[only][]" value="' . (int) $m['id'] . '"' . ($on ? ' checked' : '') . '> ' . h($m['name']) . '</label>';
    }
    $summary = $names === [] ? 'All materials' : implode(', ', $names) . ' only';
    return '<details class="ad-only"><summary>' . h($summary) . '</summary><div>' . $boxes . '<small>None ticked = every material.</small></div></details>';
}

Admin::head('Finishing options and charges', 'finishing.php', $user);
?>
<p class="ad-lead">Each group is one dropdown on the order page (Hem, Pole Pocket, Grommet…). Charges are added on top of the material price. To offer eyelets later, tick <em>On</em> for the Grommet group, or add a new group below.</p>
<?php Admin::tester($cfg); ?>
<?php foreach ($store->groups() as $g): $gid = (int) $g['id']; ?>
<form method="post" class="ad-card" id="g<?= $gid ?>">
  <?= App::csrfField() ?>
  <input type="hidden" name="action" value="save_group"><input type="hidden" name="gid" value="<?= $gid ?>">
  <div class="ad-grouphead">
    <label>Group<input name="g[name]" value="<?= h($g['name']) ?>" maxlength="80" required></label>
    <label class="grow">Help line under the dropdown<input name="g[help]" value="<?= h($g['help']) ?>" maxlength="255"></label>
    <label class="w-num">Order<input name="g[sort]" value="<?= (int) $g['sort'] ?>" inputmode="numeric"></label>
    <label class="w-advise" title="Shows &quot;* <?= h($g['name']) ?> is recommended for banners over N <?= h($au) ?>&quot; while the shopper picks a free choice here. 0 = never.">Recommend over (<?= h($au) ?>)<input name="g[advise_area]" value="<?= (int) ($g['advise_area'] ?? 0) ?>" inputmode="numeric"></label>
    <label class="ad-switch"><input type="checkbox" name="g[active]" value="1" <?= $g['active'] ? 'checked' : '' ?>> On</label>
    <?php if (!$g['active']): ?><span class="ad-badge">Off: not on the order page</span><?php endif; ?>
  </div>
  <div class="ad-scroll">
  <table class="ad-table">
    <thead><tr><th>Choice</th><th>Charged</th><th class="w-rate">Amount</th><th>Edges</th><th class="w-num">Spacing (<?= h($su) ?>)</th><th>Materials</th><th class="w-chk">Default</th><th class="w-num">Order</th><th class="w-chk">On</th><th class="w-chk">Delete</th></tr></thead>
    <tbody>
    <?php foreach ($store->options($gid) as $o): $oid = (int) $o['id']; ?>
      <tr>
        <td><input name="o[<?= $oid ?>][label]" value="<?= h($o['label']) ?>" maxlength="120" aria-label="Choice name"></td>
        <td><select name="o[<?= $oid ?>][type]" aria-label="How it is charged"><?php foreach ($types as $k => $t): ?><option value="<?= $k ?>" <?= $o['charge_type'] === $k ? 'selected' : '' ?>><?= h($t) ?></option><?php endforeach; ?></select></td>
        <td><span class="ad-money"><i><?= h($cfg['currency']) ?></i><input name="o[<?= $oid ?>][amount]" value="<?= h(Admin::money((int) $o['amount_cents'])) ?>" inputmode="decimal" aria-label="Amount"></span></td>
        <td><select name="o[<?= $oid ?>][edges]" aria-label="Edges"><?php foreach ($edges as $k => $t): ?><option value="<?= $k ?>" <?= $o['edges'] === $k ? 'selected' : '' ?>><?= h($t) ?></option><?php endforeach; ?></select></td>
        <td><input name="o[<?= $oid ?>][spacing]" value="<?= (int) $o['spacing'] ?>" inputmode="numeric" aria-label="Spacing"></td>
        <td><?= only_picker('o[' . $oid . ']', Banner\Store::idList((string) ($o['only_materials'] ?? '')), $allMaterials) ?></td>
        <td class="c"><input type="radio" name="default" value="<?= $oid ?>" <?= $o['is_default'] ? 'checked' : '' ?> aria-label="Pre-selected"></td>
        <td><input name="o[<?= $oid ?>][sort]" value="<?= (int) $o['sort'] ?>" inputmode="numeric" aria-label="Order"></td>
        <td class="c"><input type="checkbox" name="o[<?= $oid ?>][active]" value="1" <?= $o['active'] ? 'checked' : '' ?> aria-label="On"></td>
        <td class="c"><input type="checkbox" name="o[<?= $oid ?>][delete]" value="1" aria-label="Delete"></td>
      </tr>
    <?php endforeach; ?>
      <tr class="ad-new">
        <td><input name="new[label]" placeholder="+ New choice" maxlength="120" aria-label="New choice name"></td>
        <td><select name="new[type]" aria-label="How the new choice is charged"><?php foreach ($types as $k => $t): ?><option value="<?= $k ?>"><?= h($t) ?></option><?php endforeach; ?></select></td>
        <td><span class="ad-money"><i><?= h($cfg['currency']) ?></i><input name="new[amount]" placeholder="0.00" inputmode="decimal" aria-label="New choice amount"></span></td>
        <td><select name="new[edges]" aria-label="New choice edges"><?php foreach ($edges as $k => $t): ?><option value="<?= $k ?>"><?= h($t) ?></option><?php endforeach; ?></select></td>
        <td><input name="new[spacing]" value="0" inputmode="numeric" aria-label="New choice spacing"></td>
        <td><?= only_picker('new', [], $allMaterials) ?></td>
        <td></td>
        <td><input name="new[sort]" value="99" inputmode="numeric" aria-label="New choice order"></td>
        <td class="c"><input type="checkbox" name="new[active]" value="1" checked aria-label="New choice on"></td>
        <td></td>
      </tr>
    </tbody>
  </table>
  </div>
  <div class="ad-actions"><button type="submit" class="ad-btn">Save <?= h($g['name']) ?></button>
    <button type="submit" form="del<?= $gid ?>" class="ad-link ad-danger">Delete this group</button></div>
</form>
<form method="post" id="del<?= $gid ?>" onsubmit="return confirm('Delete this whole group and its choices?')"><?= App::csrfField() ?><input type="hidden" name="action" value="delete_group"><input type="hidden" name="gid" value="<?= $gid ?>"></form>
<?php endforeach; ?>
<form method="post" class="ad-card ad-inline">
  <?= App::csrfField() ?><input type="hidden" name="action" value="add_group">
  <label>New option group (e.g. Eyelets, Webbing)<input name="name" maxlength="80"></label>
  <button type="submit" class="ad-btn ad-btn--ghost">Add group</button>
</form>
<p class="ad-note">How charges work: <b>Per <?= h($lu) ?> of edge</b> multiplies by the length of the chosen edges (a 20' x 10' banner has 60 ft of edge all round). <b>Per piece</b> places an eyelet at every corner and at most the spacing apart. <b>Fixed</b> adds the same amount to every banner. <b>Materials</b> limits a choice to some materials (e.g. 2 Sides on 18oz only); the order page then offers a one-tap switch. <b>Recommend over</b> shows a red note on big banners while a free choice is picked (e.g. Webbing over 100 <?= h($au) ?>).</p>
<?php Admin::foot();
