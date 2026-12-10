-- CliDen Module Migration: importer-gesden
-- Stores import run audits and idempotent source-to-target ID mappings inside module-owned tables only.

CREATE TABLE IF NOT EXISTS app_gesden_import_runs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  started_utc CHAR(23) NOT NULL,
  finished_utc CHAR(23) DEFAULT NULL,
  initiated_by VARCHAR(80) NOT NULL,
  source_mode VARCHAR(32) NOT NULL,
  source_label VARCHAR(255) NOT NULL,
  dry_run TINYINT(1) NOT NULL DEFAULT 0,
  status VARCHAR(24) NOT NULL DEFAULT 'running',
  counts_json LONGTEXT DEFAULT NULL,
  summary_text TEXT DEFAULT NULL,
  error_text TEXT DEFAULT NULL,
  KEY idx_gir_started (started_utc)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app_gesden_id_map (
  entity_type VARCHAR(40) NOT NULL,
  source_id VARCHAR(80) NOT NULL,
  target_id BIGINT UNSIGNED NOT NULL,
  imported_utc CHAR(23) NOT NULL,
  PRIMARY KEY (entity_type, source_id),
  KEY idx_gim_target (entity_type, target_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
