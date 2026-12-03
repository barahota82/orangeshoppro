<?php

declare(strict_types=1);

/**
 * OR-CURSOR-024 / OR-REVIEW-043: mandatory run options for pre-restore rollback anchor.
 * Web adapter and CLI/runner capability checks are separated (F4).
 */

require_once __DIR__ . DIRECTORY_SEPARATOR . 'backup_schema_contract.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'backup_retention.php';

const ORANGE_BACKUP_PRE_RESTORE_ANCHOR_CONTRACT_VERSION = 2;
const ORANGE_BACKUP_RUN_OPTIONS_ENV = 'ORANGE_BACKUP_RUN_OPTIONS';

/**
 * @return array<string, mixed>
 */
function orange_backup_build_pre_restore_anchor_run_options(): array
{
    return [
        'caller_contract' => 'pre_restore_anchor',
        'skip_retention' => true,
        'skip_stale_workspace_cleanup' => true,
        'require_backend' => 'php_pdo',
        'pin_reason' => ORANGE_BACKUP_RETENTION_PIN_REASON_PRE_RESTORE,
    ];
}

/**
 * @param array<string, mixed> $options
 */
function orange_backup_assert_pre_restore_anchor_options(array $options): void
{
    if (($options['caller_contract'] ?? '') !== 'pre_restore_anchor') {
        throw new RuntimeException('pre_restore_anchor_contract_missing');
    }
    if (empty($options['skip_retention']) || empty($options['skip_stale_workspace_cleanup'])) {
        throw new RuntimeException('pre_restore_anchor_skip_flags_incomplete');
    }
    if (($options['require_backend'] ?? '') !== 'php_pdo') {
        throw new RuntimeException('pre_restore_anchor_backend_not_php_pdo');
    }
    if (($options['pin_reason'] ?? '') !== ORANGE_BACKUP_RETENTION_PIN_REASON_PRE_RESTORE) {
        throw new RuntimeException('pre_restore_anchor_pin_reason_invalid');
    }
}

/**
 * CLI/runner process capabilities (no backup_admin dependency — child PHP does not inherit parent functions).
 */
function orange_backup_assert_pre_restore_anchor_cli_capabilities(): void
{
    if (!defined('ORANGE_BACKUP_RUN_OPTIONS_CONTRACT_VERSION')
        || (int) ORANGE_BACKUP_RUN_OPTIONS_CONTRACT_VERSION < 1) {
        throw new RuntimeException('backup_run_options_contract_missing');
    }
    if (!defined('ORANGE_BACKUP_PRE_RESTORE_ANCHOR_CONTRACT_VERSION')
        || (int) ORANGE_BACKUP_PRE_RESTORE_ANCHOR_CONTRACT_VERSION < 1) {
        throw new RuntimeException('pre_restore_anchor_contract_version_missing');
    }
    if (!defined('ORANGE_BACKUP_RUN_OPTIONS_ENV') || ORANGE_BACKUP_RUN_OPTIONS_ENV === '') {
        throw new RuntimeException('backup_run_options_env_name_missing');
    }

    $cli = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR . 'backup' . DIRECTORY_SEPARATOR . 'run_full_backup.php';
    $runner = __DIR__ . DIRECTORY_SEPARATOR . 'backup_runner.php';
    if (!is_file($cli)) {
        throw new RuntimeException('pre_restore_anchor_stack_file_missing:run_full_backup.php');
    }
    if (!is_file($runner)) {
        throw new RuntimeException('pre_restore_anchor_stack_file_missing:backup_runner.php');
    }
    $cliSrc = (string) file_get_contents($cli);
    $runnerSrc = (string) file_get_contents($runner);
    if (!str_contains($cliSrc, 'ORANGE_BACKUP_RUN_OPTIONS') || !str_contains($cliSrc, 'getenv')) {
        throw new RuntimeException('pre_restore_anchor_cli_env_merge_missing');
    }
    if (!str_contains($runnerSrc, 'require_backend') || !str_contains($runnerSrc, 'pre_restore_backend_refused')) {
        throw new RuntimeException('pre_restore_anchor_runner_backend_refuse_missing');
    }
}

/**
 * Web/admin adapter capabilities (putenv bridge + options marker). Call before spawning CLI.
 */
