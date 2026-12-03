<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../../../includes/catalog_schema.php';
require_once __DIR__ . '/../../../includes/backup/restore/restore_path_schema_guard.php';
require_once __DIR__ . '/../../../includes/backup/backup_pre_restore_anchor_contract.php';
require_once __DIR__ . '/../../../includes/backup/restore_admin.php';

restore_admin_api_begin_json_only();

// OR-REVIEW-045: new bootstrap + old config must not reach require_admin_api (that call runs ensure).
if (!function_exists('orange_config_restore_readiness_precedes_ensure')
    || orange_config_restore_readiness_precedes_ensure() !== true) {
    json_response([
        'success' => false,
        'code' => 'restore_config_incompatible',
        'message' => 'مسار الاستعادة غير متوافق مع نسخة الإعداد الحالية. لم يُشغَّل ترحيل المخطط.',
    ], 503);
}

// New entry must not call an old adapter/service. Those launch the new CLI as an ordinary backup.
$orangeRestoreApiRel = orange_admin_restore_api_relative_script();
if ($orangeRestoreApiRel === 'job/request-pre-restore-backup.php'
    && !orange_backup_pre_restore_installed_chain_compatible(dirname(__DIR__, 3))) {
    json_response([
        'success' => false,
        'code' => 'pre_restore_chain_incompatible',
        'message' => 'سلسلة النسخة قبل الاستعادة غير متوافقة. لم يُطلق النسخ ولم يُنفَّذ تنظيف أو تصدير.',
    ], 503);
}

require_admin_api();

function restore_admin_api_begin_json_only(): void
{
    static $started = false;
    if ($started) {
        return;
    }
    $started = true;

    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }

    if (ob_get_level() === 0) {
        ob_start();
    }

    register_shutdown_function('restore_admin_api_json_shutdown_guard');
}

function restore_admin_api_json_shutdown_guard(): void
{
    if (defined('ORANGE_JSON_RESPONSE_EMITTED')) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        return;
    }

    $buffer = '';
    while (ob_get_level() > 0) {
        $buffer .= (string) ob_get_clean();
    }
    if ($buffer === '') {
        return;
    }

    $excerpt = substr(preg_replace('/\s+/u', ' ', $buffer) ?? $buffer, 0, 500);
    error_log('[orange restore admin api] non-json response suppressed (' . strlen($buffer) . ' bytes): ' . $excerpt);

    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
    }

    echo json_encode([
        'success' => false,
        'message' => 'حدث خطأ غير متوقع',
    ], JSON_UNESCAPED_UNICODE);
}

function restore_admin_api_project_root(): string
{
    return dirname(__DIR__, 3);
}

/**
 * @return array<string, mixed>
 */
function restore_admin_api_admin(): array
{
    $admin = $GLOBALS['orange_admin_active_record'] ?? null;
    if (!is_array($admin)) {
        throw new RuntimeException('Admin session missing.');
    }

    return $admin;
}

function restore_admin_api_pdo(): PDO
{
    // Share the PDO established by require_admin_api() / page header — never re-ensure via fallback.
    if (isset($GLOBALS['orangeAdminPdo']) && $GLOBALS['orangeAdminPdo'] instanceof PDO) {
        return $GLOBALS['orangeAdminPdo'];
    }

    $pdo = db();
    if (orange_admin_is_restore_prep_shadow_api_request() || orange_admin_restore_path_is_active()) {
        $check = orange_restore_path_assert_schema_ready($pdo);
        if (!$check['ok']) {
            json_response([
                'success' => false,
                'code' => (string) $check['code'],
                'message' => (string) $check['message'],
                'missing' => $check['missing'],
            ], 503);
        }
        $GLOBALS['orangeAdminPdo'] = $pdo;

        return $pdo;
    }

    orange_catalog_ensure_schema($pdo);
    $GLOBALS['orangeAdminPdo'] = $pdo;

    return $pdo;
}

function restore_admin_api_require_get(): void
{
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'GET') {
        json_response(['success' => false, 'message' => 'Method not allowed'], 405);
    }
}

function restore_admin_api_require_post(): void
{
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
        json_response(['success' => false, 'message' => 'Method not allowed'], 405);
    }
}

/**
 * @return array<string, mixed>
 */
function restore_admin_api_json_body(): array
{
    // Prefer once-parsed run-worker request (same data for gate + execution).
    if (isset($GLOBALS['orange_restore_run_worker_parsed']) && is_array($GLOBALS['orange_restore_run_worker_parsed'])) {
        $parsed = $GLOBALS['orange_restore_run_worker_parsed'];
        if (isset($parsed['data']) && is_array($parsed['data'])) {
            return $parsed['data'];
        }
    }
    if (function_exists('orange_restore_path_run_worker_parse_request_once')
        && orange_admin_restore_api_relative_script() === 'job/run-worker.php') {
        return orange_restore_path_run_worker_parse_request_once()['data'];
    }

    $data = get_json_input();
    if (is_array($data) && $data !== []) {
        return $data;
    }
    if ($_POST !== []) {
        return $_POST;
    }

    return [];
}

function restore_admin_api_require_csrf(array $data): void
{
    $token = (string) ($data['csrf_token'] ?? $data['_csrf'] ?? '');
    orange_backup_admin_verify_csrf($token);
}
