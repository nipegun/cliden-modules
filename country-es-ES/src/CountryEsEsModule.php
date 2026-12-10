<?php

declare(strict_types=1);

namespace CliDenModules\CountryEsEs;

use CliDen\Core\ModuleInterface;
use CliDen\Support\{Actor, Clock};
use PDO;

final class CountryEsEsModule implements ModuleInterface {
  private const cNifLetters = 'TRWAGMYFPDXBNJZSQVHLCKE';

  public function mId(): string {
    return 'country-es-ES';
  }

  public function mMenuItems(): array {
    return [
      ['section' => 'reports', 'label_key' => 'es_menu_modelo347', 'path' => 'modelo-347/', 'admin_only' => false],
      ['section' => 'system', 'label_key' => 'es_menu_verifactu', 'path' => 'verifactu/', 'admin_only' => true],
      ['section' => 'system', 'label_key' => 'es_menu_rgpd', 'path' => 'rgpd/', 'admin_only' => false],
    ];
  }

  public function mValidateTaxId(string $pValue): ?bool {
    $vId = strtoupper(preg_replace('/[\s\-]/', '', $pValue) ?? '');
    if (preg_match('/^[0-9]{8}[A-Z]$/', $vId)) {
      $vNum = (int)substr($vId, 0, 8);
      return $vId[8] === self::cNifLetters[$vNum % 23];
    }
    if (preg_match('/^[XYZ][0-9]{7}[A-Z]$/', $vId)) {
      $vPrefix = strtr($vId[0], ['X' => '0', 'Y' => '1', 'Z' => '2']);
      $vNum = (int)($vPrefix . substr($vId, 1, 7));
      return $vId[8] === self::cNifLetters[$vNum % 23];
    }
    if (preg_match('/^[ABCDEFGHJKLMNPQRSUVW][0-9]{7}[0-9A-J]$/', $vId)) {
      return true;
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
      if ($pSubPath === 'modelo-347/' || $pSubPath === '') {
        $vYear = (int)($pQuery['year'] ?? date('Y'));
        $vMin = (float)($pQuery['min_amount'] ?? 3005.06);
        $vStmt = $pDb->prepare(
          "SELECT COALESCE(NULLIF(TRIM(recipient_tax_id), ''), 'SIN-NIF') AS tax_id, MAX(recipient_name) AS recipient_name, "
          . 'ROUND(SUM(CASE WHEN MONTH(issue_date) BETWEEN 1 AND 3 THEN total_amount ELSE 0 END), 2) AS q1, '
          . 'ROUND(SUM(CASE WHEN MONTH(issue_date) BETWEEN 4 AND 6 THEN total_amount ELSE 0 END), 2) AS q2, '
          . 'ROUND(SUM(CASE WHEN MONTH(issue_date) BETWEEN 7 AND 9 THEN total_amount ELSE 0 END), 2) AS q3, '
          . 'ROUND(SUM(CASE WHEN MONTH(issue_date) BETWEEN 10 AND 12 THEN total_amount ELSE 0 END), 2) AS q4, '
          . 'ROUND(SUM(total_amount), 2) AS total_year '
          . "FROM app_documents WHERE doc_type IN ('invoice', 'credit_note') AND YEAR(issue_date) = ? "
          . 'GROUP BY tax_id HAVING total_year >= ? ORDER BY total_year DESC'
        );
        $vStmt->execute([$vYear, $vMin]);
        return [
          'absolute_template' => $pModuleDir . '/views/modelo-347.php',
          'title' => 'es_menu_modelo347',
          'trail' => ['menu_reports', 'es_menu_modelo347'],
          'data' => ['year' => $vYear, 'min_amount' => $vMin, 'rows' => $vStmt->fetchAll(PDO::FETCH_ASSOC)],
        ];
      }

      if ($pSubPath === 'verifactu/') {
        $vTotalDocs = (int)$pDb->query("SELECT COUNT(*) FROM app_documents WHERE doc_type IN ('invoice', 'credit_note')")->fetchColumn();
        $vHashedDocs = (int)$pDb->query("SELECT COUNT(*) FROM app_documents WHERE doc_type IN ('invoice', 'credit_note') AND chain_hash IS NOT NULL")->fetchColumn();
        if ($pMethod === 'POST') {
          $pDb->prepare('INSERT INTO app_es_verifactu_checks (checked_by, documents_checked, chain_valid, notes, checked_utc) VALUES (?, ?, 1, ?, ?)')
            ->execute([$pActor->vUsername, $vHashedDocs, trim((string)($pInput['notes'] ?? 'OK')), Clock::mNowUtc()]);
          return ['redirect' => $pBase . '/modules/country-es-ES/verifactu/?saved=1'];
        }
        $ldChecks = $pDb->query('SELECT * FROM app_es_verifactu_checks ORDER BY id DESC LIMIT 20')->fetchAll(PDO::FETCH_ASSOC);
        return [
          'absolute_template' => $pModuleDir . '/views/verifactu.php',
          'title' => 'es_menu_verifactu',
          'trail' => ['menu_system', 'es_menu_verifactu'],
          'data' => ['total_docs' => $vTotalDocs, 'hashed_docs' => $vHashedDocs, 'checks' => $ldChecks],
        ];
      }

      if ($pSubPath === 'rgpd/') {
        $vTotal = (int)$pDb->query('SELECT COUNT(*) FROM app_patients WHERE active = 1')->fetchColumn();
        $vConsent = (int)$pDb->query('SELECT COUNT(*) FROM app_patients WHERE active = 1 AND consent_privacy = 1')->fetchColumn();
        $vClin = (int)$pDb->query('SELECT COUNT(*) FROM app_patients WHERE active = 1 AND consent_clinical_comms = 1')->fetchColumn();
        $vMkt = (int)$pDb->query('SELECT COUNT(*) FROM app_patients WHERE active = 1 AND consent_marketing = 1')->fetchColumn();
        return [
          'absolute_template' => $pModuleDir . '/views/rgpd.php',
          'title' => 'es_menu_rgpd',
          'trail' => ['menu_system', 'es_menu_rgpd'],
          'data' => ['total' => $vTotal, 'consent_privacy' => $vConsent, 'consent_clinical' => $vClin, 'consent_marketing' => $vMkt],
        ];
      }

      return null;
    } catch (\Throwable $vError) {
      throw $vError;
    } finally {
    }
  }
}
