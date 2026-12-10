#!/usr/bin/env -S PYTHONDONTWRITEBYTECODE=1 python3
"""CliDen importer-gesden CLI: imports Gesden G5 backups into CliDen native tables."""

import argparse
import gzip
import os
import re
import secrets
import shutil
import subprocess
import sys


cDefaultWebappRoot = '/opt/cliden/webapp'


def fFindMariaDbBin():
  for vName in ('mariadb', 'mysql'):
    vPath = shutil.which(vName)
    if vPath:
      return vPath
  raise RuntimeError('Neither mariadb nor mysql client binary was found in PATH.')


def fDetectDbUser(pWebappRoot):
  vCfg = os.path.join(pWebappRoot, 'backend', 'config', 'database.local.php')
  if not os.path.isfile(vCfg):
    return 'cliden'
  try:
    with open(vCfg, 'r', encoding='utf-8') as vFh:
      vText = vFh.read()
    vMatch = re.search(r"'(?:username|user)'\s*=>\s*'([A-Za-z0-9_]+)'", vText)
    if vMatch:
      return vMatch.group(1)
  except Exception:
    pass
  finally:
    pass
  return 'cliden'


def fRunCmd(pArgs, pInputFile=None, pCapture=True):
  try:
    if pInputFile is not None:
      with open(pInputFile, 'rb') as vFh:
        vRes = subprocess.run(pArgs, stdin=vFh, capture_output=pCapture, text=False, check=False)
    else:
      vRes = subprocess.run(pArgs, capture_output=pCapture, text=True, check=False)
    return vRes
  except Exception as vError:
    raise RuntimeError(f'Command execution failed ({pArgs[0]}): {vError}') from vError
  finally:
    pass


def fLoadSqlIntoStagingDb(pMariaBin, pSqlFile, pStageDb, pAppDbUser):
  if not os.path.isfile(pSqlFile):
    raise FileNotFoundError(f'SQL backup file not found: {pSqlFile}')
  vCreate = fRunCmd([
    pMariaBin, '-e',
    f"CREATE DATABASE `{pStageDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; "
    f"GRANT SELECT ON `{pStageDb}`.* TO '{pAppDbUser}'@'localhost'; FLUSH PRIVILEGES;"
  ])
  if vCreate.returncode != 0:
    raise RuntimeError(f'Failed creating staging DB {pStageDb}: {vCreate.stderr.strip()}')

  vLower = pSqlFile.lower()
  try:
    if vLower.endswith('.gz'):
      with gzip.open(pSqlFile, 'rb') as vGzIn:
        vProc = subprocess.Popen(
          [pMariaBin, pStageDb],
          stdin=subprocess.PIPE,
          stdout=subprocess.PIPE,
          stderr=subprocess.PIPE
        )
        try:
          assert vProc.stdin is not None
          shutil.copyfileobj(vGzIn, vProc.stdin, length=1024 * 1024)
          vProc.stdin.flush()
          vProc.stdin.close()
          vErr = vProc.stderr.read() if vProc.stderr is not None else b''
          vProc.wait()
          if vProc.returncode != 0:
            raise RuntimeError(f'Failed loading gzipped SQL dump: {vErr.decode("utf-8", errors="replace").strip()}')
        finally:
          if vProc.poll() is None:
            vProc.kill()
    else:
      vRes = fRunCmd([pMariaBin, pStageDb], pInputFile=pSqlFile)
      if vRes.returncode != 0:
        vErrMsg = vRes.stderr.decode('utf-8', errors='replace').strip() if isinstance(vRes.stderr, bytes) else str(vRes.stderr)
        raise RuntimeError(f'Failed loading SQL dump: {vErrMsg}')
  except Exception:
    raise
  finally:
    pass


def fRunPhpEtl(pWebappRoot, pSourceDb, pAdminUser, pDryRun, pSourceMode, pSourceLabel):
  vPhpBin = shutil.which('php')
  if not vPhpBin:
    raise RuntimeError('php CLI binary not found in PATH.')

  vRunnerCode = (
    "require $argv[1] . '/backend/src/Support/Autoloader.php';\n"
    "CliDen\\Support\\Autoloader::mRegister($argv[1]);\n"
    "$dCfg = CliDen\\Support\\Database::mLoadConfig($argv[1]);\n"
    "$vDb = CliDen\\Support\\Database::mConnect($dCfg);\n"
    "$vMgr = new CliDen\\Core\\ModuleManager($vDb, $argv[1]);\n"
    "$vMgr->mBootEnabledModules();\n"
    "$vModSrc = $argv[1] . '/modules/importer-gesden/src';\n"
    "if (is_dir($vModSrc)) { CliDen\\Support\\Autoloader::mAddNamespace('CliDenModules\\\\ImporterGesden', $vModSrc); }\n"
    "$vEngine = new CliDenModules\\ImporterGesden\\GesdenEtlEngine($vDb);\n"
    "$dRes = $vEngine->mRunFromDatabase($argv[2], $argv[3], $argv[4] === '1', $argv[5], $argv[6]);\n"
    "echo json_encode($dRes, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;\n"
  )
  vArgs = [
    vPhpBin, '-r', vRunnerCode,
    pWebappRoot,
    pSourceDb,
    pAdminUser,
    '1' if pDryRun else '0',
    pSourceMode,
    pSourceLabel,
  ]
  vRes = fRunCmd(vArgs)
  if vRes.returncode != 0:
    raise RuntimeError(f'Gesden ETL failed:\n{vRes.stdout}\n{vRes.stderr}')
  return vRes.stdout


