-- CliDen Module country-es-AR Migration 001: 24 Argentine Jurisdictions, Fiscal Categories & Obras Sociales

CREATE TABLE IF NOT EXISTS app_ar_obras_sociales (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  rnos_code VARCHAR(32) DEFAULT NULL,
  name VARCHAR(200) NOT NULL,
  cuit VARCHAR(20) DEFAULT NULL,
  plan_notes VARCHAR(255) DEFAULT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_utc CHAR(23) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO app_reference_items (category, code, label, module_id, active) VALUES
  ('province', 'AR-C', 'Ciudad Autónoma de Buenos Aires', 'country-es-AR', 1),
  ('province', 'AR-B', 'Buenos Aires', 'country-es-AR', 1),
  ('province', 'AR-K', 'Catamarca', 'country-es-AR', 1),
  ('province', 'AR-H', 'Chaco', 'country-es-AR', 1),
  ('province', 'AR-U', 'Chubut', 'country-es-AR', 1),
  ('province', 'AR-X', 'Córdoba', 'country-es-AR', 1),
  ('province', 'AR-W', 'Corrientes', 'country-es-AR', 1),
  ('province', 'AR-E', 'Entre Ríos', 'country-es-AR', 1),
  ('province', 'AR-P', 'Formosa', 'country-es-AR', 1),
  ('province', 'AR-Y', 'Jujuy', 'country-es-AR', 1),
  ('province', 'AR-L', 'La Pampa', 'country-es-AR', 1),
  ('province', 'AR-F', 'La Rioja', 'country-es-AR', 1),
  ('province', 'AR-M', 'Mendoza', 'country-es-AR', 1),
  ('province', 'AR-N', 'Misiones', 'country-es-AR', 1),
  ('province', 'AR-Q', 'Neuquén', 'country-es-AR', 1),
  ('province', 'AR-R', 'Río Negro', 'country-es-AR', 1),
  ('province', 'AR-A', 'Salta', 'country-es-AR', 1),
  ('province', 'AR-J', 'San Juan', 'country-es-AR', 1),
  ('province', 'AR-D', 'San Luis', 'country-es-AR', 1),
  ('province', 'AR-Z', 'Santa Cruz', 'country-es-AR', 1),
  ('province', 'AR-S', 'Santa Fe', 'country-es-AR', 1),
  ('province', 'AR-G', 'Santiago del Estero', 'country-es-AR', 1),
  ('province', 'AR-V', 'Tierra del Fuego', 'country-es-AR', 1),
  ('province', 'AR-T', 'Tucumán', 'country-es-AR', 1),
  ('tax_rate', 'AR_EXENTO', 'Exento IVA (Servicios médicos / Ley IVA Art. 7)', 'country-es-AR', 1),
  ('tax_rate', 'AR_IVA_105', 'IVA 10,5% (Medicina prepaga / reducida)', 'country-es-AR', 1),
  ('tax_rate', 'AR_IVA_21', 'IVA General (21%)', 'country-es-AR', 1);

UPDATE app_payment_methods SET name = 'Efectivo (ARS)' WHERE code = 'CASH';
UPDATE app_payment_methods SET name = 'Tarjeta de Débito / Crédito' WHERE code = 'CARD';
UPDATE app_payment_methods SET name = 'Transferencia / Mercado Pago' WHERE code = 'TRANSFER';
UPDATE app_payment_methods SET name = 'Débito Automático' WHERE code = 'DIRECT_DEBIT';
UPDATE app_tariffs SET name = 'Arancel Particular' WHERE code = 'PRIVATE';
UPDATE app_centers SET country_code = 'AR' WHERE id = 1 AND country_code IS NULL;
