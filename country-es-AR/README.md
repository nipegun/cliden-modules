# `country-es-AR` — Argentina (es-AR)

Official Argentina language and regulatory compliance module for CliDen.

## Included Features

- **Language (`es-AR`)**: Argentine Spanish UI dictionary (`locales/es-AR.json`) and automatic locale configuration (`ARS`, `America/Argentina/Buenos_Aires`).
- **National Reference Data**: All 24 Argentine jurisdictions (23 provinces + CABA) and Argentine IVA rates seeded into `app_reference_items`.
- **Identity & Tax Validation**: Enforces Argentine DNI (7–8 digits) and CUIT/CUIL Modulo-11 check-digit validation on patient and payer forms.
- **Libro IVA Ventas (ARCA / AFIP)**: Monthly sales register grouped by document type, subtotal, IVA, and total.
- **Obras Sociales y Prepagas**: Dedicated directory (`app_ar_obras_sociales`) for health insurance funds and RNOS codes.
- **Ley 25.326**: Patient personal data protection consent overview.

## Installation

```bash
php /opt/cliden/webapp/deploy/cli/cliden-ctl.php module:install country-es-AR
```
