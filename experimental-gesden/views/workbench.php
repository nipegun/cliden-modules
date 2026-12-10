<section class="card">
  <h1>
    <?= fEscape($fT('exp_gesden_title')) ?>
    <span class="pill" style="background:var(--warn-bg, #fff3cd);color:var(--warn-fg, #856404);vertical-align:middle;margin-left:0.5rem;"><?= fEscape($fT('module_stability_experimental')) ?></span>
  </h1>
  <p class="muted"><?= fEscape($fT('exp_gesden_subtitle')) ?></p>

  <div class="notice" style="border-left:4px solid #d97706;margin-bottom:1rem;">
    <?= fEscape($fT('exp_gesden_banner')) ?>
  </div>
  <?php if (!empty($dData['saved'])): ?>
    <div class="notice" role="status"><?= fEscape($fT('exp_gesden_saved')) ?></div>
  <?php endif; ?>

  <div class="stats-grid">
    <div class="stat-card"><span class="stat-label"><?= fEscape($fT('exp_gesden_status_pending')) ?></span><span class="stat-value"><?= (int)$dData['summary']['pending'] ?></span></div>
    <div class="stat-card"><span class="stat-label"><?= fEscape($fT('exp_gesden_status_in_progress')) ?></span><span class="stat-value"><?= (int)$dData['summary']['in_progress'] ?></span></div>
    <div class="stat-card"><span class="stat-label"><?= fEscape($fT('exp_gesden_status_ready_to_graduate')) ?></span><span class="stat-value"><?= (int)$dData['summary']['ready_to_graduate'] ?></span></div>
    <div class="stat-card"><span class="stat-label"><?= fEscape($fT('exp_gesden_status_graduated')) ?></span><span class="stat-value"><?= (int)$dData['summary']['graduated'] ?></span></div>
  </div>
</section>

<section class="card">
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th><?= fEscape($fT('exp_gesden_col_area')) ?></th>
          <th><?= fEscape($fT('exp_gesden_col_workstream')) ?></th>
          <th><?= fEscape($fT('exp_gesden_col_dest')) ?></th>
          <th><?= fEscape($fT('exp_gesden_col_status')) ?></th>
          <th><?= fEscape($fT('actions')) ?></th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($dData['rows'] as $dRow): ?>
        <tr>
          <td><span class="pill"><?= fEscape((string)$dRow['area']) ?></span></td>
          <td>
            <a href="<?= fEscape($vBase . '/modules/experimental-gesden/' . (string)$dRow['route_subpath']) ?>"><strong><?= fEscape((string)$dRow['title']) ?></strong></a>
            <br><span class="muted"><?= fEscape((string)($dRow['notes'] ?? '')) ?></span>
          </td>
          <td><code><?= fEscape((string)$dRow['target_destination']) ?></code></td>
          <td><span class="pill"><?= fEscape($fT('exp_gesden_status_' . (string)$dRow['status'])) ?></span></td>
          <td>
            <form method="post" class="inline-form" style="gap:0.35rem;flex-wrap:wrap;">
              <?= fCsrfField() ?>
              <input type="hidden" name="id" value="<?= (int)$dRow['id'] ?>">
              <input type="hidden" name="notes" value="<?= fEscape((string)($dRow['notes'] ?? '')) ?>">
              <select name="status" style="min-width:140px;">
                <?php foreach ($dData['statuses'] as $vSt): ?>
                  <option value="<?= fEscape($vSt) ?>"<?= $vSt === (string)$dRow['status'] ? ' selected' : '' ?>><?= fEscape($fT('exp_gesden_status_' . $vSt)) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="submit" class="button-quiet"><?= fEscape($fT('exp_gesden_update_btn')) ?></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
