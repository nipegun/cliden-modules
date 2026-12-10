<?php

declare(strict_types=1);

namespace CliDenModules\CountryEsAr;

use CliDen\Core\ModuleInterface;
use CliDen\Support\{Actor, Clock};
use PDO;

final class CountryEsArModule implements ModuleInterface {
  public function mId(): string {
    return 'country-es-AR';
  }

  public function mMenuItems(): array {
    return [
      ['section' => 'reports', 'label_key' => 'ar_menu_libro_iva', 'path' => 'libro-iva/', 'admin_only' => false],
      ['section' => 'catalog', 'label_key' => 'ar_menu_obras_sociales', 'path' => 'obras-sociales/', 'admin_only' => false],
      ['section' => 'system', 'label_key' => 'ar_menu_ley25326', 'path' => 'ley-25326/', 'admin_only' => false],
    ];
  }

  public function mValidateTaxId(string $pValue): ?bool {
    $vDigits = preg_replace('/\D/', '', $pValue) ?? '';
    if (strlen($vDigits) >= 7 && strlen($vDigits) <= 8) {
      return true; // DNI
    }
    if (strlen($vDigits) === 11) {
      $aWeights = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];
      $vSum = 0;
      for ($vIdx = 0; $vIdx < 10; $vIdx++) {
        $vSum += ((int)$vDigits[$vIdx]) * $aWeights[$vIdx];
      }
      $vMod = 11 - ($vSum % 11);
      $vCheck = $vMod === 11 ? 0 : ($vMod === 10 ? 9 : $vMod);
      return $vCheck === (int)$vDigits[10];
    }
    return false;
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
    try {
      if ($pSubPath === 'libro-iva/' || $pSubPath === '') {
        $vPeriod = trim((string)($pQuery['period'] ?? date('Y-m')));
        $vStmt = $pDb->prepare(
          'SELECT * FROM app_documents WHERE LEFT(issue_date, 7) = ? ORDER BY issue_date ASC, id ASC'
        );
        $vStmt->execute([$vPeriod]);
        $ldRows = $vStmt->fetchAll(PDO::FETCH_ASSOC);
        $vTotal = array_sum(array_map(static fn(array $dR): float => (float)$dR['total_amount'], $ldRows));
        return [
          'absolute_template' => $pModuleDir . '/views/libro-iva.php',
          'title' => 'ar_menu_libro_iva',
          'trail' => ['menu_reports', 'ar_menu_libro_iva'],
          'data' => ['period' => $vPeriod, 'rows' => $ldRows, 'total' => number_format($vTotal, 2, '.', '')],
        ];
      }

      if ($pSubPath === 'obras-sociales/') {
        if ($pMethod === 'POST') {
          $vName = trim((string)($pInput['name'] ?? ''));
          if ($vName !== '') {
            $pDb->prepare('INSERT INTO app_ar_obras_sociales (rnos_code, name, cuit, plan_notes, active, created_utc) VALUES (?, ?, ?, ?, 1, ?)')
              ->execute([
                trim((string)($pInput['rnos_code'] ?? '')) ?: null,
                $vName,
                trim((string)($pInput['cuit'] ?? '')) ?: null,
                trim((string)($pInput['plan_notes'] ?? '')) ?: null,
                Clock::mNowUtc(),
              ]);
          }
          return ['redirect' => $pBase . '/modules/country-es-AR/obras-sociales/'];
        }
        return [
          'absolute_template' => $pModuleDir . '/views/obras-sociales.php',
          'title' => 'ar_menu_obras_sociales',
          'trail' => ['menu_catalog', 'ar_menu_obras_sociales'],
          'data' => ['rows' => $pDb->query('SELECT * FROM app_ar_obras_sociales ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC)],
        ];
      }

      if ($pSubPath === 'ley-25326/') {
        $vTotal = (int)$pDb->query('SELECT COUNT(*) FROM app_patients WHERE active = 1')->fetchColumn();
        $vConsent = (int)$pDb->query('SELECT COUNT(*) FROM app_patients WHERE active = 1 AND consent_privacy = 1')->fetchColumn();
        return [
          'absolute_template' => $pModuleDir . '/views/ley-25326.php',
          'title' => 'ar_menu_ley25326',
          'trail' => ['menu_system', 'ar_menu_ley25326'],
          'data' => ['total' => $vTotal, 'consent_privacy' => $vConsent],
        ];
      }

      return null;
    } catch (\Throwable $vError) {
      throw $vError;
    } finally {
    }
  }
}
