<?php

declare(strict_types=1);

namespace CliDenModules\ImporterGesden;

use CliDen\Core\{AuditLogger, ModuleInterface};
use CliDen\Support\{Actor, DomainError};
use PDO;

final class GesdenImporterModule implements ModuleInterface {
  public function mId(): string {
    return 'importer-gesden';
  }

  public function mMenuItems(): array {
    return [
      ['section' => 'system', 'label_key' => 'gesden_menu_importer', 'path' => '', 'admin_only' => true],
    ];
  }

  public function mValidateTaxId(string $pValue): ?bool {
    return null;
  }

  public function mHandleRoute(
    PDO $pDb,
    Actor $pActor,
    string $pSubPath,
    string $pMethod,
    array $pQuery,
    array $pInput,
    array $pFiles,
    string $pBase,
    string $pModuleDir
  ): ?array {
    if ($pSubPath !== '' && $pSubPath !== 'index/') {
      return null;
    }
    if (!$pActor->mIsAdmin()) {
      throw new DomainError('forbidden', [], 403);
    }

    $vErrorKey = null;
    $vErrorDetail = null;
    $vFlash = isset($pQuery['done']) ? (string)$pQuery['done'] : null;

    if ($pMethod === 'POST') {
      $vOp = (string)($pInput['op'] ?? '');
      $vDryRun = !empty($pInput['dry_run']);
      $vEngine = new GesdenEtlEngine($pDb);
      $vTempFile = null;

      try {
        if ($vOp === 'upload') {
          $dFile = $pFiles['backup_file'] ?? null;
          if (!is_array($dFile) || (int)($dFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new DomainError('gesden_err_upload', [], 422);
          }
          $vOrigName = basename((string)($dFile['name'] ?? ''));
          $vLower = strtolower($vOrigName);
          if (!str_ends_with($vLower, '.sql') && !str_ends_with($vLower, '.sql.gz')) {
            throw new DomainError('gesden_err_upload', [], 422);
          }
          $vExt = str_ends_with($vLower, '.sql.gz') ? '.sql.gz' : '.sql';
          $vTempFile = sys_get_temp_dir() . '/cliden-gesden-up-' . bin2hex(random_bytes(6)) . $vExt;
          if (!move_uploaded_file((string)$dFile['tmp_name'], $vTempFile)) {
            throw new DomainError('gesden_err_upload', [], 500);
          }
          $dRes = $vEngine->mRunFromSqlFile($vTempFile, $pActor->vUsername, $vDryRun);
          (new AuditLogger($pDb))->mLog($pActor, 'gesden.import', 'importer-gesden', (string)$dRes['run_id'], [
            'mode' => 'upload',
            'dry_run' => $vDryRun,
            'summary' => $dRes['summary'],
          ]);
          return ['redirect' => $pBase . '/modules/importer-gesden/?done=' . ($vDryRun ? 'dry' : 'live')];
        }

        if ($vOp === 'server') {
          $vMode = (string)($pInput['source_mode'] ?? 'mariadb_db');
          $vVal = trim((string)($pInput['source_value'] ?? ''));
          if ($vVal === '') {
            throw new DomainError('gesden_err_invalid_source', [], 422);
          }
          if ($vMode === 'sql_path') {
            $dRes = $vEngine->mRunFromSqlFile($vVal, $pActor->vUsername, $vDryRun);
          } else {
            $dRes = $vEngine->mRunFromDatabase($vVal, $pActor->vUsername, $vDryRun, 'mariadb_db', $vVal);
          }
          (new AuditLogger($pDb))->mLog($pActor, 'gesden.import', 'importer-gesden', (string)$dRes['run_id'], [
            'mode' => $vMode,
            'dry_run' => $vDryRun,
            'summary' => $dRes['summary'],
          ]);
          return ['redirect' => $pBase . '/modules/importer-gesden/?done=' . ($vDryRun ? 'dry' : 'live')];
        }
      } catch (DomainError $vErr) {
        $vErrorKey = $vErr->vMessageKey;
      } catch (\Throwable $vFatal) {
        $vErrorKey = 'unexpected_error';
        $vErrorDetail = $vFatal->getMessage();
      } finally {
        if ($vTempFile !== null && is_file($vTempFile)) {
          @unlink($vTempFile);
        }
      }
    }

    try {
      $ldRuns = $pDb->query('SELECT * FROM app_gesden_import_runs ORDER BY id DESC LIMIT 25')->fetchAll(PDO::FETCH_ASSOC);
      $dStats = [
        'patients' => (int)$pDb->query('SELECT COUNT(*) FROM app_patients')->fetchColumn(),
        'entries' => (int)$pDb->query('SELECT COUNT(*) FROM app_clinical_entries')->fetchColumn(),
        'budgets' => (int)$pDb->query('SELECT COUNT(*) FROM app_budgets')->fetchColumn(),
        'payments' => (int)$pDb->query('SELECT COUNT(*) FROM app_payments')->fetchColumn(),
        'documents' => (int)$pDb->query('SELECT COUNT(*) FROM app_documents')->fetchColumn(),
        'appointments' => (int)$pDb->query('SELECT COUNT(*) FROM app_appointments')->fetchColumn(),
      ];

      return [
        'absolute_template' => $pModuleDir . '/views/importer.php',
        'title' => 'gesden_title',
        'trail' => ['menu_system', 'gesden_menu_importer'],
        'data' => [
          'runs' => $ldRuns,
          'stats' => $dStats,
          'flash' => $vFlash,
          'error_key' => $vErrorKey,
          'error_detail' => $vErrorDetail,
          'cli_path' => $pModuleDir . '/cli/import-gesden.py',
        ],
      ];
    } catch (\Throwable $vError) {
      throw $vError;
    } finally {
    }
  }
}
