-- CliDen Module Migration: experimental-gesden
-- Tracks incubation and graduation of advanced workflows ported onto CliDen native app_* tables.

CREATE TABLE IF NOT EXISTS app_exp_gesden_workstreams (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(64) NOT NULL UNIQUE,
  area VARCHAR(64) NOT NULL,
  title VARCHAR(180) NOT NULL,
  target_destination VARCHAR(64) NOT NULL,
  status VARCHAR(32) NOT NULL DEFAULT 'pending',
  route_subpath VARCHAR(80) DEFAULT NULL,
  notes TEXT DEFAULT NULL,
  updated_utc CHAR(23) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO app_exp_gesden_workstreams (slug, area, title, target_destination, status, route_subpath, notes, updated_utc) VALUES
  ('clinical-deep', 'clinical', 'Orthodontics, implants, multi-phase treatments and clinical documents', 'core', 'pending', 'clinical/', 'Universal dental capabilities targeting CliDen core.', '2026-01-01@00-00-00.000'),
  ('commissions', 'administration', 'Professional commission rules and multi-phase doctor settlements', 'feature-commissions', 'pending', 'commissions/', 'Optional module for clinics paying variable professional commissions.', '2026-01-01@00-00-00.000'),
  ('vouchers-financing', 'budgets', 'Prepaid vouchers (bonos), installment plans and clinic financing', 'feature-vouchers', 'pending', 'vouchers/', 'Optional module for voucher packages and financing schedules.', '2026-01-01@00-00-00.000'),
  ('campaigns', 'patients', 'Patient segmentation, recall campaigns and batch mailings', 'feature-campaigns', 'pending', 'campaigns/', 'Optional marketing and recall outreach automation module.', '2026-01-01@00-00-00.000'),
  ('inventory-orders', 'catalog', 'Warehouse stock movements, purchase orders and prosthesis deliveries', 'feature-inventory', 'pending', 'inventory/', 'Optional inventory and supplier order management module.', '2026-01-01@00-00-00.000'),
  ('insurer-connectors', 'billing', 'Insurer authorization workflows and mutual billing connectors', 'country-es-ES', 'pending', 'insurers/', 'Country-regulated insurer workflows and authorization protocols.', '2026-01-01@00-00-00.000'),
  ('extended-reports', 'reports', 'Extended operational ledgers, fiscal books and custom exports', 'country-es-ES', 'pending', 'reports/', 'Advanced management and country fiscal reporting suite.', '2026-01-01@00-00-00.000'),
  ('reception-utilities', 'appointments', 'Multi-chair waiting room, blocks and reception accessories', 'core', 'pending', 'reception/', 'High-volume reception desk and chair coordination tools.', '2026-01-01@00-00-00.000');
