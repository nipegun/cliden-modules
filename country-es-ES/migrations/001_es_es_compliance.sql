-- CliDen Module country-es-ES Migration 001: Spanish Provinces, Tax Rules & VeriFactu Metadata

CREATE TABLE IF NOT EXISTS app_es_verifactu_checks (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  checked_by VARCHAR(80) NOT NULL,
  documents_checked INT UNSIGNED NOT NULL DEFAULT 0,
  chain_valid TINYINT(1) NOT NULL DEFAULT 1,
  notes VARCHAR(255) DEFAULT NULL,
  checked_utc CHAR(23) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO app_reference_items (category, code, label, module_id, active) VALUES
  ('province', '01', 'Álava', 'country-es-ES', 1),
  ('province', '02', 'Albacete', 'country-es-ES', 1),
  ('province', '03', 'Alicante', 'country-es-ES', 1),
  ('province', '04', 'Almería', 'country-es-ES', 1),
  ('province', '05', 'Ávila', 'country-es-ES', 1),
  ('province', '06', 'Badajoz', 'country-es-ES', 1),
  ('province', '07', 'Illes Balears', 'country-es-ES', 1),
  ('province', '08', 'Barcelona', 'country-es-ES', 1),
  ('province', '09', 'Burgos', 'country-es-ES', 1),
  ('province', '10', 'Cáceres', 'country-es-ES', 1),
  ('province', '11', 'Cádiz', 'country-es-ES', 1),
  ('province', '12', 'Castellón', 'country-es-ES', 1),
  ('province', '13', 'Ciudad Real', 'country-es-ES', 1),
  ('province', '14', 'Córdoba', 'country-es-ES', 1),
  ('province', '15', 'A Coruña', 'country-es-ES', 1),
  ('province', '16', 'Cuenca', 'country-es-ES', 1),
  ('province', '17', 'Girona', 'country-es-ES', 1),
  ('province', '18', 'Granada', 'country-es-ES', 1),
  ('province', '19', 'Guadalajara', 'country-es-ES', 1),
  ('province', '20', 'Gipuzkoa', 'country-es-ES', 1),
  ('province', '21', 'Huelva', 'country-es-ES', 1),
  ('province', '22', 'Huesca', 'country-es-ES', 1),
  ('province', '23', 'Jaén', 'country-es-ES', 1),
  ('province', '24', 'León', 'country-es-ES', 1),
  ('province', '25', 'Lleida', 'country-es-ES', 1),
  ('province', '26', 'La Rioja', 'country-es-ES', 1),
  ('province', '27', 'Lugo', 'country-es-ES', 1),
  ('province', '28', 'Madrid', 'country-es-ES', 1),
  ('province', '29', 'Málaga', 'country-es-ES', 1),
  ('province', '30', 'Murcia', 'country-es-ES', 1),
  ('province', '31', 'Navarra', 'country-es-ES', 1),
  ('province', '32', 'Ourense', 'country-es-ES', 1),
  ('province', '33', 'Asturias', 'country-es-ES', 1),
  ('province', '34', 'Palencia', 'country-es-ES', 1),
  ('province', '35', 'Las Palmas', 'country-es-ES', 1),
  ('province', '36', 'Pontevedra', 'country-es-ES', 1),
  ('province', '37', 'Salamanca', 'country-es-ES', 1),
  ('province', '38', 'Santa Cruz de Tenerife', 'country-es-ES', 1),
  ('province', '39', 'Cantabria', 'country-es-ES', 1),
  ('province', '40', 'Segovia', 'country-es-ES', 1),
  ('province', '41', 'Sevilla', 'country-es-ES', 1),
  ('province', '42', 'Soria', 'country-es-ES', 1),
  ('province', '43', 'Tarragona', 'country-es-ES', 1),
  ('province', '44', 'Teruel', 'country-es-ES', 1),
  ('province', '45', 'Toledo', 'country-es-ES', 1),
  ('province', '46', 'Valencia', 'country-es-ES', 1),
  ('province', '47', 'Valladolid', 'country-es-ES', 1),
  ('province', '48', 'Bizkaia', 'country-es-ES', 1),
  ('province', '49', 'Zamora', 'country-es-ES', 1),
  ('province', '50', 'Zaragoza', 'country-es-ES', 1),
  ('province', '51', 'Ceuta', 'country-es-ES', 1),
  ('province', '52', 'Melilla', 'country-es-ES', 1),
  ('tax_rate', 'ES_EXEMPT_SAN', 'Exento sanitario (0% — Art. 20.Uno.5º LIVA)', 'country-es-ES', 1),
  ('tax_rate', 'ES_IVA_21', 'IVA General (21%)', 'country-es-ES', 1),
  ('tax_rate', 'ES_IVA_10', 'IVA Reducido (10%)', 'country-es-ES', 1);

UPDATE app_payment_methods SET name = 'Efectivo' WHERE code = 'CASH';
UPDATE app_payment_methods SET name = 'Tarjeta de Crédito / Débito' WHERE code = 'CARD';
UPDATE app_payment_methods SET name = 'Transferencia Bancaria' WHERE code = 'TRANSFER';
UPDATE app_payment_methods SET name = 'Domiciliación Bancaria' WHERE code = 'DIRECT_DEBIT';
UPDATE app_tariffs SET name = 'Tarifa Privada' WHERE code = 'PRIVATE';
UPDATE app_centers SET country_code = 'ES' WHERE id = 1 AND country_code IS NULL;
