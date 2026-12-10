# `experimental-gesden` — Experimental Gesden Workbench (Incubator)

> **Stability**: `experimental` (intended for staging/testing clinics and gradual feature graduation).

This module is the Strategy A incubation workspace for porting advanced workflows from legacy Gesden G5 onto CliDen's native `app_*` schema without bloating CliDen core or introducing `legacy_*` coupling.

## Strict Incubation Rules

1. **Zero `legacy_*` Queries**: Every experimental screen MUST read and write strictly native `app_*` tables (plus temporary module-scoped `app_exp_gesden_*` tables when needed). If an additional Gesden field is required, extend `importer-gesden` to import it cleanly into native tables first.
2. **3-Way Graduation Path**: When a workstream reaches stability and passes verification, move it out of `experimental-gesden` into its permanent home:
   - **CliDen Core (`nipegun/cliden`)**: universal dental workflows (orthodontics, implants, multi-phase treatments, clinical documents, reception tools).
   - **Country Module (`country-es-ES`, etc.)**: country-specific tax, legal, or insurer rules.
   - **Feature Module (`feature-*` in `nipegun/cliden-modules`)**: optional specialized modules (commissions, prepaid vouchers/bonos, campaigns, advanced warehouse/inventory).

## Installation

```bash
php /opt/cliden/webapp/deploy/cli/cliden-ctl.php module:install experimental-gesden
```

Or enable from **System -> Modules** (`/admin/dashboard/system/modules/`).
