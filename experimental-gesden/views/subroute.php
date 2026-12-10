<?php $dW = $dData['workstream']; ?>
<section class="card">
  <h1>
    <?= fEscape((string)$dW['title']) ?>
    <span class="pill" style="background:var(--warn-bg, #fff3cd);color:var(--warn-fg, #856404);vertical-align:middle;margin-left:0.5rem;"><?= fEscape($fT('module_stability_experimental')) ?></span>
  </h1>
  <p class="muted"><?= fEscape($fT('exp_gesden_subroute_placeholder')) ?></p>
  <table style="max-width:640px;margin:1rem 0;">
    <tbody>
      <tr><th>Slug</th><td><code><?= fEscape((string)$dW['slug']) ?></code></td></tr>
      <tr><th><?= fEscape($fT('exp_gesden_col_area')) ?></th><td><?= fEscape((string)$dW['area']) ?></td></tr>
      <tr><th><?= fEscape($fT('exp_gesden_col_dest')) ?></th><td><code><?= fEscape((string)$dW['target_destination']) ?></code></td></tr>
      <tr><th><?= fEscape($fT('exp_gesden_col_status')) ?></th><td><span class="pill"><?= fEscape($fT('exp_gesden_status_' . (string)$dW['status'])) ?></span></td></tr>
      <tr><th><?= fEscape($fT('exp_gesden_col_notes')) ?></th><td><?= fEscape((string)($dW['notes'] ?? '—')) ?></td></tr>
    </tbody>
  </table>
  <p><a class="button-quiet" href="<?= fEscape($vBase . '/modules/experimental-gesden/') ?>">&larr; <?= fEscape($fT('exp_gesden_title')) ?></a></p>
</section>
