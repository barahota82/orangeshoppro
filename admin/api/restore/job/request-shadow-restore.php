<?php

declare(strict_types=1);

require_once __DIR__ . '/../_bootstrap.php';
require_once dirname(__DIR__, 4) . '/includes/backup/restore/restore_center_orchestrator.php';

restore_admin_api_require_post();

try {
    $admin = restore_admin_api_admin();
    $pdo = restore_admin_api_pdo();
    orange_restore_admin_require_view($admin, $pdo);

    $data = restore_admin_api_json_body();
    restore_admin_api_require_csrf($data);

    $jobId = trim((string) ($data['job_id'] ?? $data['id'] ?? ''));
    if ($jobId === '') {
        json_response(['success' => false, 'code' => 'invalid_job_id', 'message' => 'Invalid restore job id.'], 422);
    }

    $projectRoot = restore_admin_api_project_root();
    $ctx = orange_restore_admin_context($projectRoot);
    $result = orange_restore_admin_fw_request_shadow_restore(
        $ctx['backup_root'],
        $ctx['work_root'],
        $admin,
        $pdo,
        $jobId
    );

    $username = trim((string) ($admin['username'] ?? $admin['display_name'] ?? 'admin')) ?: 'admin';
    $result = orange_restore_center_attach_verified_schedule(
        $projectRoot,
        (string) $ctx['work_root'],
        $jobId,
        'shadow_db',
        $username,
        $result
    );

    $scheduled = !empty($result['scheduled']);
    $bootstrapAcked = !empty($result['bootstrap_acked']);
    $idempotent = (bool) ($result['idempotent'] ?? false);
    $message = (string) ($result['message'] ?? '');
    // Owner F: "started" only after bootstrap/readiness ack — never on bare spawn.
    if ($idempotent) {
        $message = $message !== ''
            ? $message
            : 'استعادة قاعدة الظل قيد التنفيذ أو مكتملة مسبقاً.';
    } elseif ($scheduled && $bootstrapAcked) {
        $message = 'تم بدء استعادة قاعدة الظل بعد تأكيد الإقلاع. يمكنك مغادرة الصفحة، وسيستمر التنفيذ.';
    } elseif ($message === '' || str_contains($message, 'CLI') || str_contains($message, 'php scripts')) {
        $message = $scheduled
            ? 'تم بدء استعادة قاعدة الظل بعد تأكيد الإقلاع.'
            : 'تعذر بدء استعادة قاعدة الظل.';
    }

    json_response([
        'success' => true,
        'read_only_execution' => true,
        'execution_started' => false,
        'production_touched' => false,
        'scheduled' => $scheduled,
        'bootstrap_acked' => $bootstrapAcked,
        'attempt_id' => (string) ($result['attempt_id'] ?? ''),
        'detached' => !empty($result['detached']),
        'cli_needed' => false,
        'cli_command' => '',
        'operator_action_required' => false,
        'idempotent' => $idempotent,
        'active_attempt_class' => (string) ($result['active_attempt_class'] ?? ''),
        'job' => $result['job'] ?? null,
        'meta' => $result['meta'] ?? null,
        'pid' => (int) ($result['pid'] ?? 0),
        'csrf_token' => orange_backup_admin_csrf_token(),
        'message' => $message,
        'warning' => 'استعادة قاعدة الظل فقط — قاعدة الإنتاج لن تُعدَّل.',
    ]);
} catch (Throwable $e) {
    $code = trim($e->getMessage());
    $status = 422;
    if ($code === 'country_production_restore_not_enabled') {
        $status = 403;
    }
    $isOrchestration = $code !== '' && (
        str_starts_with($code, 'restore_center_')
        || str_starts_with($code, 'STEP7_')
        || $code === 'php_cli_binary_unavailable'
        || $code === 'Restore work root unavailable.'
    );
    if ($isOrchestration) {
        $safeCode = orange_restore_center_step7_classify_start_failure($code);
        // ACTIVE after own request must not be returned as hard failure when same attempt exists —
        // attach_verified_schedule already converts claim-active to idempotent success.
        // Remaining ACTIVE here means a true control conflict before request acceptance.
        $safe = orange_restore_center_step7_operator_reason_ar($safeCode);
        $probeFailure = $safeCode === ORANGE_RESTORE_STEP7_PROCESS_INSPECTION_UNAVAILABLE
            && $e instanceof OrangeRestoreStep7ProcessInspectionException ? $e->probeFailure : null;
        if ($probeFailure !== null) {
            $safe .= ' [probe=' . $probeFailure['category']
                . '; elapsed_ms=' . ($probeFailure['elapsed_ms'] ?? 'unknown')
                . '; exit=' . ($probeFailure['exit_code'] ?? 'unknown') . ']';
            if (isset($probeFailure['probe_reason'])) {
                $safe .= ' [reason=' . $probeFailure['probe_reason']
                    . '; hresult=' . ($probeFailure['hresult'] ?? 'unknown')
                    . '; native=' . ($probeFailure['native_error_code'] ?? 'unknown') . ']';
            }
        }
        $response = [
            'success' => false,
            'code' => $safeCode,
            'internal_code' => str_starts_with($code, 'STEP7_') ? $safeCode : $code,
            'message' => $safe,
            'execution_started' => false,
            'production_touched' => false,
            'scheduled' => false,
            'cli_needed' => false,
            'cli_command' => '',
            'csrf_token' => orange_backup_admin_csrf_token(),
        ];
        if ($probeFailure !== null) {
            $response['process_probe_failure'] = $probeFailure;
        }
        json_response($response, $status);
    }
    $safe = function_exists('orange_restore_shadow_operator_message_ar')
        ? orange_restore_shadow_operator_message_ar($code)
        : orange_restore_admin_safe_message($e);
    json_response([
        'success' => false,
        'code' => $code !== '' ? $code : 'shadow_restore_request_failed',
        'message' => $safe !== '' ? $safe : 'تعذر بدء استعادة قاعدة الظل.',
        'execution_started' => false,
        'production_touched' => false,
        'scheduled' => false,
        'cli_needed' => false,
        'cli_command' => '',
        'csrf_token' => orange_backup_admin_csrf_token(),
    ], $status);
}
