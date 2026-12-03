<?php

declare(strict_types=1);

/**
 * OR-CURSOR-024 / OR-REVIEW-043: Restore Center prep/shadow journey isolation.
 * Read-only readiness; ensure_schema exemption by explicit allowlist only.
 */

const ORANGE_RESTORE_PATH_SCHEMA_GUARD_VERSION = 4;

require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'catalog_schema.php';

/**
 * APIs that inherit ensure_schema exemption (prep / shadow / pre-restore journey only).
 *
 * @return list<string>
 */
function orange_restore_path_prep_shadow_api_allowlist(): array
{
    return [
        'list.php',
        'status.php',
        'certification.php',
        'country-dry-run-status.php',
        'country-shadow-status.php',
        'country-shadow-verify-status.php',
        'job/list.php',
        'job/view.php',
        'job/create.php',
        'job/prepare-execution.php',
        'job/dry-run.php',
        'job/dry-report.php',
        'job/execution-plan.php',
        'job/execution-contract.php',
        'job/create-approval-challenge.php',
        'job/final-approve.php',
        'job/request-pre-restore-backup.php',
        'job/pre-restore-backup.php',
        'job/request-shadow-restore.php',
        'job/shadow-restore.php',
        'job/request-shadow-smoke.php',
        'job/shadow-smoke.php',
        'job/shadow-files.php',
        'job/shadow-verification.php',
        'job/orchestrator-diagnostics.php',
        'job/run-worker.php',
    ];
}

/**
 * Prep/shadow workers. Exemption uses the execution catalog key exactly.
 * No extra aliases: shadow-db, shadow_restore, and SHADOW_DB are not catalog keys.
 *
 * @return list<string>
 */
function orange_restore_path_prep_shadow_worker_allowlist(): array
{
    return [
        'shadow_db',
        'shadow_verify',
        'shadow_files',
        'shadow_smoke',
    ];
}

function orange_admin_request_script_is_admin_index(): bool
{
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));

    return (bool) preg_match('#/admin/index\.php$#i', $script);
}

/**
 * Restore-page readiness applies only to admin/index.php after that entry
 * has resolved the page. Raw GET page= on other scripts is ignored.
 */
function orange_admin_restore_center_entry_selected(?string $resolvedPage): bool
{
    return $resolvedPage === 'restore_center' && orange_admin_request_script_is_admin_index();
}

/**
 * New config declares this marker. An older config.php does not.
 * The restore page must see a true result before calling require_admin_page().
 */
function orange_admin_restore_page_config_compatible(): bool
{
    return function_exists('orange_config_restore_readiness_precedes_ensure')
        && orange_config_restore_readiness_precedes_ensure() === true;
}

/**
 * Exact catalog key for this worker string, or null when the catalog would reject it.
 * The same return value is reused for the ensure-schema decision and for scheduling.
 */
function orange_restore_path_verified_catalog_worker(string $worker): ?string
{
    if (isset($GLOBALS['orange_restore_run_worker_verified_for'])
        && $GLOBALS['orange_restore_run_worker_verified_for'] === $worker) {
        $cached = $GLOBALS['orange_restore_run_worker_verified_key'] ?? null;

        return is_string($cached) && $cached !== '' ? $cached : null;
    }

    if (!function_exists('orange_restore_center_worker_catalog')) {
        $orchestrator = __DIR__ . '/restore_center_orchestrator.php';
        if (is_file($orchestrator)) {
            require_once $orchestrator;
        }
    }

    $verified = null;
    if (function_exists('orange_restore_center_worker_catalog')) {
        $catalog = orange_restore_center_worker_catalog();
        if (isset($catalog[$worker])) {
            $verified = $worker;
        }
    }

    $GLOBALS['orange_restore_run_worker_verified_for'] = $worker;
    $GLOBALS['orange_restore_run_worker_verified_key'] = $verified;

    return $verified;
}

function orange_admin_is_restore_center_page(string $resolvedPage): bool
{
    return $resolvedPage === 'restore_center';
}

/**
 * Resolve SCRIPT_FILENAME relative path under admin/api/restore/, or null.
 */
function orange_admin_restore_api_relative_script(): ?string
{
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
    if ($script === '') {
        return null;
    }

    $marker = '/admin/api/restore/';
    $pos = stripos($script, $marker);
    if ($pos === false) {
        if (preg_match('#/admin/api/restore$#i', $script) === 1) {
            return '';
        }

        return null;
    }

    $tail = substr($script, $pos + strlen($marker));
    $tail = str_replace('\\', '/', $tail);
    if ($tail !== '' && preg_match('#^[a-zA-Z0-9_./-]+\.php$#', $tail) !== 1) {
        return null;
    }

    return strtolower($tail);
}

function orange_admin_is_restore_admin_api_request(): bool
{
    return orange_admin_restore_api_relative_script() !== null;
}

/**
 * Prep/shadow/pre-restore journey only — allowlist; unknown/maintenance/cancel = no exemption.
 */
function orange_admin_is_restore_prep_shadow_api_request(): bool
{
    $rel = orange_admin_restore_api_relative_script();
    if ($rel === null || $rel === '') {
        return false;
    }

    $allowed = [];
    foreach (orange_restore_path_prep_shadow_api_allowlist() as $path) {
        $allowed[strtolower($path)] = true;
    }
    if (!isset($allowed[$rel])) {
        return false;
    }

    if ($rel === 'job/run-worker.php') {
        return orange_restore_path_run_worker_is_prep_shadow();
    }

    return true;
}

