<section class="card">
  <h1><?= fEscape($fT('gesden_title')) ?></h1>
  <p class="muted"><?= fEscape($fT('gesden_subtitle')) ?></p>

  <?php if (!empty($dData['flash'])): ?>
    <div class="alert alert-ok">
      <?= fEscape($fT($dData['flash'] === 'dry' ? 'gesden_flash_dry' : 'gesden_flash_ok')) ?>
    </div>
  <?php endif; ?>
  <?php if (!empty($dData['error_key'])): ?>
    <div class="alert alert-error">
      <?= fEscape($fT((string)$dData['error_key'])) ?>
      <?php if (!empty($dData['error_detail'])): ?>
        <div class="muted" style="margin-top:0.25rem;"><?= fEscape((string)$dData['error_detail']) ?></div>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <div class="stats-grid">
    <div class="stat-card"><span class="stat-label"><?= fEscape($fT('menu_patients')) ?></span><span class="stat-value"><?= (int)$dData['stats']['patients'] ?></span></div>
    <div class="stat-card"><span class="stat-label"><?= fEscape($fT('clinical_entries')) ?></span><span class="stat-value"><?= (int)$dData['stats']['entries'] ?></span></div>
    <div class="stat-card"><span class="stat-label"><?= fEscape($fT('menu_budgets')) ?></span><span class="stat-value"><?= (int)$dData['stats']['budgets'] ?></span></div>
    <div class="stat-card"><span class="stat-label"><?= fEscape($fT('menu_payments')) ?></span><span class="stat-value"><?= (int)$dData['stats']['payments'] ?></span></div>
    <div class="stat-card"><span class="stat-label"><?= fEscape($fT('menu_invoices')) ?></span><span class="stat-value"><?= (int)$dData['stats']['documents'] ?></span></div>
    <div class="stat-card"><span class="stat-label"><?= fEscape($fT('menu_agenda')) ?></span><span class="stat-value"><?= (int)$dData['stats']['appointments'] ?></span></div>
  </div>
</section>

<div class="split-grid">
  <section class="card">
    <h2><?= fEscape($fT('gesden_upload_title')) ?></h2>
    <p class="muted"><?= fEscape($fT('gesden_upload_help')) ?></p>
    <form method="post" enctype="multipart/form-data" class="form-grid">
      <?= fCsrfField() ?>
      <input type="hidden" name="op" value="upload">
      <label class="field-wide">
        <?= fEscape($fT('gesden_file_label')) ?>
        <input type="file" name="backup_file" accept=".sql,.gz" required>
      </label>
      <label class="field-wide" style="display:flex;align-items:center;gap:0.5rem;flex-direction:row;">
        <input type="checkbox" name="dry_run" value="1" checked style="width:auto;">
        <span><?= fEscape($fT('gesden_dry_run')) ?></span>
      </label>
      <div class="actions">
        <button type="submit"><?= fEscape($fT('gesden_run_btn')) ?></button>
      </div>
    </form>
  </section>

  <section class="card">
    <h2><?= fEscape($fT('gesden_server_title')) ?></h2>
    <p class="muted"><?= fEscape($fT('gesden_server_help')) ?></p>
    <form method="post" class="form-grid">
      <?= fCsrfField() ?>
      <input type="hidden" name="op" value="server">
      <label>
        <?= fEscape($fT('gesden_source_mode')) ?>
        <select name="source_mode">
          <option value="mariadb_db"><?= fEscape($fT('gesden_mode_mariadb')) ?></option>
          <option value="sql_path"><?= fEscape($fT('gesden_mode_sql_path')) ?></option>
        </select>
      </label>
      <label>
        <?= fEscape($fT('gesden_source_value')) ?>
        <input type="text" name="source_value" placeholder="gesden_backup or /tmp/gesden.sql.gz" required>
      </label>
      <label class="field-wide" style="display:flex;align-items:center;gap:0.5rem;flex-direction:row;">
        <input type="checkbox" name="dry_run" value="1" checked style="width:auto;">
        <span><?= fEscape($fT('gesden_dry_run')) ?></span>
      </label>
      <div class="actions">
        <button type="submit"><?= fEscape($fT('gesden_run_btn')) ?></button>
      </div>
    </form>
  </section>
</div>

<section class="card">
  <h2><?= fEscape($fT('gesden_cli_title')) ?></h2>
  <p class="muted"><?= fEscape($fT('gesden_cli_help')) ?></p>
  <pre style="overflow-x:auto;padding:0.75rem;border-radius:var(--radius-sm);background:var(--bg-muted);font-size:0.85rem;">python3 <?= fEscape((string)$dData['cli_path']) ?> --sql-file /path/to/gesden-backup.sql.gz --dry-run
python3 <?= fEscape((string)$dData['cli_path']) ?> --sql-file /path/to/gesden-backup.sql.gz
python3 <?= fEscape((string)$dData['cli_path']) ?> --source-db gesden_stage
python3 <?= fEscape((string)$dData['cli_path']) ?> --bak-file /path/to/GESDEN.bak</pre>
</section>

<section class="card">
  <h2><?= fEscape($fT('gesden_runs_title')) ?></h2>
  <div class="table-wrap">
    <table>
      <thead>
        <tr>
          <th>#</th>
          <th><?= fEscape($fT('gesden_col_started')) ?></th>
          <th><?= fEscape($fT('gesden_col_user')) ?></th>
          <th><?= fEscape($fT('gesden_col_source')) ?></th>
          <th><?= fEscape($fT('gesden_col_mode')) ?></th>
          <th><?= fEscape($fT('gesden_col_status')) ?></th>
          <th><?= fEscape($fT('gesden_col_summary')) ?></th>
        </tr>
      </thead>
      <tbody>
      <?php if (empty($dData['runs'])): ?>
        <tr><td colspan="7" class="muted"><?= fEscape($fT('no_records')) ?></td></tr>
      <?php else: foreach ($dData['runs'] as $dR): ?>
        <tr>
          <td><?= (int)$dR['id'] ?></td>
          <td><?= fEscape(fDateDisp((string)$dR['started_utc'])) ?></td>
          <td><?= fEscape((string)$dR['initiated_by']) ?></td>
          <td><?= fEscape((string)$dR['source_label']) ?></td>
          <td>
            <span class="badge"><?= fEscape($fT((int)$dR['dry_run'] === 1 ? 'gesden_badge_dry' : 'gesden_badge_live')) ?></span>
          </td>
          <td>
            <span class="badge"><?= fEscape($fT('gesden_status_' . (string)$dR['status'])) ?></span>
          </td>
          <td>
            <?= fEscape((string)($dR['summary_text'] ?: $dR['error_text'] ?: '—')) ?>
          </td>
        </tr>
      <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</section>
