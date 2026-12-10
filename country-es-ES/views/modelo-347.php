<section class="card">
  <div class="actions" style="justify-content:space-between;margin-bottom:.75rem;">
    <h1><?= fEscape($fT('es_menu_modelo347')) ?></h1>
    <button type="button" class="button-quiet no-print" onclick="window.print()"><?= fEscape($fT('print')) ?></button>
  </div>
  <p class="muted"><?= fEscape($fT('es_347_subtitle')) ?></p>
  <form method="get" class="form-grid" style="margin-bottom:1rem;">
    <label>Ejercicio<input type="number" name="year" value="<?= (int)$dData['year'] ?>" min="2000" max="2100"></label>
    <label>Umbral mínimo (EUR)<input type="number" step="0.01" name="min_amount" value="<?= fEscape(number_format((float)$dData['min_amount'], 2, '.', '')) ?>"></label>
    <div class="actions"><button type="submit"><?= fEscape($fT('filter')) ?></button></div>
  </form>
  <div class="table-wrap">
    <table>
      <thead><tr><th>NIF / CIF</th><th>Declarado</th><th>1T</th><th>2T</th><th>3T</th><th>4T</th><th>Total Anual</th></tr></thead>
      <tbody>
      <?php if (empty($dData['rows'])): ?>
        <tr><td colspan="7" class="muted"><?= fEscape($fT('no_records')) ?></td></tr>
      <?php else: foreach ($dData['rows'] as $dR): ?>
        <tr>
          <td><strong><?= fEscape((string)$dR['tax_id']) ?></strong></td>
          <td><?= fEscape((string)$dR['recipient_name']) ?></td>
          <td><?= fEscape(fMoney($dR['q1'], 'EUR')) ?></td>
          <td><?= fEscape(fMoney($dR['q2'], 'EUR')) ?></td>
          <td><?= fEscape(fMoney($dR['q3'], 'EUR')) ?></td>
          <td><?= fEscape(fMoney($dR['q4'], 'EUR')) ?></td>
          <td><strong><?= fEscape(fMoney($dR['total_year'], 'EUR')) ?></strong></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</section>
