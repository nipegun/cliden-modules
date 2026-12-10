<?php

declare(strict_types=1);

namespace CliDenModules\ImporterGesden;

use CliDen\Support\{Clock, DomainError};
use PDO;

final class GesdenEtlEngine {
  private const cChunkSize = 500;
  private const cReadBatch = 2000;

  /** @var array<int, string> */
  private const cRequiredMarkers = ['Pacientes', 'Centros', 'TColabos', 'TtosMed', 'Presu', 'DocAdmin'];

  /** @var array<string, array<string, int>> */
  private array $dMaps = [];

  public function __construct(private PDO $vDb) {}

  /** @return array<string, mixed> */
  public function mInspectSource(string $pSourceDb): array {
    $vDbName = $this->mSanitizeIdentifier($pSourceDb);
    $vPrefix = $this->mDetectPrefix($vDbName);
    if ($vPrefix === null) {
      throw new DomainError('gesden_err_no_tables', ['database' => $vDbName], 422);
    }

    $aEntities = [
      'centers' => 'Centros',
      'professionals' => 'TColabos',
      'tariffs' => 'Tarifas',
      'treatments' => 'Tratamientos',
      'payment_methods' => 'TForPago',
      'suppliers' => 'Proveeds',
      'laboratories' => 'TProte',
      'products' => 'TArticulo',
      'payers' => 'Clientes',
      'patients' => 'Pacientes',
      'patient_payers' => 'PacCli',
      'patient_alerts' => 'AlertPac',
      'clinical_entries' => 'TtosMed',
      'budgets' => 'Presu',
      'budget_lines' => 'PresuTto',
      'charges' => 'DeudaCli',
      'payments' => 'PagoCli',
      'payment_allocations' => 'DeudaPago',
      'documents' => 'DocAdmin',
      'document_lines' => 'LinAdmin',
      'recalls' => 'Recalls',
      'appointment_books' => 'TUsuAgd',
      'appointments' => 'DCitas',
      'lab_shipments' => 'ProteEnvios',
      'expenses' => 'Gastos',
      'prescriptions' => 'RecetasDet',
    ];

    $dCounts = [];
    foreach ($aEntities as $vKey => $vTbl) {
      $vFull = $vPrefix . $vTbl;
      if ($this->mTableExists($vDbName, $vFull)) {
        $dCounts[$vKey] = (int)$this->vDb->query("SELECT COUNT(*) FROM `{$vDbName}`.`{$vFull}`")->fetchColumn();
      } else {
        $dCounts[$vKey] = 0;
      }
    }

    return [
      'source_db' => $vDbName,
      'table_prefix' => $vPrefix,
      'counts' => $dCounts,
    ];
  }

  /** @return array<string, mixed> */
  public function mRunFromDatabase(
    string $pSourceDb,
    string $pInitiatedBy,
    bool $pDryRun = false,
    string $pSourceMode = 'mariadb_db',
    ?string $pSourceLabel = null
  ): array {
    $vDbName = $this->mSanitizeIdentifier($pSourceDb);
    $vLabel = $pSourceLabel ?? $vDbName;
    $vRunId = $this->mStartRun($pInitiatedBy, $pSourceMode, $vLabel, $pDryRun);

    try {
      $dInspection = $this->mInspectSource($vDbName);
      $vPrefix = (string)$dInspection['table_prefix'];

      if ($pDryRun) {
        $dCounts = $dInspection['counts'];
        $vSummary = $this->mFormatSummary($dCounts, true);
        $this->mFinishRun($vRunId, 'completed', $dCounts, $vSummary, null);
        return [
          'run_id' => $vRunId,
          'dry_run' => true,
          'status' => 'completed',
          'counts' => $dCounts,
          'summary' => $vSummary,
        ];
      }

      if (function_exists('set_time_limit')) {
        @set_time_limit(0);
      }
      @ini_set('memory_limit', '512M');

      $this->dMaps = [];
      $dImported = [];

      $dImported['centers'] = $this->mImportCenters($vDbName, $vPrefix);
      $dImported['professionals'] = $this->mImportProfessionals($vDbName, $vPrefix);
      $dImported['payment_methods'] = $this->mImportPaymentMethods($vDbName, $vPrefix);
      $dImported['tariffs'] = $this->mImportTariffs($vDbName, $vPrefix);
      $dImported['treatments'] = $this->mImportTreatments($vDbName, $vPrefix);
      $dImported['tariff_prices'] = $this->mImportTariffPrices($vDbName, $vPrefix);
      $dImported['suppliers'] = $this->mImportSuppliers($vDbName, $vPrefix);
      $dImported['laboratories'] = $this->mImportLaboratories($vDbName, $vPrefix);
      $dImported['products'] = $this->mImportProducts($vDbName, $vPrefix);
      $dImported['payers'] = $this->mImportPayers($vDbName, $vPrefix);
      $dImported['patients'] = $this->mImportPatients($vDbName, $vPrefix);
      $dImported['patient_payers'] = $this->mImportPatientPayers($vDbName, $vPrefix);
      $dImported['patient_alerts'] = $this->mImportPatientAlerts($vDbName, $vPrefix);
      $dImported['clinical_entries'] = $this->mImportClinicalEntries($vDbName, $vPrefix);
      $dImported['budgets'] = $this->mImportBudgets($vDbName, $vPrefix);
      $dImported['budget_lines'] = $this->mImportBudgetLines($vDbName, $vPrefix);
      $dImported['charges'] = $this->mImportCharges($vDbName, $vPrefix);
      $dImported['payments'] = $this->mImportPayments($vDbName, $vPrefix);
      $dImported['payment_allocations'] = $this->mImportPaymentAllocations($vDbName, $vPrefix);
      $dImported['documents'] = $this->mImportDocuments($vDbName, $vPrefix);
      $dImported['document_lines'] = $this->mImportDocumentLines($vDbName, $vPrefix);
      $dImported['recalls'] = $this->mImportRecalls($vDbName, $vPrefix);
      $dImported['appointment_books'] = $this->mImportAppointmentBooks($vDbName, $vPrefix);
      $dImported['appointments'] = $this->mImportAppointments($vDbName, $vPrefix);
      $dImported['lab_shipments'] = $this->mImportLabShipments($vDbName, $vPrefix);
      $dImported['expenses'] = $this->mImportExpenses($vDbName, $vPrefix);
      $dImported['prescriptions'] = $this->mImportPrescriptions($vDbName, $vPrefix);

      $vSummary = $this->mFormatSummary($dImported, false);
      $this->mFinishRun($vRunId, 'completed', $dImported, $vSummary, null);

      return [
        'run_id' => $vRunId,
        'dry_run' => false,
        'status' => 'completed',
        'counts' => $dImported,
        'summary' => $vSummary,
      ];
    } catch (\Throwable $vError) {
      $this->mFinishRun($vRunId, 'failed', null, null, $vError->getMessage());
      throw $vError;
    } finally {
      $this->dMaps = [];
    }
  }

