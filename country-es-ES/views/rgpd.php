<section class="card">
  <h1><?= fEscape($fT('es_menu_rgpd')) ?></h1>
  <p class="muted"><?= fEscape($fT('es_rgpd_subtitle')) ?></p>
  <div class="stats-grid">
    <div class="stat-card"><span class="stat-label"><?= fEscape($fT('stat_patients')) ?></span><span class="stat-value"><?= (int)$dData['total'] ?></span></div>
    <div class="stat-card"><span class="stat-label"><?= fEscape($fT('consent_privacy')) ?></span><span class="stat-value"><?= (int)$dData['consent_privacy'] ?></span></div>
    <div class="stat-card"><span class="stat-label"><?= fEscape($fT('consent_clinical_comms')) ?></span><span class="stat-value"><?= (int)$dData['consent_clinical'] ?></span></div>
    <div class="stat-card"><span class="stat-label"><?= fEscape($fT('consent_marketing')) ?></span><span class="stat-value"><?= (int)$dData['consent_marketing'] ?></span></div>
  </div>
</section>