def fExplainBakGuidance(pBakFile):
  vDocker = shutil.which('docker')
  vSqlcmd = shutil.which('sqlcmd')
  lMsg = [
    f'Detected raw Microsoft SQL Server backup: {pBakFile}',
    'Direct .bak parsing requires Microsoft SQL Server to restore and export GELITE tables to SQL.',
  ]
  if vDocker:
    lMsg.append('Docker is installed. Restore the .bak inside mcr.microsoft.com/mssql/server, export the Gesden tables to a .sql.gz dump, and run:')
    lMsg.append(f'  python3 {sys.argv[0]} --sql-file /path/to/gesden-export.sql.gz')
  elif vSqlcmd:
    lMsg.append('sqlcmd is installed. Restore the .bak into your SQL Server instance, export the Gesden tables to .sql.gz, and re-run with --sql-file.')
  else:
    lMsg.append('Install Docker or restore the .bak on a SQL Server host, export the GELITE tables to a MariaDB-compatible .sql/.sql.gz dump, then run this CLI with --sql-file.')
  return '\n'.join(lMsg)


def fMain():
  vParser = argparse.ArgumentParser(description='Import a Gesden G5 backup into CliDen native tables.')
  vGroup = vParser.add_mutually_exclusive_group(required=True)
  vGroup.add_argument('--source-db', help='Existing local MariaDB database containing Gesden tables (legacy_* or GELITE names)')
  vGroup.add_argument('--sql-file', help='Path to a .sql or .sql.gz dump exported from Gesden')
  vGroup.add_argument('--bak-file', help='Path to a raw Microsoft SQL Server .bak backup')
  vParser.add_argument('--webapp-root', default=cDefaultWebappRoot, help='CliDen webapp root directory (default: /opt/cliden/webapp)')
  vParser.add_argument('--admin-user', default='cli-admin', help='Username recorded in import history')
  vParser.add_argument('--dry-run', action='store_true', help='Inspect source tables without writing into CliDen')
  vArgs = vParser.parse_args()

  vStageDb = None
  vMariaBin = None
  vAppDbUser = 'cliden'
  try:
    if vArgs.bak_file:
      if not os.path.isfile(vArgs.bak_file):
        raise FileNotFoundError(f'Backup file not found: {vArgs.bak_file}')
      print(fExplainBakGuidance(vArgs.bak_file))
      return 2

    if not os.path.isdir(vArgs.webapp_root):
      raise FileNotFoundError(f'CliDen webapp root not found: {vArgs.webapp_root}')

    vAppDbUser = fDetectDbUser(vArgs.webapp_root)

    if vArgs.sql_file:
      vMariaBin = fFindMariaDbBin()
      vStageDb = 'cliden_gesden_stage_' + secrets.token_hex(4)
      print(f'Loading {vArgs.sql_file} into temporary staging database {vStageDb}...', file=sys.stderr)
      fLoadSqlIntoStagingDb(vMariaBin, vArgs.sql_file, vStageDb, vAppDbUser)
      vOut = fRunPhpEtl(
        vArgs.webapp_root,
        vStageDb,
        vArgs.admin_user,
        vArgs.dry_run,
        'sql_file',
        os.path.basename(vArgs.sql_file)
      )
      print(vOut)
      return 0

    vOut = fRunPhpEtl(
      vArgs.webapp_root,
      vArgs.source_db,
      vArgs.admin_user,
      vArgs.dry_run,
      'mariadb_db',
      vArgs.source_db
    )
    print(vOut)
    return 0
  except Exception as vError:
    print(f'ERROR: {vError}', file=sys.stderr)
    return 1
  finally:
    if vStageDb and vMariaBin:
      try:
        subprocess.run(
          [vMariaBin, '-e', f"REVOKE ALL PRIVILEGES ON `{vStageDb}`.* FROM '{vAppDbUser}'@'localhost'; DROP DATABASE IF EXISTS `{vStageDb}`; FLUSH PRIVILEGES;"],
          check=False,
          capture_output=True
        )
      except Exception:
        pass


if __name__ == '__main__':
  sys.exit(fMain())