  /** @return array<string, mixed> */
  public function mRunFromSqlFile(string $pFilePath, string $pInitiatedBy, bool $pDryRun = false): array {
    if (!is_file($pFilePath) || !is_readable($pFilePath)) {
      throw new DomainError('gesden_err_invalid_source', ['file' => basename($pFilePath)], 422);
    }
    $vLower = strtolower($pFilePath);
    if (!str_ends_with($vLower, '.sql') && !str_ends_with($vLower, '.sql.gz')) {
      throw new DomainError('gesden_err_upload', [], 422);
    }

    $vStageDb = 'cliden_gesden_stage_' . bin2hex(random_bytes(4));
    $vCreatedStageDb = false;
    $aTempTables = [];
    $vOrigDb = (string)$this->vDb->query('SELECT DATABASE()')->fetchColumn();

    try {
      try {
        $this->vDb->exec("CREATE DATABASE `{$vStageDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $vCreatedStageDb = true;
      } catch (\Throwable $vPermErr) {
        $vCreatedStageDb = false;
      }

      if ($vCreatedStageDb) {
        $this->vDb->exec("USE `{$vStageDb}`");
        $this->mExecuteSqlStream($pFilePath, false, $aTempTables);
        $this->vDb->exec("USE `{$vOrigDb}`");
        return $this->mRunFromDatabase($vStageDb, $pInitiatedBy, $pDryRun, 'sql_file', basename($pFilePath));
      }

      // Least-privilege fallback: load non-app_* staging tables into current DB and drop them in finally.
      $this->mExecuteSqlStream($pFilePath, true, $aTempTables);
      return $this->mRunFromDatabase($vOrigDb, $pInitiatedBy, $pDryRun, 'sql_file', basename($pFilePath));
    } catch (\Throwable $vError) {
      throw $vError;
    } finally {
      try {
        if ($vOrigDb !== '') {
          $this->vDb->exec("USE `{$vOrigDb}`");
        }
        if ($vCreatedStageDb) {
          $this->vDb->exec("DROP DATABASE IF EXISTS `{$vStageDb}`");
        } elseif (!empty($aTempTables)) {
          $this->vDb->exec('SET FOREIGN_KEY_CHECKS = 0');
          foreach ($aTempTables as $vTbl) {
            if (!str_starts_with(strtolower($vTbl), 'app_')) {
              $this->vDb->exec("DROP TABLE IF EXISTS `{$vTbl}`");
            }
          }
          $this->vDb->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
      } catch (\Throwable $vCleanupErr) {
      }
    }
  }

  /** @param array<int, string> $pCreatedTables */
  private function mExecuteSqlStream(string $pFilePath, bool $pProtectAppTables, array &$pCreatedTables): void {
    $vIsGz = str_ends_with(strtolower($pFilePath), '.gz');
    $vHandle = $vIsGz ? @gzopen($pFilePath, 'rb') : @fopen($pFilePath, 'rb');
    if (!$vHandle) {
      throw new DomainError('gesden_err_invalid_source', [], 422);
    }

    $vBuf = '';
    $vInSingle = false;
    $vInDouble = false;
    $vEscaped = false;
    try {
      $this->vDb->exec('SET FOREIGN_KEY_CHECKS = 0');
      while (!($vIsGz ? gzeof($vHandle) : feof($vHandle))) {
        $vLine = $vIsGz ? gzgets($vHandle, 65536) : fgets($vHandle, 65536);
        if ($vLine === false) {
          break;
        }
        $vTrim = ltrim($vLine);
        if ($vBuf === '' && ($vTrim === '' || str_starts_with($vTrim, '--') || str_starts_with($vTrim, '#'))) {
          continue;
        }
        if ($vBuf === '' && preg_match('/^\/\*!.*\*\/;\s*$/', $vTrim)) {
          continue;
        }

        $vLen = strlen($vLine);
        for ($vI = 0; $vI < $vLen; $vI++) {
          $vCh = $vLine[$vI];
          $vBuf .= $vCh;
          if ($vEscaped) {
            $vEscaped = false;
            continue;
          }
          if ($vCh === '\\' && ($vInSingle || $vInDouble)) {
            $vEscaped = true;
            continue;
          }
          if ($vCh === "'" && !$vInDouble) {
            $vInSingle = !$vInSingle;
            continue;
          }
          if ($vCh === '"' && !$vInSingle) {
            $vInDouble = !$vInDouble;
            continue;
          }
          if ($vCh === ';' && !$vInSingle && !$vInDouble) {
            $vSql = trim($vBuf);
            $vBuf = '';
            if ($vSql === '' || $vSql === ';') {
              continue;
            }
            if ($pProtectAppTables) {
              if (preg_match('/^\s*(DROP\s+DATABASE|CREATE\s+DATABASE|USE\s+|LOCK\s+TABLES|UNLOCK\s+TABLES)/i', $vSql)) {
                continue;
              }
              if (preg_match('/\bapp_[a-z0-9_]+\b/i', $vSql)) {
                continue;
              }
              if (preg_match('/^\s*CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_]+)`?/i', $vSql, $lMatch)) {
                $vTbl = $lMatch[1];
                if (str_starts_with(strtolower($vTbl), 'app_')) {
                  continue;
                }
                $pCreatedTables[] = $vTbl;
              }
            } else {
              if (preg_match('/^\s*(DROP\s+DATABASE|CREATE\s+DATABASE|USE\s+)/i', $vSql)) {
                continue;
              }
            }
            $this->vDb->exec($vSql);
          }
        }
      }
      $this->vDb->exec('SET FOREIGN_KEY_CHECKS = 1');
    } catch (\Throwable $vError) {
      try {
        $this->vDb->exec('SET FOREIGN_KEY_CHECKS = 1');
      } catch (\Throwable $vIgnored) {
      }
      throw $vError;
    } finally {
      if ($vIsGz) {
        @gzclose($vHandle);
      } else {
        @fclose($vHandle);
      }
    }
  }

  private function mImportCenters(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('center');
    if (!$this->mTableExists($pDb, $pPref . 'Centros')) {
      $this->dMaps['center'] = $dMap;
      return 0;
    }

    // Find which Gesden center holds the most patients so it becomes primary center #1.
    $vPrimarySrcCenter = 0;
    if ($this->mTableExists($pDb, $pPref . 'Pacientes')) {
      $vTop = $this->vDb->query(
        "SELECT IdCentro FROM `{$pDb}`.`{$pPref}Pacientes` WHERE IdCentro > 0 GROUP BY IdCentro ORDER BY COUNT(*) DESC LIMIT 1"
      )->fetchColumn();
      if ($vTop !== false) {
        $vPrimarySrcCenter = (int)$vTop;
      }
    }

    $ldRows = $this->vDb->query(
      "SELECT IdCentro, CodCentro, Descripcio, CIF, Direccion, CP, Tel1, Email FROM `{$pDb}`.`{$pPref}Centros` WHERE IdCentro > 0 ORDER BY IdCentro ASC"
    )->fetchAll(PDO::FETCH_ASSOC);

    $vNow = Clock::mNowUtc();
    $vCount = 0;
    $vDefaultSeedUnused = ((int)$this->vDb->query(
      "SELECT COUNT(*) FROM app_centers WHERE id = 1 AND code = 'MAIN' AND name = 'Main Clinic' AND tax_id IS NULL"
    )->fetchColumn()) === 1;

    // Sort primary center first so it maps cleanly onto center id=1 on fresh installs.
    usort($ldRows, static function (array $pA, array $pB) use ($vPrimarySrcCenter): int {
      $vA = (int)$pA['IdCentro'] === $vPrimarySrcCenter ? 0 : 1;
      $vB = (int)$pB['IdCentro'] === $vPrimarySrcCenter ? 0 : 1;
      return $vA <=> $vB ?: ((int)$pA['IdCentro'] <=> (int)$pB['IdCentro']);
    });

    $dNewPairs = [];
    foreach ($ldRows as $dRow) {
      $vSrc = (string)$dRow['IdCentro'];
      if (isset($dMap[$vSrc])) {
        continue;
      }
      $vCode = $this->mTrunc((string)($dRow['CodCentro'] ?? ''), 32) ?: ('CTR-' . $vSrc);
      $vName = $this->mTrunc((string)($dRow['Descripcio'] ?? ''), 160) ?: ('Clinic ' . $vSrc);
      $vTax = $this->mTrunc((string)($dRow['CIF'] ?? ''), 40);
      $vAddr = $this->mTrunc((string)($dRow['Direccion'] ?? ''), 255);
      $vCp = $this->mTrunc((string)($dRow['CP'] ?? ''), 20);
      $vPhone = $this->mTrunc((string)($dRow['Tel1'] ?? ''), 40);
      $vEmail = $this->mTrunc((string)($dRow['Email'] ?? ''), 160);

      if ($vDefaultSeedUnused) {
        $vStmt = $this->vDb->prepare(
          'UPDATE app_centers SET code = ?, name = ?, tax_id = ?, address = ?, postal_code = ?, phone = ?, email = ?, updated_utc = ? WHERE id = 1'
        );
        $vStmt->execute([$vCode, $vName, $vTax, $vAddr, $vCp, $vPhone, $vEmail, $vNow]);
        $this->vDb->prepare(
          "INSERT INTO app_settings (setting_key, setting_value, updated_utc) VALUES ('clinic.name', ?, ?) "
          . 'ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_utc = VALUES(updated_utc)'
        )->execute([$vName, $vNow]);
        $vTargetId = 1;
        $vDefaultSeedUnused = false;
      } else {
        $vUniqueCode = $this->mEnsureUniqueCode('app_centers', 'code', $vCode, $vSrc, 32);
        $vStmt = $this->vDb->prepare(
          'INSERT INTO app_centers (code, name, tax_id, address, postal_code, phone, email, active, created_utc, updated_utc) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, ?)'
        );
        $vStmt->execute([$vUniqueCode, $vName, $vTax, $vAddr, $vCp, $vPhone, $vEmail, $vNow, $vNow]);
        $vTargetId = (int)$this->vDb->lastInsertId();
      }
      $dMap[$vSrc] = $vTargetId;
      $dNewPairs[$vSrc] = $vTargetId;
      $vCount++;
    }

    $this->mSaveIdMap('center', $dNewPairs, $vNow);
    $this->dMaps['center'] = $dMap;
    return $vCount;
  }

  private function mImportProfessionals(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('professional');
    if (!$this->mTableExists($pDb, $pPref . 'TColabos')) {
      $this->dMaps['professional'] = $dMap;
      return 0;
    }

    $ldRows = $this->vDb->query(
      "SELECT IdCol, Codigo, Alias, Nombre, Apellidos, NumColeg, EMail, TelMovil, Tel1, Activo FROM `{$pDb}`.`{$pPref}TColabos` ORDER BY IdCol ASC"
    )->fetchAll(PDO::FETCH_ASSOC);

    $vNow = Clock::mNowUtc();
    $vCount = 0;
    $dNewPairs = [];
    $vStmt = $this->vDb->prepare(
      'INSERT INTO app_professionals (center_id, code, first_name, last_name, alias, license_number, email, phone, active, created_utc, updated_utc) '
      . 'VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );

    foreach ($ldRows as $dRow) {
      $vSrc = (string)$dRow['IdCol'];
      if (isset($dMap[$vSrc])) {
        continue;
      }
      $vFirst = $this->mTrunc((string)($dRow['Nombre'] ?? ''), 120) ?: ($this->mTrunc((string)($dRow['Alias'] ?? ''), 120) ?: 'Professional');
      $vLast = $this->mTrunc((string)($dRow['Apellidos'] ?? ''), 160) ?: ('#' . $vSrc);
      $vAlias = $this->mTrunc((string)($dRow['Alias'] ?? ''), 80) ?: $this->mTrunc($vFirst . ' ' . $vLast, 80);
      $vPhone = $this->mTrunc((string)($dRow['TelMovil'] ?? ''), 40) ?: $this->mTrunc((string)($dRow['Tel1'] ?? ''), 40);
      $vActive = in_array(strtoupper(trim((string)($dRow['Activo'] ?? 'S'))), ['S', '1', 'Y', 'T'], true) ? 1 : 0;

      $vStmt->execute([
        $this->mTrunc((string)($dRow['Codigo'] ?? ''), 32),
        $vFirst,
        $vLast,
        $vAlias,
        $this->mTrunc((string)($dRow['NumColeg'] ?? ''), 64),
        $this->mTrunc((string)($dRow['EMail'] ?? ''), 160),
        $vPhone,
        $vActive,
        $vNow,
        $vNow,
      ]);
      $vTargetId = (int)$this->vDb->lastInsertId();
      $dMap[$vSrc] = $vTargetId;
      $dNewPairs[$vSrc] = $vTargetId;
      $vCount++;
    }

    $this->mSaveIdMap('professional', $dNewPairs, $vNow);
    $this->dMaps['professional'] = $dMap;
    return $vCount;
  }

  private function mImportPaymentMethods(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('payment_method');
    if (!$this->mTableExists($pDb, $pPref . 'TForPago')) {
      $this->dMaps['payment_method'] = $dMap;
      return 0;
    }

    $ldRows = $this->vDb->query(
      "SELECT IdForPago, Descripcio, Inactivo FROM `{$pDb}`.`{$pPref}TForPago` ORDER BY IdForPago ASC"
    )->fetchAll(PDO::FETCH_ASSOC);

    $vNow = Clock::mNowUtc();
    $vCount = 0;
    $dNewPairs = [];
    $vStmt = $this->vDb->prepare('INSERT INTO app_payment_methods (code, name, active) VALUES (?, ?, ?)');

    foreach ($ldRows as $dRow) {
      $vSrc = (string)$dRow['IdForPago'];
      if (isset($dMap[$vSrc])) {
        continue;
      }
      $vName = $this->mTrunc((string)($dRow['Descripcio'] ?? ''), 120) ?: ('Payment Method ' . $vSrc);
      $vActive = empty($dRow['Inactivo']) ? 1 : 0;
      $vCode = $this->mEnsureUniqueCode('app_payment_methods', 'code', 'FP-' . $vSrc, $vSrc, 32);
      $vStmt->execute([$vCode, $vName, $vActive]);
      $vTargetId = (int)$this->vDb->lastInsertId();
      $dMap[$vSrc] = $vTargetId;
      $dNewPairs[$vSrc] = $vTargetId;
      $vCount++;
    }

    $this->mSaveIdMap('payment_method', $dNewPairs, $vNow);
    $this->dMaps['payment_method'] = $dMap;
    return $vCount;
  }

  private function mImportTariffs(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('tariff');
    if (!$this->mTableExists($pDb, $pPref . 'Tarifas')) {
      $this->dMaps['tariff'] = $dMap;
      return 0;
    }

    $ldRows = $this->vDb->query(
      "SELECT IdTarifa, Codigo, Descripcion, IdCli, Inactivo FROM `{$pDb}`.`{$pPref}Tarifas` ORDER BY IdTarifa ASC"
    )->fetchAll(PDO::FETCH_ASSOC);

    $vNow = Clock::mNowUtc();
    $vCount = 0;
    $dNewPairs = [];
    $vStmt = $this->vDb->prepare(
      'INSERT INTO app_tariffs (center_id, code, name, is_insurer, active, created_utc, updated_utc) VALUES (1, ?, ?, ?, ?, ?, ?)'
    );

    foreach ($ldRows as $dRow) {
      $vSrc = (string)$dRow['IdTarifa'];
      if (isset($dMap[$vSrc])) {
        continue;
      }
      $vRawCode = $this->mTrunc((string)($dRow['Codigo'] ?? ''), 32) ?: ('TAR-' . $vSrc);
      $vCode = $this->mEnsureUniqueCode('app_tariffs', 'code', $vRawCode, $vSrc, 32);
      $vName = $this->mTrunc((string)($dRow['Descripcion'] ?? ''), 160) ?: ('Tariff ' . $vSrc);
      $vIsIns = ((int)($dRow['IdCli'] ?? 0)) > 0 ? 1 : 0;
      $vActive = empty($dRow['Inactivo']) ? 1 : 0;

      $vStmt->execute([$vCode, $vName, $vIsIns, $vActive, $vNow, $vNow]);
      $vTargetId = (int)$this->vDb->lastInsertId();
      $dMap[$vSrc] = $vTargetId;
      $dNewPairs[$vSrc] = $vTargetId;
      $vCount++;
    }

    $this->mSaveIdMap('tariff', $dNewPairs, $vNow);
    $this->dMaps['tariff'] = $dMap;
    return $vCount;
  }

  private function mImportTreatments(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('treatment');
    if (!$this->mTableExists($pDb, $pPref . 'Tratamientos')) {
      $this->dMaps['treatment'] = $dMap;
      return 0;
    }

    $ldRows = $this->vDb->query(
      "SELECT IdTratamiento, Codigo, DescripMed, PrecioReferencia, Duracion, Inactivo FROM `{$pDb}`.`{$pPref}Tratamientos` ORDER BY IdTratamiento ASC"
    )->fetchAll(PDO::FETCH_ASSOC);

    $vNow = Clock::mNowUtc();
    $vCount = 0;
    $dNewPairs = [];
    $vStmt = $this->vDb->prepare(
      'INSERT INTO app_treatments (code, name, default_price, tax_rate, duration_minutes, active, created_utc, updated_utc) VALUES (?, ?, ?, 0.00, ?, ?, ?, ?)'
    );

    foreach ($ldRows as $dRow) {
      $vSrc = (string)$dRow['IdTratamiento'];
      if (isset($dMap[$vSrc])) {
        continue;
      }
      $vRawCode = $this->mTrunc((string)($dRow['Codigo'] ?? ''), 40) ?: ('TRT-' . $vSrc);
      $vCode = $this->mEnsureUniqueCode('app_treatments', 'code', $vRawCode, $vSrc, 40);
      $vName = $this->mTrunc((string)($dRow['DescripMed'] ?? ''), 200) ?: ('Treatment ' . $vSrc);
      $vPrice = $this->mMoney($dRow['PrecioReferencia'] ?? 0);
      $vDur = max(5, min(600, (int)($dRow['Duracion'] ?? 30)));
      $vActive = empty($dRow['Inactivo']) ? 1 : 0;

      $vStmt->execute([$vCode, $vName, $vPrice, $vDur, $vActive, $vNow, $vNow]);
      $vTargetId = (int)$this->vDb->lastInsertId();
      $dMap[$vSrc] = $vTargetId;
      $dNewPairs[$vSrc] = $vTargetId;
      $vCount++;
    }

    $this->mSaveIdMap('treatment', $dNewPairs, $vNow);
    $this->dMaps['treatment'] = $dMap;
    return $vCount;
  }

  private function mImportTariffPrices(string $pDb, string $pPref): int {
    if (!$this->mTableExists($pDb, $pPref . 'Tratamientos_Tarifas') || !$this->mTableExists($pDb, $pPref . 'Tratamientos_Tarifas_Precios')) {
      return 0;
    }

    $dTarMap = $this->dMaps['tariff'] ?? [];
    $dTrtMap = $this->dMaps['treatment'] ?? [];
    $ldRows = $this->vDb->query(
      "SELECT tt.IdTarifa, tt.IdTratamiento, COALESCE(p.PrecioPrivado, 0) AS price "
      . "FROM `{$pDb}`.`{$pPref}Tratamientos_Tarifas` tt "
      . "JOIN `{$pDb}`.`{$pPref}Tratamientos_Tarifas_Precios` p ON p.IdTratamientoTarifa = tt.IdTratamientoTarifa "
      . 'WHERE p.Inactivo IS NULL ORDER BY p.IdTratamientoTarifaPrecio ASC'
    )->fetchAll(PDO::FETCH_ASSOC);

    $vNow = Clock::mNowUtc();
    $vCount = 0;
    $vStmt = $this->vDb->prepare(
      'INSERT INTO app_tariff_prices (tariff_id, treatment_id, price, updated_utc) VALUES (?, ?, ?, ?) '
      . 'ON DUPLICATE KEY UPDATE price = VALUES(price), updated_utc = VALUES(updated_utc)'
    );

    foreach ($ldRows as $dRow) {
      $vTarId = $dTarMap[(string)$dRow['IdTarifa']] ?? null;
      $vTrtId = $dTrtMap[(string)$dRow['IdTratamiento']] ?? null;
      if ($vTarId === null || $vTrtId === null) {
        continue;
      }
      $vStmt->execute([$vTarId, $vTrtId, $this->mMoney($dRow['price']), $vNow]);
      $vCount++;
    }
    return $vCount;
  }

  private function mImportSuppliers(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('supplier');
    if (!$this->mTableExists($pDb, $pPref . 'Proveeds')) {
      $this->dMaps['supplier'] = $dMap;
      return 0;
    }
    $ldRows = $this->vDb->query(
      "SELECT IdProveed, Descripcio, NIF, Tel1, TelMovil, Email, Direccion, Activo FROM `{$pDb}`.`{$pPref}Proveeds` ORDER BY IdProveed ASC"
    )->fetchAll(PDO::FETCH_ASSOC);

    $vNow = Clock::mNowUtc();
    $vCount = 0;
    $dNewPairs = [];
    $vStmt = $this->vDb->prepare(
      'INSERT INTO app_suppliers (center_id, name, tax_id, phone, email, address, active, created_utc, updated_utc) VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($ldRows as $dRow) {
      $vSrc = (string)$dRow['IdProveed'];
      if (isset($dMap[$vSrc])) {
        continue;
      }
      $vName = $this->mTrunc((string)($dRow['Descripcio'] ?? ''), 200) ?: ('Supplier ' . $vSrc);
      $vPhone = $this->mTrunc((string)($dRow['TelMovil'] ?? ''), 40) ?: $this->mTrunc((string)($dRow['Tel1'] ?? ''), 40);
      $vActive = strtoupper(trim((string)($dRow['Activo'] ?? 'S'))) !== 'N' ? 1 : 0;
      $vStmt->execute([
        $vName,
        $this->mTrunc((string)($dRow['NIF'] ?? ''), 40),
        $vPhone,
        $this->mTrunc((string)($dRow['Email'] ?? ''), 160),
        $this->mTrunc((string)($dRow['Direccion'] ?? ''), 255),
        $vActive,
        $vNow,
        $vNow,
      ]);
      $vTargetId = (int)$this->vDb->lastInsertId();
      $dMap[$vSrc] = $vTargetId;
      $dNewPairs[$vSrc] = $vTargetId;
      $vCount++;
    }
    $this->mSaveIdMap('supplier', $dNewPairs, $vNow);
    $this->dMaps['supplier'] = $dMap;
    return $vCount;
  }

  private function mImportLaboratories(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('laboratory');
    if (!$this->mTableExists($pDb, $pPref . 'TProte')) {
      $this->dMaps['laboratory'] = $dMap;
      return 0;
    }
    $ldRows = $this->vDb->query(
      "SELECT IdProte, Laboratori, NIF, Tel1, TelMovil, Email, FechaBaja FROM `{$pDb}`.`{$pPref}TProte` ORDER BY IdProte ASC"
    )->fetchAll(PDO::FETCH_ASSOC);

    $vNow = Clock::mNowUtc();
    $vCount = 0;
    $dNewPairs = [];
    $vStmt = $this->vDb->prepare(
      'INSERT INTO app_laboratories (center_id, name, tax_id, phone, email, active, created_utc, updated_utc) VALUES (1, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($ldRows as $dRow) {
      $vSrc = (string)$dRow['IdProte'];
      if (isset($dMap[$vSrc])) {
        continue;
      }
      $vName = $this->mTrunc((string)($dRow['Laboratori'] ?? ''), 200) ?: ('Laboratory ' . $vSrc);
      $vPhone = $this->mTrunc((string)($dRow['TelMovil'] ?? ''), 40) ?: $this->mTrunc((string)($dRow['Tel1'] ?? ''), 40);
      $vActive = empty($dRow['FechaBaja']) ? 1 : 0;
      $vStmt->execute([
        $vName,
        $this->mTrunc((string)($dRow['NIF'] ?? ''), 40),
        $vPhone,
        $this->mTrunc((string)($dRow['Email'] ?? ''), 160),
        $vActive,
        $vNow,
        $vNow,
      ]);
      $vTargetId = (int)$this->vDb->lastInsertId();
      $dMap[$vSrc] = $vTargetId;
      $dNewPairs[$vSrc] = $vTargetId;
      $vCount++;
    }
    $this->mSaveIdMap('laboratory', $dNewPairs, $vNow);
    $this->dMaps['laboratory'] = $dMap;
    return $vCount;
  }

  private function mImportProducts(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('product');
    if (!$this->mTableExists($pDb, $pPref . 'TArticulo')) {
      $this->dMaps['product'] = $dMap;
      return 0;
    }
    $ldRows = $this->vDb->query(
      "SELECT IdArticulo, Codigo, Descripcio, Importe FROM `{$pDb}`.`{$pPref}TArticulo` ORDER BY IdArticulo ASC"
    )->fetchAll(PDO::FETCH_ASSOC);

    $vNow = Clock::mNowUtc();
    $vCount = 0;
    $dNewPairs = [];
    $vStmt = $this->vDb->prepare(
      'INSERT INTO app_products (center_id, code, name, stock_qty, min_stock, unit_cost, active, created_utc, updated_utc) VALUES (1, ?, ?, 0, 0, ?, 1, ?, ?)'
    );
    foreach ($ldRows as $dRow) {
      $vSrc = (string)$dRow['IdArticulo'];
      if (isset($dMap[$vSrc])) {
        continue;
      }
      $vCode = $this->mTrunc((string)($dRow['Codigo'] ?? ''), 40) ?: ('ART-' . $vSrc);
      $vName = $this->mTrunc((string)($dRow['Descripcio'] ?? ''), 200) ?: ('Article ' . $vSrc);
      $vStmt->execute([$vCode, $vName, $this->mMoney($dRow['Importe'] ?? 0), $vNow, $vNow]);
      $vTargetId = (int)$this->vDb->lastInsertId();
      $dMap[$vSrc] = $vTargetId;
      $dNewPairs[$vSrc] = $vTargetId;
      $vCount++;
    }
    $this->mSaveIdMap('product', $dNewPairs, $vNow);
    $this->dMaps['product'] = $dMap;
    return $vCount;
  }

  private function mImportPayers(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('payer');
    if (!$this->mTableExists($pDb, $pPref . 'Clientes')) {
      $this->dMaps['payer'] = $dMap;
      return 0;
    }

    $vNow = Clock::mNowUtc();
    $vCount = 0;
    $vLastPk = -2147483648;
    $aCols = ['center_id', 'legal_name', 'tax_id', 'is_company', 'address', 'postal_code', 'email', 'phone', 'active', 'created_utc', 'updated_utc'];

    $this->vDb->beginTransaction();
    try {
      while (true) {
        $vSt = $this->vDb->prepare(
          "SELECT IdCli, TipoCli, Nombre, Apellidos, RazonSocial, NIF, Direccion, CP, Email, TelMovil, Tel1, Inactivo, IdCentro "
          . "FROM `{$pDb}`.`{$pPref}Clientes` WHERE IdCli > ? ORDER BY IdCli ASC LIMIT " . self::cReadBatch
        );
        $vSt->execute([$vLastPk]);
        $ldRows = $vSt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($ldRows)) {
          break;
        }
        $lBatch = [];
        $aSrcIds = [];
        foreach ($ldRows as $dRow) {
          $vLastPk = (int)$dRow['IdCli'];
          $vSrc = (string)$vLastPk;
          if (isset($dMap[$vSrc])) {
            continue;
          }
          $vFull = trim((string)($dRow['RazonSocial'] ?? ''));
          if ($vFull === '') {
            $vFull = trim(((string)($dRow['Nombre'] ?? '')) . ' ' . ((string)($dRow['Apellidos'] ?? '')));
          }
          $vFull = $this->mTrunc($vFull, 200) ?: ('Payer #' . $vSrc);
          $vType = strtoupper(trim((string)($dRow['TipoCli'] ?? '')));
          $vIsCo = in_array($vType, ['M', 'E', 'S', 'C'], true) ? 1 : 0;
          $vPhone = $this->mTrunc((string)($dRow['TelMovil'] ?? ''), 40) ?: $this->mTrunc((string)($dRow['Tel1'] ?? ''), 40);
          $vActive = strtoupper(trim((string)($dRow['Inactivo'] ?? ''))) === 'S' ? 0 : 1;
          $vCenterId = $this->mCenterId($dRow['IdCentro'] ?? null);

          $lBatch[] = [
            $vCenterId, $vFull, $this->mTrunc((string)($dRow['NIF'] ?? ''), 40), $vIsCo,
            $this->mTrunc((string)($dRow['Direccion'] ?? ''), 255), $this->mTrunc((string)($dRow['CP'] ?? ''), 20),
            $this->mTrunc((string)($dRow['Email'] ?? ''), 160), $vPhone, $vActive, $vNow, $vNow,
          ];
          $aSrcIds[] = $vSrc;

          if (count($lBatch) >= self::cChunkSize) {
            $vCount += $this->mFlushMappedBatch('app_payers', $aCols, $lBatch, $aSrcIds, 'payer', $dMap, $vNow);
            $lBatch = [];
            $aSrcIds = [];
          }
        }
        if (!empty($lBatch)) {
          $vCount += $this->mFlushMappedBatch('app_payers', $aCols, $lBatch, $aSrcIds, 'payer', $dMap, $vNow);
        }
      }
      $this->vDb->commit();
    } catch (\Throwable $vError) {
      if ($this->vDb->inTransaction()) {
        $this->vDb->rollBack();
      }
      throw $vError;
    } finally {
    }

    $this->dMaps['payer'] = $dMap;
    return $vCount;
  }

  private function mImportPatients(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('patient');
    if (!$this->mTableExists($pDb, $pPref . 'Pacientes')) {
      $this->dMaps['patient'] = $dMap;
      return 0;
    }

    $dSeenRec = [];
    foreach ($this->vDb->query('SELECT center_id, record_number FROM app_patients')->fetchAll(PDO::FETCH_ASSOC) as $dEx) {
      $dSeenRec[$dEx['center_id'] . '|' . $dEx['record_number']] = true;
    }

    $dProfMap = $this->dMaps['professional'] ?? [];
    $vNow = Clock::mNowUtc();
    $vCount = 0;
    $vLastPk = -2147483648;
    $aCols = [
      'center_id', 'record_number', 'first_name', 'last_name', 'identity_document', 'birth_date', 'sex',
      'phone', 'phone_alt', 'mobile', 'email', 'address', 'postal_code',
      'consent_privacy', 'consent_clinical_comms', 'consent_marketing', 'professional_id',
      'notes', 'active', 'created_utc', 'updated_utc',
    ];

    $this->vDb->beginTransaction();
    try {
      while (true) {
        $vSt = $this->vDb->prepare(
          "SELECT IdPac, IdCentro, NumPac, Nombre, Apellidos, NIF, FecNacim, Sexo, Tel1, Tel2, TelMovil, Email, Direccion, CP, "
          . "AceptaLOPD, AceptaGDPR, AceptaEmail, AceptaSMS, AceptaWhatsApp, Mailing, AceptaInfo, IdCol, Notas, Inactivo, Exitus "
          . "FROM `{$pDb}`.`{$pPref}Pacientes` WHERE IdPac > ? ORDER BY IdPac ASC LIMIT " . self::cReadBatch
        );
        $vSt->execute([$vLastPk]);
        $ldRows = $vSt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($ldRows)) {
          break;
        }
        $lBatch = [];
        $aSrcIds = [];
        foreach ($ldRows as $dRow) {
          $vLastPk = (int)$dRow['IdPac'];
          $vSrc = (string)$vLastPk;
          if (isset($dMap[$vSrc])) {
            continue;
          }
          $vCenterId = $this->mCenterId($dRow['IdCentro'] ?? null);
          $vRec = $this->mTrunc((string)($dRow['NumPac'] ?? ''), 40) ?: ('G-' . $vSrc);
          if (isset($dSeenRec[$vCenterId . '|' . $vRec])) {
            $vRec = $this->mTrunc($vRec . '-' . $vSrc, 40);
          }
          $dSeenRec[$vCenterId . '|' . $vRec] = true;

          $vFirst = $this->mTrunc((string)($dRow['Nombre'] ?? ''), 120) ?: 'Patient';
          $vLast = $this->mTrunc((string)($dRow['Apellidos'] ?? ''), 160) ?: ('#' . $vRec);
          $vSexRaw = strtoupper(trim((string)($dRow['Sexo'] ?? '')));
          $vSex = in_array($vSexRaw, ['M', 'H', 'V'], true) ? 'M' : (in_array($vSexRaw, ['F', 'W'], true) ? 'F' : null);
          $vPrivacy = ((int)($dRow['AceptaLOPD'] ?? 0) === 1 || (int)($dRow['AceptaGDPR'] ?? 0) === 1) ? 1 : 0;
          $vClinComms = ((int)($dRow['AceptaEmail'] ?? 0) === 1 || (int)($dRow['AceptaSMS'] ?? 0) === 1 || (int)($dRow['AceptaWhatsApp'] ?? 0) === 1) ? 1 : 0;
          $vMkt = ((int)($dRow['Mailing'] ?? 0) === 1 || (int)($dRow['AceptaInfo'] ?? 0) === 1) ? 1 : 0;
          $vProfId = isset($dRow['IdCol']) ? ($dProfMap[(string)$dRow['IdCol']] ?? null) : null;
          $vActive = (empty($dRow['Inactivo']) && empty($dRow['Exitus'])) ? 1 : 0;

          $lBatch[] = [
            $vCenterId, $vRec, $vFirst, $vLast, $this->mTrunc((string)($dRow['NIF'] ?? ''), 40),
            $this->mCleanDate((string)($dRow['FecNacim'] ?? ''), null), $vSex,
            $this->mTrunc((string)($dRow['Tel1'] ?? ''), 40), $this->mTrunc((string)($dRow['Tel2'] ?? ''), 40),
            $this->mTrunc((string)($dRow['TelMovil'] ?? ''), 40), $this->mTrunc((string)($dRow['Email'] ?? ''), 160),
            $this->mTrunc((string)($dRow['Direccion'] ?? ''), 255), $this->mTrunc((string)($dRow['CP'] ?? ''), 20),
            $vPrivacy, $vClinComms, $vMkt, $vProfId,
            $this->mTrunc((string)($dRow['Notas'] ?? ''), 65000), $vActive, $vNow, $vNow,
          ];
          $aSrcIds[] = $vSrc;

          if (count($lBatch) >= self::cChunkSize) {
            $vCount += $this->mFlushMappedBatch('app_patients', $aCols, $lBatch, $aSrcIds, 'patient', $dMap, $vNow);
            $lBatch = [];
            $aSrcIds = [];
          }
        }
        if (!empty($lBatch)) {
          $vCount += $this->mFlushMappedBatch('app_patients', $aCols, $lBatch, $aSrcIds, 'patient', $dMap, $vNow);
        }
      }
      $this->vDb->commit();
    } catch (\Throwable $vError) {
      if ($this->vDb->inTransaction()) {
        $this->vDb->rollBack();
      }
      throw $vError;
    } finally {
    }

    $this->dMaps['patient'] = $dMap;
    return $vCount;
  }

  private function mImportPatientPayers(string $pDb, string $pPref): int {
    if (!$this->mTableExists($pDb, $pPref . 'PacCli')) {
      return 0;
    }
    $dPatMap = $this->dMaps['patient'] ?? [];
    $dPayMap = $this->dMaps['payer'] ?? [];
    $vNow = Clock::mNowUtc();
    $vCount = 0;
    $vLastPk = -2147483648;
    $aCols = ['patient_id', 'payer_id', 'is_primary', 'created_utc'];

    $this->vDb->beginTransaction();
    try {
      while (true) {
        $vSt = $this->vDb->prepare(
          "SELECT Id, IdPac, IdCli FROM `{$pDb}`.`{$pPref}PacCli` WHERE Id > ? ORDER BY Id ASC LIMIT " . self::cReadBatch
        );
        $vSt->execute([$vLastPk]);
        $ldRows = $vSt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($ldRows)) {
          break;
        }
        $lBatch = [];
        foreach ($ldRows as $dRow) {
          $vLastPk = (int)$dRow['Id'];
          $vPatId = $dPatMap[(string)$dRow['IdPac']] ?? null;
          $vPayId = $dPayMap[(string)$dRow['IdCli']] ?? null;
          if ($vPatId === null || $vPayId === null) {
            continue;
          }
          $lBatch[] = [$vPatId, $vPayId, 1, $vNow];
          if (count($lBatch) >= self::cChunkSize) {
            $vCount += $this->mBulkInsertIgnore('app_patient_payers', $aCols, $lBatch);
            $lBatch = [];
          }
        }
        if (!empty($lBatch)) {
          $vCount += $this->mBulkInsertIgnore('app_patient_payers', $aCols, $lBatch);
        }
      }
      $this->vDb->commit();
    } catch (\Throwable $vError) {
      if ($this->vDb->inTransaction()) {
        $this->vDb->rollBack();
      }
      throw $vError;
    } finally {
    }
    return $vCount;
  }

