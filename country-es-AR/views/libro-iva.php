<section class="card">
  <div class="actions" style="justify-content:space-between;margin-bottom:.75rem;">
    <h1><?= fEscape($fT('ar_menu_libro_iva')) ?></h1>
    <button type="button" class="button-quiet no-print" onclick="window.print()"><?= fEscape($fT('print')) ?></button>
  </div>
  <p class="muted"><?= fEscape($fT('ar_iva_subtitle')) ?></p>
  <form method="get" class="form-grid" style="margin-bottom:1rem;">
    <label>Período (AAAA-MM)<input type="text" name="period" value="<?= fEscape((string)$dData['period']) ?>" placeholder="2026-12"></label>
    <div class="actions"><button type="submit"><?= fEscape($fT('filter')) ?></button></div>
  </form>
  <p><strong>Total período: <?= fEscape(fMoney($dData['total'], 'ARS')) ?></strong></p>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Fecha</th><th>Comprobante</th><th>Destinatario</th><th>DNI / CUIT</th><th>Neto</th><th>IVA</th><th>Total</th></tr></thead>
      <tbody>
      <?php if (empty($dData['rows'])): ?>
        <tr><td colspan="7" class="muted"><?= fEscape($fT('no_records')) ?></td></tr>
      <?php else: foreach ($dData['rows'] as $dR): ?>
        <tr>
          <td><?= fEscape(fDateDisp((string)$dR['issue_date'])) ?></td>
          <td>(<?= fEscape((string)$dR['series']) ?>)<?= (int)$dR['doc_number'] ?>/<?= (int)$dR['doc_year'] ?></td>
          <td><?= fEscape((string)$dR['recipient_name']) ?></td>
          <td><?= fEscape((string)($dR['recipient_tax_id'] ?? '—')) ?></td>
          <td><?= fEscape(fMoney($dR['subtotal'], 'ARS')) ?></td>
          <td><?= fEscape(fMoney($dR['tax_amount'], 'ARS')) ?></td>
          <td><strong><?= fEscape(fMoney($dR['total_amount'], 'ARS')) ?></strong></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</section>
