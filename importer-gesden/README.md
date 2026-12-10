# `importer-gesden` — Gesden G5 Backup Importer

Official Gesden G5 clinic migration module for CliDen.

Migrates an existing Gesden G5 backup directly into CliDen's native `app_*` schema (Strategy A). All source-to-target ID mappings live strictly inside `app_gesden_id_map` so CliDen core remains 100% free of legacy coupling, and re-running an import is idempotent.

## Migrated Entities

- Centers (`Centros` -> `app_centers`)
- Professionals (`TColabos` -> `app_professionals`)
- Payment Methods (`TForPago` -> `app_payment_methods`)
- Tariffs, Treatments & Tariff Prices (`Tarifas`, `Tratamientos`, `Tratamientos_Tarifas_Precios` -> `app_tariffs`, `app_treatments`, `app_tariff_prices`)
- Suppliers, Laboratories & Products (`Proveeds`, `TProte`, `TArticulo`)
- Payers & Patients (`Clientes`, `Pacientes`, `PacCli`, `AlertPac`)
- Clinical Entries & FDI Odontogram (`TtosMed` including 32-bit `PiezasAdu` FDI decoding -> `app_clinical_entries`, `app_odontogram_teeth`)
- Budgets & Budget Lines (`Presu`, `PresuTto` distinguishing `StaTto = 7` proposal lines from execution rows)
- Charges, Payments & Allocations (`DeudaCli`, `PagoCli`, `DeudaPago`)
- Invoices, Credit Notes, Receipts & Lines (`DocAdmin`, `LinAdmin`, with fresh SHA-256 hash chaining)
- Recalls (`Recalls`), Appointment Books & Appointments (`TUsuAgd`, `DCitas` OLE date & seconds conversion), Lab Shipments (`ProteEnvios`), Expenses (`Gastos`), and Prescriptions (`RecetasCab`/`RecetasDet`).

## Usage

### Web Admin UI

Install the module, then open **System -> Import from Gesden** (`/admin/dashboard/modules/importer-gesden/`) to upload a `.sql`/`.sql.gz` dump or reference a local MariaDB database/file with optional Dry-Run preview.

### Python CLI (Recommended for Large Clinic Databases)

```bash
# Dry-run inspection of a gzipped SQL export
python3 /opt/cliden/webapp/modules/importer-gesden/cli/import-gesden.py --sql-file /path/to/gesden.sql.gz --dry-run

# Full import from a gzipped SQL export (creates and drops temporary staging DB automatically)
python3 /opt/cliden/webapp/modules/importer-gesden/cli/import-gesden.py --sql-file /path/to/gesden.sql.gz

# Direct import from an existing local MariaDB database
python3 /opt/cliden/webapp/modules/importer-gesden/cli/import-gesden.py --source-db gesden_stage
```

Once migration is complete, `importer-gesden` may be uninstalled cleanly without affecting imported clinic records.