  private function mImportPatientAlerts(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('alert');
    if (!$this->mTableExists($pDb, $pPref . 'AlertPac')) {
      return 0;
    }
    $dPatMap = $this->dMaps['patient'] ?? [];
    $vNow = Clock::mNowUtc();
    $vCount = 0;
    $vLastPk = -2147483648;
    $aCols = ['patient_id', 'center_id', 'severity', 'body', 'active', 'created_utc', 'updated_utc'];

    $this->vDb->beginTransaction();
    try {
      while (true) {
        $vSt = $this->vDb->prepare(
          "SELECT Id, IdCentro, IdPac, Texto, Marcado FROM `{$pDb}`.`{$pPref}AlertPac` WHERE Id > ? ORDER BY Id ASC LIMIT " . self::cReadBatch
        );
        $vSt->execute([$vLastPk]);
        $ldRows = $vSt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($ldRows)) {
          break;
        }
        $lBatch = [];
        $aSrcIds = [];
        foreach ($ldRows as $dRow) {
          $vLastPk = (int)$dRow['Id'];
          $vSrc = (string)$vLastPk;
          if (isset($dMap[$vSrc])) {
            continue;
          }
          $vPatId = $dPatMap[(string)$dRow['IdPac']] ?? null;
          $vText = trim((string)($dRow['Texto'] ?? ''));
          if ($vPatId === null || $vText === '') {
            continue;
          }
          $vSev = ((int)($dRow['Marcado'] ?? 0)) === 1 ? 'critical' : 'important';
          $lBatch[] = [$vPatId, $this->mCenterId($dRow['IdCentro'] ?? null), $vSev, $this->mTrunc($vText, 10000), 1, $vNow, $vNow];
          $aSrcIds[] = $vSrc;
          if (count($lBatch) >= self::cChunkSize) {
            $vCount += $this->mFlushMappedBatch('app_patient_alerts', $aCols, $lBatch, $aSrcIds, 'alert', $dMap, $vNow, false);
            $lBatch = [];
            $aSrcIds = [];
          }
        }
        if (!empty($lBatch)) {
          $vCount += $this->mFlushMappedBatch('app_patient_alerts', $aCols, $lBatch, $aSrcIds, 'alert', $dMap, $vNow, false);
        }
      }
      $this->vDb->commit();
    } catch (\Throwable $vError) {
      if ($this->vDb->inTransaction()) {
        $this->vDb->rollBack();
      }
      throw $vError;
    } finally {
    }
    return $vCount;
  }

  private function mImportClinicalEntries(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('entry');
    if (!$this->mTableExists($pDb, $pPref . 'TtosMed')) {
      return 0;
    }

    $dTreatLookup = $this->mLoadTreatmentTariffLookup($pDb, $pPref);
    $dPatMap = $this->dMaps['patient'] ?? [];
    $dProfMap = $this->dMaps['professional'] ?? [];
    $vNow = Clock::mNowUtc();
    $vCount = 0;
    $vLastPk = -2147483648;
    $aCols = [
      'patient_id', 'center_id', 'professional_id', 'entry_number', 'entry_kind', 'status',
      'treatment_code', 'description', 'tooth_fdi', 'acts', 'amount', 'clinical_date',
      'completed_date', 'notes', 'active', 'created_utc', 'updated_utc',
    ];
    $dOdgUpdates = [];

    $this->vDb->beginTransaction();
    try {
      while (true) {
        $vSt = $this->vDb->prepare(
          "SELECT Ident, IdPac, IdCentro, IdCol, NumTto, IdTto, StaTto, PiezasAdu, Actos, Importe, FecIni, FecFin, Notas "
          . "FROM `{$pDb}`.`{$pPref}TtosMed` WHERE Ident > ? ORDER BY Ident ASC LIMIT " . self::cReadBatch
        );
        $vSt->execute([$vLastPk]);
        $ldRows = $vSt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($ldRows)) {
          break;
        }
        $lBatch = [];
        $aSrcIds = [];
        foreach ($ldRows as $dRow) {
          $vLastPk = (int)$dRow['Ident'];
          $vSrc = (string)$vLastPk;
          if (isset($dMap[$vSrc])) {
            continue;
          }
          $vPatId = $dPatMap[(string)$dRow['IdPac']] ?? null;
          if ($vPatId === null) {
            continue;
          }
          $vIdTto = $dRow['IdTto'] !== null ? (int)$dRow['IdTto'] : 0;
          $vKind = $vIdTto > 0 ? 'treatment' : 'note';
          $dTInfo = $vIdTto > 0 ? ($dTreatLookup[$vIdTto] ?? null) : null;
          $vNotes = trim((string)($dRow['Notas'] ?? ''));

          if ($dTInfo !== null) {
            $vCode = $this->mTrunc($dTInfo['code'], 40);
            $vDesc = $this->mTrunc($dTInfo['name'], 255) ?: 'Treatment';
          } else {
            $vCode = null;
            $vDesc = $this->mTrunc($vNotes, 255) ?: ($vKind === 'note' ? 'Clinical Note' : ('Treatment #' . $vIdTto));
          }

          $vSta = (int)($dRow['StaTto'] ?? 0);
          $vStatus = match ($vSta) {
            5 => 'completed',
            4 => 'in_progress',
            6 => 'cancelled',
            default => 'planned',
          };

          $aTeeth = $this->mDecodeAdultTeeth($dRow['PiezasAdu'] ?? null);
          $vToothStr = !empty($aTeeth) ? $this->mTrunc(implode('.', $aTeeth), 16) : null;
          if (count($aTeeth) === 1 && $vStatus !== 'cancelled' && $vKind === 'treatment') {
            $dOdgUpdates[$vPatId . '|' . $aTeeth[0]] = [
              $vPatId,
              $aTeeth[0],
              $vStatus === 'completed' ? 'treated' : 'planned',
              $this->mTrunc($vDesc, 255),
              $vNow,
            ];
          }

          $vFecIni = $this->mCleanDate((string)($dRow['FecIni'] ?? ''), null);
          $vFecFin = $this->mCleanDate((string)($dRow['FecFin'] ?? ''), null);
          $vNumTto = max(1, (int)($dRow['NumTto'] ?? 1));
          $vActs = max(1, min(999, (int)($dRow['Actos'] ?? 1)));

          $lBatch[] = [
            $vPatId,
            $this->mCenterId($dRow['IdCentro'] ?? null),
            isset($dRow['IdCol']) ? ($dProfMap[(string)$dRow['IdCol']] ?? null) : null,
            $vNumTto,
            $vKind,
            $vStatus,
            $vCode,
            $vDesc,
            $vToothStr,
            $vActs,
            $this->mMoney($dRow['Importe'] ?? 0),
            $vFecIni,
            $vFecFin,
            $this->mTrunc($vNotes, 65000),
            $vStatus === 'cancelled' ? 0 : 1,
            $vNow,
            $vNow,
          ];
          $aSrcIds[] = $vSrc;

          if (count($lBatch) >= self::cChunkSize) {
            $vCount += $this->mFlushMappedBatch('app_clinical_entries', $aCols, $lBatch, $aSrcIds, 'entry', $dMap, $vNow, false);
            $lBatch = [];
            $aSrcIds = [];
          }
        }
        if (!empty($lBatch)) {
          $vCount += $this->mFlushMappedBatch('app_clinical_entries', $aCols, $lBatch, $aSrcIds, 'entry', $dMap, $vNow, false);
        }
        if (count($dOdgUpdates) >= 2000) {
          $this->mFlushOdontogram($dOdgUpdates);
          $dOdgUpdates = [];
        }
      }
      if (!empty($dOdgUpdates)) {
        $this->mFlushOdontogram($dOdgUpdates);
      }
      $this->vDb->commit();
    } catch (\Throwable $vError) {
      if ($this->vDb->inTransaction()) {
        $this->vDb->rollBack();
      }
      throw $vError;
    } finally {
    }

    return $vCount;
  }

  private function mImportBudgets(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('budget');
    if (!$this->mTableExists($pDb, $pPref . 'Presu')) {
      $this->dMaps['budget'] = $dMap;
      return 0;
    }

    $dPatMap = $this->dMaps['patient'] ?? [];
    $dProfMap = $this->dMaps['professional'] ?? [];
    $vNow = Clock::mNowUtc();
    $vToday = Clock::mTodayUtc();
    $vCount = 0;
    $vLastPk = -2147483648;
    $aCols = [
      'patient_id', 'center_id', 'professional_id', 'budget_number', 'title', 'status',
      'budget_date', 'accepted_date', 'notes', 'active', 'created_utc', 'updated_utc',
    ];

    $this->vDb->beginTransaction();
    try {
      while (true) {
        $vSt = $this->vDb->prepare(
          "SELECT Ident, IdPac, IdCentro, IdCol, NumPre, Titulo, Estado, FecPresup, FecAcepta, Notas "
          . "FROM `{$pDb}`.`{$pPref}Presu` WHERE Ident > ? ORDER BY Ident ASC LIMIT " . self::cReadBatch
        );
        $vSt->execute([$vLastPk]);
        $ldRows = $vSt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($ldRows)) {
          break;
        }
        $lBatch = [];
        $aSrcIds = [];
        foreach ($ldRows as $dRow) {
          $vLastPk = (int)$dRow['Ident'];
          $vSrc = (string)$vLastPk;
          if (isset($dMap[$vSrc])) {
            continue;
          }
          $vPatId = $dPatMap[(string)$dRow['IdPac']] ?? null;
          if ($vPatId === null) {
            continue;
          }
          $vNumPre = max(1, (int)($dRow['NumPre'] ?? 1));
          $vTitle = $this->mTrunc((string)($dRow['Titulo'] ?? ''), 200) ?: ('Budget #' . $vNumPre);
          $vEst = (int)($dRow['Estado'] ?? 0);
          $vStatus = match ($vEst) {
            1 => 'accepted',
            3, 4 => 'rejected',
            5 => 'completed',
            default => 'draft',
          };
          $vDate = $this->mCleanDate((string)($dRow['FecPresup'] ?? ''), $vToday) ?? $vToday;
          $vAccDate = $this->mCleanDate((string)($dRow['FecAcepta'] ?? ''), null);

          $lBatch[] = [
            $vPatId,
            $this->mCenterId($dRow['IdCentro'] ?? null),
            isset($dRow['IdCol']) ? ($dProfMap[(string)$dRow['IdCol']] ?? null) : null,
            $vNumPre,
            $vTitle,
            $vStatus,
            $vDate,
            $vAccDate,
            $this->mTrunc((string)($dRow['Notas'] ?? ''), 65000),
            1,
            $vNow,
            $vNow,
          ];
          $aSrcIds[] = $vSrc;

          if (count($lBatch) >= self::cChunkSize) {
            $vCount += $this->mFlushMappedBatch('app_budgets', $aCols, $lBatch, $aSrcIds, 'budget', $dMap, $vNow);
            $lBatch = [];
            $aSrcIds = [];
          }
        }
        if (!empty($lBatch)) {
          $vCount += $this->mFlushMappedBatch('app_budgets', $aCols, $lBatch, $aSrcIds, 'budget', $dMap, $vNow);
        }
      }
      $this->vDb->commit();
    } catch (\Throwable $vError) {
      if ($this->vDb->inTransaction()) {
        $this->vDb->rollBack();
      }
      throw $vError;
    } finally {
    }

    $this->dMaps['budget'] = $dMap;
    return $vCount;
  }

  private function mImportBudgetLines(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('budget_line');
    if (!$this->mTableExists($pDb, $pPref . 'PresuTto')) {
      return 0;
    }

    $dBudMap = $this->dMaps['budget'] ?? [];
    $dTreatLookup = $this->mLoadTreatmentTariffLookup($pDb, $pPref);
    $dTrtMap = $this->dMaps['treatment'] ?? [];
    $vNow = Clock::mNowUtc();
    $vCount = 0;
    $vLastPk = -2147483648;
    $aCols = [
      'budget_id', 'treatment_id', 'line_role', 'treatment_code', 'description', 'tooth_fdi',
      'quantity', 'unit_price', 'discount_pct', 'line_total', 'status', 'created_utc',
    ];

    $this->vDb->beginTransaction();
    try {
      while (true) {
        $vSt = $this->vDb->prepare(
          "SELECT Ident, Id_Presu, IdTto, StaTto, PiezasAdu, Unidades, ImporteUni, ImportePre, Dto, Notas, FecAcepta "
          . "FROM `{$pDb}`.`{$pPref}PresuTto` WHERE Ident > ? ORDER BY Ident ASC LIMIT " . self::cReadBatch
        );
        $vSt->execute([$vLastPk]);
        $ldRows = $vSt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($ldRows)) {
          break;
        }
        $lBatch = [];
        $aSrcIds = [];
        foreach ($ldRows as $dRow) {
          $vLastPk = (int)$dRow['Ident'];
          $vSrc = (string)$vLastPk;
          if (isset($dMap[$vSrc])) {
            continue;
          }
          $vBudgetId = $dBudMap[(string)$dRow['Id_Presu']] ?? null;
          if ($vBudgetId === null) {
            continue;
          }
          $vSta = (int)($dRow['StaTto'] ?? 7);
          // Critical Gesden parity rule: StaTto = 7 identifies proposal lines; other states are execution tracking rows.
          $vRole = $vSta === 7 ? 'proposal' : 'execution';

          $vIdTto = (int)($dRow['IdTto'] ?? 0);
          $dTInfo = $vIdTto > 0 ? ($dTreatLookup[$vIdTto] ?? null) : null;
          $vTrtId = $dTInfo !== null ? ($dTrtMap[(string)$dTInfo['treatment_src_id']] ?? null) : null;
          $vCode = $dTInfo !== null ? $this->mTrunc($dTInfo['code'], 40) : null;
          $vDesc = $dTInfo !== null
            ? ($this->mTrunc($dTInfo['name'], 255) ?: 'Treatment')
            : ($this->mTrunc((string)($dRow['Notas'] ?? ''), 255) ?: 'Budget Line');

          $aTeeth = $this->mDecodeAdultTeeth($dRow['PiezasAdu'] ?? null);
          $vToothStr = !empty($aTeeth) ? $this->mTrunc(implode('.', $aTeeth), 16) : null;
          $vQty = max(1, (int)($dRow['Unidades'] ?? 1));
          $vUnit = $this->mMoney($dRow['ImporteUni'] ?? 0);
          $vTotal = $this->mMoney($dRow['ImportePre'] ?? ($vUnit * $vQty));
          if ($vUnit <= 0.0 && $vTotal > 0.0) {
            $vUnit = round($vTotal / $vQty, 2);
          }
          $vDto = max(0.0, min(100.0, $this->mMoney($dRow['Dto'] ?? 0)));
          $vStatus = match ($vSta) {
            5 => 'completed',
            6 => 'cancelled',
            7 => !empty($dRow['FecAcepta']) ? 'accepted' : 'pending',
            default => 'accepted',
          };

          $lBatch[] = [
            $vBudgetId, $vTrtId, $vRole, $vCode, $vDesc, $vToothStr,
            $vQty, $vUnit, $vDto, $vTotal, $vStatus, $vNow,
          ];
          $aSrcIds[] = $vSrc;

          if (count($lBatch) >= self::cChunkSize) {
            $vCount += $this->mFlushMappedBatch('app_budget_lines', $aCols, $lBatch, $aSrcIds, 'budget_line', $dMap, $vNow, false);
            $lBatch = [];
            $aSrcIds = [];
          }
        }
        if (!empty($lBatch)) {
          $vCount += $this->mFlushMappedBatch('app_budget_lines', $aCols, $lBatch, $aSrcIds, 'budget_line', $dMap, $vNow, false);
        }
      }
      $this->vDb->commit();
    } catch (\Throwable $vError) {
      if ($this->vDb->inTransaction()) {
        $this->vDb->rollBack();
      }
      throw $vError;
    } finally {
    }
    return $vCount;
  }

  private function mImportCharges(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('charge');
    if (!$this->mTableExists($pDb, $pPref . 'DeudaCli')) {
      $this->dMaps['charge'] = $dMap;
      return 0;
    }

    $dPatMap = $this->dMaps['patient'] ?? [];
    $dPayMap = $this->dMaps['payer'] ?? [];
    $vNow = Clock::mNowUtc();
    $vToday = Clock::mTodayUtc();
    $vCount = 0;
    $vLastPk = -2147483648;
    $aCols = ['patient_id', 'payer_id', 'center_id', 'charge_date', 'description', 'amount', 'written_off_amount', 'created_utc', 'updated_utc'];

    $this->vDb->beginTransaction();
    try {
      while (true) {
        $vSt = $this->vDb->prepare(
          "SELECT IdDeudaCli, IdPac, IdCli, IdCentro, FecPlazo, Adeudo, Incobrable, NFactura, NumTto "
          . "FROM `{$pDb}`.`{$pPref}DeudaCli` WHERE IdDeudaCli > ? ORDER BY IdDeudaCli ASC LIMIT " . self::cReadBatch
        );
        $vSt->execute([$vLastPk]);
        $ldRows = $vSt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($ldRows)) {
          break;
        }
        $lBatch = [];
        $aSrcIds = [];
        foreach ($ldRows as $dRow) {
          $vLastPk = (int)$dRow['IdDeudaCli'];
          $vSrc = (string)$vLastPk;
          if (isset($dMap[$vSrc])) {
            continue;
          }
          $vPatId = $dPatMap[(string)($dRow['IdPac'] ?? '')] ?? null;
          if ($vPatId === null) {
            continue;
          }
          $vPayerId = $dPayMap[(string)($dRow['IdCli'] ?? '')] ?? null;
          $vDate = $this->mCleanDate((string)($dRow['FecPlazo'] ?? ''), $vToday) ?? $vToday;
          $vDesc = !empty($dRow['NumTto']) ? ('Clinical charge #' . $dRow['NumTto']) : ('Charge #' . $vSrc);
          if (!empty($dRow['NFactura'])) {
            $vDesc = $this->mTrunc($vDesc . ' (' . trim((string)$dRow['NFactura']) . ')', 255) ?: $vDesc;
          }

          $lBatch[] = [
            $vPatId, $vPayerId, $this->mCenterId($dRow['IdCentro'] ?? null), $vDate, $vDesc,
            $this->mMoney($dRow['Adeudo'] ?? 0), $this->mMoney($dRow['Incobrable'] ?? 0), $vNow, $vNow,
          ];
          $aSrcIds[] = $vSrc;

          if (count($lBatch) >= self::cChunkSize) {
            $vCount += $this->mFlushMappedBatch('app_charges', $aCols, $lBatch, $aSrcIds, 'charge', $dMap, $vNow);
            $lBatch = [];
            $aSrcIds = [];
          }
        }
        if (!empty($lBatch)) {
          $vCount += $this->mFlushMappedBatch('app_charges', $aCols, $lBatch, $aSrcIds, 'charge', $dMap, $vNow);
        }
      }
      $this->vDb->commit();
    } catch (\Throwable $vError) {
      if ($this->vDb->inTransaction()) {
        $this->vDb->rollBack();
      }
      throw $vError;
    } finally {
    }

    $this->dMaps['charge'] = $dMap;
    return $vCount;
  }

  private function mImportPayments(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('payment');
    if (!$this->mTableExists($pDb, $pPref . 'PagoCli')) {
      $this->dMaps['payment'] = $dMap;
      return 0;
    }

    $dCliToPat = $this->mBuildClientToPatientMap($pDb, $pPref);
    $dPayToPat = $this->mBuildPaymentToPatientFallback($pDb, $pPref);
    $dPayMap = $this->dMaps['payer'] ?? [];
    $dPmMap = $this->dMaps['payment_method'] ?? [];
    $vNow = Clock::mNowUtc();
    $vToday = Clock::mTodayUtc();
    $vCount = 0;
    $vLastPk = -2147483648;
    $aCols = [
      'patient_id', 'payer_id', 'center_id', 'payment_method_id', 'payment_date',
      'amount', 'unavailable_amount', 'collection_kind', 'annulled_utc', 'notes', 'created_utc', 'updated_utc',
    ];

    $this->vDb->beginTransaction();
    try {
      while (true) {
        $vSt = $this->vDb->prepare(
          "SELECT IdPagoCli, IdCli, IdCentro, IdForPago, FecPago, Pagado, NoDisponible, IdAnulado, NRecibo, NFactura "
          . "FROM `{$pDb}`.`{$pPref}PagoCli` WHERE IdPagoCli > ? ORDER BY IdPagoCli ASC LIMIT " . self::cReadBatch
        );
        $vSt->execute([$vLastPk]);
        $ldRows = $vSt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($ldRows)) {
          break;
        }
        $lBatch = [];
        $aSrcIds = [];
        foreach ($ldRows as $dRow) {
          $vLastPk = (int)$dRow['IdPagoCli'];
          $vSrc = (string)$vLastPk;
          if (isset($dMap[$vSrc])) {
            continue;
          }
          $vCliSrc = (string)($dRow['IdCli'] ?? '');
          $vPatId = $dCliToPat[$vCliSrc] ?? ($dPayToPat[$vSrc] ?? null);
          if ($vPatId === null) {
            continue;
          }
          $vAmount = $this->mMoney($dRow['Pagado'] ?? 0);
          $vKind = $vAmount < 0 ? 'refund' : 'collection';
          $vAnnulled = !empty($dRow['IdAnulado']) ? $vNow : null;
          $vNote = trim(implode(' ', array_filter([
            !empty($dRow['NRecibo']) ? ('Rec:' . trim((string)$dRow['NRecibo'])) : '',
            !empty($dRow['NFactura']) ? ('Fac:' . trim((string)$dRow['NFactura'])) : '',
          ])));

          $lBatch[] = [
            $vPatId,
            $dPayMap[$vCliSrc] ?? null,
            $this->mCenterId($dRow['IdCentro'] ?? null),
            $dPmMap[(string)($dRow['IdForPago'] ?? '')] ?? 1,
            $this->mCleanDate((string)($dRow['FecPago'] ?? ''), $vToday) ?? $vToday,
            $vAmount,
            $this->mMoney($dRow['NoDisponible'] ?? 0),
            $vKind,
            $vAnnulled,
            $this->mTrunc($vNote, 255),
            $vNow,
            $vNow,
          ];
          $aSrcIds[] = $vSrc;

          if (count($lBatch) >= self::cChunkSize) {
            $vCount += $this->mFlushMappedBatch('app_payments', $aCols, $lBatch, $aSrcIds, 'payment', $dMap, $vNow);
            $lBatch = [];
            $aSrcIds = [];
          }
        }
        if (!empty($lBatch)) {
          $vCount += $this->mFlushMappedBatch('app_payments', $aCols, $lBatch, $aSrcIds, 'payment', $dMap, $vNow);
        }
      }
      $this->vDb->commit();
    } catch (\Throwable $vError) {
      if ($this->vDb->inTransaction()) {
        $this->vDb->rollBack();
      }
      throw $vError;
    } finally {
    }

    $this->dMaps['payment'] = $dMap;
    return $vCount;
  }

  private function mImportPaymentAllocations(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('allocation');
    if (!$this->mTableExists($pDb, $pPref . 'DeudaPago')) {
      return 0;
    }

    $dPayMap = $this->dMaps['payment'] ?? [];
    $dChgMap = $this->dMaps['charge'] ?? [];
    $vNow = Clock::mNowUtc();
    $vCount = 0;
    $vLastPk = -2147483648;
    $aCols = ['payment_id', 'charge_id', 'amount', 'active', 'created_utc'];

    $this->vDb->beginTransaction();
    try {
      while (true) {
        $vSt = $this->vDb->prepare(
          "SELECT IdDeudaPago, IdPagoCli, IdDeudaCli, Pagado FROM `{$pDb}`.`{$pPref}DeudaPago` WHERE IdDeudaPago > ? ORDER BY IdDeudaPago ASC LIMIT " . self::cReadBatch
        );
        $vSt->execute([$vLastPk]);
        $ldRows = $vSt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($ldRows)) {
          break;
        }
        $lBatch = [];
        $aSrcIds = [];
        foreach ($ldRows as $dRow) {
          $vLastPk = (int)$dRow['IdDeudaPago'];
          $vSrc = (string)$vLastPk;
          if (isset($dMap[$vSrc])) {
            continue;
          }
          $vPaymentId = $dPayMap[(string)$dRow['IdPagoCli']] ?? null;
          $vChargeId = $dChgMap[(string)$dRow['IdDeudaCli']] ?? null;
          if ($vPaymentId === null || $vChargeId === null) {
            continue;
          }
          $lBatch[] = [$vPaymentId, $vChargeId, $this->mMoney($dRow['Pagado'] ?? 0), 1, $vNow];
          $aSrcIds[] = $vSrc;

          if (count($lBatch) >= self::cChunkSize) {
            $vCount += $this->mFlushMappedBatch('app_payment_allocations', $aCols, $lBatch, $aSrcIds, 'allocation', $dMap, $vNow, false);
            $lBatch = [];
            $aSrcIds = [];
          }
        }
        if (!empty($lBatch)) {
          $vCount += $this->mFlushMappedBatch('app_payment_allocations', $aCols, $lBatch, $aSrcIds, 'allocation', $dMap, $vNow, false);
        }
      }
      $this->vDb->commit();
    } catch (\Throwable $vError) {
      if ($this->vDb->inTransaction()) {
        $this->vDb->rollBack();
      }
      throw $vError;
    } finally {
    }
    return $vCount;
  }

  private function mImportDocuments(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('document');
    if (!$this->mTableExists($pDb, $pPref . 'DocAdmin')) {
      $this->dMaps['document'] = $dMap;
      return 0;
    }

    $dTotals = [];
    if ($this->mTableExists($pDb, $pPref . 'LinAdmin')) {
      $ldSums = $this->vDb->query(
        "SELECT IdDocAdmin, "
        . "ROUND(SUM(CAST(REPLACE(COALESCE(NULLIF(BaseImponible, ''), NULLIF(Importe, ''), '0'), ',', '.') AS DECIMAL(14,2))), 2) AS sub, "
        . "ROUND(SUM(CAST(REPLACE(COALESCE(NULLIF(ImporteIVA, ''), '0'), ',', '.') AS DECIMAL(14,2))), 2) AS tax, "
        . "ROUND(SUM(CAST(REPLACE(COALESCE(NULLIF(Importe, ''), '0'), ',', '.') AS DECIMAL(14,2))), 2) AS tot "
        . "FROM `{$pDb}`.`{$pPref}LinAdmin` GROUP BY IdDocAdmin"
      )->fetchAll(PDO::FETCH_ASSOC);
      foreach ($ldSums as $dS) {
        $dTotals[(int)$dS['IdDocAdmin']] = [
          'sub' => (float)$dS['sub'],
          'tax' => (float)$dS['tax'],
          'tot' => (float)$dS['tot'],
        ];
      }
    }

    $dCliToPat = $this->mBuildClientToPatientMap($pDb, $pPref);
    $dPayMap = $this->dMaps['payer'] ?? [];
    $dCenter = $this->vDb->query('SELECT name, tax_id FROM app_centers WHERE id = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: ['name' => 'Clinic', 'tax_id' => null];
    $dSeenKeys = [];
    foreach ($this->vDb->query('SELECT center_id, doc_type, series, doc_year, doc_number FROM app_documents')->fetchAll(PDO::FETCH_ASSOC) as $dEx) {
      $dSeenKeys[$dEx['center_id'] . '|' . $dEx['doc_type'] . '|' . $dEx['series'] . '|' . $dEx['doc_year'] . '|' . $dEx['doc_number']] = true;
    }

    $vPrevHash = (string)($this->vDb->query('SELECT chain_hash FROM app_documents ORDER BY id DESC LIMIT 1')->fetchColumn() ?: 'GENESIS');
    $vNow = Clock::mNowUtc();
    $vToday = Clock::mTodayUtc();
    $vCount = 0;
    $vLastPk = -2147483648;
    $aCols = [
      'patient_id', 'payer_id', 'center_id', 'doc_type', 'series', 'doc_number', 'doc_year', 'issue_date',
      'issuer_name', 'issuer_tax_id', 'recipient_name', 'recipient_tax_id',
      'subtotal', 'tax_amount', 'total_amount', 'status', 'chain_hash', 'prev_chain_hash', 'notes', 'created_by', 'created_utc',
    ];

    $this->vDb->beginTransaction();
    try {
      while (true) {
        $vSt = $this->vDb->prepare(
          "SELECT Ident, Doc, Serie, NumDoc, Anyo, FecDoc, IdCli, Nombre, Apellidos, RazonSocial, NIF, ConceptoG, Anulacion "
          . "FROM `{$pDb}`.`{$pPref}DocAdmin` WHERE Ident > ? ORDER BY Ident ASC LIMIT " . self::cReadBatch
        );
        $vSt->execute([$vLastPk]);
        $ldRows = $vSt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($ldRows)) {
          break;
        }
        $lBatch = [];
        $aSrcIds = [];
        foreach ($ldRows as $dRow) {
          $vLastPk = (int)$dRow['Ident'];
          $vSrc = (string)$vLastPk;
          if (isset($dMap[$vSrc])) {
            continue;
          }
          $vDocCode = strtoupper(trim((string)($dRow['Doc'] ?? 'F')));
          $vDocType = match ($vDocCode) {
            'A' => 'credit_note',
            'R' => 'receipt',
            default => 'invoice',
          };
          $vDate = $this->mCleanDate((string)($dRow['FecDoc'] ?? ''), $vToday) ?? $vToday;
          $vYear = (int)($dRow['Anyo'] ?? 0);
          if ($vYear < 1970 || $vYear > 2100) {
            $vYear = (int)substr($vDate, 0, 4);
          }
          $vNum = max(0, (int)($dRow['NumDoc'] ?? 0));
          $vSeries = $this->mTrunc(trim((string)($dRow['Serie'] ?? '')), 16) ?: $vDocCode;
          $vKey = "1|{$vDocType}|{$vSeries}|{$vYear}|{$vNum}";
          $vSuffix = 1;
          while (isset($dSeenKeys[$vKey])) {
            $vSeries = $this->mTrunc($vSeries . '-' . $vSuffix, 16) ?: ('D' . $vSuffix);
            $vKey = "1|{$vDocType}|{$vSeries}|{$vYear}|{$vNum}";
            $vSuffix++;
          }
          $dSeenKeys[$vKey] = true;

          $vCliSrc = (string)($dRow['IdCli'] ?? '');
          $vRecName = trim((string)($dRow['RazonSocial'] ?? ''));
          if ($vRecName === '') {
            $vRecName = trim(((string)($dRow['Nombre'] ?? '')) . ' ' . ((string)($dRow['Apellidos'] ?? '')));
          }
          $vRecName = $this->mTrunc($vRecName, 200) ?: ('Recipient #' . $vSrc);
          $dT = $dTotals[$vLastPk] ?? ['sub' => 0.0, 'tax' => 0.0, 'tot' => 0.0];
          $vStatus = ((int)($dRow['Anulacion'] ?? 0)) === 1 ? 'cancelled' : 'issued';
          $vPayload = implode('|', [$vPrevHash, $vDocType, $vSeries, $vYear, $vNum, $vDate, number_format($dT['tot'], 2, '.', ''), $vRecName]);
          $vHash = hash('sha256', $vPayload);

          $lBatch[] = [
            $dCliToPat[$vCliSrc] ?? null,
            $dPayMap[$vCliSrc] ?? null,
            1,
            $vDocType,
            $vSeries,
            $vNum,
            $vYear,
            $vDate,
            $this->mTrunc((string)$dCenter['name'], 200) ?: 'Clinic',
            $this->mTrunc((string)($dCenter['tax_id'] ?? ''), 40),
            $vRecName,
            $this->mTrunc((string)($dRow['NIF'] ?? ''), 40),
            $dT['sub'],
            $dT['tax'],
            $dT['tot'],
            $vStatus,
            $vHash,
            $vPrevHash === 'GENESIS' ? null : $vPrevHash,
            $this->mTrunc((string)($dRow['ConceptoG'] ?? ''), 65000),
            'importer-gesden',
            $vNow,
          ];
          $vPrevHash = $vHash;
          $aSrcIds[] = $vSrc;

          if (count($lBatch) >= self::cChunkSize) {
            $vCount += $this->mFlushMappedBatch('app_documents', $aCols, $lBatch, $aSrcIds, 'document', $dMap, $vNow);
            $lBatch = [];
            $aSrcIds = [];
          }
        }
        if (!empty($lBatch)) {
          $vCount += $this->mFlushMappedBatch('app_documents', $aCols, $lBatch, $aSrcIds, 'document', $dMap, $vNow);
        }
      }
      $this->vDb->commit();
    } catch (\Throwable $vError) {
      if ($this->vDb->inTransaction()) {
        $this->vDb->rollBack();
      }
      throw $vError;
    } finally {
    }

    $this->dMaps['document'] = $dMap;
    return $vCount;
  }

  private function mImportDocumentLines(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('document_line');
    if (!$this->mTableExists($pDb, $pPref . 'LinAdmin')) {
      return 0;
    }

    $dDocMap = $this->dMaps['document'] ?? [];
    $dChgMap = $this->dMaps['charge'] ?? [];
    $vNow = Clock::mNowUtc();
    $vCount = 0;
    $vLastPk = -2147483648;
    $aCols = ['document_id', 'line_no', 'charge_id', 'concept', 'quantity', 'unit_price', 'tax_rate', 'line_total'];

    $this->vDb->beginTransaction();
    try {
      while (true) {
        $vSt = $this->vDb->prepare(
          "SELECT IdLinAdmin, IdDocAdmin, NumLinea, IdDeudaCli, Concepto, Actos, BaseImponible, TpcIVA, Importe "
          . "FROM `{$pDb}`.`{$pPref}LinAdmin` WHERE IdLinAdmin > ? ORDER BY IdLinAdmin ASC LIMIT " . self::cReadBatch
        );
        $vSt->execute([$vLastPk]);
        $ldRows = $vSt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($ldRows)) {
          break;
        }
        $lBatch = [];
        $aSrcIds = [];
        foreach ($ldRows as $dRow) {
          $vLastPk = (int)$dRow['IdLinAdmin'];
          $vSrc = (string)$vLastPk;
          if (isset($dMap[$vSrc])) {
            continue;
          }
          $vDocId = $dDocMap[(string)$dRow['IdDocAdmin']] ?? null;
          if ($vDocId === null) {
            continue;
          }
          $vQty = max(1, (int)($dRow['Actos'] ?? 1));
          $vTotal = $this->mMoney($dRow['Importe'] ?? 0);
          $vBase = $this->mMoney($dRow['BaseImponible'] ?? $vTotal);
          $vUnit = round(($vBase != 0.0 ? $vBase : $vTotal) / $vQty, 2);

          $lBatch[] = [
            $vDocId,
            max(1, (int)($dRow['NumLinea'] ?? 1)),
            isset($dRow['IdDeudaCli']) ? ($dChgMap[(string)$dRow['IdDeudaCli']] ?? null) : null,
            $this->mTrunc((string)($dRow['Concepto'] ?? ''), 255) ?: 'Line item',
            $vQty,
            $vUnit,
            max(0.0, min(99.99, $this->mMoney($dRow['TpcIVA'] ?? 0))),
            $vTotal,
          ];
          $aSrcIds[] = $vSrc;

          if (count($lBatch) >= self::cChunkSize) {
            $vCount += $this->mFlushMappedBatch('app_document_lines', $aCols, $lBatch, $aSrcIds, 'document_line', $dMap, $vNow, false);
            $lBatch = [];
            $aSrcIds = [];
          }
        }
        if (!empty($lBatch)) {
          $vCount += $this->mFlushMappedBatch('app_document_lines', $aCols, $lBatch, $aSrcIds, 'document_line', $dMap, $vNow, false);
        }
      }
      $this->vDb->commit();
    } catch (\Throwable $vError) {
      if ($this->vDb->inTransaction()) {
        $this->vDb->rollBack();
      }
      throw $vError;
    } finally {
    }
    return $vCount;
  }

  private function mImportRecalls(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('recall');
    if (!$this->mTableExists($pDb, $pPref . 'Recalls')) {
      return 0;
    }

    $dPatMap = $this->dMaps['patient'] ?? [];
    $dProfMap = $this->dMaps['professional'] ?? [];
    $vNow = Clock::mNowUtc();
    $vToday = Clock::mTodayUtc();
    $vCount = 0;
    $vLastPk = -2147483648;
    $aCols = [
      'patient_id', 'center_id', 'professional_id', 'recall_type', 'scheduled_date',
      'channel_phone', 'channel_sms', 'channel_email', 'channel_letter', 'status', 'comment', 'created_utc', 'updated_utc',
    ];

    $this->vDb->beginTransaction();
    try {
      while (true) {
        $vSt = $this->vDb->prepare(
          "SELECT Id, IdPac, IdCentro, IdCol, Fecha, Telefono, SMS, EMail, Carta, Asistido, Citado, Comentario, Observaciones "
          . "FROM `{$pDb}`.`{$pPref}Recalls` WHERE Id > ? ORDER BY Id ASC LIMIT " . self::cReadBatch
        );
        $vSt->execute([$vLastPk]);
        $ldRows = $vSt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($ldRows)) {
          break;
        }
        $lBatch = [];
        $aSrcIds = [];
        foreach ($ldRows as $dRow) {
          $vLastPk = (int)$dRow['Id'];
          $vSrc = (string)$vLastPk;
          if (isset($dMap[$vSrc])) {
            continue;
          }
          $vPatId = $dPatMap[(string)$dRow['IdPac']] ?? null;
          if ($vPatId === null) {
            continue;
          }
          $vStatus = ((int)($dRow['Asistido'] ?? 0) === 1 || (int)($dRow['Citado'] ?? 0) === 1) ? 'completed' : 'pending';
          $vComment = trim(((string)($dRow['Comentario'] ?? '')) . ' ' . ((string)($dRow['Observaciones'] ?? '')));

          $lBatch[] = [
            $vPatId,
            $this->mCenterId($dRow['IdCentro'] ?? null),
            isset($dRow['IdCol']) ? ($dProfMap[(string)$dRow['IdCol']] ?? null) : null,
            'Recall',
            $this->mCleanDate((string)($dRow['Fecha'] ?? ''), $vToday) ?? $vToday,
            (int)($dRow['Telefono'] ?? 0) ? 1 : 0,
            (int)($dRow['SMS'] ?? 0) ? 1 : 0,
            (int)($dRow['EMail'] ?? 0) ? 1 : 0,
            (int)($dRow['Carta'] ?? 0) ? 1 : 0,
            $vStatus,
            $this->mTrunc($vComment, 65000),
            $vNow,
            $vNow,
          ];
          $aSrcIds[] = $vSrc;

          if (count($lBatch) >= self::cChunkSize) {
            $vCount += $this->mFlushMappedBatch('app_recalls', $aCols, $lBatch, $aSrcIds, 'recall', $dMap, $vNow, false);
            $lBatch = [];
            $aSrcIds = [];
          }
        }
        if (!empty($lBatch)) {
          $vCount += $this->mFlushMappedBatch('app_recalls', $aCols, $lBatch, $aSrcIds, 'recall', $dMap, $vNow, false);
        }
      }
      $this->vDb->commit();
    } catch (\Throwable $vError) {
      if ($this->vDb->inTransaction()) {
        $this->vDb->rollBack();
      }
      throw $vError;
    } finally {
    }
    return $vCount;
  }

  private function mImportAppointmentBooks(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('book');
    if (!$this->mTableExists($pDb, $pPref . 'TUsuAgd')) {
      $this->dMaps['book'] = $dMap;
      return 0;
    }
    $dProfMap = $this->dMaps['professional'] ?? [];
    $ldRows = $this->vDb->query(
      "SELECT IdUsu, Descripcio, IdCol, IdCentro, MinFrac, Status FROM `{$pDb}`.`{$pPref}TUsuAgd` ORDER BY IdUsu ASC"
    )->fetchAll(PDO::FETCH_ASSOC);

    $vNow = Clock::mNowUtc();
    $vCount = 0;
    $dNewPairs = [];
    $vStmt = $this->vDb->prepare(
      'INSERT INTO app_appointment_books (center_id, name, professional_id, slot_minutes, active, created_utc) VALUES (?, ?, ?, ?, ?, ?)'
    );
    foreach ($ldRows as $dRow) {
      $vSrc = (string)$dRow['IdUsu'];
      if (isset($dMap[$vSrc])) {
        continue;
      }
      $vName = $this->mTrunc((string)($dRow['Descripcio'] ?? ''), 120) ?: ('Agenda #' . $vSrc);
      $vSlot = max(5, min(120, (int)($dRow['MinFrac'] ?? 15)));
      $vStmt->execute([
        $this->mCenterId($dRow['IdCentro'] ?? null),
        $vName,
        isset($dRow['IdCol']) ? ($dProfMap[(string)$dRow['IdCol']] ?? null) : null,
        $vSlot,
        1,
        $vNow,
      ]);
      $vTargetId = (int)$this->vDb->lastInsertId();
      $dMap[$vSrc] = $vTargetId;
      $dNewPairs[$vSrc] = $vTargetId;
      $vCount++;
    }
    $this->mSaveIdMap('book', $dNewPairs, $vNow);
    $this->dMaps['book'] = $dMap;
    return $vCount;
  }

  private function mImportAppointments(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('appointment');
    if (!$this->mTableExists($pDb, $pPref . 'DCitas')) {
      return 0;
    }

    $dPatMap = $this->dMaps['patient'] ?? [];
    $dProfMap = $this->dMaps['professional'] ?? [];
    $dBookMap = $this->dMaps['book'] ?? [];
    $vNow = Clock::mNowUtc();
    $vCount = 0;
    $vLastPk = -9223372036854775807;
    $aCols = [
      'center_id', 'book_id', 'patient_id', 'professional_id', 'appointment_date',
      'start_time', 'duration_minutes', 'status', 'reason', 'notes', 'created_utc', 'updated_utc',
    ];

    $this->vDb->beginTransaction();
    try {
      while (true) {
        $vSt = $this->vDb->prepare(
          "SELECT IdCita, IdUsu, IdCentro, IdPac, IdCol, Fecha, Hora, Duracion, IdSitC, Texto, NOTAS "
          . "FROM `{$pDb}`.`{$pPref}DCitas` WHERE IdCita > ? ORDER BY IdCita ASC LIMIT " . self::cReadBatch
        );
        $vSt->execute([$vLastPk]);
        $ldRows = $vSt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($ldRows)) {
          break;
        }
        $lBatch = [];
        $aSrcIds = [];
        foreach ($ldRows as $dRow) {
          $vLastPk = (int)$dRow['IdCita'];
          $vSrc = (string)$vLastPk;
          if (isset($dMap[$vSrc])) {
            continue;
          }
          $vDate = $this->mOleDateToYmd(isset($dRow['Fecha']) ? (int)$dRow['Fecha'] : null);
          if ($vDate === null) {
            continue;
          }
          $vStart = $this->mSecondsToTime(isset($dRow['Hora']) ? (int)$dRow['Hora'] : 0);
          $vDurSec = (int)($dRow['Duracion'] ?? 1800);
          $vDurMin = $vDurSec >= 60 ? intdiv($vDurSec, 60) : max(5, $vDurSec);
          $vDurMin = max(5, min(1440, $vDurMin));
          $vSit = (int)($dRow['IdSitC'] ?? 0);
          $vStatus = match ($vSit) {
            1, 7 => 'cancelled',
            2 => 'arrived',
            3 => 'waiting',
            4 => 'in_chair',
            5 => 'completed',
            6 => 'no_show',
            default => 'planned',
          };

          $lBatch[] = [
            $this->mCenterId($dRow['IdCentro'] ?? null),
            $dBookMap[(string)($dRow['IdUsu'] ?? '')] ?? 1,
            isset($dRow['IdPac']) ? ($dPatMap[(string)$dRow['IdPac']] ?? null) : null,
            isset($dRow['IdCol']) ? ($dProfMap[(string)$dRow['IdCol']] ?? null) : null,
            $vDate,
            $vStart,
            $vDurMin,
            $vStatus,
            $this->mTrunc((string)($dRow['Texto'] ?? ''), 200),
            $this->mTrunc((string)($dRow['NOTAS'] ?? ''), 65000),
            $vNow,
            $vNow,
          ];
          $aSrcIds[] = $vSrc;

          if (count($lBatch) >= self::cChunkSize) {
            $vCount += $this->mFlushMappedBatch('app_appointments', $aCols, $lBatch, $aSrcIds, 'appointment', $dMap, $vNow, false);
            $lBatch = [];
            $aSrcIds = [];
          }
        }
        if (!empty($lBatch)) {
          $vCount += $this->mFlushMappedBatch('app_appointments', $aCols, $lBatch, $aSrcIds, 'appointment', $dMap, $vNow, false);
        }
      }
      $this->vDb->commit();
    } catch (\Throwable $vError) {
      if ($this->vDb->inTransaction()) {
        $this->vDb->rollBack();
      }
      throw $vError;
    } finally {
    }
    return $vCount;
  }

  private function mImportLabShipments(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('lab_shipment');
    if (!$this->mTableExists($pDb, $pPref . 'ProteEnvios')) {
      return 0;
    }

    $dPatMap = $this->dMaps['patient'] ?? [];
    $dLabMap = $this->dMaps['laboratory'] ?? [];
    $dProfMap = $this->dMaps['professional'] ?? [];
    $vNow = Clock::mNowUtc();
    $vToday = Clock::mTodayUtc();
    $vCount = 0;
    $vLastPk = -2147483648;
    $aCols = [
      'patient_id', 'center_id', 'laboratory_id', 'professional_id', 'work_description', 'serial_number',
      'requested_date', 'expected_date', 'delivered_date', 'placed_date', 'planned_amount', 'final_amount',
      'status', 'notes', 'created_utc', 'updated_utc',
    ];

    $this->vDb->beginTransaction();
    try {
      while (true) {
        $vSt = $this->vDb->prepare(
          "SELECT Id, IdPac, IdCentro, IdProte, IdCol, Descripcion, NumSerie, FechaEnvio, FechaPrevista, FechaFinalizacion, FechaColocacion, Importe, Notas "
          . "FROM `{$pDb}`.`{$pPref}ProteEnvios` WHERE Id > ? ORDER BY Id ASC LIMIT " . self::cReadBatch
        );
        $vSt->execute([$vLastPk]);
        $ldRows = $vSt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($ldRows)) {
          break;
        }
        $lBatch = [];
        $aSrcIds = [];
        foreach ($ldRows as $dRow) {
          $vLastPk = (int)$dRow['Id'];
          $vSrc = (string)$vLastPk;
          if (isset($dMap[$vSrc])) {
            continue;
          }
          $vPatId = $dPatMap[(string)$dRow['IdPac']] ?? null;
          if ($vPatId === null) {
            continue;
          }
          $vReq = $this->mCleanDate((string)($dRow['FechaEnvio'] ?? ''), $vToday) ?? $vToday;
          $vExp = $this->mCleanDate((string)($dRow['FechaPrevista'] ?? ''), null);
          $vDel = $this->mCleanDate((string)($dRow['FechaFinalizacion'] ?? ''), null);
          $vPlc = $this->mCleanDate((string)($dRow['FechaColocacion'] ?? ''), null);
          $vStatus = $vPlc !== null ? 'placed' : ($vDel !== null ? 'delivered' : 'sent');
          $vAmt = $this->mMoney($dRow['Importe'] ?? 0);

          $lBatch[] = [
            $vPatId,
            $this->mCenterId($dRow['IdCentro'] ?? null),
            isset($dRow['IdProte']) ? ($dLabMap[(string)$dRow['IdProte']] ?? null) : null,
            isset($dRow['IdCol']) ? ($dProfMap[(string)$dRow['IdCol']] ?? null) : null,
            $this->mTrunc((string)($dRow['Descripcion'] ?? ''), 255) ?: ('Lab Work #' . $vSrc),
            $this->mTrunc((string)($dRow['NumSerie'] ?? ''), 80),
            $vReq,
            $vExp,
            $vDel,
            $vPlc,
            $vAmt,
            $vAmt,
            $vStatus,
            $this->mTrunc((string)($dRow['Notas'] ?? ''), 65000),
            $vNow,
            $vNow,
          ];
          $aSrcIds[] = $vSrc;

          if (count($lBatch) >= self::cChunkSize) {
            $vCount += $this->mFlushMappedBatch('app_lab_shipments', $aCols, $lBatch, $aSrcIds, 'lab_shipment', $dMap, $vNow, false);
            $lBatch = [];
            $aSrcIds = [];
          }
        }
        if (!empty($lBatch)) {
          $vCount += $this->mFlushMappedBatch('app_lab_shipments', $aCols, $lBatch, $aSrcIds, 'lab_shipment', $dMap, $vNow, false);
        }
      }
      $this->vDb->commit();
    } catch (\Throwable $vError) {
      if ($this->vDb->inTransaction()) {
        $this->vDb->rollBack();
      }
      throw $vError;
    } finally {
    }
    return $vCount;
  }

  private function mImportExpenses(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('expense');
    if (!$this->mTableExists($pDb, $pPref . 'Gastos')) {
      return 0;
    }
    $dSupMap = $this->dMaps['supplier'] ?? [];
    $ldRows = $this->vDb->query(
      "SELECT NumGasto, IdCentro, IdProveed, FecGasto, NumFactura, Descripcio FROM `{$pDb}`.`{$pPref}Gastos` ORDER BY NumGasto ASC"
    )->fetchAll(PDO::FETCH_ASSOC);

    $vNow = Clock::mNowUtc();
    $vToday = Clock::mTodayUtc();
    $vCount = 0;
    $dNewPairs = [];
    $vStmt = $this->vDb->prepare(
      'INSERT INTO app_expenses (center_id, supplier_id, expense_date, invoice_ref, concept, subtotal, tax_amount, total_amount, created_utc) VALUES (?, ?, ?, ?, ?, 0, 0, 0, ?)'
    );
    foreach ($ldRows as $dRow) {
      $vSrc = (string)$dRow['NumGasto'];
      if (isset($dMap[$vSrc])) {
        continue;
      }
      $vStmt->execute([
        $this->mCenterId($dRow['IdCentro'] ?? null),
        isset($dRow['IdProveed']) ? ($dSupMap[(string)$dRow['IdProveed']] ?? null) : null,
        $this->mCleanDate((string)($dRow['FecGasto'] ?? ''), $vToday) ?? $vToday,
        $this->mTrunc((string)($dRow['NumFactura'] ?? ''), 80),
        $this->mTrunc((string)($dRow['Descripcio'] ?? ''), 255) ?: ('Expense #' . $vSrc),
        $vNow,
      ]);
      $dNewPairs[$vSrc] = (int)$this->vDb->lastInsertId();
      $vCount++;
    }
    $this->mSaveIdMap('expense', $dNewPairs, $vNow);
    return $vCount;
  }

  private function mImportPrescriptions(string $pDb, string $pPref): int {
    $dMap = $this->mLoadIdMap('prescription');
    if (!$this->mTableExists($pDb, $pPref . 'RecetasDet') || !$this->mTableExists($pDb, $pPref . 'RecetasCab')) {
      return 0;
    }

    $dPatMap = $this->dMaps['patient'] ?? [];
    $dProfMap = $this->dMaps['professional'] ?? [];
    $ldRows = $this->vDb->query(
      "SELECT d.IdRecetaDet, d.IdPac, d.DescFarmaco, d.Posologia, d.Unidades, d.Pauta, d.Duracion, c.Fecha, c.IdCol, c.IdCentro, c.Anulada "
      . "FROM `{$pDb}`.`{$pPref}RecetasDet` d "
      . "LEFT JOIN `{$pDb}`.`{$pPref}RecetasCab` c ON c.IdRecetaIdent = d.IdReceta "
      . 'ORDER BY d.IdRecetaDet ASC'
    )->fetchAll(PDO::FETCH_ASSOC);

    $vNow = Clock::mNowUtc();
    $vToday = Clock::mTodayUtc();
    $vCount = 0;
    $aCols = ['patient_id', 'center_id', 'professional_id', 'prescription_date', 'medication', 'dosage', 'units', 'instructions', 'status', 'created_utc'];
    $lBatch = [];
    $aSrcIds = [];

    $this->vDb->beginTransaction();
    try {
      foreach ($ldRows as $dRow) {
        $vSrc = (string)$dRow['IdRecetaDet'];
        if (isset($dMap[$vSrc])) {
          continue;
        }
        $vPatId = $dPatMap[(string)$dRow['IdPac']] ?? null;
        if ($vPatId === null) {
          continue;
        }
        $vInst = trim(implode(' — ', array_filter([
          trim((string)($dRow['Pauta'] ?? '')),
          trim((string)($dRow['Duracion'] ?? '')),
        ])));

        $lBatch[] = [
          $vPatId,
          $this->mCenterId($dRow['IdCentro'] ?? null),
          isset($dRow['IdCol']) ? ($dProfMap[(string)$dRow['IdCol']] ?? null) : null,
          $this->mCleanDate((string)($dRow['Fecha'] ?? ''), $vToday) ?? $vToday,
          $this->mTrunc((string)($dRow['DescFarmaco'] ?? ''), 255) ?: 'Medication',
          $this->mTrunc((string)($dRow['Posologia'] ?? ''), 255),
          $this->mTrunc((string)($dRow['Unidades'] ?? ''), 64),
          $this->mTrunc($vInst, 65000),
          empty($dRow['Anulada']) ? 'active' : 'cancelled',
          $vNow,
        ];
        $aSrcIds[] = $vSrc;

        if (count($lBatch) >= self::cChunkSize) {
          $vCount += $this->mFlushMappedBatch('app_prescriptions', $aCols, $lBatch, $aSrcIds, 'prescription', $dMap, $vNow, false);
          $lBatch = [];
          $aSrcIds = [];
        }
      }
      if (!empty($lBatch)) {
        $vCount += $this->mFlushMappedBatch('app_prescriptions', $aCols, $lBatch, $aSrcIds, 'prescription', $dMap, $vNow, false);
      }
      $this->vDb->commit();
    } catch (\Throwable $vError) {
      if ($this->vDb->inTransaction()) {
        $this->vDb->rollBack();
      }
      throw $vError;
    } finally {
    }
    return $vCount;
  }

  /** @return array<int, array{treatment_src_id:int, code:string, name:string}> */
  private function mLoadTreatmentTariffLookup(string $pDb, string $pPref): array {
    $dOut = [];
    if (!$this->mTableExists($pDb, $pPref . 'Tratamientos_Tarifas') || !$this->mTableExists($pDb, $pPref . 'Tratamientos')) {
      return $dOut;
    }
    $ldRows = $this->vDb->query(
      "SELECT tt.IdTratamientoTarifa, tr.IdTratamiento, COALESCE(NULLIF(tt.CodTto, ''), tr.Codigo, '') AS code, tr.DescripMed AS name "
      . "FROM `{$pDb}`.`{$pPref}Tratamientos_Tarifas` tt "
      . "JOIN `{$pDb}`.`{$pPref}Tratamientos` tr ON tr.IdTratamiento = tt.IdTratamiento"
    )->fetchAll(PDO::FETCH_ASSOC);
    foreach ($ldRows as $dR) {
      $dOut[(int)$dR['IdTratamientoTarifa']] = [
        'treatment_src_id' => (int)$dR['IdTratamiento'],
        'code' => (string)($dR['code'] ?? ''),
        'name' => (string)($dR['name'] ?? ''),
      ];
    }
    return $dOut;
  }

  /** @return array<string, int> */
  private function mBuildClientToPatientMap(string $pDb, string $pPref): array {
    $dOut = [];
    $dPatMap = $this->dMaps['patient'] ?? [];
    if ($this->mTableExists($pDb, $pPref . 'Pacientes')) {
      $ldRows = $this->vDb->query("SELECT IdPac, IdCli FROM `{$pDb}`.`{$pPref}Pacientes` WHERE IdCli IS NOT NULL AND IdCli > 0")->fetchAll(PDO::FETCH_ASSOC);
      foreach ($ldRows as $dR) {
        $vPatId = $dPatMap[(string)$dR['IdPac']] ?? null;
        if ($vPatId !== null) {
          $dOut[(string)$dR['IdCli']] = $vPatId;
        }
      }
    }
    if ($this->mTableExists($pDb, $pPref . 'PacCli')) {
      $ldRows = $this->vDb->query("SELECT IdPac, IdCli FROM `{$pDb}`.`{$pPref}PacCli`")->fetchAll(PDO::FETCH_ASSOC);
      foreach ($ldRows as $dR) {
        $vCli = (string)$dR['IdCli'];
        if (!isset($dOut[$vCli])) {
          $vPatId = $dPatMap[(string)$dR['IdPac']] ?? null;
          if ($vPatId !== null) {
            $dOut[$vCli] = $vPatId;
          }
        }
      }
    }
    return $dOut;
  }

  /** @return array<string, int> */
  private function mBuildPaymentToPatientFallback(string $pDb, string $pPref): array {
    $dOut = [];
    if (!$this->mTableExists($pDb, $pPref . 'DeudaPago') || !$this->mTableExists($pDb, $pPref . 'DeudaCli')) {
      return $dOut;
    }
    $dPatMap = $this->dMaps['patient'] ?? [];
    $ldRows = $this->vDb->query(
      "SELECT dp.IdPagoCli, MIN(dc.IdPac) AS IdPac "
      . "FROM `{$pDb}`.`{$pPref}DeudaPago` dp "
      . "JOIN `{$pDb}`.`{$pPref}DeudaCli` dc ON dc.IdDeudaCli = dp.IdDeudaCli "
      . 'WHERE dc.IdPac IS NOT NULL GROUP BY dp.IdPagoCli'
    )->fetchAll(PDO::FETCH_ASSOC);
    foreach ($ldRows as $dR) {
      $vPatId = $dPatMap[(string)$dR['IdPac']] ?? null;
      if ($vPatId !== null) {
        $dOut[(string)$dR['IdPagoCli']] = $vPatId;
      }
    }
    return $dOut;
  }

  /**
   * @param array<int, string> $aCols
   * @param array<int, array<int, mixed>> $lRows
   * @param array<int, string> $aSrcIds
   * @param array<string, int> $dMap
   */
  private function mFlushMappedBatch(
    string $pTable,
    array $aCols,
    array $lRows,
    array $aSrcIds,
    string $pEntity,
    array &$dMap,
    string $pNow,
    bool $pKeepInMemory = true
  ): int {
    $vN = count($lRows);
    if ($vN === 0) {
      return 0;
    }
    $vColList = implode(', ', $aCols);
    $vRowPh = '(' . implode(', ', array_fill(0, count($aCols), '?')) . ')';
    $vSql = "INSERT INTO `{$pTable}` ({$vColList}) VALUES " . implode(', ', array_fill(0, $vN, $vRowPh));
    $aFlat = [];
    foreach ($lRows as $aRow) {
      foreach ($aRow as $vVal) {
        $aFlat[] = $vVal;
      }
    }
    $vStmt = $this->vDb->prepare($vSql);
    $vStmt->execute($aFlat);
    $vFirstId = (int)$this->vDb->lastInsertId();

    $dPairs = [];
    for ($vI = 0; $vI < $vN; $vI++) {
      $vTargetId = $vFirstId + $vI;
      $vSrc = $aSrcIds[$vI];
      $dPairs[$vSrc] = $vTargetId;
      if ($pKeepInMemory) {
        $dMap[$vSrc] = $vTargetId;
      }
    }
    $this->mSaveIdMap($pEntity, $dPairs, $pNow);
    return $vN;
  }

  /**
   * @param array<int, string> $aCols
   * @param array<int, array<int, mixed>> $lRows
   */
  private function mBulkInsertIgnore(string $pTable, array $aCols, array $lRows): int {
    $vN = count($lRows);
    if ($vN === 0) {
      return 0;
    }
    $vColList = implode(', ', $aCols);
    $vRowPh = '(' . implode(', ', array_fill(0, count($aCols), '?')) . ')';
    $vSql = "INSERT IGNORE INTO `{$pTable}` ({$vColList}) VALUES " . implode(', ', array_fill(0, $vN, $vRowPh));
    $aFlat = [];
    foreach ($lRows as $aRow) {
      foreach ($aRow as $vVal) {
        $aFlat[] = $vVal;
      }
    }
    $vStmt = $this->vDb->prepare($vSql);
    $vStmt->execute($aFlat);
    return $vStmt->rowCount();
  }

  /** @param array<string, array<int, mixed>> $dUpdates */
  private function mFlushOdontogram(array $dUpdates): void {
    $lChunks = array_chunk(array_values($dUpdates), self::cChunkSize);
    foreach ($lChunks as $lChunk) {
      $vN = count($lChunk);
      $vSql = 'INSERT INTO app_odontogram_teeth (patient_id, tooth_fdi, condition_code, notes, updated_utc) VALUES '
        . implode(', ', array_fill(0, $vN, '(?, ?, ?, ?, ?)'))
        . ' ON DUPLICATE KEY UPDATE condition_code = VALUES(condition_code), notes = VALUES(notes), updated_utc = VALUES(updated_utc)';
      $aFlat = [];
      foreach ($lChunk as $aRow) {
        foreach ($aRow as $vVal) {
          $aFlat[] = $vVal;
        }
      }
      $this->vDb->prepare($vSql)->execute($aFlat);
    }
  }

  /** @param array<string, int> $dPairs */
  private function mSaveIdMap(string $pEntity, array $dPairs, string $pNow): void {
    if (empty($dPairs)) {
      return;
    }
    $lRows = [];
    foreach ($dPairs as $vSrc => $vTgt) {
      $lRows[] = [$pEntity, (string)$vSrc, $vTgt, $pNow];
      if (count($lRows) >= self::cChunkSize) {
        $this->mBulkInsertIgnore('app_gesden_id_map', ['entity_type', 'source_id', 'target_id', 'imported_utc'], $lRows);
        $lRows = [];
      }
    }
    if (!empty($lRows)) {
      $this->mBulkInsertIgnore('app_gesden_id_map', ['entity_type', 'source_id', 'target_id', 'imported_utc'], $lRows);
    }
  }

  /** @return array<string, int> */
  private function mLoadIdMap(string $pEntity): array {
    $vStmt = $this->vDb->prepare('SELECT source_id, target_id FROM app_gesden_id_map WHERE entity_type = ?');
    $vStmt->execute([$pEntity]);
    $dOut = [];
    while ($dRow = $vStmt->fetch(PDO::FETCH_ASSOC)) {
      $dOut[(string)$dRow['source_id']] = (int)$dRow['target_id'];
    }
    return $dOut;
  }

  private function mDetectPrefix(string $pDb): ?string {
    foreach (['legacy_', ''] as $vPref) {
      foreach (self::cRequiredMarkers as $vTbl) {
        if ($this->mTableExists($pDb, $vPref . $vTbl)) {
          return $vPref;
        }
      }
    }
    return null;
  }

  private function mTableExists(string $pDb, string $pTable): bool {
    $vStmt = $this->vDb->prepare(
      'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?'
    );
    $vStmt->execute([$pDb, $pTable]);
    return ((int)$vStmt->fetchColumn()) > 0;
  }

  private function mSanitizeIdentifier(string $pName): string {
    $vClean = trim($pName);
    if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $vClean)) {
      throw new DomainError('gesden_err_invalid_source', ['source' => $vClean], 422);
    }
    return $vClean;
  }

  private function mCenterId(mixed $pSrcCenter): int {
    if ($pSrcCenter === null) {
      return 1;
    }
    return $this->dMaps['center'][(string)$pSrcCenter] ?? 1;
  }

  private function mEnsureUniqueCode(string $pTable, string $pCol, string $pCode, string $pSuffix, int $pMax): string {
    $vCandidate = $this->mTrunc($pCode, $pMax) ?: ('X-' . $pSuffix);
    $vStmt = $this->vDb->prepare("SELECT COUNT(*) FROM `{$pTable}` WHERE `{$pCol}` = ?");
    $vStmt->execute([$vCandidate]);
    if (((int)$vStmt->fetchColumn()) === 0) {
      return $vCandidate;
    }
    return $this->mTrunc($vCandidate . '-' . $pSuffix, $pMax) ?: ('X-' . $pSuffix);
  }

  /** @return array<int, string> */
  private function mDecodeAdultTeeth(mixed $pMask): array {
    if ($pMask === null || $pMask === '' || (float)$pMask <= 0) {
      return [];
    }
    $vMask = (int)$pMask;
    $aOut = [];
    for ($vT = 11; $vT <= 18; $vT++) {
      if (($vMask & ((1 << ($vT - 11)) * 16777216)) !== 0) $aOut[] = (string)$vT;
    }
    for ($vT = 21; $vT <= 28; $vT++) {
      if (($vMask & ((1 << (28 - $vT)) * 65536)) !== 0) $aOut[] = (string)$vT;
    }
    for ($vT = 31; $vT <= 38; $vT++) {
      if (($vMask & (1 << (38 - $vT))) !== 0) $aOut[] = (string)$vT;
    }
    for ($vT = 41; $vT <= 48; $vT++) {
      if (($vMask & ((1 << ($vT - 41)) * 256)) !== 0) $aOut[] = (string)$vT;
    }
    return $aOut;
  }

  private function mCleanDate(?string $pRaw, ?string $pFallback): ?string {
    $vStr = trim((string)$pRaw);
    if ($vStr === '') {
      return $pFallback;
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $vStr, $lM)) {
      $vY = (int)$lM[1];
      $vMo = (int)$lM[2];
      $vD = (int)$lM[3];
      if ($vY >= 1900 && $vY <= 2100 && checkdate($vMo, $vD, $vY)) {
        return sprintf('%04d-%02d-%02d', $vY, $vMo, $vD);
      }
    }
    if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})/', $vStr, $lM)) {
      $vD = (int)$lM[1];
      $vMo = (int)$lM[2];
      $vY = (int)$lM[3];
      if ($vY >= 1900 && $vY <= 2100 && checkdate($vMo, $vD, $vY)) {
        return sprintf('%04d-%02d-%02d', $vY, $vMo, $vD);
      }
    }
    return $pFallback;
  }

  private function mOleDateToYmd(?int $pDays): ?string {
    if ($pDays === null || $pDays < 1 || $pDays > 100000) {
      return null;
    }
    $vBase = new \DateTimeImmutable('1899-12-30', new \DateTimeZone('UTC'));
    return $vBase->modify('+' . $pDays . ' days')->format('Y-m-d');
  }

  private function mSecondsToTime(?int $pSec): string {
    $vS = max(0, min(86399, (int)$pSec));
    $vH = intdiv($vS, 3600);
    $vM = intdiv($vS % 3600, 60);
    $vRem = $vS % 60;
    return sprintf('%02d:%02d:%02d', $vH, $vM, $vRem);
  }

  private function mMoney(mixed $pVal): float {
    if ($pVal === null || $pVal === '') {
      return 0.0;
    }
    $vClean = str_replace(',', '.', trim((string)$pVal));
    if (!is_numeric($vClean)) {
      return 0.0;
    }
    return round((float)$vClean, 2);
  }

  private function mTrunc(?string $pVal, int $pMax): ?string {
    $vTrim = trim((string)$pVal);
    if ($vTrim === '') {
      return null;
    }
    if (function_exists('mb_substr')) {
      return mb_substr($vTrim, 0, $pMax, 'UTF-8');
    }
    return substr($vTrim, 0, $pMax);
  }

  private function mStartRun(string $pUser, string $pMode, string $pLabel, bool $pDryRun): int {
    $vStmt = $this->vDb->prepare(
      'INSERT INTO app_gesden_import_runs (started_utc, initiated_by, source_mode, source_label, dry_run, status) VALUES (?, ?, ?, ?, ?, ?)'
    );
    $vStmt->execute([Clock::mNowUtc(), $pUser, $pMode, $this->mTrunc($pLabel, 255) ?: $pMode, $pDryRun ? 1 : 0, 'running']);
    return (int)$this->vDb->lastInsertId();
  }

  /** @param array<string, int>|null $dCounts */
  private function mFinishRun(int $pRunId, string $pStatus, ?array $dCounts, ?string $pSummary, ?string $pError): void {
    try {
      $vStmt = $this->vDb->prepare(
        'UPDATE app_gesden_import_runs SET finished_utc = ?, status = ?, counts_json = ?, summary_text = ?, error_text = ? WHERE id = ?'
      );
      $vStmt->execute([
        Clock::mNowUtc(),
        $pStatus,
        $dCounts !== null ? json_encode($dCounts, JSON_UNESCAPED_UNICODE) : null,
        $pSummary,
        $pError !== null ? $this->mTrunc($pError, 4000) : null,
        $pRunId,
      ]);
    } catch (\Throwable $vIgnored) {
    } finally {
    }
  }

  /** @param array<string, int> $dCounts */
  private function mFormatSummary(array $dCounts, bool $pDryRun): string {
    $lParts = [];
    foreach (['patients', 'clinical_entries', 'budgets', 'budget_lines', 'payments', 'documents', 'appointments', 'recalls', 'lab_shipments'] as $vK) {
      if (isset($dCounts[$vK])) {
        $lParts[] = $vK . '=' . $dCounts[$vK];
      }
    }
    return ($pDryRun ? '[DRY-RUN] ' : '') . implode(', ', $lParts);
  }
}
