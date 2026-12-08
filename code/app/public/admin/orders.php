<?php
declare(strict_types=1);
require __DIR__ . '/../boot.php';

use Banner\Admin;
use Banner\App;
use Banner\Format;
use function Banner\h;

$user = Admin::requireLogin();
$store = App::store();
$cur = $store->settings()['currency'];
Admin::head('Banner orders', 'orders.php', $user);
$orders = $store->orders(200);
?>
<p class="ad-lead">Every order is saved with the price worked out on the server and a copy of the choices at that moment, so later rate changes never alter past orders.</p>
<div class="ad-card ad-scroll">
<table class="ad-table ad-orders">
  <thead><tr><th>#</th><th>Date (UTC)</th><th>Job</th><th>Size</th><th>Material and finishing</th><th class="w-num">Qty</th><th class="num">Total</th><th>Artwork</th></tr></thead>
  <tbody>
  <?php if ($orders === []): ?><tr><td colspan="8" class="ad-empty">No orders yet.</td></tr><?php endif; ?>
  <?php foreach ($orders as $o): $lines = json_decode($o['options_json'], true)['lines'] ?? []; ?>
    <tr>
      <td><?= (int) $o['id'] ?></td>
      <td><?= h(substr($o['created_at'], 0, 16)) ?></td>
      <td><?= h($o['job_name']) ?><?php if ($o['email'] !== ''): ?><br><small><?= h($o['email']) ?></small><?php endif; ?></td>
      <td><?= h(Format::size((int) $o['width'], $o['units'])) ?> x <?= h(Format::size((int) $o['height'], $o['units'])) ?></td>
      <td><?php foreach ($lines as $l): ?><div><?= h($l['label']) ?> <small><?= h(Format::money((int) $l['cents'], $cur)) ?></small></div><?php endforeach; ?></td>
      <td><?= (int) $o['qty'] ?></td>
      <td class="num"><b><?= h(Format::money((int) $o['total_cents'], $cur)) ?></b></td>
      <td><?php if ($o['artwork_file'] !== ''): ?><a href="download.php?id=<?= (int) $o['id'] ?>"><?= h($o['artwork_name']) ?></a><?php endif; ?>
          <?php if ($o['artwork_notes'] !== ''): ?><div class="ad-notes"><?= nl2br(h($o['artwork_notes'])) ?></div><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php Admin::foot();
