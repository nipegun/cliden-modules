# CliDen Modules (`cliden-modules`)

Official pluggable module repository for [CliDen](https://github.com/nipegun/cliden).

CliDen core stays lightweight, clinic-agnostic, and country-agnostic. Modules in this repository extend CliDen with localized languages, national tax/privacy compliance, third-party clinic backup importers, and experimental incubation features.

Modules are downloaded directly from this repository using **`git clone --depth=1 --filter=blob:none --sparse`** and **`git sparse-checkout`** (no compressed archives).

## Available Modules

| Module ID | Type | Stability | Description |
| --- | --- | --- | --- |
| [`country-es-ES`](country-es-ES/) | `country` | `stable` | Spanish (`es-ES`) language pack, 52 provinces, NIF/NIE/CIF validation, Modelo 347, VeriFactu (RD 1007/2023), and RGPD/LOPDGDD overview. |
| [`country-es-AR`](country-es-AR/) | `country` | `stable` | Argentine Spanish (`es-AR`) language pack, 24 jurisdictions, DNI/CUIT/CUIL validation, Libro IVA Ventas (ARCA/AFIP), Obras Sociales/Prepagas, and Ley 25.326 overview. |
| [`importer-gesden`](importer-gesden/) | `importer` | `stable` | Gesden G5 backup importer (Web Admin UI + Python CLI) translating Gesden data directly into CliDen's native `app_*` tables without legacy coupling. |
| [`experimental-gesden`](experimental-gesden/) | `experimental` | `experimental` | Incubation workbench for porting advanced Gesden G5 workflows onto native `app_*` tables before graduating them to Core, Country packs, or `feature-*` modules. |

## Installing Modules

### During Initial CliDen Installation

The Debian and Alpine installers automatically prompt for the desired country module after installing the base system, or accept `--country <module-id>` non-interactively.

### From an Existing CliDen Server (CLI)

```bash
php /opt/cliden/webapp/deploy/cli/cliden-ctl.php module:install country-es-ES
php /opt/cliden/webapp/deploy/cli/cliden-ctl.php module:install importer-gesden
php /opt/cliden/webapp/deploy/cli/cliden-ctl.php module:install experimental-gesden
```

### From an Offline or Local Mirror

```bash
php /opt/cliden/webapp/deploy/cli/cliden-ctl.php module:install country-es-ES --source=/path/to/cliden-modules
```

### From the Web Admin Interface

Log in as an administrator and open **System -> Modules** (`/admin/dashboard/system/modules/`).
