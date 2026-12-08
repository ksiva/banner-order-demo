<?php
use Banner\Format;
use function Banner\h;
$lines = json_decode($order['options_json'], true)['lines'] ?? [];
$cur = $cfg['currency'];
?>
<link rel="stylesheet" href="<?= h($base) ?>assets/banner.css">
<div class="bc bc-thanks">
  <h1 class="bc-title">Order received</h1>
  <section class="bc-box">
    <p><strong>Order #<?= (int) $order['id'] ?></strong>: <?= h($order['job_name']) ?></p>
    <p><?= h(Format::size((int) $order['width'], $order['units'])) ?> x <?= h(Format::size((int) $order['height'], $order['units'])) ?>, <?= h($order['material_name']) ?>, quantity <?= (int) $order['qty'] ?></p>
    <table class="bc-table">
      <?php foreach ($lines as $l): ?>
        <tr><td><?= h($l['label']) ?><br><small><?= h($l['detail']) ?></small></td><td class="num"><?= h(Format::money((int) $l['cents'], $cur)) ?></td></tr>
      <?php endforeach; ?>
      <tr><td>Per banner</td><td class="num"><?= h(Format::money((int) $order['unit_cents'], $cur)) ?></td></tr>
      <tr class="bc-table-total"><td>Total (<?= (int) $order['qty'] ?>)</td><td class="num"><?= h(Format::money((int) $order['total_cents'], $cur)) ?></td></tr>
    </table>
    <p><?= $order['artwork_name'] !== '' ? 'Artwork received: ' . h($order['artwork_name']) : 'Artwork guidelines received.' ?></p>
    <p><a href="<?= h($base) ?>banner.php">Order another banner</a></p>
  </section>
</div>
