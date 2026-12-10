# `country-es-ES` — España (es-ES)

Official Spain language and regulatory compliance module for CliDen.

## Included Features

- **Language (`es-ES`)**: Full Spanish UI dictionary (`locales/es-ES.json`) and automatic locale configuration (`EUR`, `Europe/Madrid`).
- **National Reference Data**: All 52 Spanish provinces and Spanish VAT/LIVA healthcare/general rates seeded into `app_reference_items`.
- **Identity & Tax Validation**: Enforces official Spanish NIF (DNI), NIE (`X`/`Y`/`Z`), and CIF validation rules on patient and payer forms.
- **Modelo 347**: Annual third-party operations summary grouped by tax ID with quarterly breakdowns (threshold configurable, default `3005.06 EUR`).
- **VeriFactu (RD 1007/2023)**: Hash-chain integrity dashboard and periodic verification log (`app_es_verifactu_checks`).
- **RGPD / LOPDGDD**: Clinic-wide patient privacy, clinical communication, and marketing consent overview.

## Installation

```bash
php /opt/cliden/webapp/deploy/cli/cliden-ctl.php module:install country-es-ES
```
