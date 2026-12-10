<section class="card">
  <h1><?= fEscape($fT('es_menu_verifactu')) ?></h1>
  <p class="muted"><?= fEscape($fT('es_verifactu_subtitle')) ?></p>
  <div class="stats-grid">
    <div class="stat-card"><span class="stat-label">Facturas emitidas</span><span class="stat-value"><?= (int)$dData['total_docs'] ?></span></div>
    <div class="stat-card"><span class="stat-label">Registros con huella SHA-256</span><span class="stat-value"><?= (int)$dData['hashed_docs'] ?></span></div>
    <div class="stat-card"><span class="stat-label">Marco normativo</span><span class="stat-value" style="font-size:1.1rem;">RD 1007/2023</span></div>
  </div>
  <form method="post" class="form-grid" style="margin-bottom:1rem;">
    <?= fCsrfField() ?>
    <label class="field-wide"><?= fEscape($fT('notes')) ?><input type="text" name="notes" placeholder="Verificación periódica de integridad"></label>
    <div class="actions"><button type="submit">Registrar verificación VeriFactu</button></div>
  </form>
  <div class="table-wrap">
    <table>
      <thead><tr><th><?= fEscape($fT('date')) ?></th><th><?= fEscape($fT('username')) ?></th><th>Documentos</th><th><?= fEscape($fT('notes')) ?></th></tr></thead>
      <tbody>
      <?php if (empty($dData['checks'])): ?>
        <tr><td colspan="4" class="muted"><?= fEscape($fT('no_records')) ?></td></tr>
      <?php else: foreach ($dData['checks'] as $dC): ?>
        <tr>
          <td><?= fEscape(fDateDisp((string)$dC['checked_utc'])) ?></td>
          <td><?= fEscape((string)$dC['checked_by']) ?></td>
          <td><?= (int)$dC['documents_checked'] ?></td>
          <td><?= fEscape((string)($dC['notes'] ?? '—')) ?></td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</section>