/**
 * Parse run-worker request once (JSON body or POST); cache for path gate + execution.
 *
 * @return array{raw:string,data:array<string,mixed>,worker:string,job_id:string,source:string}
 */
function orange_restore_path_run_worker_parse_request_once(): array
{
    if (isset($GLOBALS['orange_restore_run_worker_parsed']) && is_array($GLOBALS['orange_restore_run_worker_parsed'])) {
        /** @var array{raw:string,data:array<string,mixed>,worker:string,job_id:string,source:string} $cached */
        $cached = $GLOBALS['orange_restore_run_worker_parsed'];

        return $cached;
    }

    $raw = '';
    $data = [];
    $source = 'empty';

    if (isset($GLOBALS['orange_restore_run_worker_raw_body']) && is_string($GLOBALS['orange_restore_run_worker_raw_body'])) {
        $raw = (string) $GLOBALS['orange_restore_run_worker_raw_body'];
    } else {
        $raw = (string) file_get_contents('php://input');
        $GLOBALS['orange_restore_run_worker_raw_body'] = $raw;
    }

    if ($raw !== '') {
        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (is_array($decoded)) {
                $data = $decoded;
                $source = 'json';
            }
        } catch (Throwable) {
            $data = [];
            $source = 'json_invalid';
        }
    }

    if ($data === [] && $_POST !== []) {
        $data = $_POST;
        $source = 'post';
    }

    $worker = trim((string) ($data['worker'] ?? $data['worker_key'] ?? ''));
    $jobId = trim((string) ($data['job_id'] ?? $data['id'] ?? ''));

    $parsed = [
        'raw' => $raw,
        'data' => $data,
        'worker' => $worker,
        'job_id' => $jobId,
        'source' => $source,
    ];
    $GLOBALS['orange_restore_run_worker_parsed'] = $parsed;
    $GLOBALS['orange_restore_run_worker_key'] = $worker;

    return $parsed;
}

function orange_restore_path_run_worker_parsed_worker(): string
{
    return orange_restore_path_run_worker_parse_request_once()['worker'];
}

function orange_restore_path_run_worker_is_prep_shadow(): bool
{
    $verified = orange_restore_path_verified_catalog_worker(orange_restore_path_run_worker_parsed_worker());
    if ($verified === null) {
        return false;
    }

    return in_array($verified, orange_restore_path_prep_shadow_worker_allowlist(), true);
}

/**
 * @deprecated Use orange_admin_is_restore_prep_shadow_api_request
 */
function orange_admin_is_restore_center_request(): bool
{
    return orange_admin_is_restore_prep_shadow_api_request();
}

function orange_admin_restore_path_is_active(): bool
{
    return !empty($GLOBALS['orange_admin_restore_path_active']);
}

/**
 * Required columns consumed by restore-path auth/ACL/country context (read-only probe).
 *
 * @return array<string, list<string>>
 */
function orange_restore_path_required_schema_columns(): array
{
    return [
        'admins' => ['id', 'is_active', 'is_superuser', 'country_id'],
        'admin_permissions' => ['admin_id', 'resource_key', 'can_view', 'can_edit', 'can_delete'],
        'countries' => ['id', 'code', 'is_active', 'name_ar', 'name_en', 'currency_code', 'sort_order'],
    ];
}

/**
 * @return array{ok:bool,code:string,message:string,missing:list<string>}
 */
function orange_restore_path_schema_ready(PDO $pdo): array
{
    $missing = [];

    if (!function_exists('orange_table_exists')) {
        return [
            'ok' => false,
            'code' => 'restore_schema_guard_unavailable',
            'message' => 'تعذر التحقق من جاهزية المخطط لمركز الاستعادة.',
            'missing' => ['orange_table_exists'],
        ];
    }

    foreach (orange_restore_path_required_schema_columns() as $table => $columns) {
        if (!orange_table_exists($pdo, $table)) {
            $missing[] = 'table:' . $table;
            continue;
        }
        foreach ($columns as $column) {
            if (!orange_table_has_column($pdo, $table, $column)) {
                $missing[] = $table . '.' . $column;
            }
        }
    }

    if ($missing !== []) {
        return [
            'ok' => false,
            'code' => 'restore_schema_not_ready',
            'message' => 'مركز الاستعادة غير جاهز: المخطط ناقص ولا يُسمح بترحيل تلقائي على هذا المسار.',
            'missing' => $missing,
        ];
    }

    return [
        'ok' => true,
        'code' => 'ok',
        'message' => 'ready',
        'missing' => [],
    ];
}

/**
 * @return array{ok:bool,code:string,message:string,missing:list<string>}
 */
function orange_restore_path_assert_schema_ready(PDO $pdo): array
{
    $check = orange_restore_path_schema_ready($pdo);
    if (!$check['ok'] && function_exists('error_log')) {
        error_log('[orange restore path] schema not ready: ' . implode(', ', $check['missing']));
    }

    return $check;
}

/**
 * Emit minimal blocked page (no normal admin header that needs incomplete tables).
 */
function orange_restore_path_render_schema_blocked_page(string $message): void
{
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=UTF-8');
        http_response_code(503);
    }
    $safe = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    echo '<!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="UTF-8">'
        . '<title>مركز الاستعادة غير متاح</title></head><body style="font-family:Tahoma,sans-serif;padding:2rem;">'
        . '<h1>مركز الاستعادة غير متاح</h1>'
        . '<p>' . $safe . '</p>'
        . '<p>لا يُنفَّذ ترحيل مخطط تلقائي على مسار الاستعادة. لم يُمسح قفل الدولة ولم تُوسَّع الصلاحيات.</p>'
        . '</body></html>';
}
