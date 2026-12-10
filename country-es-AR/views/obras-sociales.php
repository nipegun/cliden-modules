<section class="card">
  <h1><?= fEscape($fT('ar_menu_obras_sociales')) ?></h1>
  <p class="muted"><?= fEscape($fT('ar_os_subtitle')) ?></p>
  <form method="post" class="form-grid" style="margin-bottom:1rem;">
    <?= fCsrfField() ?>
    <label>Código RNOS<input type="text" name="rnos_code"></label>
    <label>Obra Social / Prepaga *<input type="text" name="name" required></label>
    <label>CUIT<input type="text" name="cuit"></label>
    <label>Planes / Cobertura<input type="text" name="plan_notes"></label>
    <div class="actions"><button type="submit"><?= fEscape($fT('create')) ?></button></div>
  </form>
  <div class="table-wrap">
    <table>
      <thead><tr><th>RNOS</th><th>Nombre</th><th>CUIT</th><th>Planes</th></tr></thead>
      <tbody>
      <?php if (empty($dData['rows'])): ?>
        <tr><td colspan="4" class="muted"><?= fEscape($fT('no_records')) ?></td></tr>
      <?php else: foreach ($dData['rows'] as $dR): ?>
        <tr>
          <td><?= fEscape((string)($dR['rnos_code'] ?? '—')) ?></td>
          <td><strong><?= fEscape((string)$dR['name']) ?></strong></td>
          <td><?= fEscape((string)($dR['cuit'] ?? '—')) ?></td>
          <td><?= fEscape((string)($dR['plan_notes'] ?? '—')) ?></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</section>
