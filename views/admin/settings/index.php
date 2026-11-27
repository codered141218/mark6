<?php
/** Settings tabs. Variables: $tab, $tabs, $s (all current settings) */
$v = fn (string $k) => e(old($k, $s[$k] ?? ''));
$on = fn (string $k) => ($s[$k] ?? '') === '1' ? 'checked' : '';
?>
<div class="page-header">
  <div>
    <h1>Settings</h1>
    <p class="muted">Business details printed on receipts, tax rules, POS behaviour and backups.</p>
  </div>
</div>

<div class="tabs">
  <?php foreach ($tabs as $key => $t): ?>
    <a class="tab <?= $key === $tab ? 'active' : '' ?>" href="<?= url('/admin/settings', ['tab' => $key]) ?>"><?= e($t['label']) ?></a>
  <?php endforeach; ?>
</div>

<form class="card card-body stack" method="post" action="<?= url('/admin/settings') ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="tab" value="<?= e($tab) ?>">

  <?php if ($tab === 'business'): ?>
    <div class="form-grid">
      <label class="field" style="grid-column:span 2"><span class="field-label">Business / trade name</span><input class="input" name="business_name" value="<?= $v('business_name') ?>"></label>
      <label class="field"><span class="field-label">Type of store</span><select class="input" name="business_type"><?= options(App\Services\Settings::BUSINESS_TYPES, $s['business_type'] ?? 'general') ?></select>
        <span class="field-hint">Pharmacy turns on lot / expiry tracking for new items by default</span></label>
      <label class="field"><span class="field-label">TIN</span><input class="input" name="business_tin" value="<?= $v('business_tin') ?>"><span class="field-hint">e.g. 000-000-000-00000</span></label>
      <label class="field" style="grid-column:span 2"><span class="field-label">Address</span><input class="input" name="business_address" value="<?= $v('business_address') ?>"></label>
      <label class="field"><span class="field-label">Phone</span><input class="input" name="business_phone" value="<?= $v('business_phone') ?>"></label>
    </div>
    <h3>Receipt</h3>
    <div class="form-grid">
      <label class="field"><span class="field-label">Receipt title</span><input class="input" name="receipt_title" value="<?= $v('receipt_title') ?>">
        <span class="field-hint">Printed at the top of every receipt</span></label>
      <label class="field"><span class="field-label">Receipt number prefix</span><input class="input" name="receipt_prefix" maxlength="10" value="<?= $v('receipt_prefix') ?>">
        <span class="field-hint">Receipts are numbered like <?= e(($s['receipt_prefix'] ?? '') ?: 'SI') ?>-00000123</span></label>
      <label class="field" style="grid-column:1/-1"><span class="field-label">Receipt footer</span><textarea class="input" name="receipt_footer" rows="2"><?= $v('receipt_footer') ?></textarea>
        <span class="field-hint">e.g. thank-you message, return policy ("Returns within 7 days with receipt"), social media</span></label>
    </div>
    <div class="alert alert-info" style="margin-bottom:0">
      Receipt printers are set up on each POS terminal: <a href="<?= url('/printer') ?>"><b>Printer Setup →</b></a>
    </div>

  <?php elseif ($tab === 'tax'): ?>
    <div>
      <label class="checkbox"><input type="checkbox" name="vat_registered" value="1" <?= $on('vat_registered') ?>> <b>VAT-registered business</b></label>
      <p class="muted small" style="margin:4px 0 0 24px">
        <b>VAT-registered:</b> shelf prices are VAT-inclusive; receipts show VATable sales and the VAT amount. Items marked VAT-exempt (e.g. maintenance medicines) and Senior Citizen / PWD sales carry no VAT.<br>
        <b>Non-VAT:</b> prices carry no VAT and receipts show no VAT breakdown. Non-VAT businesses generally pay the 3% percentage tax on gross sales instead.
      </p>
    </div>
    <div class="form-grid">
      <label class="field"><span class="field-label">VAT rate (%)</span><input class="input" type="number" step="any" min="0" max="100" name="vat_rate" value="<?= $v('vat_rate') ?>">
        <span class="field-hint">Philippine VAT is 12%. Ignored when not VAT-registered.</span></label>
      <label class="field"><span class="field-label">Senior Citizen / PWD discount (%)</span><input class="input" type="number" step="any" min="0" max="100" name="sc_discount_rate" value="<?= $v('sc_discount_rate') ?>">
        <span class="field-hint">20% under RA 9994 (Seniors) and RA 10754 (PWD); the "Senior 5%" preset covers basic necessities</span></label>
    </div>
    <div class="col gap-sm" style="align-items:flex-start">
      <label class="checkbox"><input type="checkbox" name="require_payment_ref" value="1" <?= $on('require_payment_ref') ?>> Require approval / reference no. for card and e-wallet (GCash, Maya) payments</label>
    </div>

  <?php elseif ($tab === 'pos'): ?>
    <div class="col gap-sm" style="align-items:flex-start">
      <label class="checkbox"><input type="checkbox" name="block_negative_stock" value="1" <?= $on('block_negative_stock') ?>> <b>Block sales of items with no stock</b></label>
      <p class="muted small" style="margin:0 0 0 24px">When on, the cashier cannot ring up more than the system says is on hand. Leave off while your opening stock is not yet complete.</p>
      <label class="checkbox"><input type="checkbox" name="pos_show_images" value="1" <?= $on('pos_show_images') ?>> <b>Show item pictures on the POS</b></label>
      <p class="muted small" style="margin:0 0 0 24px">Item tiles show the picture added on the item page. Each POS device can still switch pictures off or on with its Pictures button.</p>
    </div>
    <div class="form-grid">
      <label class="field"><span class="field-label">Weighing-scale barcode prefix</span><input class="input" name="scale_barcode_prefix" maxlength="2" value="<?= $v('scale_barcode_prefix') ?>" placeholder="e.g. 2">
        <span class="field-hint">Scale labels (EAN-13): prefix + PLU + weight in grams. Blank = off. Common prefixes: 2, 20–29.</span></label>
      <label class="field"><span class="field-label">Expiry warning (days ahead)</span><input class="input" type="number" min="0" max="3650" step="1" name="expiry_warn_days" value="<?= $v('expiry_warn_days') ?>">
        <span class="field-hint">Lots expiring within this many days show on the dashboard and the Expiry report</span></label>
    </div>

  <?php else: ?>
    <div>
      <label class="checkbox"><input type="checkbox" name="auto_backup" value="1" <?= $on('auto_backup') ?>> <b>Daily automatic backup</b></label>
      <p class="muted small" style="margin:4px 0 0 24px">A copy of the database is saved automatically once a day, right after the first page someone opens that day.</p>
    </div>
    <div class="form-grid">
      <label class="field"><span class="field-label">Automatic backups to keep</span><input class="input" type="number" min="1" step="1" name="backup_retention" value="<?= $v('backup_retention') ?>">
        <span class="field-hint">Older automatic backups are deleted. Manual backups are never deleted automatically.</span></label>
    </div>
    <p class="small"><a href="<?= url('/admin/backup') ?>">Go to Backup &amp; Restore →</a></p>
  <?php endif; ?>

  <div class="row" style="justify-content:flex-end"><button class="btn btn-primary" type="submit">Save settings</button></div>
</form>
