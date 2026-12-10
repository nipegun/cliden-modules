<section class="card">
  <h1><?= fEscape($fT('ar_menu_ley25326')) ?></h1>
  <p class="muted"><?= fEscape($fT('ar_ley_subtitle')) ?></p>
  <div class="stats-grid">
    <div class="stat-card"><span class="stat-label"><?= fEscape($fT('stat_patients')) ?></span><span class="stat-value"><?= (int)$dData['total'] ?></span></div>
    <div class="stat-card"><span class="stat-label"><?= fEscape($fT('consent_privacy')) ?></span><span class="stat-value"><?= (int)$dData['consent_privacy'] ?></span></div>
  </div>
</section>
