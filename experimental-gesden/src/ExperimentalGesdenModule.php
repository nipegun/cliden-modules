<?php

declare(strict_types=1);

namespace CliDenModules\ExperimentalGesden;

use CliDen\Core\{AuditLogger, ModuleInterface};
use CliDen\Support\{Actor, Clock, DomainError};
use PDO;

final class ExperimentalGesdenModule implements ModuleInterface {
  /** @var array<int, string> */
  private const cAllowedStatuses = ['pending', 'in_progress', 'ready_to_graduate', 'graduated'];

  /** @var array<int, string> */
  private const cScaffoldedRoutes = [
    'clinical/',
    'commissions/',
    'vouchers/',
    'campaigns/',
    'inventory/',
    'insurers/',
    'reports/',
    'reception/',
  ];

  public function mId(): string {
    return 'experimental-gesden';
  }

  public function mMenuItems(): array {
    return [
      ['section' => 'system', 'label_key' => 'exp_gesden_menu', 'path' => '', 'admin_only' => true],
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
    if (!$pActor->mIsAdmin()) {
      throw new DomainError('forbidden', [], 403);
    }

    try {
      if ($pSubPath === '' || $pSubPath === 'index/') {
        if ($pMethod === 'POST') {
          $vId = (int)($pInput['id'] ?? 0);
          $vStatus = (string)($pInput['status'] ?? 'pending');
          $vNotes = trim((string)($pInput['notes'] ?? ''));
          if ($vId > 0 && in_array($vStatus, self::cAllowedStatuses, true)) {
            $vStmt = $pDb->prepare('UPDATE app_exp_gesden_workstreams SET status = ?, notes = ?, updated_utc = ? WHERE id = ?');
            $vStmt->execute([$vStatus, $vNotes !== '' ? $vNotes : null, Clock::mNowUtc(), $vId]);
            (new AuditLogger($pDb))->mLog($pActor, 'experimental_gesden.update_workstream', 'experimental-gesden', (string)$vId, ['status' => $vStatus]);
          }
          return ['redirect' => $pBase . '/modules/experimental-gesden/?saved=1'];
        }

        $vDest = trim((string)($pQuery['dest'] ?? ''));
        if ($vDest !== '') {
          $vStmt = $pDb->prepare('SELECT * FROM app_exp_gesden_workstreams WHERE target_destination = ? ORDER BY id ASC');
          $vStmt->execute([$vDest]);
          $ldRows = $vStmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
          $ldRows = $pDb->query('SELECT * FROM app_exp_gesden_workstreams ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
        }

        $dSummary = ['pending' => 0, 'in_progress' => 0, 'ready_to_graduate' => 0, 'graduated' => 0];
        foreach ($pDb->query('SELECT status, COUNT(*) AS n FROM app_exp_gesden_workstreams GROUP BY status')->fetchAll(PDO::FETCH_ASSOC) as $dS) {
          $vKey = (string)$dS['status'];
          if (isset($dSummary[$vKey])) {
            $dSummary[$vKey] = (int)$dS['n'];
          }
        }

        return [
          'absolute_template' => $pModuleDir . '/views/workbench.php',
          'title' => 'exp_gesden_title',
          'trail' => ['menu_system', 'exp_gesden_menu'],
          'data' => [
            'rows' => $ldRows,
            'summary' => $dSummary,
            'filter_dest' => $vDest,
            'saved' => !empty($pQuery['saved']),
            'statuses' => self::cAllowedStatuses,
          ],
        ];
      }

      if (in_array($pSubPath, self::cScaffoldedRoutes, true)) {
        $vStmt = $pDb->prepare('SELECT * FROM app_exp_gesden_workstreams WHERE route_subpath = ? LIMIT 1');
        $vStmt->execute([$pSubPath]);
        $dWorkstream = $vStmt->fetch(PDO::FETCH_ASSOC) ?: [
          'slug' => trim($pSubPath, '/'),
          'area' => 'experimental',
          'title' => trim($pSubPath, '/'),
          'target_destination' => 'core',
          'status' => 'pending',
          'notes' => '',
        ];
        return [
          'absolute_template' => $pModuleDir . '/views/subroute.php',
          'title' => 'exp_gesden_title',
          'trail' => ['menu_system', 'exp_gesden_menu'],
          'data' => ['workstream' => $dWorkstream],
        ];
      }

      return null;
    } catch (\Throwable $vError) {
      throw $vError;
    } finally {
    }
  }
}