function orange_backup_assert_pre_restore_anchor_web_capabilities(): void
{
    orange_backup_assert_pre_restore_anchor_cli_capabilities();

    if (!function_exists('orange_backup_admin_run_full_for_api_passes_cli_options')) {
        throw new RuntimeException('backup_admin_cli_options_bridge_missing');
    }
    $admin = __DIR__ . DIRECTORY_SEPARATOR . 'backup_admin.php';
    if (!is_file($admin)) {
        throw new RuntimeException('pre_restore_anchor_stack_file_missing:backup_admin.php');
    }
    $adminSrc = (string) file_get_contents($admin);
    if (!str_contains($adminSrc, 'ORANGE_BACKUP_RUN_OPTIONS_ENV') || !str_contains($adminSrc, 'putenv')) {
        throw new RuntimeException('pre_restore_anchor_admin_env_bridge_missing');
    }
    if (!orange_backup_admin_run_full_for_api_passes_cli_options()) {
        throw new RuntimeException('backup_run_options_contract_missing');
    }
}

/**
 * Default stack assert for shared library callers — prefers web when available, else CLI-only.
 */
function orange_backup_assert_pre_restore_anchor_stack_capabilities(): void
{
    if (function_exists('orange_backup_admin_run_full_for_api_passes_cli_options')) {
        orange_backup_assert_pre_restore_anchor_web_capabilities();

        return;
    }
    orange_backup_assert_pre_restore_anchor_cli_capabilities();
}

/**
 * @param array<string, mixed> $options
 */
function orange_backup_encode_run_options_for_cli_env(array $options): string
{
    return json_encode($options, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

/**
 * True when this call is the pre-restore journey, including an older adapter
 * that passes options=[] without caller_contract. Manual and scheduled backups
 * are not this journey, so empty options stay their normal defaults.
 */
function orange_backup_invocation_is_pre_restore_journey(array $options): bool
{
    if (($options['caller_contract'] ?? '') === 'pre_restore_anchor') {
        return true;
    }

    $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 16);
    foreach ($trace as $frame) {
        $fn = (string) ($frame['function'] ?? '');
        $file = str_replace('\\', '/', (string) ($frame['file'] ?? ''));
        if ($fn === 'orange_restore_pre_backup_invoke_engine'
            || $fn === 'orange_restore_pre_backup_execute'
            || str_ends_with($file, '/includes/backup/restore/restore_pre_restore_backup.php')) {
            return true;
        }
    }

    return false;
}

/**
 * Installed pre-restore files must carry the contract across the process boundary.
 * A child backtrace and the contract version constant do not prove that.
 * Ordinary backup callers are not gated here; empty options stay valid for them.
 */
function orange_backup_pre_restore_installed_chain_compatible(string $projectRoot): bool
{
    $root = rtrim(str_replace('\\', '/', $projectRoot), '/');
    $paths = [
        $root . '/includes/backup/restore/restore_pre_restore_backup.php',
        $root . '/includes/backup/backup_admin.php',
        $root . '/scripts/backup/run_full_backup.php',
        $root . '/includes/backup/backup_runner.php',
    ];
    $texts = [];
    foreach ($paths as $path) {
        if (!is_file($path)) {
            return false;
        }
        $text = file_get_contents($path);
        if (!is_string($text) || $text === '') {
            return false;
        }
        $texts[] = $text;
    }
    [$adapter, $service, $cli, $runner] = $texts;
    if (!str_contains($adapter, 'orange_backup_build_pre_restore_anchor_run_options')) {
        return false;
    }
    if (!str_contains($service, 'orange_backup_enforce_pre_restore_boundary')) {
        return false;
    }
    if (!str_contains($cli, 'ORANGE_BACKUP_RUN_OPTIONS') || !str_contains($cli, 'getenv')) {
        return false;
    }

    return str_contains($runner, 'orange_backup_enforce_pre_restore_boundary')
        && str_contains($runner, 'pre_restore_backend_refused');
}

/**
 * Refuse an incomplete pre-restore contract before cleanup, export, or the old call.
 * Empty options from a non-pre-restore caller return without error.
 */
function orange_backup_enforce_pre_restore_boundary(array $options, bool $web): void
{
    if (!orange_backup_invocation_is_pre_restore_journey($options)) {
        return;
    }
    if ($web) {
        orange_backup_assert_pre_restore_anchor_web_capabilities();
    } else {
        orange_backup_assert_pre_restore_anchor_cli_capabilities();
    }
    orange_backup_assert_pre_restore_anchor_options($options);
}
