<?php
declare(strict_types=1);
/**
 * The banner order page. Variables: $cfg (Store::config()), $values (posted values or defaults),
 * $errors (field => message), $base (URL of the public folder).
 */

use Banner\App;
use Banner\Format;
use function Banner\h;

$units = $cfg['units'];
$lim = $cfg['limits'];
$cur = $cfg['currency'];
$v = static fn (string $k, string $d = ''): string => is_scalar($values[$k] ?? null) ? (string) $values[$k] : $d;
$err = static fn (string $k): string => isset($errors[$k]) ? '<p class="bc-error" id="err-' . h($k) . '">' . h($errors[$k]) . '</p>' : '<p class="bc-error" id="err-' . h($k) . '" hidden></p>';
$selMaterial = (int) $v('material', (string) ($cfg['materials'][0]['id'] ?? 0));
$maxBytes = $cfg['upload']['max_mb'] * 1048576;
$accept = implode(',', array_map(static fn ($t) => '.' . $t, $cfg['upload']['types']));
$sizeRange = Format::size($lim['min_w'], $units) . ' to ' . Format::size($lim['max_w'], $units) . ' wide, '
    . Format::size($lim['min_h'], $units) . ' to ' . Format::size($lim['max_h'], $units) . ' high';
?>
<link rel="stylesheet" href="<?= h($base) ?>assets/banner.css">
<div class="bc" id="bc">
  <h1 class="bc-title"><?= h($cfg['product_title']) ?></h1>

  <form class="bc-grid" id="bc-form" method="post" action="<?= h($base) ?>order.php" enctype="multipart/form-data" novalidate>
    <?= App::csrfField() ?>
    <input type="hidden" name="MAX_FILE_SIZE" value="<?= $maxBytes ?>">

    <!-- Left: drawn-to-scale preview -->
    <div class="bc-media">
      <div class="bc-preview">
        <svg id="bc-svg" viewBox="0 0 500 360" role="img" aria-label="Banner preview drawn to scale"></svg>
        <p class="bc-scale" id="bc-scale">Drawn to scale</p>
      </div>
      <ul class="bc-points">
        <li>Any size from <?= h($sizeRange) ?></li>
        <li id="bc-material-note"><?= h($cfg['materials'][0]['description'] ?? '') ?></li>
        <li>Price per <?= h(Format::areaUnit($units)) ?> by material, finishing added on top</li>
        <li>Upload print-ready artwork, or send instructions</li>
      </ul>
    </div>

    <div class="bc-side">
      <!-- Size, material, finishing -->
      <section class="bc-box" aria-label="Size and options">
        <h2 class="bc-step"><span>1</span>Size</h2>
        <?php foreach (['width' => 'Width', 'height' => 'Height'] as $dim => $label): ?>
          <div class="bc-row">
            <label class="bc-label" for="bc-<?= $dim ?>-a"><?= $label ?></label>
            <div class="bc-field">
              <?php if ($units === 'metric'): ?>
                <div class="bc-pair bc-pair--one">
                  <span class="bc-unit"><input id="bc-<?= $dim ?>-a" name="<?= $dim ?>_cm" inputmode="numeric" pattern="[0-9]*" value="<?= h($v($dim . '_cm', $dim === 'width' ? '300' : '100')) ?>"><i>cm</i></span>
                </div>
              <?php else: ?>
                <div class="bc-pair">
                  <span class="bc-unit"><input id="bc-<?= $dim ?>-a" name="<?= $dim ?>_ft" inputmode="numeric" pattern="[0-9]*" aria-label="<?= $label ?> feet" value="<?= h($v($dim . '_ft', $dim === 'width' ? '20' : '10')) ?>"><i>ft</i></span>
                  <span class="bc-unit"><input id="bc-<?= $dim ?>-b" name="<?= $dim ?>_in" inputmode="numeric" pattern="[0-9]*" aria-label="<?= $label ?> inches" value="<?= h($v($dim . '_in', '0')) ?>"><i>in</i></span>
                </div>
              <?php endif; ?>
              <?= $err($dim) ?>
            </div>
          </div>
        <?php endforeach; ?>

        <?php if ($cfg['presets'] !== []): ?>
          <div class="bc-row">
            <span class="bc-label bc-label--small">Popular</span>
            <div class="bc-field bc-presets" role="group" aria-label="Popular sizes">
              <?php foreach ($cfg['presets'] as [$pw, $ph]): ?><button type="button" class="bc-chip" data-w="<?= (int) $pw ?>" data-h="<?= (int) $ph ?>" aria-pressed="false"><?= h(Format::preset((int) $pw, (int) $ph, $units)) ?></button><?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <div class="bc-areabox" aria-live="polite">
          <strong id="bc-dims">&nbsp;</strong>
          <span id="bc-rate">&nbsp;</span>
        </div>

        <h2 class="bc-step"><span>2</span>Material</h2>
        <div class="bc-row bc-row--material">
          <label class="bc-label" for="bc-material">Material</label>
          <div class="bc-field">
            <select id="bc-material" name="material">
              <?php foreach ($cfg['materials'] as $m): ?>
                <option value="<?= (int) $m['id'] ?>" <?= $m['id'] === $selMaterial ? 'selected' : '' ?>><?= h($m['name']) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="bc-cards" id="bc-cards" role="radiogroup" aria-label="Material" hidden></div>
            <?= $err('material') ?>
          </div>
        </div>

        <h2 class="bc-step"><span>3</span>Finishing</h2>

        <?php foreach ($cfg['groups'] as $g):
            $chosen = (int) ($values['opt'][$g['id']] ?? 0);
            if ($chosen === 0) {
                foreach ($g['options'] as $o) {
                    if ($o['is_default']) { $chosen = $o['id']; }
                }
                $chosen = $chosen ?: $g['options'][0]['id'];
            } ?>
          <div class="bc-row">
            <label class="bc-label" for="bc-opt-<?= (int) $g['id'] ?>"><?= h($g['name']) ?></label>
            <div class="bc-field">
              <select id="bc-opt-<?= (int) $g['id'] ?>" name="opt[<?= (int) $g['id'] ?>]" data-group="<?= (int) $g['id'] ?>">
                <?php foreach ($g['options'] as $o): ?>
                  <option value="<?= (int) $o['id'] ?>" <?= $o['id'] === $chosen ? 'selected' : '' ?>><?= h($o['label']) ?><?= $o['only_materials'] !== [] ? ' (' . h(\Banner\Pricing::materialNames($cfg, $o['only_materials'])) . ' only)' : '' ?></option>
                <?php endforeach; ?>
              </select>
              <p class="bc-help" id="bc-opt-note-<?= (int) $g['id'] ?>"><?= h($g['help']) ?></p>
              <?= $err('group_' . $g['id']) ?>
            </div>
          </div>
        <?php endforeach; ?>
      </section>

      <!-- Artwork -->
      <section class="bc-box" aria-label="Artwork">
        <h2 class="bc-step"><span>4</span>Artwork</h2>
        <div class="bc-row bc-row--stack">
          <label class="bc-drop" id="bc-drop">
            <input type="file" id="bc-file" name="artwork" accept="<?= h($accept) ?>">
            <span class="bc-drop-main" id="bc-file-name">Choose a file or drop it here</span>
            <span class="bc-drop-sub"><?= h(strtoupper(implode(', ', $cfg['upload']['types']))) ?> · up to <?= (int) $cfg['upload']['max_mb'] ?> MB</span>
          </label>
          <?= $err('artwork') ?>
          <label class="bc-label bc-label--small" for="bc-notes">Or send artwork guidelines (text, colours, logo placement)</label>
          <textarea id="bc-notes" name="artwork_notes" rows="3" maxlength="2000" placeholder="e.g. Company logo left, phone number large on the right, white background"><?= h($v('artwork_notes')) ?></textarea>
        </div>
      </section>

      <!-- Job and quantity -->
      <section class="bc-box bc-box--grey" aria-label="Job">
        <h2 class="bc-step"><span>5</span>Job and quantity</h2>
        <div class="bc-jobline">
          <div class="bc-jobname">
            <label class="bc-label" for="bc-job">Job Name <small class="bc-req">(required)</small></label>
            <input id="bc-job" name="job_name" maxlength="120" placeholder="Job name or PO#" value="<?= h($v('job_name')) ?>">
            <?= $err('job_name') ?>
          </div>
          <div class="bc-qty">
            <label class="bc-label" for="bc-qty">Qty</label>
            <span class="bc-stepper">
              <input id="bc-qty" name="qty" inputmode="numeric" pattern="[0-9]*" value="<?= h($v('qty', '1')) ?>">
              <button type="button" data-step="-1" aria-label="One less">&minus;</button>
              <button type="button" data-step="1" aria-label="One more">+</button>
            </span>
          </div>
          <div class="bc-lineprice" id="bc-lineprice">&nbsp;</div>
        </div>
        <?= $err('qty') ?>
        <label class="bc-label bc-label--small" for="bc-email">Email for the proof (optional)</label>
        <input id="bc-email" name="email" type="email" maxlength="190" value="<?= h($v('email')) ?>">
        <?= $err('email') ?>
      </section>

      <!-- Price -->
      <section class="bc-box bc-total" aria-label="Price">
        <details class="bc-breakdown" id="bc-breakdown-wrap">
          <summary>How this price is made</summary>
          <table id="bc-breakdown"></table>
        </details>
        <div class="bc-sum"><span>Subtotal</span><span id="bc-subtotal">&nbsp;</span></div>
        <div class="bc-sum bc-sum--big"><span>Total</span><span id="bc-total">&nbsp;</span></div>
        <?= $err('form') ?>
        <button type="submit" class="bc-cart" id="bc-cart">Add to Cart</button>
        <p class="bc-check" id="bc-check" aria-live="polite"></p>
        <ul class="bc-trust">
          <li>Price checked again on our server</li>
          <li>Artwork checked before upload</li>
          <li>Drawn to scale before you order</li>
        </ul>
      </section>
    </div>

    <!-- Phone: price bar stays under the thumb -->
    <div class="bc-bar" aria-hidden="true">
      <div><small>Total</small><strong id="bc-bar-total">&nbsp;</strong></div>
      <button type="submit" class="bc-cart" tabindex="-1">Add to Cart</button>
    </div>
  </form>
</div>
<script type="application/json" id="bc-config"><?= json_encode([
    'units' => $cfg['units'], 'currency' => $cfg['currency'], 'limits' => $cfg['limits'],
    'min_price_cents' => $cfg['min_price_cents'], 'upload' => $cfg['upload'],
    'materials' => $cfg['materials'], 'groups' => $cfg['groups'],
    'quoteUrl' => $base . 'api/quote.php',
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
<script type="module" src="<?= h($base) ?>assets/banner.js"></script>
