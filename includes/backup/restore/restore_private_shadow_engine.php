<?php

declare(strict_types=1);

/**
 * Application-owned private MySQL/MariaDB shadow engine for Restore Step 7.
 *
 * Registers:
 *   PRIVATE_SHADOW_ENGINE_01
 *   NO_PRODUCTION_MYSQL_PROVISIONING_01
 *   JOB_OWNED_PRIVATE_DATADIR_01
 *   LOOPBACK_ONLY_01
 *   NO_OWNER_ACTION_01
 *   PROTECTED_WORKING_BASELINE_01
 *   AUTOMATED_RUNTIME_SUPPLY_REQUIRED_01
 *
 * Authoritative resolver order (§14):
 *   1) verified materialized portable runtime
 *   2) trusted local service/registry executable
 *   3) pinned portable materialization (A/B/C)
 *   4) @@basedir only when DB host is LOCAL_SAME_HOST / LOCAL_LOOPBACK
 *   5) fail closed
 *
 * Never uses PATH/where/which/scan/hardcoded Plesk paths.
 * Never CREATE DATABASE on Production MySQL.
 */

require_once __DIR__ . '/../backup_environment.php';
require_once __DIR__ . '/restore_paths.php';
require_once __DIR__ . '/restore_job_framework.php';

const ORANGE_RESTORE_PRIVATE_ENGINE_DIRNAME = 'private_shadow_engine';
const ORANGE_RESTORE_PRIVATE_ENGINE_STATE_FILE = 'engine_state.json';
const ORANGE_RESTORE_PRIVATE_ENGINE_INIT_LEDGER_FILE = 'engine_init_ledger.json';
const ORANGE_RESTORE_PRIVATE_ENGINE_SECRET_FILE = '.engine_runtime.opt';
const ORANGE_RESTORE_PRIVATE_ENGINE_BOOTSTRAP_OPT = '.engine_bootstrap.opt';
const ORANGE_RESTORE_PRIVATE_ENGINE_ERROR_LOG = 'mysqld_private.err';
const ORANGE_RESTORE_PRIVATE_ENGINE_PID_FILE = 'mysqld_private.pid';
const ORANGE_RESTORE_PRIVATE_ENGINE_RECORD_VERSION = 'step7-private-engine-v1';
const ORANGE_RESTORE_PRIVATE_ENGINE_INIT_LEDGER_VERSION = 'step7-private-init-ledger-v1';

/** Owner-safe Step-7 private engine codes (no path/port/db/password exposure). */
const ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_BINARY_UNAVAILABLE = 'STEP7_PRIVATE_ENGINE_BINARY_UNAVAILABLE';
const ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_INIT_FAILED = 'STEP7_PRIVATE_ENGINE_INIT_FAILED';
const ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_MKDIR_FAILED = 'STEP7_PRIVATE_ENGINE_MKDIR_FAILED';
const ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_DATADIR_PARTIAL = 'STEP7_PRIVATE_ENGINE_DATADIR_PARTIAL';
const ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_DATADIR_UNOWNED = 'STEP7_PRIVATE_ENGINE_DATADIR_UNOWNED';
const ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_INIT_LOG_UNAVAILABLE = 'STEP7_PRIVATE_ENGINE_INIT_LOG_UNAVAILABLE';
const ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_INITIALIZE_FAILED = 'STEP7_PRIVATE_ENGINE_INITIALIZE_FAILED';
const ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_START_FAILED = 'STEP7_PRIVATE_ENGINE_START_FAILED';
const ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_SECRET_BOUNDARY_FAILED = 'STEP7_PRIVATE_ENGINE_SECRET_BOUNDARY_FAILED';
const ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_PROVISION_FAILED = 'STEP7_PRIVATE_ENGINE_PROVISION_FAILED';
const ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_NOT_READY = 'STEP7_PRIVATE_ENGINE_NOT_READY';
const ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_NETWORK_POLICY_FAILED = 'STEP7_PRIVATE_ENGINE_NETWORK_POLICY_FAILED';
const ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_RUNTIME_USER_FAILED = 'STEP7_PRIVATE_ENGINE_RUNTIME_USER_FAILED';
const ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_RUNTIME_SUPPLY_FAILED = 'STEP7_PRIVATE_ENGINE_RUNTIME_SUPPLY_FAILED';
const ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_RUNTIME_CHECKSUM_FAILED = 'STEP7_PRIVATE_ENGINE_RUNTIME_CHECKSUM_FAILED';
const ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_RUNTIME_CHANNEL_UNAVAILABLE = 'STEP7_PRIVATE_ENGINE_RUNTIME_CHANNEL_UNAVAILABLE';
const ORANGE_RESTORE_STEP7_PRIVATE_RUNTIME_SOURCE_UNAVAILABLE = 'STEP7_PRIVATE_RUNTIME_SOURCE_UNAVAILABLE';
const ORANGE_RESTORE_STEP7_PRIVATE_RUNTIME_ARTIFACT_UNREACHABLE = 'STEP7_PRIVATE_RUNTIME_ARTIFACT_UNREACHABLE';
const ORANGE_RESTORE_STEP7_PRIVATE_RUNTIME_CHECKSUM_FAILED = 'STEP7_PRIVATE_RUNTIME_CHECKSUM_FAILED';
const ORANGE_RESTORE_STEP7_PRIVATE_RUNTIME_INCOMPATIBLE = 'STEP7_PRIVATE_RUNTIME_INCOMPATIBLE';
const ORANGE_RESTORE_STEP7_PRIVATE_TOOLS_ROOT_NOT_READY = 'STEP7_PRIVATE_TOOLS_ROOT_NOT_READY';
const ORANGE_RESTORE_STEP7_PRIVATE_PROCESS_EXECUTION_UNAVAILABLE = 'STEP7_PRIVATE_PROCESS_EXECUTION_UNAVAILABLE';
const ORANGE_RESTORE_STEP7_PRIVATE_OWNERSHIP_CONFLICT = 'STEP7_PRIVATE_OWNERSHIP_CONFLICT';
const ORANGE_RESTORE_STEP7_PARENT_WORKER_IDENTITY_MISMATCH = 'STEP7_PARENT_WORKER_IDENTITY_MISMATCH';
const ORANGE_RESTORE_STEP7_PRIVATE_READINESS_UNKNOWN = 'STEP7_PRIVATE_READINESS_UNKNOWN';
const ORANGE_RESTORE_STEP7_NOT_READY_MUTATION_REJECTED = 'STEP7_NOT_READY_MUTATION_REJECTED';
const ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_UNRESOLVED_INIT_FAILURE = 'STEP7_PRIVATE_ENGINE_UNRESOLVED_INIT_FAILURE';
const ORANGE_RESTORE_STEP7_PRIVATE_RUNTIME_SOURCE_NOT_PERSISTABLE = 'STEP7_PRIVATE_RUNTIME_SOURCE_NOT_PERSISTABLE';
const ORANGE_RESTORE_STEP7_TERMINAL_PARTIAL_RECOVERY_NOT_SAFE = 'STEP7_TERMINAL_PARTIAL_RECOVERY_NOT_SAFE';
const ORANGE_RESTORE_STEP7_PRIVATE_TERMINAL_PARTIAL_RECOVERY_FAILED = 'STEP7_PRIVATE_TERMINAL_PARTIAL_RECOVERY_FAILED';
const ORANGE_RESTORE_STEP7_DATADIR_OWNERSHIP_UNKNOWN = 'STEP7_DATADIR_OWNERSHIP_UNKNOWN';
const ORANGE_RESTORE_STEP7_PRIVATE_PROCESS_STATE_UNKNOWN = 'STEP7_PRIVATE_PROCESS_STATE_UNKNOWN';
const ORANGE_RESTORE_STEP7_PHP_WORKER_LIVENESS_UNKNOWN = 'STEP7_PHP_WORKER_LIVENESS_UNKNOWN';
const ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_LIVENESS_UNKNOWN = 'STEP7_PRIVATE_ENGINE_LIVENESS_UNKNOWN';
const ORANGE_RESTORE_STEP7_PROCESS_INSPECTION_UNAVAILABLE = 'STEP7_PROCESS_INSPECTION_UNAVAILABLE';
const ORANGE_RESTORE_STEP7_PROCESS_EVIDENCE_CONTRADICTORY = 'STEP7_PROCESS_EVIDENCE_CONTRADICTORY';
const ORANGE_RESTORE_STEP7_STAGE_MUTEX_UNRESOLVED = 'STEP7_STAGE_MUTEX_UNRESOLVED';
const ORANGE_RESTORE_STEP7_RUNTIME_INSTALL_IN_PROGRESS = 'STEP7_RUNTIME_INSTALL_IN_PROGRESS';
const ORANGE_RESTORE_STEP7_CURRENT_CAPTURE_CAPABILITY_NOT_READY = 'STEP7_CURRENT_CAPTURE_CAPABILITY_NOT_READY';
const ORANGE_RESTORE_STEP7_PARENT_WORKER_RUNTIME_MISMATCH = 'STEP7_PARENT_WORKER_RUNTIME_MISMATCH';
const ORANGE_RESTORE_STEP7_SOURCE_PACKAGE_NOT_READY = 'STEP7_SOURCE_PACKAGE_NOT_READY';
const ORANGE_RESTORE_STEP7_ENGINE_STATE_CAPTURE_NOT_READY = 'STEP7_ENGINE_STATE_CAPTURE_NOT_READY';
const ORANGE_RESTORE_STEP7_INIT_ERROR_CAPTURE_NOT_READY = 'STEP7_INIT_ERROR_CAPTURE_NOT_READY';
const ORANGE_RESTORE_STEP7_RETRY_PREFLIGHT_UNKNOWN = 'STEP7_RETRY_PREFLIGHT_UNKNOWN';
const ORANGE_RESTORE_STEP7_ACTIVE_ATTEMPT = 'STEP7_ACTIVE_ATTEMPT';
const ORANGE_RESTORE_STEP7_GENUINE_ACTIVE_ATTEMPT = 'STEP7_GENUINE_ACTIVE_ATTEMPT';

/** Private DB engine service lifecycle (distinct from Step-7 attempt/worker). */
const ORANGE_RESTORE_ENGINE_ABSENT = 'ENGINE_ABSENT';
const ORANGE_RESTORE_ENGINE_STARTING = 'ENGINE_STARTING';
const ORANGE_RESTORE_ENGINE_READY_IDLE = 'ENGINE_READY_IDLE';
const ORANGE_RESTORE_ENGINE_IN_USE_BY_ACTIVE_ATTEMPT = 'ENGINE_IN_USE_BY_ACTIVE_ATTEMPT';
const ORANGE_RESTORE_ENGINE_STOPPED_OWNED = 'ENGINE_STOPPED_OWNED';
const ORANGE_RESTORE_ENGINE_FAILED = 'ENGINE_FAILED';
const ORANGE_RESTORE_ENGINE_OWNERSHIP_UNKNOWN = 'ENGINE_OWNERSHIP_UNKNOWN';

/** Process liveness classifications (never coerce METADATA_ABSENT → dead). */
const ORANGE_RESTORE_STEP7_PROC_MATCHED_ACTIVE = 'MATCHED_ACTIVE';
const ORANGE_RESTORE_STEP7_PROC_MATCHED_TERMINAL_OR_DEAD = 'MATCHED_TERMINAL_OR_DEAD';
const ORANGE_RESTORE_STEP7_PROC_METADATA_ABSENT_LEGACY = 'METADATA_ABSENT_LEGACY';
const ORANGE_RESTORE_STEP7_PROC_NO_JOB_SCOPED_FOUND = 'NO_JOB_SCOPED_PROCESS_FOUND';
const ORANGE_RESTORE_STEP7_PROC_PID_IDENTITY_MISMATCH = 'PID_PRESENT_IDENTITY_MISMATCH';
const ORANGE_RESTORE_STEP7_PROC_PID_REUSED = 'PID_REUSED_DIFFERENT_START_IDENTITY';
const ORANGE_RESTORE_STEP7_PROC_EXISTS_OTHER_JOB = 'PROCESS_EXISTS_OTHER_JOB';
const ORANGE_RESTORE_STEP7_PROC_INSPECTION_UNAVAILABLE = 'PROCESS_INSPECTION_UNAVAILABLE';
const ORANGE_RESTORE_STEP7_PROC_EVIDENCE_CONTRADICTORY = 'PROCESS_EVIDENCE_CONTRADICTORY';

/** Legacy process-absence conclusions (only A may green recovery). */
const ORANGE_RESTORE_STEP7_ABSENCE_PROVEN = 'NO_MATCHING_TASK_OWNED_PROCESS_PROVEN';
const ORANGE_RESTORE_STEP7_ABSENCE_ACTIVE = 'MATCHING_TASK_OWNED_PROCESS_ACTIVE';
const ORANGE_RESTORE_STEP7_ABSENCE_NOT_PROVABLE = 'PROCESS_ABSENCE_NOT_PROVABLE';

// Supply-chain helpers (after constants — avoid circular redefinition).
require_once __DIR__ . '/restore_private_engine_runtime_manifest.php';
require_once __DIR__ . '/restore_private_engine_local_discovery.php';
require_once __DIR__ . '/restore_private_engine_materializer.php';

/** Readiness: binary discoverable, engine not yet provisioned (zero-mutation diagnostic). */
const ORANGE_RESTORE_STEP7_READY_FOR_PRIVATE_SHADOW_PROVISIONING = 'READY_FOR_PRIVATE_SHADOW_PROVISIONING';

/**
 * Owner Arabic for private-engine safe codes.
 */
function orange_restore_private_engine_operator_reason_ar(string $safeCode): string
{
    $map = [
        ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_BINARY_UNAVAILABLE => 'تعذر اكتشاف محرك قاعدة الظل الخاص على الخادم. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_INIT_FAILED => 'تعذر تهيئة محرك قاعدة الظل الخاص. لم يبدأ الاستيراد.',
        ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_MKDIR_FAILED => 'تعذر إنشاء مجلدات محرك قاعدة الظل الخاص. لم يبدأ الاستيراد.',
        ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_DATADIR_PARTIAL => 'مجلد بيانات محرك الظل الخاص جزئي وغير مكتمل. لم يبدأ الاستيراد.',
        ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_DATADIR_UNOWNED => 'مجلد بيانات محرك الظل الخاص غير مملوك لهذه المهمة. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_INIT_LOG_UNAVAILABLE => 'سجل تهيئة محرك الظل الخاص غير متاح للتصنيف. لم يبدأ الاستيراد.',
        ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_INITIALIZE_FAILED => 'فشلت تهيئة بيانات محرك قاعدة الظل الخاص. لم يبدأ الاستيراد.',
        ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_START_FAILED => 'تعذر تشغيل محرك قاعدة الظل الخاص. لم يبدأ الاستيراد.',
        ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_SECRET_BOUNDARY_FAILED => 'تعذر تأمين أسرار محرك قاعدة الظل الخاص. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_PROVISION_FAILED => 'تعذر تجهيز محرك قاعدة الظل الخاص لهذه المهمة. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_NOT_READY => 'محرك قاعدة الظل الخاص غير جاهز بعد. حدّث الحالة ثم أعد المحاولة من نفس الخطوة.',
        ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_NETWORK_POLICY_FAILED => 'تعذر تطبيق سياسة الشبكة المحلية لمحرك قاعدة الظل الخاص. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_RUNTIME_USER_FAILED => 'تعذر تجهيز مستخدم التشغيل المقيّد لقاعدة الظل. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_RUNTIME_SUPPLY_FAILED => 'تعذر توريد محرك قاعدة الظل المحمول الموثوق. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_RUNTIME_CHECKSUM_FAILED => 'فشل التحقق من سلامة حزمة محرك قاعدة الظل. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_RUNTIME_CHANNEL_UNAVAILABLE => 'لا تتوفر قناة آمنة لتوريد محرك قاعدة الظل على هذا الخادم. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PRIVATE_RUNTIME_SOURCE_UNAVAILABLE => 'مصدر محرك قاعدة الظل الخاص غير متاح حالياً. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PRIVATE_RUNTIME_ARTIFACT_UNREACHABLE => 'تعذر الوصول إلى حزمة محرك قاعدة الظل المحمولة الموثوقة. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PRIVATE_RUNTIME_CHECKSUM_FAILED => 'فشل التحقق من سلامة حزمة محرك قاعدة الظل. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PRIVATE_RUNTIME_INCOMPATIBLE => 'حزمة محرك قاعدة الظل غير متوافقة مع هذا الخادم. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PRIVATE_TOOLS_ROOT_NOT_READY => 'مجلد أدوات محرك الظل الخاص غير جاهز أو غير قابل للكتابة. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PRIVATE_PROCESS_EXECUTION_UNAVAILABLE => 'تعذر تشغيل عملية محرك قاعدة الظل الخاص على الخادم. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PRIVATE_OWNERSHIP_CONFLICT => 'تعارض ملكية لمحرك قاعدة الظل الخاص. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PARENT_WORKER_IDENTITY_MISMATCH => 'عدم تطابق هوية الهدف/المحرك بين الأب والعامل. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PRIVATE_READINESS_UNKNOWN => 'جاهزية محرك قاعدة الظل الخاص غير مؤكدة. حدّث الحالة ثم أعد المحاولة.',
        ORANGE_RESTORE_STEP7_NOT_READY_MUTATION_REJECTED => 'خطوة استعادة قاعدة الظل غير جاهزة للتنفيذ. حدّث الجاهزية ولا تُنشأ محاولة جديدة.',
        ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_UNRESOLVED_INIT_FAILURE => 'فشل تهيئة سابق لمحرك الظل الخاص ما زال غير محلول. حدّث الحالة قبل إعادة المحاولة.',
        ORANGE_RESTORE_STEP7_PRIVATE_RUNTIME_SOURCE_NOT_PERSISTABLE => 'مصدر محرك الظل الخاص غير قابل للتثبيت في سجل المحاولة. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_TERMINAL_PARTIAL_RECOVERY_NOT_SAFE => 'مجلد بيانات جزئي من محاولة طرفية غير آمن للاسترداد التلقائي. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PRIVATE_TERMINAL_PARTIAL_RECOVERY_FAILED => 'تعذر حجر مجلد البيانات الجزئي الطرفي بأمان. لم تبدأ التهيئة ولا الاستيراد.',
        ORANGE_RESTORE_STEP7_DATADIR_OWNERSHIP_UNKNOWN => 'ملكية مجلد بيانات محرك الظل غير مؤكدة. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PRIVATE_PROCESS_STATE_UNKNOWN => 'حالة عملية محرك الظل أو عامل PHP غير مؤكدة. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PHP_WORKER_LIVENESS_UNKNOWN => 'حيوية عامل PHP غير مؤكدة بأمان. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_LIVENESS_UNKNOWN => 'حيوية محرك قاعدة الظل الخاص غير مؤكدة بأمان. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PROCESS_INSPECTION_UNAVAILABLE => 'فحص العمليات للقراءة فقط غير متاح على الخادم. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PROCESS_EVIDENCE_CONTRADICTORY => 'أدلة حيوية العمليات متناقضة. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_STAGE_MUTEX_UNRESOLVED => 'قفل مرحلة Step 7 غير محلول. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_RUNTIME_INSTALL_IN_PROGRESS => 'تثبيت/توريد محرك الظل قيد التقدم (منفصل عن محاولة Step 7). لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_CURRENT_CAPTURE_CAPABILITY_NOT_READY => 'قدرات التقاط حالة/أخطاء التهيئة غير جاهزة في النشر الحالي. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_PARENT_WORKER_RUNTIME_MISMATCH => 'عدم تطابق هوية المحرك بين الأب والعامل. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_SOURCE_PACKAGE_NOT_READY => 'حزمة المصدر غير جاهزة لهذه المهمة. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_ENGINE_STATE_CAPTURE_NOT_READY => 'قدرة تسجيل حالة المحرك غير جاهزة في النشر الحالي. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_INIT_ERROR_CAPTURE_NOT_READY => 'قدرة التقاط نتيجة/سجل التهيئة غير جاهزة في النشر الحالي. لم يبدأ التنفيذ.',
        ORANGE_RESTORE_STEP7_RETRY_PREFLIGHT_UNKNOWN => 'فشل التحقق المسبق لإعادة محاولة Step 7. حدّث الحالة.',
        ORANGE_RESTORE_STEP7_ACTIVE_ATTEMPT => 'توجد محاولة Step 7 نشطة. لا تُقبل محاولة جديدة.',
        ORANGE_RESTORE_STEP7_GENUINE_ACTIVE_ATTEMPT => 'توجد محاولة Step 7 نشطة مثبتة. لا تُقبل محاولة جديدة.',
        ORANGE_RESTORE_STEP7_READY_FOR_PRIVATE_SHADOW_PROVISIONING => 'الجاهزية: يمكن تجهيز محرك قاعدة الظل الخاص عند الضغط على خطوة استعادة قاعدة الظل.',
    ];

    return $map[$safeCode] ?? 'تعذر تجهيز محرك قاعدة الظل الخاص. لم يبدأ التنفيذ.';
}

/**
 * Job-private engine root path (no mkdir — safe for Refresh/readiness).
 */
function orange_restore_private_engine_root_path(string $workRoot, string $jobId): string
{
    $root = orange_restore_fw_job_directory($workRoot, $jobId)
        . DIRECTORY_SEPARATOR
        . ORANGE_RESTORE_PRIVATE_ENGINE_DIRNAME;
    orange_restore_assert_inside_work_root($workRoot, $root);

    return $root;
}

function orange_restore_private_engine_root(string $workRoot, string $jobId): string
{
    $jobDir = orange_restore_fw_job_directory($workRoot, $jobId);
    if (!is_dir($jobDir) && !@mkdir($jobDir, 0775, true) && !is_dir($jobDir)) {
        throw new RuntimeException(ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_PROVISION_FAILED);
    }
    $root = $jobDir . DIRECTORY_SEPARATOR . ORANGE_RESTORE_PRIVATE_ENGINE_DIRNAME;
    orange_restore_assert_inside_work_root($workRoot, $root);

    return $root;
}

/**
 * Normalize basedir from @@basedir (may use forward slashes on Windows builds).
 */
function orange_restore_private_engine_normalize_basedir(string $basedir): string
{
    $basedir = trim($basedir);
    if ($basedir === '') {
        return '';
    }
    $basedir = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $basedir);
    $basedir = rtrim($basedir, DIRECTORY_SEPARATOR);
    // Some servers append trailing "\".
    return $basedir;
}

/**
 * Resolve daemon + client binaries strictly under a trusted basedir/bin.
 *
 * @return array{ok:bool,code:string,basedir:string,mysqld:string,mysql:string,family:string}
 */
function orange_restore_private_engine_resolve_binaries_under_basedir(string $basedir): array
{
    $basedir = orange_restore_private_engine_normalize_basedir($basedir);
    $fail = [
        'ok' => false,
        'code' => ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_BINARY_UNAVAILABLE,
        'basedir' => '',
        'mysqld' => '',
        'mysql' => '',
        'family' => '',
    ];
    if ($basedir === '' || !is_dir($basedir)) {
        return $fail;
    }
    $bin = $basedir . DIRECTORY_SEPARATOR . 'bin';
    if (!is_dir($bin)) {
        return $fail;
    }
    $isWin = PHP_OS_FAMILY === 'Windows';
    $daemonNames = $isWin
        ? ['mysqld.exe', 'mariadbd.exe']
        : ['mysqld', 'mariadbd'];
    $clientNames = $isWin
        ? ['mysql.exe', 'mariadb.exe']
        : ['mysql', 'mariadb'];

    $mysqld = '';
    foreach ($daemonNames as $name) {
        $candidate = $bin . DIRECTORY_SEPARATOR . $name;
        if (is_file($candidate)) {
            $mysqld = $candidate;
            break;
        }
    }
    if ($mysqld === '') {
        return $fail;
    }
    $mysql = '';
    foreach ($clientNames as $name) {
        $candidate = $bin . DIRECTORY_SEPARATOR . $name;
        if (is_file($candidate)) {
            $mysql = $candidate;
            break;
        }
    }
    if ($mysql === '') {
        return $fail;
    }

    // Family must not be inferred from mysqld.exe alone — MariaDB ships mysqld.exe too.
    $family = orange_restore_private_engine_detect_family($basedir, $bin, $mysqld);

    return [
        'ok' => true,
        'code' => 'ok',
        'basedir' => $basedir,
        'mysqld' => $mysqld,
        'mysql' => $mysql,
        'family' => $family,
    ];
}

/**
 * Detect mysql vs mariadb from basedir/bin layout (never guess from mysqld.exe name alone).
 */
function orange_restore_private_engine_detect_family(string $basedir, string $bin, string $mysqldPath = ''): string
{
    $norm = strtolower(str_replace('\\', '/', $basedir . ' ' . $mysqldPath));
    if (str_contains($norm, 'mariadb') || str_contains($norm, 'maria')) {
        return 'mariadb';
    }
    $isWin = PHP_OS_FAMILY === 'Windows';
    $mariaMarkers = $isWin
        ? ['mariadbd.exe', 'mariadb-install-db.exe', 'mysql_install_db.exe', 'mariadb.exe']
        : ['mariadbd', 'mariadb-install-db', 'mysql_install_db', 'mariadb'];
    foreach ($mariaMarkers as $marker) {
        if (is_file($bin . DIRECTORY_SEPARATOR . $marker)) {
            // mysql_install_db alone is ambiguous on some MySQL builds — require another maria marker
            // unless basedir already hinted. Prefer explicit maria binaries.
            if ($marker === 'mysql_install_db.exe' || $marker === 'mysql_install_db') {
                continue;
            }

            return 'mariadb';
        }
    }
    if (is_file($bin . DIRECTORY_SEPARATOR . ($isWin ? 'mysql_install_db.exe' : 'mysql_install_db'))
        && !is_file($bin . DIRECTORY_SEPARATOR . ($isWin ? 'mysqld.exe' : 'mysqld'))) {
        return 'mariadb';
    }

    return 'mysql';
}

/**
 * Legacy @@basedir-only discovery (read-only Production connection).
 * Used only when host is local, or as an internal helper. Not the authoritative resolver.
 *
 * @return array{ok:bool,code:string,basedir:string,mysqld:string,mysql:string,family:string,version_prefix:string,source:string}
 */
function orange_restore_private_engine_discover_binaries_legacy_basedir(string $projectRoot): array
{
    $empty = [
        'ok' => false,
        'code' => ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_BINARY_UNAVAILABLE,
        'basedir' => '',
        'mysqld' => '',
        'mysql' => '',
        'family' => '',
        'version_prefix' => '',
        'source' => 'production_basedir',
    ];

    if (isset($GLOBALS['orange_restore_private_engine_basedir_override'])
        && is_string($GLOBALS['orange_restore_private_engine_basedir_override'])
        && trim($GLOBALS['orange_restore_private_engine_basedir_override']) !== '') {
        $resolved = orange_restore_private_engine_resolve_binaries_under_basedir(
            trim($GLOBALS['orange_restore_private_engine_basedir_override'])
        );
        if (!($resolved['ok'] ?? false)) {
            return $empty;
        }
        $resolved['version_prefix'] = 'override';
        $resolved['source'] = 'test_basedir_override';

        return $resolved;
    }

    try {
        $settings = orange_backup_load_db_settings($projectRoot);
        $host = (string) ($settings['host'] ?? '');
        $user = (string) ($settings['user'] ?? '');
        $pass = (string) ($settings['pass'] ?? '');
        if ($host === '' || $user === '') {
            return $empty;
        }
        $dsn = 'mysql:host=' . $host . ';charset=utf8mb4';
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 5,
        ]);
        $row = $pdo->query('SELECT @@basedir AS basedir, @@version AS version')->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return $empty;
        }
        $basedir = orange_restore_private_engine_normalize_basedir((string) ($row['basedir'] ?? ''));
        $version = (string) ($row['version'] ?? '');
        $resolved = orange_restore_private_engine_resolve_binaries_under_basedir($basedir);
        if (!($resolved['ok'] ?? false)) {
            return $empty;
        }
        $resolved['version_prefix'] = substr($version, 0, 12);
        $resolved['source'] = 'production_basedir';

        return $resolved;
    } catch (Throwable) {
        return $empty;
    }
}

/**
 * Authoritative Restore-only private-engine executable resolver (§14).
 * When $allowMaterialize is false (readiness diagnostic): never download/extract.
 *
 * @return array{
 *   ok:bool,
 *   code:string,
 *   basedir:string,
 *   mysqld:string,
 *   mysql:string,
 *   family:string,
 *   version_prefix:string,
 *   source:string,
 *   materializable:bool,
 *   channel:string,
 *   db_host_category:string
 * }
 */
function orange_restore_private_engine_resolve_runtime(
    string $projectRoot,
    bool $allowMaterialize = false
): array {
    $hostInfo = orange_restore_private_engine_classify_db_host($projectRoot);
    $base = [
        'ok' => false,
        'code' => ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_BINARY_UNAVAILABLE,
        'basedir' => '',
        'mysqld' => '',
        'mysql' => '',
        'family' => '',
        'version_prefix' => '',
        'source' => 'unavailable',
        'materializable' => false,
        'channel' => 'none',
        'db_host_category' => (string) ($hostInfo['category'] ?? ORANGE_RESTORE_DB_HOST_UNKNOWN),
    ];

    // Test basedir override remains highest for disposable suites.
    if (isset($GLOBALS['orange_restore_private_engine_basedir_override'])
        && is_string($GLOBALS['orange_restore_private_engine_basedir_override'])
        && trim($GLOBALS['orange_restore_private_engine_basedir_override']) !== '') {
        $legacy = orange_restore_private_engine_discover_binaries_legacy_basedir($projectRoot);
        if ($legacy['ok'] ?? false) {
            return array_merge($base, $legacy, [
                'ok' => true,
                'code' => 'ok',
                'materializable' => false,
                'channel' => 'test_override',
                'db_host_category' => $base['db_host_category'],
            ]);
        }
    }

    // 1) Verified previously materialized portable runtime.
    $mat = orange_restore_private_engine_discover_materialized_runtime($projectRoot);
    if ($mat['ok'] ?? false) {
        return array_merge($base, $mat, [
            'ok' => true,
            'code' => 'ok',
            'materializable' => false,
            'channel' => 'verified_portable_cached',
            'db_host_category' => $base['db_host_category'],
        ]);
    }

    // 2) Trusted local service/registry executable (read-only; never alter service).
    $svc = empty($GLOBALS['orange_restore_diagnostic_forbid_process_spawn'])
        ? orange_restore_private_engine_discover_local_service_binaries()
        : ['ok' => false];
    if ($svc['ok'] ?? false) {
        return array_merge($base, $svc, [
            'ok' => true,
            'code' => 'ok',
            'materializable' => false,
            'channel' => 'local_service',
            'db_host_category' => $base['db_host_category'],
        ]);
    }

    // Channel probe (no download).
    $probe = orange_restore_private_engine_runtime_channel_probe($projectRoot);
    $materializable = !empty($probe['ok']) && !empty($probe['materializable']);

    // 3) Materialize pinned portable runtime when allowed (provision path only).
    if ($allowMaterialize && $materializable) {
        $built = orange_restore_private_engine_materialize_portable_runtime($projectRoot);
        if ($built['ok'] ?? false) {
            return array_merge($base, $built, [
                'ok' => true,
                'code' => 'ok',
                'materializable' => false,
                'channel' => (string) ($built['channel'] ?? 'pinned_https_first_use'),
                'db_host_category' => $base['db_host_category'],
            ]);
        }
        $code = (string) ($built['code'] ?? ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_RUNTIME_SUPPLY_FAILED);
        if (!str_starts_with($code, 'STEP7_PRIVATE_ENGINE_')) {
            $code = ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_RUNTIME_SUPPLY_FAILED;
        }

        return array_merge($base, [
            'code' => $code,
            'materializable' => false,
            'channel' => (string) ($probe['channel'] ?? 'none'),
        ]);
    }

    // 4) @@basedir only when DB host is local.
    if (!empty($hostInfo['is_local'])) {
        $basedirHit = orange_restore_private_engine_discover_binaries_legacy_basedir($projectRoot);
        if (($basedirHit['ok'] ?? false)
            && (($basedirHit['source'] ?? '') !== 'test_basedir_override'
                || isset($GLOBALS['orange_restore_private_engine_basedir_override']))) {
            // Accept local basedir when binaries resolve on this machine.
            if (is_file((string) ($basedirHit['mysqld'] ?? ''))) {
                return array_merge($base, $basedirHit, [
                    'ok' => true,
                    'code' => 'ok',
                    'source' => 'verified_local_basedir',
                    'materializable' => $materializable,
                    'channel' => $materializable ? (string) ($probe['channel'] ?? 'none') : 'local_basedir',
                    'db_host_category' => $base['db_host_category'],
                ]);
            }
        }
    }

    // Fail closed — but advertise materializable for readiness when channel is safe.
    if ($materializable && !$allowMaterialize) {
        return array_merge($base, [
            'ok' => false,
            'code' => ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_BINARY_UNAVAILABLE,
            'materializable' => true,
            'channel' => (string) ($probe['channel'] ?? 'pinned_https_first_use'),
            'source' => 'materializable_portable',
            'family' => (string) (($probe['manifest_summary']['family'] ?? '') ?: ''),
            'version_prefix' => (string) (($probe['manifest_summary']['version'] ?? '') ?: ''),
            'tools_root_ready' => !empty($probe['tools_root_ready']),
            'https_pinned' => !empty($probe['https_pinned']),
        ]);
    }

    $failCode = (string) ($probe['code'] ?? ORANGE_RESTORE_STEP7_PRIVATE_RUNTIME_SOURCE_UNAVAILABLE);
    if ($failCode === '' || $failCode === 'ok') {
        $failCode = ORANGE_RESTORE_STEP7_PRIVATE_RUNTIME_SOURCE_UNAVAILABLE;
    }
    if (!empty($probe['https_pinned']) && empty($probe['tools_root_ready'])) {
        $failCode = ORANGE_RESTORE_STEP7_PRIVATE_TOOLS_ROOT_NOT_READY;
    } elseif (empty($probe['https_pinned']) && empty($probe['ok'])) {
        $failCode = ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_RUNTIME_CHANNEL_UNAVAILABLE;
    }

    return array_merge($base, [
        'materializable' => false,
        'channel' => (string) ($probe['channel'] ?? 'none'),
        'code' => $failCode,
        'tools_root_ready' => !empty($probe['tools_root_ready']),
        'https_pinned' => !empty($probe['https_pinned']),
    ]);
}

/**
 * Backward-compatible discover entry — authoritative resolver without materialize.
 *
 * @return array{ok:bool,code:string,basedir:string,mysqld:string,mysql:string,family:string,version_prefix:string,source?:string,materializable?:bool,channel?:string,db_host_category?:string}
 */
function orange_restore_private_engine_discover_binaries(string $projectRoot): array
{
    if (!empty($GLOBALS['orange_restore_private_engine_skip_authoritative_resolver'])) {
        return orange_restore_private_engine_discover_binaries_legacy_basedir($projectRoot);
    }

    return orange_restore_private_engine_resolve_runtime($projectRoot, false);
}

/**
 * @return array<string, mixed>|null
 */
function orange_restore_private_engine_load_state(string $workRoot, string $jobId): ?array
{
    $path = orange_restore_private_engine_root_path($workRoot, $jobId)
        . DIRECTORY_SEPARATOR
        . ORANGE_RESTORE_PRIVATE_ENGINE_STATE_FILE;
    if (!is_file($path)) {
        return null;
    }
    $decoded = json_decode((string) file_get_contents($path), true);

    return is_array($decoded) ? $decoded : null;
}

/**
 * Persist non-secret engine state only.
 *
 * @param array<string, mixed> $state
 */
function orange_restore_private_engine_write_state(string $workRoot, string $jobId, array $state): void
{
    $root = orange_restore_private_engine_root($workRoot, $jobId);
    if (!is_dir($root) && !@mkdir($root, 0775, true) && !is_dir($root)) {
        throw new RuntimeException(ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_PROVISION_FAILED);
    }
    unset(
        $state['password'],
        $state['admin_password'],
        $state['runtime_password'],
        $state['absolute_paths'],
        $state['mysqld'],
        $state['mysql'],
        $state['basedir'],
        $state['datadir'],
        $state['socket'],
        $state['option_file']
    );
    // Keep port out of browser-facing payloads; store hashed presence only when needed.
    if (isset($state['port'])) {
        $state['port_bound'] = ((int) $state['port']) > 0;
        unset($state['port']);
    }
    $state['record_version'] = ORANGE_RESTORE_PRIVATE_ENGINE_RECORD_VERSION;
    $state['updated_at'] = gmdate('c');
    $json = json_encode($state, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false
        || file_put_contents(
            $root . DIRECTORY_SEPARATOR . ORANGE_RESTORE_PRIVATE_ENGINE_STATE_FILE,
            $json . "\n",
            LOCK_EX
        ) === false
    ) {
        throw new RuntimeException(ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_PROVISION_FAILED);
    }
}

/**
 * Atomic init-ledger read (safe metadata only; Refresh-safe).
 *
 * @return array<string, mixed>|null
 */
function orange_restore_private_engine_init_ledger_read(string $workRoot, string $jobId): ?array
{
    $path = orange_restore_private_engine_root_path($workRoot, $jobId)
        . DIRECTORY_SEPARATOR
        . ORANGE_RESTORE_PRIVATE_ENGINE_INIT_LEDGER_FILE;
    if (!is_file($path)) {
        return null;
    }
    $decoded = json_decode((string) file_get_contents($path), true);

    return is_array($decoded) ? $decoded : null;
}

/**
 * Distinguish a missing record from a record that cannot be read.
 *
 * @return array{present:bool,read_failed:bool,data:array<string,mixed>|null}
 */
function orange_restore_private_engine_read_json_file(string $path): array
{
    if (!is_file($path)) {
        return ['present' => false, 'read_failed' => false, 'data' => null];
    }
    $raw = @file_get_contents($path);
    if (!is_string($raw) || $raw === '') {
        return ['present' => true, 'read_failed' => true, 'data' => null];
    }
    try {
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    } catch (Throwable) {
        return ['present' => true, 'read_failed' => true, 'data' => null];
    }
    if (!is_array($decoded)) {
        return ['present' => true, 'read_failed' => true, 'data' => null];
    }

    return ['present' => true, 'read_failed' => false, 'data' => $decoded];
}

/**
 * Engine launch outcome from the existing init ledger and state file.
 * Missing PID after START is unresolved. An unreadable state file is not PID 0.
 *
 * @return 'no_engine_record'|'pre_launch_failed'|'launch_unresolved'|'state_unreadable'|'process_proven_stopped'|'process_still_blocking'
 */
function orange_restore_private_engine_launch_disposition(string $workRoot, string $jobId): string
{
    $root = orange_restore_private_engine_root_path($workRoot, $jobId);
    $ledgerObs = orange_restore_private_engine_read_json_file(
        $root . DIRECTORY_SEPARATOR . ORANGE_RESTORE_PRIVATE_ENGINE_INIT_LEDGER_FILE
    );
    $stateObs = orange_restore_private_engine_read_json_file(
        $root . DIRECTORY_SEPARATOR . ORANGE_RESTORE_PRIVATE_ENGINE_STATE_FILE
    );
    if (!empty($ledgerObs['read_failed']) || !empty($stateObs['read_failed'])) {
        return 'state_unreadable';
    }
    $ledger = $ledgerObs['data'];
    $state = $stateObs['data'];
    if ($ledger === null && $state === null) {
        return 'no_engine_record';
    }
    $launchStarted = is_array($ledger) && !empty($ledger['launch_started']);
    $phase = is_array($ledger) ? (string) ($ledger['phase'] ?? '') : '';
    if (!$launchStarted && in_array($phase, ['START', 'BOOTSTRAP', 'READY'], true)) {
        $launchStarted = true;
    }
    $resolved = is_array($ledger) && !empty($ledger['resolved']);
    // READY is a settled engine. FAILED is not: record_spawn_failure keeps
    // launch_started when the result was lost. The phase name alone must not
    // let an older attempt token prove that newer launch is absent.
    $unresolvedLaunch = $launchStarted && !$resolved && $phase !== 'READY';
    $storedPid = is_array($state) && array_key_exists('engine_pid', $state)
        ? (int) $state['engine_pid']
        : null;
    $ledgerToken = is_array($ledger) ? trim((string) ($ledger['attempt_token'] ?? '')) : '';
    $stateToken = is_array($state) ? trim((string) ($state['launch_attempt_token'] ?? '')) : '';
    $pidBoundToLaunch = false;
    if ($storedPid !== null && $storedPid > 0) {
        if ($ledgerToken !== '' && $stateToken !== '' && hash_equals($ledgerToken, $stateToken)) {
            $pidBoundToLaunch = true;
        } elseif (!$unresolvedLaunch) {
            // No newer unresolved launch: the stored pid is still this engine record.
            $pidBoundToLaunch = true;
        }
    }
    // An older engine pid must not prove that a newer launch, whose pid was not saved, is absent.
    if ($storedPid !== null && $storedPid > 0 && $pidBoundToLaunch) {
        $engineNeedles = function_exists('orange_restore_center_process_identity_needles')
            ? orange_restore_center_process_identity_needles(['job_id' => $jobId], 'engine')
            : [
                strtolower($jobId),
                strtolower(ORANGE_RESTORE_PRIVATE_ENGINE_DIRNAME),
            ];
        $inspect = orange_restore_private_engine_bounded_pid_inspect($storedPid, [
            'expect_name_regex' => '^(mysqld|mariadbd)(\\.exe)?$',
            'expect_cmdline_substrings' => $engineNeedles,
        ]);
        $status = (string) ($inspect['status'] ?? ORANGE_RESTORE_PE_PID_UNKNOWN);
        if ($status === ORANGE_RESTORE_PE_PID_NOT_ALIVE_PROVEN
            || $status === ORANGE_RESTORE_PE_PID_ALIVE_IDENTITY_MISMATCH) {
            return 'process_proven_stopped';
        }

        return 'process_still_blocking';
    }
    if ($unresolvedLaunch || ($launchStarted && ($storedPid === null || $storedPid <= 0))) {
        return 'launch_unresolved';
    }
    if (is_array($ledger) && !empty($ledger['terminal_failure'])) {
        return 'pre_launch_failed';
    }

    return 'no_engine_record';
}

/**
 * A claim array is not ownership evidence. Only a current, identified attempt is.
 *
 * @param array<string, mixed>|null $claim
 */
function orange_restore_step7_claim_attempt_is_authoritative(?array $claim): bool
{
    if (!is_array($claim) || (string) ($claim['state'] ?? '') === 'released') {
        return false;
    }
    $phase = (string) ($claim['phase'] ?? '');
    $schedulerPid = (int) ($claim['scheduler_pid'] ?? 0);
    $enginePid = (int) ($claim['private_engine_pid'] ?? 0);
    $launcherPid = (int) ($claim['launcher_pid'] ?? 0);
    $workerPid = (int) ($claim['php_worker_pid'] ?? 0);
    $attemptId = trim((string) ($claim['attempt_id'] ?? ''));

    return match ($phase) {
        'before_spawn' => $schedulerPid > 0,
        'engine_prepared' => $enginePid > 0 || $schedulerPid > 0,
        'spawned' => $launcherPid > 0 || $workerPid > 0 || $attemptId !== '',
        'registered' => $workerPid > 0 && $attemptId !== '',
        default => false,
    };
}

function orange_restore_step7_probe_class_for_side(bool $matched, bool $ownershipUnresolved, bool $attemptAuthoritative): string
{
    if ($matched) {
        return ORANGE_RESTORE_STEP7_PROC_MATCHED_ACTIVE;
    }
    if ($ownershipUnresolved && !$attemptAuthoritative) {
        return ORANGE_RESTORE_STEP7_PROC_INSPECTION_UNAVAILABLE;
    }

    return ORANGE_RESTORE_STEP7_PROC_NO_JOB_SCOPED_FOUND;
}

/**
 * Atomic init-ledger write (temp + rename; never stores secrets/paths/PIDs/raw logs).
 *
 * @param array<string, mixed> $ledger
 */
function orange_restore_private_engine_init_ledger_write(string $workRoot, string $jobId, array $ledger): void
{
    $root = orange_restore_private_engine_root($workRoot, $jobId);
    if (!is_dir($root) && !@mkdir($root, 0775, true) && !is_dir($root)) {
        throw new RuntimeException(ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_PROVISION_FAILED);
    }
    unset(
        $ledger['password'],
        $ledger['admin_password'],
        $ledger['runtime_password'],
        $ledger['mysqld'],
        $ledger['mysql'],
        $ledger['basedir'],
        $ledger['datadir'],
        $ledger['socket'],
        $ledger['option_file'],
        $ledger['absolute_paths'],
        $ledger['raw_log'],
        $ledger['error_log_raw'],
        $ledger['pid'],
        $ledger['engine_pid'],
        $ledger['port']
    );
    $ledger['record_version'] = ORANGE_RESTORE_PRIVATE_ENGINE_INIT_LEDGER_VERSION;
    $ledger['job_id'] = $jobId;
    $ledger['updated_at'] = gmdate('c');
    $json = json_encode($ledger, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        throw new RuntimeException(ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_PROVISION_FAILED);
    }
    $target = $root . DIRECTORY_SEPARATOR . ORANGE_RESTORE_PRIVATE_ENGINE_INIT_LEDGER_FILE;
    $tmp = $target . '.tmp.' . bin2hex(random_bytes(4));
    if (file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
        @unlink($tmp);
        throw new RuntimeException(ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_PROVISION_FAILED);
    }
    if (!@rename($tmp, $target)) {
        @unlink($target);
        if (!@rename($tmp, $target)) {
            @unlink($tmp);
            throw new RuntimeException(ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_PROVISION_FAILED);
        }
    }
}

/** Bounded private-engine PID inspect statuses (Pattern B — never map UNKNOWN/UNAVAILABLE → absent). */
const ORANGE_RESTORE_PE_PID_ALIVE_MATCHING = 'ALIVE_MATCHING_ENGINE';
const ORANGE_RESTORE_PE_PID_NOT_ALIVE_PROVEN = 'NOT_ALIVE_PROVEN';
const ORANGE_RESTORE_PE_PID_ALIVE_IDENTITY_MISMATCH = 'ALIVE_IDENTITY_MISMATCH';
const ORANGE_RESTORE_PE_PID_METADATA_INVALID = 'METADATA_INVALID';
const ORANGE_RESTORE_PE_PID_INSPECTION_UNAVAILABLE = 'INSPECTION_UNAVAILABLE';
const ORANGE_RESTORE_PE_PID_UNKNOWN = 'UNKNOWN';

/**
 * Capture a short inspection command, never a restore worker or DB daemon.
 * Direct argv owns the probe process (no cmd.exe wrapper / exec fallback).
 * Files avoid Windows pipe reads that can block despite stream_set_blocking(false).
 * Only a confirmed stopped child may be closed or have its captures removed.
 *
 * @param list<string> $command
 * @return array<string, mixed>
 */
function orange_restore_step7_process_probe_capture(array $command, int $budgetMs = 2000, bool $diagnosticOnly = false): array
{
    $result = ['started' => false, 'exit_code' => -1, 'stdout' => '', 'stderr' => '',
        'timed_out' => false, 'stop_confirmed' => false, 'output_truncated' => false];
    if (!empty($GLOBALS['orange_restore_diagnostic_forbid_process_spawn'])
        || !empty($GLOBALS['orange_restore_step7_process_probe_unconfirmed']) || $command === [] || $budgetMs <= 0) {
        return $result;
    }
    foreach (['proc_open', 'proc_get_status', 'proc_terminate', 'proc_close', 'hrtime'] as $fn) {
        if (!function_exists($fn)) {
            return $result;
        }
    }
    $stdoutPath = @tempnam(sys_get_temp_dir(), 'orange_s7_out_');
    $stderrPath = @tempnam(sys_get_temp_dir(), 'orange_s7_err_');
    if ($stdoutPath === false || $stderrPath === false) {
        if (is_string($stdoutPath)) { @unlink($stdoutPath); }
        if (is_string($stderrPath)) { @unlink($stderrPath); }
        return $result;
    }
    $process = null;
    $started = hrtime(true);
    // Only the explicit diagnostic profile receives the longer ceiling; ordinary/PID probes retain their cap.
    $deadline = $started + min($budgetMs, $diagnosticOnly ? 15000 : 5000) * 1000000;
    try {
        $process = @proc_open($command, [
            0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'],
            1 => ['file', $stdoutPath, 'wb'],
            2 => ['file', $stderrPath, 'wb'],
        ], $pipes, null, null, ['bypass_shell' => true, 'suppress_errors' => true]);
        if (!is_resource($process)) {
            return $result;
        }
        $result['started'] = true;
        while (true) {
            $status = @proc_get_status($process);
            $result['timed_out'] = hrtime(true) >= $deadline;
            if (!is_array($status)) {
                break;
            }
            $result['pid'] = (int) ($status['pid'] ?? 0);
            if ($status['running'] === false) {
                $result['stop_confirmed'] = true;
                // PHP 8.2 proc_close may return -1 after this first terminal status.
                $result['exit_code'] = (int) ($status['exitcode'] ?? -1);
                break;
            }
            if ($result['timed_out']) {
                break;
            }
            usleep(20000);
        }
    } catch (Throwable) {
        $result['stderr'] = 'process_probe_capture_failed';
    } finally {
        if (is_resource($process)) {
            if (!$result['stop_confirmed']) {
                // This handle belongs only to the short inspection child, not the PID being inspected.
                @proc_terminate($process, 9);
                $stopDeadline = hrtime(true) + 500000000;
                do {
                    $status = @proc_get_status($process);
                    if (is_array($status) && $status['running'] === false) {
                        $result['stop_confirmed'] = true;
                        break;
                    }
                    usleep(20000);
                } while (hrtime(true) < $stopDeadline);
                // A child stopped by us can never be a successful inspection.
                $result['exit_code'] = -1;
            }
            if ($result['stop_confirmed']) {
                @proc_close($process);
            }
            // PHP 8.2's normal resource destructor does not wait; proc_close does.
            // Release an unconfirmed handle without an unbounded wait or claiming it stopped.
            unset($process);
        }
        if (!$result['started'] || $result['stop_confirmed']) {
            $out = @file_get_contents($stdoutPath, false, null, 0, 65537);
            $err = @file_get_contents($stderrPath, false, null, 0, 65537);
            if ($out === false || $err === false) {
                $result['exit_code'] = -1;
            }
            $result['output_truncated'] = strlen((string) $out) > 65536 || strlen((string) $err) > 65536;
            $result['stdout'] = substr((string) $out, 0, 65536);
            $result['stderr'] .= substr((string) $err, 0, 65536);
            @unlink($stdoutPath);
            @unlink($stderrPath);
        } else {
            // Internal evidence only. Callers never expose paths/PIDs in public readiness.
            $result['capture_paths'] = [$stdoutPath, $stderrPath];
            $GLOBALS['orange_restore_step7_process_probe_unconfirmed'] = true;
        }
        $result['elapsed_ms'] = (int) ((hrtime(true) - $started) / 1000000);
    }
    return $result;
}

/** @return list<string>|null */
function orange_restore_step7_process_probe_lines(array $capture): ?array
{
    if (($capture['started'] ?? false) !== true || ($capture['stop_confirmed'] ?? false) !== true
        || ($capture['timed_out'] ?? true) !== false || ($capture['output_truncated'] ?? false) !== false
        || ($capture['exit_code'] ?? -1) !== 0 || trim((string) ($capture['stderr'] ?? '')) !== '') {
        return null;
    }
    $lines = preg_split('/\r\n|\n|\r/', trim((string) ($capture['stdout'] ?? '')));
    if (!is_array($lines) || array_pop($lines) !== 'DONE' || in_array('DONE', $lines, true)) {
        return null;
    }
    return $lines;
}

/** Explicit capability for the diagnostic-only API; old engines must not silently substitute a start. */
function orange_restore_step7_process_probe_diagnostic_version(): int
{
    return 1;
}

/** @return list<string> */
function orange_restore_step7_process_probe_error_categories(): array
{
    return ['NotSpecified', 'OpenError', 'CloseError', 'DeviceError', 'DeadlockDetected',
        'InvalidArgument', 'InvalidData', 'InvalidOperation', 'InvalidResult', 'InvalidType',
        'MetadataError', 'NotImplemented', 'NotInstalled', 'ObjectNotFound', 'OperationStopped',
        'OperationTimeout', 'SyntaxError', 'ParserError', 'PermissionDenied', 'ResourceBusy',
        'ResourceExists', 'ResourceUnavailable', 'ReadError', 'WriteError', 'FromStdErr',
        'SecurityError', 'ProtocolError', 'ConnectionError', 'AuthenticationError',
        'LimitsExceeded', 'QuotaExceeded', 'NotEnabled', 'unknown'];
}

/** Strict public projection, also used after parsing the owned PowerShell protocol. */
function orange_restore_step7_process_probe_safe_error_record(array $record): ?array
{
    if (!in_array($record['category'] ?? null, orange_restore_step7_process_probe_error_categories(), true)
        || !in_array($record['exception_kind'] ?? null,
            ['cim', 'timeout', 'unauthorized_access', 'com', 'win32', 'other'], true)) {
        return null;
    }
    $safe = ['category' => $record['category'], 'exception_kind' => $record['exception_kind']];
    foreach (['fqid_hresult', 'inner1_hresult', 'inner1_native', 'inner2_hresult', 'inner2_native', 'provider_error_code'] as $key) {
        if (!array_key_exists($key, $record)) { return null; }
        $value = $record[$key];
        $minimum = $key === 'fqid_hresult' ? 0 : -2147483648;
        if ($value !== null && (!is_int($value) || $value < $minimum || $value > 4294967295)) {
            return null;
        }
        $safe[$key] = $value;
    }
    return $safe;
}

/** Parse one complete versioned suffix; malformed/unknown details never refine a failure. */
function orange_restore_step7_process_probe_error_record(string $suffix): ?array
{
    if (strlen($suffix) > 1024) { return null; }
    $keys = ['RECORD', 'CATEGORY', 'FQID', 'KIND', 'I1H', 'I1N', 'I2H', 'I2N', 'PROVIDER'];
    $parts = explode('|', $suffix);
    if (count($parts) !== count($keys)) { return null; }
    $values = [];
    foreach ($keys as $i => $key) {
        $part = explode('=', $parts[$i], 2);
        if (count($part) !== 2 || $part[0] !== $key) { return null; }
        $values[$key] = $part[1];
    }
    if ($values['RECORD'] !== '1') { return null; }
    $record = ['category' => $values['CATEGORY'], 'exception_kind' => $values['KIND']];
    foreach (['FQID' => 'fqid_hresult', 'I1H' => 'inner1_hresult', 'I1N' => 'inner1_native',
        'I2H' => 'inner2_hresult', 'I2N' => 'inner2_native', 'PROVIDER' => 'provider_error_code'] as $key => $name) {
        $value = $values[$key];
        if ($value !== 'NULL' && preg_match('/\A-?(?:0|[1-9][0-9]{0,9})\z/', $value) !== 1) { return null; }
        $record[$name] = $value === 'NULL' ? null : (int) $value;
    }
    return orange_restore_step7_process_probe_safe_error_record($record);
}

/**
 * A failed probe's observed outcome only. Never expose capture text, paths, PIDs or argv.
 * Missing measurements stay null; this does not diagnose the underlying OS failure.
 *
 * @return array<string, mixed>
 */
function orange_restore_step7_process_probe_failure(array $capture): array
{
    if ($capture === []) {
        $category = 'not_captured';
    } elseif (($capture['started'] ?? false) !== true) {
        $category = 'not_started';
    } elseif (($capture['stop_confirmed'] ?? false) !== true) {
        $category = 'stop_unconfirmed';
    } elseif (($capture['timed_out'] ?? true) !== false) {
        $category = 'timed_out';
    } elseif (($capture['output_truncated'] ?? false) !== false) {
        $category = 'output_truncated';
    } elseif (($capture['exit_code'] ?? -1) !== 0) {
        $category = 'exit_nonzero';
    } elseif (trim((string) ($capture['stderr'] ?? '')) !== '') {
        $category = 'stderr_present';
    } else {
        $category = 'protocol_unusable';
    }
    $safe = ['category' => $category, 'outcome' => 'inspection_unavailable'];
    foreach (['started', 'stop_confirmed', 'timed_out', 'output_truncated'] as $key) {
        $safe[$key] = is_bool($capture[$key] ?? null) ? $capture[$key] : null;
    }
    $safe['exit_code'] = is_int($capture['exit_code'] ?? null) ? $capture['exit_code'] : null;
    $safe['elapsed_ms'] = is_int($capture['elapsed_ms'] ?? null) && $capture['elapsed_ms'] >= 0
        ? $capture['elapsed_ms'] : null;
    // Only the exact owned protocol can refine exit 2; stderr/junk stays generic.
    if ($category === 'exit_nonzero' && ($capture['exit_code'] ?? null) === 2
        && trim((string) ($capture['stderr'] ?? '')) === '') {
        $lines = preg_split('/\r\n|\n|\r/', rtrim((string) ($capture['stdout'] ?? ''), "\r\n"));
        $token = is_array($lines) ? array_pop($lines) : null;
        if (is_array($lines) && array_diff($lines, ['MATCH_PHP', 'MATCH_DB']) === []) {
            $errorRecord = null;
            if (is_string($token) && ($recordOffset = strpos($token, '|RECORD=')) !== false) {
                $errorRecord = orange_restore_step7_process_probe_error_record(substr($token, $recordOffset + 1));
                $prefix = substr($token, 0, $recordOffset);
                $token = $errorRecord !== null && (str_starts_with($prefix, 'INSPECT_FAIL_QUERY|')
                    || str_starts_with($prefix, 'INSPECT_FAIL_LOOP|')) ? $prefix : '';
            }
            if ($token === 'INSPECT_FAIL_COMMAND_LINE') {
                $safe += ['probe_reason' => 'command_line_unavailable', 'hresult' => null, 'native_error_code' => null];
            } elseif (is_string($token) && preg_match(
                '/\AINSPECT_FAIL_(QUERY|LOOP)\|HRESULT=(NULL|-?(?:0|[1-9][0-9]{0,9}))\|NATIVE=(NULL|-?(?:0|[1-9][0-9]{0,9}))\z/',
                $token, $parts
            ) === 1) {
                $codes = [];
                foreach (['hresult' => $parts[2], 'native_error_code' => $parts[3]] as $key => $value) {
                    if ($value !== 'NULL' && ((int) $value < -2147483648 || (int) $value > 4294967295)) {
                        $codes = [];
                        break;
                    }
                    $codes[$key] = $value === 'NULL' ? null : (int) $value;
                }
                if (count($codes) === 2) {
                    $safe += ['probe_reason' => $parts[1] === 'QUERY' ? 'cim_query_exception' : 'process_scan_exception'] + $codes;
                    if ($errorRecord !== null) { $safe['error_record'] = $errorRecord; }
                }
            }
        }
    }
    return $safe;
}

/** @return array<string, mixed> */
function orange_restore_step7_process_probe_result(array $capture): array
{
    $empty = [
        'inspection_available' => false,
        'php_job_match' => false,
        'db_job_match' => false,
        'ownership_unresolved' => false,
    ];
    $lines = orange_restore_step7_process_probe_lines($capture);
    if ($lines === null || array_diff($lines, ['MATCH_PHP', 'MATCH_DB', 'UNOWNED']) !== []) {
        return $empty + ['process_probe_failure' => orange_restore_step7_process_probe_failure($capture)];
    }
    return ['inspection_available' => true,
        'php_job_match' => in_array('MATCH_PHP', $lines, true),
        'db_job_match' => in_array('MATCH_DB', $lines, true),
        'ownership_unresolved' => in_array('UNOWNED', $lines, true)];
}

function orange_restore_step7_pid_probe_result(array $capture): string
{
    $lines = orange_restore_step7_process_probe_lines($capture);
    if ($lines === null || count($lines) !== 1) {
        return ORANGE_RESTORE_PE_PID_UNKNOWN;
    }
    return match ($lines[0]) {
        'NONE' => ORANGE_RESTORE_PE_PID_NOT_ALIVE_PROVEN,
        'MATCH' => ORANGE_RESTORE_PE_PID_ALIVE_MATCHING,
        'MISMATCH' => ORANGE_RESTORE_PE_PID_ALIVE_IDENTITY_MISMATCH,
        default => ORANGE_RESTORE_PE_PID_UNKNOWN,
    };
}

/**
 * Read-only PID inspection: 2000ms probe budget plus at most 500ms stop confirmation.
 * Never kill/start/stop/mutate PID, datadir, lock, job, or audit.
 * Never maps UNKNOWN or INSPECTION_UNAVAILABLE to process absence.
 *
 * @param array{
 *   expect_name_regex?:string,
 *   expect_cmdline_substrings?:list<string>
 * } $expect
 * @return array{status:string,inspection_available:bool,elapsed_ms:int}
 */
function orange_restore_private_engine_bounded_pid_inspect(int $pid, array $expect = []): array
{
    $started = microtime(true);
    $budgetMs = 2000;
    $finish = static function (string $status, bool $available) use ($started): array {
        return [
            'status' => $status,
            'inspection_available' => $available,
            'elapsed_ms' => (int) round((microtime(true) - $started) * 1000),
        ];
    };

    if (!empty($GLOBALS['orange_restore_diagnostic_forbid_process_spawn'])
        || !empty($GLOBALS['orange_restore_step7_process_probe_unconfirmed'])) {
        return $finish(ORANGE_RESTORE_PE_PID_INSPECTION_UNAVAILABLE, false);
    }

    if (isset($GLOBALS['orange_restore_private_engine_bounded_pid_inspect_override'])) {
        $override = $GLOBALS['orange_restore_private_engine_bounded_pid_inspect_override'];
        if (is_callable($override)) {
            $override = $override($pid, $expect);
        }
        if (is_string($override)) {
            return $finish($override, true);
        }
        if (is_array($override) && isset($override['status'])) {
            return [
                'status' => (string) $override['status'],
                'inspection_available' => array_key_exists('inspection_available', $override)
                    ? (bool) $override['inspection_available']
                    : true,
                'elapsed_ms' => (int) ($override['elapsed_ms']
                    ?? (int) round((microtime(true) - $started) * 1000)),
            ];
        }
    }

    if ($pid <= 0) {
        return $finish(ORANGE_RESTORE_PE_PID_METADATA_INVALID, true);
    }

    $nameRegex = trim((string) ($expect['expect_name_regex'] ?? ''));
    /** @var list<string> $needles */
    $needles = [];
    foreach ((array) ($expect['expect_cmdline_substrings'] ?? []) as $needle) {
        $n = strtolower(trim((string) $needle));
        if ($n !== '') {
            $needles[] = $n;
        }
    }

    $identityFromCmdline = static function (string $cmdline, string $procName) use ($nameRegex, $needles): string {
        $cl = strtolower($cmdline);
        $nm = strtolower($procName);
        if ($nameRegex !== '') {
            if ($nm === '') {
                return ORANGE_RESTORE_PE_PID_UNKNOWN;
            }
            if (@preg_match('/' . $nameRegex . '/i', $nm) !== 1) {
                return ORANGE_RESTORE_PE_PID_ALIVE_IDENTITY_MISMATCH;
            }
        }
        foreach ($needles as $n) {
            if ($cl === '') {
                return ORANGE_RESTORE_PE_PID_UNKNOWN;
            }
            $forward = str_replace('\\', '/', $n);
            $backward = str_replace('/', '\\', $n);
            if (!str_contains($cl, $n) && !str_contains($cl, $forward) && !str_contains($cl, $backward)) {
                return ORANGE_RESTORE_PE_PID_ALIVE_IDENTITY_MISMATCH;
            }
        }

        return ORANGE_RESTORE_PE_PID_ALIVE_MATCHING;
    };

    if (function_exists('posix_kill')) {
        $alive = @posix_kill($pid, 0);
        if (!$alive) {
            $absent = function_exists('posix_get_last_error') && posix_get_last_error() === 3;
            return $finish($absent ? ORANGE_RESTORE_PE_PID_NOT_ALIVE_PROVEN : ORANGE_RESTORE_PE_PID_UNKNOWN, $absent);
        }
        if ($nameRegex === '' && $needles === []) {
            return $finish(ORANGE_RESTORE_PE_PID_ALIVE_MATCHING, true);
        }
        $cmdFile = '/proc/' . $pid . '/cmdline';
        $raw = is_file($cmdFile) ? (string) @file_get_contents($cmdFile) : '';
        $cl = str_replace("\0", ' ', $raw);
        $comm = is_file('/proc/' . $pid . '/comm')
            ? trim((string) @file_get_contents('/proc/' . $pid . '/comm'))
            : '';

        $status = $identityFromCmdline($cl, $comm);
        return $finish($status, $status !== ORANGE_RESTORE_PE_PID_UNKNOWN);
    }

    if (PHP_OS_FAMILY !== 'Windows') {
        return $finish(ORANGE_RESTORE_PE_PID_INSPECTION_UNAVAILABLE, false);
    }

    if (!function_exists('proc_open')) {
        return $finish(ORANGE_RESTORE_PE_PID_INSPECTION_UNAVAILABLE, false);
    }

    // One CIM query. Missing/inaccessible command lines are UNKNOWN, never absent.
    $psQuote = static fn (string $value): string => "'" . str_replace("'", "''", $value) . "'";
    $ps = '$ErrorActionPreference=\'Stop\'; $rx=' . $psQuote($nameRegex) . ';'
        . '$need=@(' . implode(',', array_map($psQuote, $needles)) . ');'
        . 'try { $p=Get-CimInstance Win32_Process -Filter "ProcessId=' . $pid . '" -OperationTimeoutSec 1 -ErrorAction Stop;'
        . 'if ($null -eq $p) { Write-Output \'NONE\'; Write-Output \'DONE\'; exit 0 };'
        . '$nm=[string]$p.Name; $cl=[string]$p.CommandLine;'
        . 'if ([string]::IsNullOrWhiteSpace($nm) -or ($need.Count -gt 0 -and [string]::IsNullOrWhiteSpace($cl))) {'
        . 'Write-Output \'UNKNOWN\'; Write-Output \'DONE\'; exit 0 };'
        . '$match=($rx -eq \'\' -or $nm -match $rx); $cl=$cl.ToLowerInvariant();'
        . 'foreach ($n in $need) { $fwd=$n.Replace([char]92,[char]47); $bwd=$n.Replace([char]47,[char]92);'
        . 'if (-not ($cl.Contains($n) -or $cl.Contains($fwd) -or $cl.Contains($bwd))) { $match=$false } };'
        . 'if ($match) { Write-Output \'MATCH\' } else { Write-Output \'MISMATCH\' };'
        . 'Write-Output \'DONE\'; exit 0 } catch { Write-Output \'INSPECT_FAIL\'; exit 2 }';
    $remainingMs = $budgetMs - (int) round((microtime(true) - $started) * 1000);
    $capture = orange_restore_step7_process_probe_capture(
        ['powershell.exe', '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-Command', '& { ' . $ps . ' }'],
        $remainingMs
    );
    $status = orange_restore_step7_pid_probe_result($capture);
    $result = $finish($status, $status !== ORANGE_RESTORE_PE_PID_UNKNOWN);
    if ($status === ORANGE_RESTORE_PE_PID_UNKNOWN) {
        $result['process_probe_failure'] = orange_restore_step7_process_probe_failure($capture);
    }
    return $result;
}

/**
 * Map bounded PID inspect status → Step-7 process liveness class (no absence coercion).
 */
function orange_restore_private_engine_liveness_class_from_pid_inspect(
    string $inspectStatus,
    bool $runtimeHealthyFallback
): string {
    return match ($inspectStatus) {
        ORANGE_RESTORE_PE_PID_ALIVE_MATCHING => ORANGE_RESTORE_STEP7_PROC_MATCHED_ACTIVE,
        ORANGE_RESTORE_PE_PID_NOT_ALIVE_PROVEN => ORANGE_RESTORE_STEP7_PROC_MATCHED_TERMINAL_OR_DEAD,
        ORANGE_RESTORE_PE_PID_ALIVE_IDENTITY_MISMATCH => ORANGE_RESTORE_STEP7_PROC_PID_IDENTITY_MISMATCH,
        ORANGE_RESTORE_PE_PID_METADATA_INVALID => ORANGE_RESTORE_STEP7_PROC_METADATA_ABSENT_LEGACY,
        ORANGE_RESTORE_PE_PID_INSPECTION_UNAVAILABLE => ORANGE_RESTORE_STEP7_PROC_INSPECTION_UNAVAILABLE,
        default => $runtimeHealthyFallback
            ? ORANGE_RESTORE_STEP7_PROC_MATCHED_ACTIVE
            : ORANGE_RESTORE_STEP7_PROC_INSPECTION_UNAVAILABLE,
    };
}

/**
 * Whether read-only OS process inspection is available (no mutation).
 */
function orange_restore_step7_process_inspection_available(): bool
{
    if (!empty($GLOBALS['orange_restore_diagnostic_forbid_process_spawn'])
        || !empty($GLOBALS['orange_restore_step7_process_probe_unconfirmed'])) {
        return false;
    }
    if (isset($GLOBALS['orange_restore_step7_process_inspection_override'])) {
        return (bool) $GLOBALS['orange_restore_step7_process_inspection_override'];
    }
    if (PHP_OS_FAMILY !== 'Windows') {
        return is_dir('/proc');
    }
    foreach (['proc_open', 'proc_get_status', 'proc_terminate', 'proc_close', 'hrtime'] as $fn) {
        if (!function_exists($fn)) {
            return false;
        }
    }
    return true;
}

/**
 * Shared Windows classifier for the job-scoped probe.
 * An empty command line is not evidence for this job and must not fail the scan:
 * other sites on the same host often hide CommandLine. A process that belongs to
 * this job is identified by its recorded PID, where an empty command line stays UNKNOWN.
 */
function orange_restore_step7_windows_job_process_classifier(): string
{
    return 'foreach ($p in @($rows)) {'
        . '$cl=[string]$p.CommandLine;'
        . 'if ([string]::IsNullOrWhiteSpace($cl)) { Write-Output \'UNOWNED\'; continue };'
        . '$cl=$cl.ToLowerInvariant();'
        . 'if (!$cl.Contains($needJob)) { continue };'
        . 'if (!$cl.Contains($needDir) -and $cl -notlike \'*restore*shadow*\') { continue };'
        . 'if ([string]$p.Name -match \'^php\') { Write-Output \'MATCH_PHP\' } else { Write-Output \'MATCH_DB\' }'
        . '}';
}

/**
 * Narrow job-scoped process probe. Returns match counts only — never paths/PIDs/commands.
 *
 * @return array{inspection_available:bool,php_job_match:bool,db_job_match:bool}
 */
function orange_restore_step7_job_scoped_process_probe(string $workRoot, string $jobId, bool $diagnosticOnly = false): array
{
    $empty = ['inspection_available' => false, 'php_job_match' => false, 'db_job_match' => false];
    if (!empty($GLOBALS['orange_restore_diagnostic_forbid_process_spawn'])
        || !empty($GLOBALS['orange_restore_step7_process_probe_unconfirmed'])) {
        return $empty;
    }
    if (isset($GLOBALS['orange_restore_step7_job_scoped_process_probe_override'])
        && is_array($GLOBALS['orange_restore_step7_job_scoped_process_probe_override'])) {
        return $GLOBALS['orange_restore_step7_job_scoped_process_probe_override'];
    }
    if ($jobId === '' || !orange_restore_step7_process_inspection_available()) {
        return $empty;
    }
    $jobNeedle = strtolower($jobId);
    $dirNeedle = strtolower(ORANGE_RESTORE_PRIVATE_ENGINE_DIRNAME);
    $phpMatch = false;
    $dbMatch = false;
    $available = false;

    if (PHP_OS_FAMILY === 'Windows') {
        // Only protocol tokens leave CIM; unreadable relevant command lines fail closed.
        $psQuote = static fn (string $value): string => "'" . str_replace("'", "''", $value) . "'";
        $ps = '$ErrorActionPreference=\'Stop\'; $needJob=' . $psQuote($jobNeedle) . ';'
            . '$needDir=' . $psQuote($dirNeedle) . ';'
            . '$filter="Name=\'php.exe\' OR Name=\'mysqld.exe\' OR Name=\'mariadbd.exe\'";'
            . '$probeStage=\'QUERY\';'
            . 'try { $c=@(Get-CimInstance Win32_Process -Filter $filter -Property Name,CommandLine -OperationTimeoutSec '
            . '10 -ErrorAction Stop); $probeStage=\'LOOP\';'
            . '$rows=$c; ' . orange_restore_step7_windows_job_process_classifier() . ';'
            . 'Write-Output \'DONE\'; exit 0 } catch {'
            . '$record=$_; $ex=$record.Exception; $hr=\'NULL\'; $native=\'NULL\';'
            . 'try { if ($null -ne $ex.HResult) { $n=[long]$ex.HResult;'
            . 'if ($n -ge -2147483648 -and $n -le 4294967295) { $hr=[string]$n } } } catch {};'
            . 'try { if ($null -ne $ex.NativeErrorCode) { $n=[long]$ex.NativeErrorCode;'
            . 'if ($n -ge -2147483648 -and $n -le 4294967295) { $native=[string]$n } } } catch {};'
            . 'function OrangeProbeCode($v) { try { if ($null -eq $v) { return \'NULL\' }; $n=[long]$v;'
            . 'if ($n -ge -2147483648 -and $n -le 4294967295) { return [string]$n } } catch {}; return \'NULL\' };'
            . '$category=\'unknown\'; $fqid=\'NULL\'; $kind=\'other\';'
            . '$i1h=\'NULL\'; $i1n=\'NULL\'; $i2h=\'NULL\'; $i2n=\'NULL\'; $provider=\'NULL\';'
            . 'try { $cat=[string]$record.CategoryInfo.Category;'
            . 'if (@(\'' . implode("','", orange_restore_step7_process_probe_error_categories()) . '\') -ccontains $cat) { $category=$cat };'
            . 'if ([string]$record.FullyQualifiedErrorId -cmatch \'^HRESULT 0x([0-9A-Fa-f]{8}),Microsoft\\.Management\\.Infrastructure\\.CimCmdlets\\.GetCimInstanceCommand$\') {'
            . '$fqid=[string][Convert]::ToUInt32($Matches[1],16) };'
            . '$kind=switch -Exact ($ex.GetType().FullName) {'
            . '\'Microsoft.Management.Infrastructure.CimException\' { \'cim\' }'
            . '\'System.TimeoutException\' { \'timeout\' }'
            . '\'System.UnauthorizedAccessException\' { \'unauthorized_access\' }'
            . '\'System.Runtime.InteropServices.COMException\' { \'com\' }'
            . '\'System.ComponentModel.Win32Exception\' { \'win32\' } default { \'other\' } };'
            . '$i1=$ex.InnerException; if ($null -ne $i1) { $i1h=OrangeProbeCode $i1.HResult;'
            . '$i1n=OrangeProbeCode $i1.NativeErrorCode; $i2=$i1.InnerException;'
            . 'if ($null -ne $i2) { $i2h=OrangeProbeCode $i2.HResult; $i2n=OrangeProbeCode $i2.NativeErrorCode } };'
            . 'if ($null -ne $ex.ErrorData) { $provider=OrangeProbeCode $ex.ErrorData.CimInstanceProperties[\'error_Code\'].Value }'
            . '} catch {};'
            . '$failureToken=if ($probeStage -eq \'QUERY\') { \'INSPECT_FAIL_QUERY\' } else { \'INSPECT_FAIL_LOOP\' };'
            . 'Write-Output ($failureToken+\'|HRESULT=\'+$hr+\'|NATIVE=\'+$native'
            . '+\'|RECORD=1|CATEGORY=\'+$category+\'|FQID=\'+$fqid+\'|KIND=\'+$kind'
            . '+\'|I1H=\'+$i1h+\'|I1N=\'+$i1n+\'|I2H=\'+$i2h+\'|I2N=\'+$i2n+\'|PROVIDER=\'+$provider); exit 2 }';
        // Use the proven operator-probe budget for this same host-wide CIM query.
        // The result still fails closed; bounded single-PID inspections keep their shorter cap.
        return orange_restore_step7_process_probe_result(orange_restore_step7_process_probe_capture(
            ['powershell.exe', '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-Command', '& { ' . $ps . ' }'],
            15000,
            true
        ));
    } else {
        $available = is_dir('/proc');
        if ($available) {
            foreach (glob('/proc/[0-9]*/cmdline') ?: [] as $cmdFile) {
                $raw = @file_get_contents($cmdFile);
                if (!is_string($raw) || $raw === '') {
                    continue;
                }
                $cl = strtolower(str_replace("\0", ' ', $raw));
                if (!str_contains($cl, $jobNeedle)) {
                    continue;
                }
                if (!str_contains($cl, $dirNeedle) && !str_contains($cl, 'restore') && !str_contains($cl, 'shadow')) {
                    continue;
                }
                if (str_contains($cl, 'php')) {
                    $phpMatch = true;
                }
                if (str_contains($cl, 'mysqld') || str_contains($cl, 'mariadbd')) {
                    $dbMatch = true;
                }
            }
        }
    }

    return [
        'inspection_available' => $available,
        'php_job_match' => $phpMatch,
        'db_job_match' => $dbMatch,
    ];
}

/** One explicit probe only, with a fixed public projection; never schedules or changes job state. */
function orange_restore_step7_job_probe_diagnostic(string $workRoot, string $jobId): array
{
    $probe = orange_restore_step7_job_scoped_process_probe($workRoot, $jobId, true);
    $valid = is_bool($probe['inspection_available'] ?? null) && is_bool($probe['php_job_match'] ?? null)
        && is_bool($probe['db_job_match'] ?? null);
    $available = $valid && $probe['inspection_available'];
    $result = ['inspection_available' => $available,
        'php_job_match' => $available && $probe['php_job_match'],
        'db_job_match' => $available && $probe['db_job_match'],
        // Preserve uncertainty; no PIDs, command lines or process identities leave this projection.
        'ownership_unresolved' => $available && is_bool($probe['ownership_unresolved'] ?? null)
            ? $probe['ownership_unresolved'] : null];
    if ($available) { return $result; }
    $failure = is_array($probe['process_probe_failure'] ?? null) ? $probe['process_probe_failure'] : [];
    $category = $failure['category'] ?? null;
    $safe = ['category' => in_array($category, ['not_captured', 'not_started', 'stop_unconfirmed', 'timed_out',
        'output_truncated', 'exit_nonzero', 'stderr_present', 'protocol_unusable'], true) ? $category : 'not_captured',
        'outcome' => 'inspection_unavailable'];
    foreach (['started', 'stop_confirmed', 'timed_out', 'output_truncated'] as $key) {
        $safe[$key] = is_bool($failure[$key] ?? null) ? $failure[$key] : null;
    }
    $safe['exit_code'] = is_int($failure['exit_code'] ?? null) ? $failure['exit_code'] : null;
    $safe['elapsed_ms'] = is_int($failure['elapsed_ms'] ?? null) && $failure['elapsed_ms'] >= 0 ? $failure['elapsed_ms'] : null;
    if ($safe['category'] === 'exit_nonzero' && $safe['exit_code'] === 2 && $safe['started'] === true
        && $safe['stop_confirmed'] === true && $safe['timed_out'] === false && $safe['output_truncated'] === false
        && in_array($failure['probe_reason'] ?? null, ['command_line_unavailable', 'cim_query_exception', 'process_scan_exception'], true)) {
        $safe['probe_reason'] = $failure['probe_reason'];
        foreach (['hresult', 'native_error_code'] as $key) {
            $safe[$key] = is_int($failure[$key] ?? null) && $failure[$key] >= -2147483648
                && $failure[$key] <= 4294967295 ? $failure[$key] : null;
        }
        if ($safe['probe_reason'] !== 'command_line_unavailable' && is_array($failure['error_record'] ?? null)) {
            $record = orange_restore_step7_process_probe_safe_error_record($failure['error_record']);
            if ($record !== null) { $safe['error_record'] = $record; }
        }
    }
    return $result + ['process_probe_failure' => $safe];
}

/**
 * Read-only attempt/control liveness context (no writes). Never maps METADATA_ABSENT → dead.
 *
 * @return array<string, mixed>
 */
function orange_restore_private_engine_attempt_context(string $workRoot, string $jobId): array
{
    // The diagnostic flag must reach nested public_readiness/preflight calls too.
    // The mutation path never inherits this context: it rechecks actual processes.
    if (!empty($GLOBALS['orange_restore_diagnostic_forbid_process_spawn'])
        && function_exists('orange_restore_center_diagnostic_attempt_context_readonly')) {
        return orange_restore_center_diagnostic_attempt_context_readonly($workRoot, $jobId);
    }
    $job = [];
    if (function_exists('orange_restore_fw_read')) {
        try {
            $job = orange_restore_fw_read($workRoot, $jobId);
        } catch (Throwable) {
            $job = [];
        }
    }
    $status = (string) ($job['status'] ?? '');
    $inflight = in_array($status, [
        defined('ORANGE_RESTORE_FW_STATUS_SHADOW_RESTORE_PENDING') ? ORANGE_RESTORE_FW_STATUS_SHADOW_RESTORE_PENDING : 'shadow_restore_pending',
        defined('ORANGE_RESTORE_FW_STATUS_SHADOW_RESTORE_RUNNING') ? ORANGE_RESTORE_FW_STATUS_SHADOW_RESTORE_RUNNING : 'shadow_restore_running',
        defined('ORANGE_RESTORE_FW_STATUS_SHADOW_RESTORE_VERIFYING') ? ORANGE_RESTORE_FW_STATUS_SHADOW_RESTORE_VERIFYING : 'shadow_restore_verifying',
    ], true);
    $terminalFailed = $status === (defined('ORANGE_RESTORE_FW_STATUS_SHADOW_RESTORE_FAILED')
        ? ORANGE_RESTORE_FW_STATUS_SHADOW_RESTORE_FAILED
        : 'shadow_restore_failed');
    $terminalReady = $status === (defined('ORANGE_RESTORE_FW_STATUS_SHADOW_RESTORE_READY')
        ? ORANGE_RESTORE_FW_STATUS_SHADOW_RESTORE_READY
        : 'shadow_restore_ready');

    $claimBlocks = false;
    $processProbeFailure = null;
    $phpClass = ORANGE_RESTORE_STEP7_PROC_METADATA_ABSENT_LEGACY;
    $claimPresent = false;
    $claim = null;
    if (function_exists('orange_restore_center_worker_run_claim_path')
        && function_exists('orange_restore_center_read_run_claim')) {
        $claimPath = orange_restore_center_worker_run_claim_path($workRoot, $jobId, 'shadow_db');
        $claim = is_file($claimPath) ? orange_restore_center_read_run_claim($claimPath) : null;
        if (is_array($claim)) {
            $claimPresent = true;
            $pid = (int) ($claim['pid'] ?? 0);
            $state = (string) ($claim['state'] ?? '');
            $phase = (string) ($claim['phase'] ?? '');
            $prelaunch = $state !== 'released' && in_array($phase, ['before_spawn', 'engine_prepared'], true);
            if ($prelaunch && function_exists('orange_restore_center_claim_blocks_schedule')) {
                $claimBlocks = orange_restore_center_claim_blocks_schedule($claim, $job, 'shadow_db');
                if ($claimBlocks) {
                    $phpClass = ORANGE_RESTORE_STEP7_PROC_INSPECTION_UNAVAILABLE;
                } else {
                    $phpClass = ORANGE_RESTORE_STEP7_PROC_METADATA_ABSENT_LEGACY;
                }
            } elseif ($state === 'released' || $pid <= 0) {
                $phpClass = ORANGE_RESTORE_STEP7_PROC_METADATA_ABSENT_LEGACY;
            } else {
                $phpNeedles = function_exists('orange_restore_center_process_identity_needles')
                    ? orange_restore_center_process_identity_needles($claim, 'php')
                    : [];
                if ($phpNeedles === []) {
                    $phpClass = ORANGE_RESTORE_STEP7_PROC_INSPECTION_UNAVAILABLE;
                    $claimBlocks = true;
                    $phpInspect = null;
                } else {
                $phpInspect = orange_restore_private_engine_bounded_pid_inspect($pid, [
                    'expect_name_regex' => '^(php)(\\.exe)?$',
                    'expect_cmdline_substrings' => $phpNeedles,
                ]);
                $phpClass = orange_restore_private_engine_liveness_class_from_pid_inspect(
                    (string) ($phpInspect['status'] ?? ORANGE_RESTORE_PE_PID_UNKNOWN),
                    false
                );
                if ($phpClass === ORANGE_RESTORE_STEP7_PROC_INSPECTION_UNAVAILABLE) {
                    $processProbeFailure = $phpInspect['process_probe_failure']
                        ?? orange_restore_step7_process_probe_failure([]);
                }
                if (function_exists('orange_restore_center_claim_blocks_schedule')
                    && orange_restore_center_claim_blocks_schedule(
                        $claim,
                        $job,
                        'shadow_db',
                        $phpClass === ORANGE_RESTORE_STEP7_PROC_MATCHED_ACTIVE ? true : null
                    )) {
                    $claimBlocks = true;
                }
                }
            }
        }
    }

    $dbClass = ORANGE_RESTORE_STEP7_PROC_METADATA_ABSENT_LEGACY;
    $state = orange_restore_private_engine_load_state($workRoot, $jobId);
    $enginePid = is_array($state) ? (int) ($state['engine_pid'] ?? 0) : 0;
    $engineHealthy = orange_restore_private_engine_runtime_healthy($workRoot, $jobId);
    if ($enginePid > 0) {
        $dbInspect = orange_restore_private_engine_bounded_pid_inspect($enginePid, [
            'expect_name_regex' => '^(mysqld|mariadbd)(\\.exe)?$',
            'expect_cmdline_substrings' => [
                strtolower($jobId),
                strtolower(ORANGE_RESTORE_PRIVATE_ENGINE_DIRNAME),
            ],
        ]);
        $dbClass = orange_restore_private_engine_liveness_class_from_pid_inspect(
            (string) ($dbInspect['status'] ?? ORANGE_RESTORE_PE_PID_UNKNOWN),
            $engineHealthy
        );
        if ($dbClass === ORANGE_RESTORE_STEP7_PROC_INSPECTION_UNAVAILABLE
            && $engineHealthy) {
            $dbClass = ORANGE_RESTORE_STEP7_PROC_MATCHED_ACTIVE;
        }
        if ($dbClass === ORANGE_RESTORE_STEP7_PROC_INSPECTION_UNAVAILABLE && $processProbeFailure === null) {
            $processProbeFailure = $dbInspect['process_probe_failure']
                ?? orange_restore_step7_process_probe_failure([]);
        }
    } elseif (is_array($state) && !empty($state['ready']) && $engineHealthy) {
        $dbClass = ORANGE_RESTORE_STEP7_PROC_MATCHED_ACTIVE;
    }

    $probe = ['inspection_available' => false, 'php_job_match' => false, 'db_job_match' => false];
    $needLegacyProbe = ($phpClass === ORANGE_RESTORE_STEP7_PROC_METADATA_ABSENT_LEGACY
        || $dbClass === ORANGE_RESTORE_STEP7_PROC_METADATA_ABSENT_LEGACY);
    if ($needLegacyProbe) {
        $probe = orange_restore_step7_job_scoped_process_probe($workRoot, $jobId);
        if (!$probe['inspection_available']) {
            // Prefer the actual capture when a legacy scan was required; never reuse request-global evidence.
            $processProbeFailure = $probe['process_probe_failure'] ?? $processProbeFailure
                ?? orange_restore_step7_process_probe_failure([]);
            if ($phpClass === ORANGE_RESTORE_STEP7_PROC_METADATA_ABSENT_LEGACY) {
                $phpClass = ORANGE_RESTORE_STEP7_PROC_INSPECTION_UNAVAILABLE;
            }
            if ($dbClass === ORANGE_RESTORE_STEP7_PROC_METADATA_ABSENT_LEGACY) {
                $dbClass = ORANGE_RESTORE_STEP7_PROC_INSPECTION_UNAVAILABLE;
            }
        } else {
            $attemptAuthoritative = orange_restore_step7_claim_attempt_is_authoritative(
                is_array($claim) ? $claim : null
            );
            if ($phpClass === ORANGE_RESTORE_STEP7_PROC_METADATA_ABSENT_LEGACY) {
                $phpClass = orange_restore_step7_probe_class_for_side(
                    !empty($probe['php_job_match']),
                    !empty($probe['ownership_unresolved']),
                    $attemptAuthoritative
                );
            }
            if ($dbClass === ORANGE_RESTORE_STEP7_PROC_METADATA_ABSENT_LEGACY) {
                $dbClass = orange_restore_step7_probe_class_for_side(
                    !empty($probe['db_job_match']),
                    !empty($probe['ownership_unresolved']),
                    $attemptAuthoritative
                );
            }
        }
    }

    $nonActiveProven = [
        ORANGE_RESTORE_STEP7_PROC_NO_JOB_SCOPED_FOUND,
        ORANGE_RESTORE_STEP7_PROC_MATCHED_TERMINAL_OR_DEAD,
        ORANGE_RESTORE_STEP7_PROC_PID_IDENTITY_MISMATCH,
        ORANGE_RESTORE_STEP7_PROC_PID_REUSED,
        ORANGE_RESTORE_STEP7_PROC_EXISTS_OTHER_JOB,
    ];
    $phpActive = $phpClass === ORANGE_RESTORE_STEP7_PROC_MATCHED_ACTIVE;
    $dbActive = $dbClass === ORANGE_RESTORE_STEP7_PROC_MATCHED_ACTIVE;
    // Genuine Step-7 attempt = claim/worker only — never the idle private DB engine service.
    $activeAttempt = $claimBlocks || ($inflight && $phpActive) || $phpActive;

    $phpAbsenceProven = !$phpActive && !$activeAttempt
        && in_array($phpClass, $nonActiveProven, true)
        && ($terminalFailed || $terminalReady || !$claimPresent || !$claimBlocks);
    $processAbsenceProven = $phpAbsenceProven
        && !$dbActive
        && in_array($dbClass, $nonActiveProven, true);

    $engineHealthyOwned = $dbActive
        && ($terminalFailed || $terminalReady || !$inflight)
        && !$phpActive
        && !$claimBlocks
        && (is_array($state) && (!empty($state['ready']) || !empty($state['datadir_job_owned'])));
    $engineServiceState = ORANGE_RESTORE_ENGINE_ABSENT;
    if ($activeAttempt && $dbActive) {
        $engineServiceState = ORANGE_RESTORE_ENGINE_IN_USE_BY_ACTIVE_ATTEMPT;
    } elseif ($engineHealthyOwned) {
        $engineServiceState = ORANGE_RESTORE_ENGINE_READY_IDLE;
    } elseif ($dbClass === ORANGE_RESTORE_STEP7_PROC_MATCHED_TERMINAL_OR_DEAD
        && is_array($state) && !empty($state['datadir_job_owned'])) {
        $engineServiceState = ORANGE_RESTORE_ENGINE_STOPPED_OWNED;
    } elseif ($dbClass === ORANGE_RESTORE_STEP7_PROC_INSPECTION_UNAVAILABLE
        || $dbClass === ORANGE_RESTORE_STEP7_PROC_EVIDENCE_CONTRADICTORY
        || $dbClass === ORANGE_RESTORE_STEP7_PROC_METADATA_ABSENT_LEGACY) {
        $engineServiceState = ORANGE_RESTORE_ENGINE_OWNERSHIP_UNKNOWN;
    } elseif ($dbActive && $inflight) {
        $engineServiceState = ORANGE_RESTORE_ENGINE_STARTING;
    } elseif (is_array($state) && !empty($state['terminal_failure'])) {
        $engineServiceState = ORANGE_RESTORE_ENGINE_FAILED;
    }

    if ($phpActive || $activeAttempt) {
        $absenceConclusion = ORANGE_RESTORE_STEP7_ABSENCE_ACTIVE;
    } elseif ($engineServiceState === ORANGE_RESTORE_ENGINE_READY_IDLE && $phpAbsenceProven) {
        // Idle owned engine is a service lifecycle, not an active attempt blocker.
        $absenceConclusion = ORANGE_RESTORE_STEP7_ABSENCE_PROVEN;
    } elseif ($processAbsenceProven) {
        $absenceConclusion = ORANGE_RESTORE_STEP7_ABSENCE_PROVEN;
    } else {
        $absenceConclusion = ORANGE_RESTORE_STEP7_ABSENCE_NOT_PROVABLE;
    }

    $step8Depends = false;
    if (function_exists('orange_restore_fw_public_row')) {
        $pub = orange_restore_fw_public_row($job);
        $step8Depends = empty($pub['shadow_restore_requestable'])
            && !$terminalFailed
            && $status !== ''
            && !$terminalReady
            && !$inflight;
    }

    // Compatibility aliases for older callers: never invent "dead" for legacy absence.
    $phpCompat = $phpActive ? 'alive'
        : (in_array($phpClass, $nonActiveProven, true) ? 'inactive' : 'unknown');
    $dbCompat = $dbActive ? 'alive'
        : (in_array($dbClass, $nonActiveProven, true) ? 'inactive' : 'unknown');

    return [
        'active_attempt' => $activeAttempt,
        'latest_attempt_terminal' => $terminalFailed || $terminalReady,
        'php_worker_liveness' => $phpCompat,
        'private_db_liveness' => $dbCompat,
        'php_worker_liveness_class' => $phpClass,
        'private_db_liveness_class' => $dbClass,
        'php_worker_absence_proven' => $phpAbsenceProven,
        'process_absence_proven' => $processAbsenceProven
            || ($engineServiceState === ORANGE_RESTORE_ENGINE_READY_IDLE && $phpAbsenceProven),
        'process_absence_conclusion' => $absenceConclusion,
        'engine_service_state' => $engineServiceState,
        'engine_ready_idle' => $engineServiceState === ORANGE_RESTORE_ENGINE_READY_IDLE,
        'process_inspection_available' => !empty($probe['inspection_available'])
            || ($phpClass !== ORANGE_RESTORE_STEP7_PROC_INSPECTION_UNAVAILABLE
                && $dbClass !== ORANGE_RESTORE_STEP7_PROC_INSPECTION_UNAVAILABLE),
        'process_probe_failure' => $processProbeFailure,
        'step8_depends_on_datadir' => $step8Depends,
        'job_status' => $status,
        'claim_present' => $claimPresent,
        'claim_blocks' => $claimBlocks,
    ];
}

/**
 * Classify private datadir with ownership + attempt terminality.
 *
 * $attemptContext keys (all optional):
 *   active_attempt, latest_attempt_terminal, php_worker_liveness, private_db_liveness,
 *   step8_depends_on_datadir (bool)
 *
 * @param array<string, mixed>|null $state
 * @param array<string, mixed>|null $attemptContext
 * @return array{
 *   state:string,owned:bool,writable:bool,has_mysql_system:bool,entry_count:int,
 *   recovery_required:bool,recovery_safe:bool,ownership_proven:bool
 * }
 */
function orange_restore_private_engine_classify_datadir(
    string $engineRoot,
    string $jobId,
    ?array $state = null,
    ?array $attemptContext = null
): array {
    $base = [
        'recovery_required' => false,
        'recovery_safe' => false,
        'ownership_proven' => false,
    ];
    $dataDir = $engineRoot . DIRECTORY_SEPARATOR . 'data';
    if (!is_dir($engineRoot) || !is_dir($dataDir)) {
        return array_merge($base, [
            'state' => 'ABSENT',
            'owned' => false,
            'writable' => is_dir($engineRoot) ? @is_writable($engineRoot) : false,
            'has_mysql_system' => false,
            'entry_count' => 0,
        ]);
    }
    $entries = @scandir($dataDir);
    $names = is_array($entries) ? array_values(array_diff($entries, ['.', '..'])) : [];
    $hasMysql = is_dir($dataDir . DIRECTORY_SEPARATOR . 'mysql');
    $ownedMeta = is_array($state) && array_key_exists('datadir_job_owned', $state)
        ? !empty($state['datadir_job_owned'])
        : null;
    $ownedByPath = $jobId !== '' && str_contains(
        strtolower(str_replace('\\', '/', $engineRoot)),
        '/' . strtolower($jobId) . '/' . strtolower(ORANGE_RESTORE_PRIVATE_ENGINE_DIRNAME)
    );
    $owned = $ownedMeta === true || ($ownedMeta === null && $ownedByPath);
    $ownershipProven = $ownedMeta === true || ($ownedMeta === null && $ownedByPath);
    $writable = @is_writable($dataDir);
    $ctx = is_array($attemptContext) ? $attemptContext : [];
    $activeAttempt = !empty($ctx['active_attempt']);
    $terminalAttempt = !empty($ctx['latest_attempt_terminal']);
    $phpLive = (string) ($ctx['php_worker_liveness'] ?? 'unknown');
    $dbLive = (string) ($ctx['private_db_liveness'] ?? 'unknown');
    $phpClass = (string) ($ctx['php_worker_liveness_class'] ?? '');
    $dbClass = (string) ($ctx['private_db_liveness_class'] ?? '');
    $step8Depends = !empty($ctx['step8_depends_on_datadir']);
    $unknownClasses = [
        ORANGE_RESTORE_STEP7_PROC_METADATA_ABSENT_LEGACY,
        ORANGE_RESTORE_STEP7_PROC_INSPECTION_UNAVAILABLE,
        ORANGE_RESTORE_STEP7_PROC_EVIDENCE_CONTRADICTORY,
        '',
    ];
    $procUnknown = $phpLive === 'unknown' || $dbLive === 'unknown'
        || in_array($phpClass, $unknownClasses, true)
        || in_array($dbClass, $unknownClasses, true);
    // Fixture compat: explicit dead/inactive without class keys is treated as known-inactive.
    if ($ctx !== [] && $phpClass === '' && $dbClass === ''
        && in_array($phpLive, ['dead', 'inactive'], true)
        && in_array($dbLive, ['dead', 'inactive'], true)) {
        $procUnknown = false;
    }
    $engineReadyIdleCtx = !empty($ctx['engine_ready_idle'])
        || (string) ($ctx['engine_service_state'] ?? '') === ORANGE_RESTORE_ENGINE_READY_IDLE;
    // Idle owned private DB engine is a service — not an "active attempt" alive signal.
    $anyAlive = $phpLive === 'alive'
        || $phpClass === ORANGE_RESTORE_STEP7_PROC_MATCHED_ACTIVE
        || ((!$engineReadyIdleCtx) && (
            $dbLive === 'alive' || $dbClass === ORANGE_RESTORE_STEP7_PROC_MATCHED_ACTIVE
        ));
    $absenceOk = array_key_exists('process_absence_proven', $ctx)
        ? !empty($ctx['process_absence_proven'])
        : (!$procUnknown && !$anyAlive && !$activeAttempt);

    if ($names === []) {
        return array_merge($base, [
            'state' => $owned ? 'EMPTY_OWNED' : 'ABSENT',
            'owned' => $owned,
            'writable' => $writable,
            'has_mysql_system' => false,
            'entry_count' => 0,
            'ownership_proven' => $ownershipProven,
        ]);
    }
    if ($ownedMeta === false) {
        return array_merge($base, [
            'state' => 'UNOWNED',
            'owned' => false,
            'writable' => $writable,
            'has_mysql_system' => $hasMysql,
            'entry_count' => count($names),
            'ownership_proven' => true,
        ]);
    }
    if (!$owned && !$ownedByPath) {
        return array_merge($base, [
            'state' => 'MALFORMED_OR_UNKNOWN',
            'owned' => false,
            'writable' => $writable,
            'has_mysql_system' => $hasMysql,
            'entry_count' => count($names),
            'ownership_proven' => false,
        ]);
    }
    if (!$hasMysql) {
        // Never label terminal/historical partial as generic CURRENT without terminality.
        $stateName = 'PARTIAL_OWNED_TERMINAL_ATTEMPT';
        if ($activeAttempt || $anyAlive) {
            $stateName = 'PARTIAL_OWNED_ACTIVE_ATTEMPT';
        } elseif ($terminalAttempt || $ctx === []) {
            // Empty context: owned incomplete datadir is treated as terminal-candidate
            // (live historical shape). Recovery safety still requires process proofs.
            $stateName = 'PARTIAL_OWNED_TERMINAL_ATTEMPT';
        }
        $recoveryRequired = $stateName === 'PARTIAL_OWNED_TERMINAL_ATTEMPT';
        $recoverySafe = $recoveryRequired
            && $ownershipProven
            && $writable
            && !$activeAttempt
            && !$anyAlive
            && !$procUnknown
            && $absenceOk
            && !$step8Depends
            && ($terminalAttempt || $ctx === []);

        return array_merge($base, [
            'state' => $stateName,
            'owned' => true,
            'writable' => $writable,
            'has_mysql_system' => false,
            'entry_count' => count($names),
            'ownership_proven' => $ownershipProven,
            'recovery_required' => $recoveryRequired,
            'recovery_safe' => $recoverySafe,
            'process_absence_proven' => $absenceOk && !$anyAlive && !$activeAttempt,
        ]);
    }
    $ready = is_array($state) && !empty($state['ready']);
    if ($ready && $anyAlive) {
        return array_merge($base, [
            'state' => 'ACTIVE_OWNED',
            'owned' => true,
            'writable' => $writable,
            'has_mysql_system' => true,
            'entry_count' => count($names),
            'ownership_proven' => $ownershipProven,
        ]);
    }

    return array_merge($base, [
        'state' => $ready ? 'READY_OWNED' : 'PARTIAL_OWNED_TERMINAL_ATTEMPT',
        'owned' => true,
        'writable' => $writable,
        'has_mysql_system' => true,
        'entry_count' => count($names),
        'ownership_proven' => $ownershipProven,
        'recovery_required' => !$ready,
        'recovery_safe' => !$ready && $ownershipProven && $writable && !$activeAttempt
            && !$anyAlive && !$procUnknown && $absenceOk && !$step8Depends,
        'process_absence_proven' => $absenceOk && !$anyAlive && !$activeAttempt,
    ]);
}

/**
 * Quarantine terminal owned partial datadir under proven preconditions only.
 *
 * @return array{ok:bool,code:string,quarantined:bool}
 */
function orange_restore_private_engine_quarantine_partial_datadir(
    string $workRoot,
    string $jobId,
    array $classification
): array {
    $state = (string) ($classification['state'] ?? 'UNKNOWN');
    if ($state === 'PARTIAL_OWNED_ACTIVE_ATTEMPT') {
        return [
            'ok' => false,
            'code' => ORANGE_RESTORE_STEP7_TERMINAL_PARTIAL_RECOVERY_NOT_SAFE,
            'quarantined' => false,
        ];
    }
    $terminalStates = [
        'PARTIAL_OWNED_TERMINAL_ATTEMPT',
        'PARTIAL_OWNED_OLDER_TERMINAL_ATTEMPT',
        'PARTIAL_OWNED_CURRENT_ATTEMPT', // legacy alias only when recovery_safe
    ];
    if (!in_array($state, $terminalStates, true)) {
        if (in_array($state, ['UNOWNED', 'UNKNOWN', 'MALFORMED_OR_UNKNOWN'], true)) {
            return [
                'ok' => false,
                'code' => ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_DATADIR_UNOWNED,
                'quarantined' => false,
            ];
        }

        return ['ok' => true, 'code' => 'ok', 'quarantined' => false];
    }
    if ($state === 'PARTIAL_OWNED_CURRENT_ATTEMPT' && empty($classification['recovery_safe'])) {
        return [
            'ok' => false,
            'code' => ORANGE_RESTORE_STEP7_TERMINAL_PARTIAL_RECOVERY_NOT_SAFE,
            'quarantined' => false,
        ];
    }
    if (empty($classification['owned']) || empty($classification['writable'])) {
        return [
            'ok' => false,
            'code' => ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_DATADIR_UNOWNED,
            'quarantined' => false,
        ];
    }
    if (array_key_exists('ownership_proven', $classification) && empty($classification['ownership_proven'])) {
        return [
            'ok' => false,
            'code' => ORANGE_RESTORE_STEP7_DATADIR_OWNERSHIP_UNKNOWN,
            'quarantined' => false,
        ];
    }
    if (array_key_exists('recovery_safe', $classification) && empty($classification['recovery_safe'])) {
        return [
            'ok' => false,
            'code' => ORANGE_RESTORE_STEP7_TERMINAL_PARTIAL_RECOVERY_NOT_SAFE,
            'quarantined' => false,
        ];
    }
    if (orange_restore_private_engine_runtime_healthy($workRoot, $jobId)) {
        return [
            'ok' => false,
            'code' => ORANGE_RESTORE_STEP7_PRIVATE_OWNERSHIP_CONFLICT,
            'quarantined' => false,
        ];
    }

    $root = orange_restore_private_engine_root($workRoot, $jobId);
    $dataDir = $root . DIRECTORY_SEPARATOR . 'data';
    if (!is_dir($dataDir)) {
        return ['ok' => true, 'code' => 'ok', 'quarantined' => false];
    }
    $stamp = gmdate('Ymd\THis');
    $dest = $root . DIRECTORY_SEPARATOR . 'data.quarantine.' . $stamp;
    if (is_dir($dest)) {
        $dest .= '_' . bin2hex(random_bytes(2));
    }
    if (!@rename($dataDir, $dest)) {
        return [
            'ok' => false,
            'code' => ORANGE_RESTORE_STEP7_PRIVATE_TERMINAL_PARTIAL_RECOVERY_FAILED,
            'quarantined' => false,
        ];
    }
    @file_put_contents(
        $dest . DIRECTORY_SEPARATOR . 'orange_quarantine_marker.json',
        json_encode([
            'record_version' => 'step7-terminal-partial-quarantine-v1',
            'job_id' => $jobId,
            'terminal_classification' => $state,
            'quarantined_at_utc' => gmdate('c'),
            'mode' => 'AUTOMATIC_ON_NEXT_EXPLICIT_ATTEMPT',
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
    );
    if (!@mkdir($dataDir, 0775, true) && !is_dir($dataDir)) {
        return [
            'ok' => false,
            'code' => ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_MKDIR_FAILED,
            'quarantined' => false,
        ];
    }

    return ['ok' => true, 'code' => 'ok', 'quarantined' => true];
}

/**
 * Map error-log classification to contract result A/B/C/D (Owner-sanitized).
 *
 * A = present + classified, B = present + unclassified, C = empty, D = absent
 *
 * @return array{result:string,category:string}
 */
function orange_restore_private_engine_init_log_contract(?string $errorLogPath): array
{
    if ($errorLogPath === null || $errorLogPath === '' || !is_file($errorLogPath)) {
        return ['result' => 'D', 'category' => 'error_log_absent'];
    }
    $size = @filesize($errorLogPath);
    if ($size === false) {
        return ['result' => 'D', 'category' => 'error_log_absent'];
    }
    if ((int) $size === 0) {
        return ['result' => 'C', 'category' => 'error_log_empty'];
    }
    if (!is_readable($errorLogPath)) {
        return ['result' => 'B', 'category' => 'error_log_unreadable'];
    }
    if (function_exists('orange_restore_private_engine_trace_classify_error_log')) {
        $cls = orange_restore_private_engine_trace_classify_error_log($errorLogPath);
        $cat = (string) ($cls['category'] ?? 'error_log_present_unclassified');
        if ($cat === 'error_log_present_unclassified' || $cat === 'error_log_unreadable') {
            return ['result' => 'B', 'category' => $cat];
        }
        if ($cat === 'error_log_empty') {
            return ['result' => 'C', 'category' => $cat];
        }
        if ($cat === 'error_log_absent') {
            return ['result' => 'D', 'category' => $cat];
        }

        return ['result' => 'A', 'category' => $cat];
    }
    $raw = strtolower((string) @file_get_contents($errorLogPath));
    if ($raw === '') {
        return ['result' => 'C', 'category' => 'error_log_empty'];
    }
    if (str_contains($raw, 'not empty') || str_contains($raw, 'already exists')) {
        return ['result' => 'A', 'category' => 'datadir_not_empty'];
    }
    if (str_contains($raw, 'permission') || str_contains($raw, 'access is denied')) {
        return ['result' => 'A', 'category' => 'datadir_permission'];
    }
    if (str_contains($raw, 'error')) {
        return ['result' => 'A', 'category' => 'mysqld_error_generic'];
    }

    return ['result' => 'B', 'category' => 'error_log_present_unclassified'];
}

/**
 * Resolve MariaDB bootstrap helper under basedir/bin (install-db).
 */
function orange_restore_private_engine_resolve_install_db(string $basedir): string
{
    $bin = rtrim($basedir, "\\/") . DIRECTORY_SEPARATOR . 'bin';
    $isWin = PHP_OS_FAMILY === 'Windows';
    $names = $isWin
        ? ['mariadb-install-db.exe', 'mysql_install_db.exe']
        : ['mariadb-install-db', 'mysql_install_db'];
    foreach ($names as $name) {
        $p = $bin . DIRECTORY_SEPARATOR . $name;
        if (is_file($p)) {
            return $p;
        }
    }

    return '';
}

/**
 * Family-aware private datadir initialization with mandatory private error log.
 *
 * MySQL: mysqld --initialize-insecure --log-error=…
 * MariaDB: mariadb-install-db / mysql_install_db (mysqld --initialize-insecure is unsupported
 *          on many MariaDB Windows builds and leaves PARTIAL datadir).
 *
 * @return array{exit_code:int,mysql_system:bool,init_log_result:string,init_log_category:string,method:string}
 */
function orange_restore_private_engine_init_with_log(
    string $mysqld,
    string $basedir,
    string $dataDir,
    string $errorLog,
    string $family = ''
): array {
    $logDir = dirname($errorLog);
    if (!is_dir($logDir) && !@mkdir($logDir, 0775, true) && !is_dir($logDir)) {
        return [
            'exit_code' => 1,
            'mysql_system' => false,
            'init_log_result' => 'D',
            'init_log_category' => 'error_log_absent',
            'method' => 'none',
        ];
    }
    // Ensure log file exists before invoke so ABSENT cannot hide a failed init.
    if (@file_put_contents($errorLog, '', LOCK_EX) === false) {
        return [
            'exit_code' => 1,
            'mysql_system' => false,
            'init_log_result' => 'D',
            'init_log_category' => 'error_log_absent',
            'method' => 'none',
        ];
    }

    $bin = rtrim($basedir, "\\/") . DIRECTORY_SEPARATOR . 'bin';
    if ($family === '') {
        $family = orange_restore_private_engine_detect_family($basedir, $bin, $mysqld);
    }

    $method = 'mysql_initialize_insecure';
    $init = ['exit_code' => 1, 'output' => ''];
    if ($family === 'mariadb') {
        $installDb = orange_restore_private_engine_resolve_install_db($basedir);
        if ($installDb === '') {
            @file_put_contents(
                $errorLog,
                "init_helper_absent family=mariadb\n",
                FILE_APPEND | LOCK_EX
            );
            $contract = orange_restore_private_engine_init_log_contract($errorLog);

            return [
                'exit_code' => 1,
                'mysql_system' => false,
                'init_log_result' => (string) $contract['result'],
                'init_log_category' => (string) $contract['category'],
                'method' => 'mariadb_install_db_absent',
            ];
        }
        $method = 'mariadb_install_db';
        // Windows mariadb-install-db accepts --datadir (not --basedir); basedir is implied by exe location.
        // It writes my.ini into CWD — run with cwd=parent(datadir). Omit --password for empty root.
        $args = [
            '--datadir=' . $dataDir,
            '--verbose-bootstrap',
        ];
        if (PHP_OS_FAMILY !== 'Windows') {
            $args[] = '--basedir=' . $basedir;
        }
        $installCwd = dirname($dataDir);
        // Windows install-db writes my.ini into CWD; prefer chdir+exec (avoids proc_open pipe deadlocks).
        $prevCwd = getcwd();
        $init = ['exit_code' => 1, 'output' => ''];
        try {
            if ($installCwd !== '' && is_dir($installCwd)) {
                @chdir($installCwd);
            }
            $init = orange_restore_private_engine_run_capture($installDb, $args);
        } finally {
            if (is_string($prevCwd) && $prevCwd !== '') {
                @chdir($prevCwd);
            }
        }
    } else {
        $args = [
            '--initialize-insecure',
            '--basedir=' . $basedir,
            '--datadir=' . $dataDir,
            '--log-error=' . $errorLog,
        ];
        $init = orange_restore_private_engine_run_capture($mysqld, $args);
    }

    // Append captured stdout/stderr into the private log when the process wrote only to pipe.
    $pipeOut = trim((string) ($init['output'] ?? ''));
    if ($pipeOut !== '') {
        @file_put_contents($errorLog, $pipeOut . "\n", FILE_APPEND | LOCK_EX);
    }
    // Classify unknown-option / wrong-family clearly for Owner-safe category.
    $rawLower = strtolower($pipeOut . ' ' . (string) @file_get_contents($errorLog));
    if (str_contains($rawLower, 'unknown option') && str_contains($rawLower, 'initialize-insecure')) {
        @file_put_contents(
            $errorLog,
            "classified=initialize_insecure_unsupported_for_family\n",
            FILE_APPEND | LOCK_EX
        );
    }
    $contract = orange_restore_private_engine_init_log_contract($errorLog);
    if (str_contains($rawLower, 'unknown option') && str_contains($rawLower, 'initialize-insecure')) {
        $contract['category'] = 'initialize_insecure_unsupported';
        $contract['result'] = 'A';
    }
    $mysqlSystem = is_dir($dataDir . DIRECTORY_SEPARATOR . 'mysql');

    return [
        'exit_code' => (int) ($init['exit_code'] ?? 1),
        'mysql_system' => $mysqlSystem,
        'init_log_result' => (string) $contract['result'],
        'init_log_category' => (string) $contract['category'],
        'method' => $method,
    ];
}

/**
 * Persistable runtime_source contract for parent/worker parity.
 *
 * @param array<string, mixed> $discovered
 */
function orange_restore_private_engine_persistable_runtime_source(array $discovered): array
{
    $ok = !empty($discovered['ok']);
    $src = (string) ($discovered['source'] ?? '');
    $channel = (string) ($discovered['channel'] ?? 'none');
    $runtimeSource = 'unavailable';
    if ($ok) {
        if (str_contains($src, 'portable') || $channel === 'verified_portable_cached') {
            $runtimeSource = 'verified_portable_artifact';
        } elseif (str_contains($src, 'service') || $channel === 'local_service' || str_contains($src, 'basedir')) {
            $runtimeSource = 'verified_local_service_binary';
        } else {
            $runtimeSource = 'verified_local_service_binary';
        }
    } elseif (!empty($discovered['materializable'])) {
        $runtimeSource = 'materializable_portable';
    }
    $persistable = in_array($runtimeSource, [
        'verified_portable_artifact',
        'verified_local_service_binary',
    ], true);

    return [
        'runtime_source' => $runtimeSource,
        'channel' => $channel,
        'family' => (string) ($discovered['family'] ?? ''),
        'persistable' => $persistable,
    ];
}

/**
 * High-entropy secret (never logged).
 */
function orange_restore_private_engine_random_secret(int $bytes = 24): string
{
    return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '._'), '=');
}

/**
 * Restrict ACL on a secret file (Windows icacls / Unix chmod). Fail → secret boundary.
 */
function orange_restore_private_engine_harden_secret_file(string $path): void
{
    if (!is_file($path)) {
        throw new RuntimeException(ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_SECRET_BOUNDARY_FAILED);
    }
    if (PHP_OS_FAMILY === 'Windows') {
        $user = get_current_user();
        if ($user === false || trim((string) $user) === '') {
            $user = getenv('USERNAME') ?: getenv('USER') ?: '';
        }
        $user = trim((string) $user);
        if ($user === '') {
            throw new RuntimeException(ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_SECRET_BOUNDARY_FAILED);
        }
        $cmd = 'icacls ' . escapeshellarg($path)
            . ' /inheritance:r /grant:r '
            . escapeshellarg($user) . ':F';
        $out = [];
        $code = 1;
        @exec($cmd . ' 2>&1', $out, $code);
        if ($code !== 0) {
            // Fallback: still refuse to leave world-readable secrets when hardening fails.
            throw new RuntimeException(ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_SECRET_BOUNDARY_FAILED);
        }

        return;
    }
    if (!@chmod($path, 0600)) {
        throw new RuntimeException(ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_SECRET_BOUNDARY_FAILED);
    }
}

/**
 * Write MySQL option file with credentials (never argv). Hardens ACL immediately.
 *
 * @param array<string, string> $client
 */
function orange_restore_private_engine_write_option_file(string $path, array $client): void
{
    $lines = ["[client]\n"];
    foreach (['user', 'password', 'host', 'port', 'socket'] as $key) {
        if (!isset($client[$key]) || (string) $client[$key] === '') {
            continue;
        }
        $lines[] = $key . '=' . (string) $client[$key] . "\n";
    }
    if (file_put_contents($path, implode('', $lines), LOCK_EX) === false) {
        throw new RuntimeException(ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_SECRET_BOUNDARY_FAILED);
    }
    orange_restore_private_engine_harden_secret_file($path);
}

/**
 * @return array{user:string,password:string,host:string,port:int,socket:string}|null
 */
function orange_restore_private_engine_read_runtime_secrets(string $workRoot, string $jobId): ?array
{
    $path = orange_restore_private_engine_root($workRoot, $jobId)
        . DIRECTORY_SEPARATOR
        . ORANGE_RESTORE_PRIVATE_ENGINE_SECRET_FILE;
    if (!is_file($path)) {
        return null;
    }
    $raw = (string) file_get_contents($path);
    $user = '';
    $password = '';
    $host = '127.0.0.1';
    $port = 0;
    $socket = '';
    foreach (preg_split('/\R/', $raw) ?: [] as $line) {
        $line = trim((string) $line);
        if ($line === '' || $line[0] === '[' || $line[0] === '#' || $line[0] === ';') {
            continue;
        }
        if (!str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = array_map('trim', explode('=', $line, 2));
        if ($k === 'user') {
            $user = $v;
        } elseif ($k === 'password') {
            $password = $v;
        } elseif ($k === 'host') {
            $host = $v;
        } elseif ($k === 'port') {
            $port = (int) $v;
        } elseif ($k === 'socket') {
            $socket = $v;
        }
    }
    if ($user === '' || $password === '' || ($port <= 0 && $socket === '')) {
        return null;
    }

    return [
        'user' => $user,
        'password' => $password,
        'host' => $host,
        'port' => $port,
        'socket' => $socket,
    ];
}

/**
 * Pick an unused high loopback TCP port.
 */
function orange_restore_private_engine_allocate_loopback_port(): int
{
    $errno = 0;
    $errstr = '';
    $sock = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if (!is_resource($sock)) {
        throw new RuntimeException(ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_NETWORK_POLICY_FAILED);
    }
    $name = stream_socket_get_name($sock, false);
    fclose($sock);
    if (!is_string($name) || !preg_match('/:(\d+)$/', $name, $m)) {
        throw new RuntimeException(ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_NETWORK_POLICY_FAILED);
    }
    $port = (int) $m[1];
    if ($port < 1024 || $port > 65535) {
        throw new RuntimeException(ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_NETWORK_POLICY_FAILED);
    }

    return $port;
}

function orange_restore_private_engine_port_open(string $host, int $port): bool
{
    if ($host !== '127.0.0.1' && $host !== '::1') {
        return false;
    }
    $errno = 0;
    $errstr = '';
    $fp = @fsockopen($host, $port, $errno, $errstr, 0.8);
    if (is_resource($fp)) {
        fclose($fp);

        return true;
    }

    return false;
}

/**
 * @param list<string> $args
 * @return array{exit_code:int,output:string}
 */
/**
 * Windows mysqld often mis-parses --basedir/--datadir when the path contains spaces.
 * Prefer 8.3 short path, else a space-free junction under the private tools root.
 */
function orange_restore_private_engine_space_safe_basedir(string $projectRoot, string $basedir): string
{
    $basedir = rtrim(str_replace('/', DIRECTORY_SEPARATOR, $basedir), "\\/");
    if ($basedir === '' || !is_dir($basedir)) {
        return $basedir;
    }
    $real = realpath($basedir);
    $source = is_string($real) && $real !== '' ? $real : $basedir;
    if (PHP_OS_FAMILY !== 'Windows' || !str_contains($source, ' ')) {
        return $source;
    }
    $out = [];
    $code = 1;
    @exec('cmd /c for %I in (' . escapeshellarg($source) . ') do @echo %~sI', $out, $code);
    $short = isset($out[0]) ? trim((string) $out[0]) : '';
    $mysqldName = 'mysqld.exe';
    if ($short !== ''
        && !str_contains($short, ' ')
        && is_dir($short)
        && is_file($short . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . $mysqldName)
    ) {
        return $short;
    }
    if (!function_exists('orange_restore_private_engine_tools_root')) {
        return $source;
    }
    try {
        $tools = orange_restore_private_engine_tools_root($projectRoot);
    } catch (Throwable) {
        return $source;
    }
    if ($tools === '' || !is_dir($tools)) {
        return $source;
    }
    $link = rtrim($tools, "\\/")
        . DIRECTORY_SEPARATOR
        . 'basedir_ns_'
        . substr(hash('sha256', strtolower($source)), 0, 16);
    if (!is_dir($link)) {
        @exec(
            'cmd /c mklink /J ' . escapeshellarg($link) . ' ' . escapeshellarg($source),
            $linkOut,
            $linkCode
        );
    }
    if (is_dir($link) && is_file($link . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . $mysqldName)) {
        return $link;
    }

    return $source;
}

/**
 * Quote one CLI token for exec()/shell without corrupting --key=value paths.
 * Windows escapeshellarg() can break MariaDB option parsers (--basedir="X" → unknown variable).
 */
function orange_restore_private_engine_shell_quote(string $token): string
{
    if ($token === '') {
        return '""';
    }
    // Already a --flag=value with no whitespace → leave intact (paths without spaces).
    if (preg_match('/^--[A-Za-z0-9_-]+=\S+$/', $token) === 1) {
        return $token;
    }
    if (PHP_OS_FAMILY === 'Windows') {
        // Escape embedded double-quotes; wrap when spaces/specials present.
        if (preg_match('/[\s&<>|^()%]/', $token) === 1) {
            return '"' . str_replace('"', '""', $token) . '"';
        }

        return $token;
    }

    return escapeshellarg($token);
}

/**
 * @param list<string> $args
 * @return array{exit_code:int,output:string}
 */
function orange_restore_private_engine_run_capture(
    string $binary,
    array $args,
    ?string $defaultsFile = null,
    ?string $cwd = null
): array {
    $cmd = [orange_restore_private_engine_shell_quote($binary)];
    if ($defaultsFile !== null && $defaultsFile !== '') {
        $cmd[] = '--defaults-extra-file=' . orange_restore_private_engine_shell_quote($defaultsFile);
    }
    foreach ($args as $arg) {
        $arg = (string) $arg;
        if (str_starts_with($arg, '--') && str_contains($arg, '=')) {
            $eq = strpos($arg, '=');
            $key = substr($arg, 0, $eq + 1);
            $val = substr($arg, $eq + 1);
            // Strip a single layer of shell quotes accidentally applied by callers.
            if (strlen($val) >= 2) {
                $q0 = $val[0];
                $q1 = $val[strlen($val) - 1];
                if (($q0 === '"' && $q1 === '"') || ($q0 === "'" && $q1 === "'")) {
                    $val = substr($val, 1, -1);
                }
            }
            $cmd[] = $key . (preg_match('/[\s&<>|^()%]/', $val) === 1
                ? orange_restore_private_engine_shell_quote($val)
                : $val);
            continue;
        }
        $cmd[] = orange_restore_private_engine_shell_quote($arg);
    }
    $command = implode(' ', $cmd);
    $out = [];
    $code = 1;
    if ($cwd !== null && $cwd !== '' && is_dir($cwd)) {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = @proc_open(
            $command,
            $descriptors,
            $pipes,
            $cwd,
            null,
            PHP_OS_FAMILY === 'Windows' ? ['bypass_shell' => false] : []
        );
        if (is_resource($proc)) {
            if (isset($pipes[0]) && is_resource($pipes[0])) {
                fclose($pipes[0]);
            }
            $stdout = isset($pipes[1]) && is_resource($pipes[1]) ? (string) stream_get_contents($pipes[1]) : '';
            $stderr = isset($pipes[2]) && is_resource($pipes[2]) ? (string) stream_get_contents($pipes[2]) : '';
            if (isset($pipes[1]) && is_resource($pipes[1])) {
                fclose($pipes[1]);
            }
            if (isset($pipes[2]) && is_resource($pipes[2])) {
                fclose($pipes[2]);
            }
            $code = (int) proc_close($proc);
            $merged = trim($stdout . ((trim($stderr) !== '') ? ("\n" . $stderr) : ''));
            if ($merged === '') {
                $out = [];
            } else {
                $split = preg_split('/\r\n|\n|\r/', $merged);
                $out = is_array($split) ? $split : [];
            }
        } else {
            @exec($command . ' 2>&1', $out, $code);
        }
    } else {
        @exec($command . ' 2>&1', $out, $code);
    }

    return [
        'exit_code' => $code,
        'output' => implode("\n", $out),
    ];
}

/**
 * Spawn mysqld detached; returns OS PID when available (0 if unknown).
 *
 * @param list<string> $args
 */
function orange_restore_private_engine_spawn_exception_keeps_launch(Throwable $e): bool
{
    return $e->getMessage() !== ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_START_FAILED;
}

/**
 * Shared spawn-failure record used by provision. Only an explicit pre-creation
 * failure clears launch_started. A missing marker is not that proof.
 *
 * @param array<string, mixed> $ledgerBase
 * @return array{ok:bool,code:string,engine_pid:int,ready:bool}
 */
function orange_restore_private_engine_record_spawn_failure(
    string $workRoot,
    string $jobId,
    array $ledgerBase,
    Throwable $e
): array {
    if (!orange_restore_private_engine_spawn_exception_keeps_launch($e)) {
        $ledgerBase['launch_started'] = false;
    }
    $ledger = array_merge($ledgerBase, [
        'phase' => 'FAILED',
        'terminal_failure' => true,
        'resolved' => false,
        'safe_code' => ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_START_FAILED,
    ]);
    try {
        orange_restore_private_engine_init_ledger_write($workRoot, $jobId, $ledger);
    } catch (Throwable) {
    }

    return [
        'ok' => false,
        'code' => ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_START_FAILED,
        'engine_pid' => 0,
        'ready' => false,
    ];
}

function orange_restore_private_engine_spawn_daemon(string $mysqld, array $args, string $errorLog): int
{
    $normalizedArgs = [];
    foreach ($args as $arg) {
        $arg = (string) $arg;
        if (str_starts_with($arg, '--') && str_contains($arg, '=')) {
            $eq = strpos($arg, '=');
            $key = substr($arg, 0, $eq + 1);
            $val = substr($arg, $eq + 1);
            if (strlen($val) >= 2) {
                $q0 = $val[0];
                $q1 = $val[strlen($val) - 1];
                if (($q0 === '"' && $q1 === '"') || ($q0 === "'" && $q1 === "'")) {
                    $val = substr($val, 1, -1);
                }
            }
            $normalizedArgs[] = $key . $val;
            continue;
        }
        $normalizedArgs[] = $arg;
    }
    if (PHP_OS_FAMILY === 'Windows') {
        // True detach via a temporary PowerShell script (avoids nested quoting breakage on spaced paths).
        $psArgItems = [];
        foreach ($normalizedArgs as $a) {
            $psArgItems[] = "'" . str_replace("'", "''", $a) . "'";
        }
        $psFile = rtrim(sys_get_temp_dir(), "\\/") . DIRECTORY_SEPARATOR
            . 'orange_pse_spawn_' . bin2hex(random_bytes(4)) . '.ps1';
        $marker = $psFile . '.started';
        if (!is_file($mysqld)) {
            throw new RuntimeException(ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_START_FAILED);
        }
        $dropResult = !empty($GLOBALS['orange_restore_private_engine_spawn_drop_result'])
            ? 'exit 3' . "\r\n"
            : '';
        $dropBeforeMarker = !empty($GLOBALS['orange_restore_private_engine_spawn_drop_before_marker'])
            ? 'exit 4' . "\r\n"
            : '';
        $markerFail = !empty($GLOBALS['orange_restore_private_engine_spawn_marker_fail'])
            ? 'exit 5' . "\r\n"
            : '';
        $psBody = '$p = Start-Process -FilePath '
            . "'" . str_replace("'", "''", $mysqld) . "'"
            . ' -ArgumentList @(' . implode(',', $psArgItems) . ')'
            . ' -WindowStyle Hidden -PassThru' . "\r\n"
            . 'if ($null -eq $p -or [int]$p.Id -le 0) { exit 2 }' . "\r\n"
            . $dropBeforeMarker
            . $markerFail
            . 'Set-Content -LiteralPath ' . "'" . str_replace("'", "''", $marker) . "'" . ' ([string]$p.Id)' . "\r\n"
            . $dropResult
            . 'Write-Output $p.Id' . "\r\n"
            . 'exit 0' . "\r\n";
        if (@file_put_contents($psFile, $psBody) === false) {
            throw new RuntimeException(ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_START_FAILED);
        }
        $launchOut = [];
        $launchCode = 1;
        try {
            @exec(
                'powershell -NoProfile -ExecutionPolicy Bypass -File ' . escapeshellarg($psFile),
                $launchOut,
                $launchCode
            );
        } finally {
            @unlink($psFile);
        }
        $markerWritten = is_file($marker);
        @unlink($marker);
        $pid = isset($launchOut[0]) ? (int) trim((string) $launchOut[0]) : 0;
        $explicitNoProcess = $launchCode === 2 && !$markerWritten;
        if ($explicitNoProcess) {
            throw new RuntimeException(ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_START_FAILED);
        }
        if ($launchCode !== 0 || $pid <= 0) {
            throw new RuntimeException('STEP7_PRIVATE_ENGINE_START_RESULT_UNRESOLVED');
        }

        return $pid;
    }

    $cmdParts = [orange_restore_private_engine_shell_quote($mysqld)];
    foreach ($normalizedArgs as $arg) {
        if (str_starts_with($arg, '--') && str_contains($arg, '=')) {
            $eq = strpos($arg, '=');
            $key = substr($arg, 0, $eq + 1);
            $val = substr($arg, $eq + 1);
            $cmdParts[] = $key . (preg_match('/[\s&<>|^()%]/', $val) === 1
                ? orange_restore_private_engine_shell_quote($val)
                : $val);
            continue;
        }
        $cmdParts[] = orange_restore_private_engine_shell_quote($arg);
    }
    $command = implode(' ', $cmdParts);
    @exec('nohup ' . $command . ' >/dev/null 2>&1 & echo $!', $out, $code);
    $pid = isset($out[0]) ? (int) trim((string) $out[0]) : 0;

    return $pid > 0 ? $pid : 0;
}

function orange_restore_private_engine_read_pid_file(string $pidFile): int
{
    if (!is_file($pidFile)) {
        return 0;
    }
    $raw = trim((string) file_get_contents($pidFile));

    return ctype_digit($raw) ? (int) $raw : 0;
}

/**
 * Whether this PHP SAPI can spawn a private engine child process (zero-mutation check).
 */
function orange_restore_private_engine_process_execution_available(): bool
{
    if (isset($GLOBALS['orange_restore_private_engine_process_execution_override'])) {
        return (bool) $GLOBALS['orange_restore_private_engine_process_execution_override'];
    }
    if (!function_exists('proc_open')) {
        return false;
    }
    if (PHP_OS_FAMILY === 'Windows') {
        return true;
    }

    return is_executable('/bin/sh') || is_executable('/usr/bin/env');
}

/**
 * Zero-mutation preflight: resolve runtime source (no download/datadir/credentials).
 *
 * @return array{
 *   ok:bool,
 *   code:string,
 *   ready_token:string,
 *   binary_available:bool,
 *   engine_ready:bool,
 *   family:string,
 *   shadow_db_identity_hash:string,
 *   runtime_source:string,
 *   materializable:bool,
 *   channel:string,
 *   db_host_category:string,
 *   runtime_compatible:bool,
 *   tools_root_ready:bool,
 *   process_execution_available:bool,
 *   private_capability:string,
 *   manifest:array<string,mixed>
 * }
 */
function orange_restore_private_engine_preflight(
    string $projectRoot,
    string $workRoot,
    string $jobId
): array {
    $discovered = orange_restore_private_engine_resolve_runtime($projectRoot, false);
    $materializable = !empty($discovered['materializable']);
    $binaryOk = !empty($discovered['ok']);
    $sourceReady = $binaryOk || $materializable;
    $manifest = orange_restore_private_engine_runtime_manifest_public_summary();
    $toolsProbe = orange_restore_private_engine_tools_root_probe($projectRoot);
    $toolsReady = !empty($toolsProbe['ok']) || !empty($discovered['tools_root_ready']);
    $procOk = orange_restore_private_engine_process_execution_available();
    $runtimeCompatible = !empty($manifest['sha256_pinned']) || $binaryOk;
    $runtimeSource = 'unavailable';
    if ($binaryOk) {
        $src = (string) ($discovered['source'] ?? '');
        if (str_contains($src, 'portable') || ($discovered['channel'] ?? '') === 'verified_portable_cached') {
            $runtimeSource = 'verified_portable_artifact';
        } elseif (str_contains($src, 'service') || ($discovered['channel'] ?? '') === 'local_service') {
            $runtimeSource = 'verified_local_service_binary';
        } elseif (str_contains($src, 'basedir')) {
            $runtimeSource = 'verified_local_service_binary';
        } else {
            $runtimeSource = 'verified_local_service_binary';
        }
    } elseif ($materializable) {
        $runtimeSource = 'materializable_portable';
    }

    $baseFail = [
        'ok' => false,
        'ready_token' => '',
        'binary_available' => false,
        'engine_ready' => false,
        'family' => (string) ($discovered['family'] ?? ($manifest['family'] ?? '')),
        'shadow_db_identity_hash' => '',
        'runtime_source' => 'unavailable',
        'materializable' => false,
        'channel' => (string) ($discovered['channel'] ?? 'none'),
        'db_host_category' => (string) ($discovered['db_host_category'] ?? ORANGE_RESTORE_DB_HOST_UNKNOWN),
        'runtime_compatible' => $runtimeCompatible,
        'tools_root_ready' => $toolsReady,
        'process_execution_available' => $procOk,
        'private_capability' => 'unavailable',
        'manifest' => $manifest,
    ];

    if (!$runtimeCompatible) {
        return array_merge($baseFail, [
            'code' => ORANGE_RESTORE_STEP7_PRIVATE_RUNTIME_INCOMPATIBLE,
        ]);
    }
    if (!$procOk) {
        return array_merge($baseFail, [
            'code' => ORANGE_RESTORE_STEP7_PRIVATE_PROCESS_EXECUTION_UNAVAILABLE,
            'runtime_source' => $runtimeSource !== 'unavailable' ? $runtimeSource : 'unavailable',
        ]);
    }
    if (!$sourceReady) {
        $code = (string) ($discovered['code'] ?? ORANGE_RESTORE_STEP7_PRIVATE_RUNTIME_SOURCE_UNAVAILABLE);
        if ($code === ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_BINARY_UNAVAILABLE) {
            $code = ORANGE_RESTORE_STEP7_PRIVATE_RUNTIME_SOURCE_UNAVAILABLE;
        }

        return array_merge($baseFail, [
            'code' => $code,
            'channel' => (string) ($discovered['channel'] ?? 'none'),
            'tools_root_ready' => $toolsReady,
        ]);
    }
    if ($materializable && !$binaryOk && !$toolsReady) {
        return array_merge($baseFail, [
            'code' => ORANGE_RESTORE_STEP7_PRIVATE_TOOLS_ROOT_NOT_READY,
            'runtime_source' => 'materializable_portable',
            'materializable' => false,
            'channel' => (string) ($discovered['channel'] ?? 'pinned_https_first_use'),
        ]);
    }

    $state = orange_restore_private_engine_load_state($workRoot, $jobId);
    $ledger = orange_restore_private_engine_init_ledger_read($workRoot, $jobId);
    $engineReady = is_array($state)
        && !empty($state['ready'])
        && orange_restore_private_engine_runtime_healthy($workRoot, $jobId);

    if ($engineReady) {
        $persistedSource = is_array($state)
            ? (string) ($state['runtime_source'] ?? $runtimeSource)
            : $runtimeSource;

        return [
            'ok' => true,
            'code' => 'ok',
            'ready_token' => 'READY_FOR_CONTROLLED_STEP7_ATTEMPT',
            'binary_available' => true,
            'engine_ready' => true,
            'family' => (string) ($discovered['family'] ?? ($state['family'] ?? '')),
            'shadow_db_identity_hash' => (string) ($state['shadow_db_identity_hash'] ?? ''),
            'runtime_source' => $persistedSource,
            'materializable' => false,
            'channel' => (string) ($discovered['channel'] ?? ($state['runtime_channel'] ?? '')),
            'db_host_category' => (string) ($discovered['db_host_category'] ?? ORANGE_RESTORE_DB_HOST_UNKNOWN),
            'runtime_compatible' => true,
            'tools_root_ready' => $toolsReady,
            'process_execution_available' => true,
            'private_capability' => 'available',
            'manifest' => $manifest,
            'init_ledger_phase' => is_array($ledger) ? (string) ($ledger['phase'] ?? 'READY') : 'READY',
        ];
    }

    // Authoritative readiness: never false-green on UNOWNED/UNKNOWN or non-persistable source.
    // Owned partial datadir may be green only when quarantine preconditions are proven (recovery path).
    $engineRoot = orange_restore_private_engine_root_path($workRoot, $jobId);
    $attemptCtx = orange_restore_private_engine_attempt_context($workRoot, $jobId);
    $datadirClass = orange_restore_private_engine_classify_datadir($engineRoot, $jobId, $state, $attemptCtx);
    $datadirState = (string) ($datadirClass['state'] ?? 'ABSENT');
    $unresolvedInit = is_array($ledger)
        && !empty($ledger['terminal_failure'])
        && empty($ledger['resolved']);
    $persistContract = orange_restore_private_engine_persistable_runtime_source(
        $binaryOk ? $discovered : array_merge($discovered, ['ok' => false, 'materializable' => $materializable])
    );
    $sourceOkForGreen = $persistContract['persistable']
        || ($runtimeSource === 'materializable_portable' && $materializable && $toolsReady);

    $ownedPartial = in_array($datadirState, [
        'PARTIAL_OWNED_TERMINAL_ATTEMPT',
        'PARTIAL_OWNED_ACTIVE_ATTEMPT',
        'PARTIAL_OWNED_CURRENT_ATTEMPT',
        'PARTIAL_OWNED_OLDER_TERMINAL_ATTEMPT',
    ], true);
    $recoverySafe = !empty($datadirClass['recovery_safe']);
    $engineReadyIdleNow = !empty($attemptCtx['engine_ready_idle'])
        || (string) ($attemptCtx['engine_service_state'] ?? '') === ORANGE_RESTORE_ENGINE_READY_IDLE;
    $processAbsenceOk = !empty($attemptCtx['process_absence_proven'])
        || ($engineReadyIdleNow && !empty($attemptCtx['php_worker_absence_proven']))
        || (!array_key_exists('process_absence_proven', $attemptCtx) && $recoverySafe);
    $quarantineReady = $datadirState === 'PARTIAL_OWNED_TERMINAL_ATTEMPT'
        && $recoverySafe
        && $processAbsenceOk
        && !orange_restore_private_engine_runtime_healthy($workRoot, $jobId);
    $hardBlock = in_array($datadirState, ['UNOWNED', 'UNKNOWN', 'MALFORMED_OR_UNKNOWN', 'PARTIAL_OWNED_ACTIVE_ATTEMPT'], true)
        || !$sourceOkForGreen
        || !$processAbsenceOk
        || ($ownedPartial && $datadirState === 'PARTIAL_OWNED_TERMINAL_ATTEMPT' && !$quarantineReady)
        || ($unresolvedInit && $ownedPartial && !$quarantineReady)
        || ($unresolvedInit && !$ownedPartial && !in_array($datadirState, ['ABSENT', 'EMPTY_OWNED'], true));

    // Capture capability of CURRENT deployed code (not historical artifact presence).
    $engineStateCaptureReady = function_exists('orange_restore_private_engine_init_ledger_write')
        && function_exists('orange_restore_private_engine_write_state');
    $initErrorCaptureReady = function_exists('orange_restore_private_engine_init_with_log')
        && function_exists('orange_restore_private_engine_init_log_contract');

    if (!$engineStateCaptureReady || !$initErrorCaptureReady) {
        $hardBlock = true;
    }

    if ($hardBlock) {
        $code = ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_NOT_READY;
        if ($datadirState === 'UNOWNED' || $datadirState === 'UNKNOWN' || $datadirState === 'MALFORMED_OR_UNKNOWN') {
            $code = ORANGE_RESTORE_STEP7_DATADIR_OWNERSHIP_UNKNOWN;
        } elseif ($datadirState === 'PARTIAL_OWNED_ACTIVE_ATTEMPT') {
            $code = ORANGE_RESTORE_STEP7_GENUINE_ACTIVE_ATTEMPT;
        } elseif (!$processAbsenceOk) {
            $phpCls = (string) ($attemptCtx['php_worker_liveness_class'] ?? '');
            $dbCls = (string) ($attemptCtx['private_db_liveness_class'] ?? '');
            if ($phpCls === ORANGE_RESTORE_STEP7_PROC_INSPECTION_UNAVAILABLE
                || $dbCls === ORANGE_RESTORE_STEP7_PROC_INSPECTION_UNAVAILABLE) {
                $code = ORANGE_RESTORE_STEP7_PROCESS_INSPECTION_UNAVAILABLE;
            } elseif ($phpCls === ORANGE_RESTORE_STEP7_PROC_MATCHED_ACTIVE) {
                $code = ORANGE_RESTORE_STEP7_GENUINE_ACTIVE_ATTEMPT;
            } elseif ($dbCls === ORANGE_RESTORE_STEP7_PROC_MATCHED_ACTIVE
                && (string) ($attemptCtx['engine_service_state'] ?? '') !== ORANGE_RESTORE_ENGINE_READY_IDLE) {
                $code = ORANGE_RESTORE_STEP7_GENUINE_ACTIVE_ATTEMPT;
            } elseif (($attemptCtx['php_worker_liveness'] ?? '') === 'unknown') {
                $code = ORANGE_RESTORE_STEP7_PHP_WORKER_LIVENESS_UNKNOWN;
            } elseif (($attemptCtx['private_db_liveness'] ?? '') === 'unknown') {
                $code = ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_LIVENESS_UNKNOWN;
            } elseif ($ownedPartial) {
                $code = ORANGE_RESTORE_STEP7_TERMINAL_PARTIAL_RECOVERY_NOT_SAFE;
            } else {
                $code = ORANGE_RESTORE_STEP7_PRIVATE_PROCESS_STATE_UNKNOWN;
            }
        } elseif ($ownedPartial && !$quarantineReady) {
            $code = ORANGE_RESTORE_STEP7_TERMINAL_PARTIAL_RECOVERY_NOT_SAFE;
        } elseif (!$engineStateCaptureReady) {
            $code = ORANGE_RESTORE_STEP7_ENGINE_STATE_CAPTURE_NOT_READY;
        } elseif (!$initErrorCaptureReady) {
            $code = ORANGE_RESTORE_STEP7_INIT_ERROR_CAPTURE_NOT_READY;
        } elseif ($unresolvedInit) {
            $code = ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_UNRESOLVED_INIT_FAILURE;
        } elseif (!$sourceOkForGreen) {
            $code = ORANGE_RESTORE_STEP7_PRIVATE_RUNTIME_SOURCE_NOT_PERSISTABLE;
        }

        return array_merge($baseFail, [
            'ok' => false,
            'code' => $code,
            'ready_token' => '',
            'binary_available' => $binaryOk || $materializable,
            'runtime_source' => $runtimeSource,
            'materializable' => $materializable,
            'channel' => (string) ($discovered['channel'] ?? ''),
            'db_host_category' => (string) ($discovered['db_host_category'] ?? ORANGE_RESTORE_DB_HOST_UNKNOWN),
            'runtime_compatible' => true,
            'tools_root_ready' => $toolsReady || $binaryOk,
            'process_execution_available' => true,
            'private_capability' => $materializable && !$binaryOk ? 'materializable' : 'runtime_present',
            'datadir_state' => $datadirState,
            'datadir_recovery_required' => !empty($datadirClass['recovery_required']),
            'datadir_recovery_safe' => $quarantineReady,
            'ownership_proven' => !empty($datadirClass['ownership_proven']),
            'engine_state_capture_ready' => $engineStateCaptureReady,
            'init_error_capture_ready' => $initErrorCaptureReady,
            'init_ledger_phase' => is_array($ledger) ? (string) ($ledger['phase'] ?? '') : '',
        ]);
    }

    return [
        'ok' => true,
        'code' => 'ok',
        'ready_token' => ORANGE_RESTORE_STEP7_READY_FOR_PRIVATE_SHADOW_PROVISIONING,
        'binary_available' => $binaryOk || $materializable,
        'engine_ready' => false,
        'family' => (string) ($discovered['family'] ?? ($manifest['family'] ?? '')),
        'shadow_db_identity_hash' => is_array($state)
            ? (string) ($state['shadow_db_identity_hash'] ?? '')
            : '',
        'runtime_source' => $runtimeSource,
        'materializable' => $materializable,
        'channel' => (string) ($discovered['channel'] ?? ''),
        'db_host_category' => (string) ($discovered['db_host_category'] ?? ORANGE_RESTORE_DB_HOST_UNKNOWN),
        'runtime_compatible' => true,
        'tools_root_ready' => $toolsReady || $binaryOk,
        'process_execution_available' => true,
        'private_capability' => $materializable && !$binaryOk ? 'materializable' : 'runtime_present',
        'manifest' => $manifest,
        'datadir_state' => $datadirState,
        'datadir_recovery_required' => $quarantineReady,
        'datadir_recovery_safe' => $quarantineReady,
        'ownership_proven' => !empty($datadirClass['ownership_proven']) || in_array($datadirState, ['ABSENT', 'EMPTY_OWNED'], true),
        'engine_state_capture_ready' => true,
        'init_error_capture_ready' => true,
        'init_ledger_phase' => is_array($ledger) ? (string) ($ledger['phase'] ?? 'PREFLIGHT') : 'PREFLIGHT',
    ];
}

function orange_restore_private_engine_runtime_healthy(string $workRoot, string $jobId): bool
{
    $secrets = orange_restore_private_engine_read_runtime_secrets($workRoot, $jobId);
    if ($secrets === null) {
        return false;
    }
    $host = (string) $secrets['host'];
    if ($host !== '127.0.0.1' && $host !== '::1') {
        return false;
    }
    $port = (int) $secrets['port'];
    if ($port <= 0 || !orange_restore_private_engine_port_open($host, $port)) {
        return false;
    }
    try {
        $dsn = 'mysql:host=' . $host . ';port=' . (string) $port . ';charset=utf8mb4';
        $pdo = new PDO($dsn, $secrets['user'], $secrets['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 3,
        ]);
        $pdo->query('SELECT 1');

        return true;
    } catch (Throwable) {
        return false;
    }
}

/**
 * Provision job-owned private engine + restricted runtime user + shadow DB.
 *
 * @return array{ok:bool,code:string,engine_pid:int,ready:bool}
 */
function orange_restore_private_engine_provision(
    string $projectRoot,
    string $workRoot,
    string $jobId,
    string $shadowDb
): array {
    if ($shadowDb === '' || !preg_match('/^[A-Za-z0-9_]{1,64}$/', $shadowDb)) {
        return [
            'ok' => false,
            'code' => ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_PROVISION_FAILED,
            'engine_pid' => 0,
            'ready' => false,
        ];
    }

    // Freeze guard for this coding task: refuse accidental production-host launch when flagged.
    if (!empty($GLOBALS['orange_restore_private_engine_forbid_launch'])) {
        return [
            'ok' => false,
            'code' => ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_PROVISION_FAILED,
            'engine_pid' => 0,
            'ready' => false,
        ];
    }

    if (orange_restore_private_engine_runtime_healthy($workRoot, $jobId)) {
        $state = orange_restore_private_engine_load_state($workRoot, $jobId) ?? [];
        try {
            orange_restore_private_engine_ensure_shadow_schema($workRoot, $jobId, $shadowDb);
            $state['ready'] = true;
            $state['datadir_job_owned'] = true;
            $state['loopback_only'] = true;
            $state['shadow_db_identity_hash'] = function_exists('orange_restore_shadow_target_identity_hash')
                ? orange_restore_shadow_target_identity_hash($shadowDb, $jobId)
                : hash('sha256', strtolower($shadowDb) . '|' . $jobId);
            if (empty($state['runtime_source'])) {
                $resolvedQuick = orange_restore_private_engine_resolve_runtime($projectRoot, false);
                $contractQuick = orange_restore_private_engine_persistable_runtime_source($resolvedQuick);
                $state['runtime_source'] = (string) $contractQuick['runtime_source'];
                $state['runtime_channel'] = (string) $contractQuick['channel'];
            }
            orange_restore_private_engine_write_state($workRoot, $jobId, $state);
            orange_restore_private_engine_init_ledger_write($workRoot, $jobId, [
                'phase' => 'READY',
                'terminal_failure' => false,
                'resolved' => true,
                'safe_code' => 'ok',
                'runtime_source' => (string) ($state['runtime_source'] ?? ''),
                'runtime_channel' => (string) ($state['runtime_channel'] ?? ''),
                'datadir_state' => 'READY_OWNED',
            ]);
        } catch (Throwable $e) {
            $code = trim($e->getMessage());
            if (!str_starts_with($code, 'STEP7_PRIVATE_ENGINE_')) {
                $code = ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_PROVISION_FAILED;
            }

            return ['ok' => false, 'code' => $code, 'engine_pid' => 0, 'ready' => false];
        }

        return [
            'ok' => true,
            'code' => 'ok',
            'engine_pid' => (int) ($state['engine_pid'] ?? 0),
            'ready' => true,
        ];
    }

    // Authoritative resolve WITH materialize when needed (never Production MySQL).
    $discovered = orange_restore_private_engine_resolve_runtime($projectRoot, true);
    if (!($discovered['ok'] ?? false)) {
        $code = (string) ($discovered['code'] ?? ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_BINARY_UNAVAILABLE);
        if (!str_starts_with($code, 'STEP7_PRIVATE_ENGINE_') && !str_starts_with($code, 'STEP7_PRIVATE_RUNTIME_')) {
            $code = ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_BINARY_UNAVAILABLE;
        }
        try {
            orange_restore_private_engine_init_ledger_write($workRoot, $jobId, [
                'phase' => 'FAILED',
                'terminal_failure' => true,
                'resolved' => false,
                'safe_code' => $code,
                'runtime_source' => 'unavailable',
            ]);
        } catch (Throwable) {
            // fail closed on provision result even if ledger write fails
        }

        return [
            'ok' => false,
            'code' => $code,
            'engine_pid' => 0,
            'ready' => false,
        ];
    }

    $runtimeContract = orange_restore_private_engine_persistable_runtime_source($discovered);
    if (empty($runtimeContract['persistable'])) {
        try {
            orange_restore_private_engine_init_ledger_write($workRoot, $jobId, [
                'phase' => 'FAILED',
                'terminal_failure' => true,
                'resolved' => false,
                'safe_code' => ORANGE_RESTORE_STEP7_PRIVATE_RUNTIME_SOURCE_NOT_PERSISTABLE,
                'runtime_source' => (string) $runtimeContract['runtime_source'],
                'runtime_channel' => (string) $runtimeContract['channel'],
            ]);
        } catch (Throwable) {
        }

        return [
            'ok' => false,
            'code' => ORANGE_RESTORE_STEP7_PRIVATE_RUNTIME_SOURCE_NOT_PERSISTABLE,
            'engine_pid' => 0,
            'ready' => false,
        ];
    }

    $attemptToken = 'init_' . bin2hex(random_bytes(6));
    $ledgerBase = [
        'phase' => 'PREFLIGHT',
        'attempt_token' => $attemptToken,
        'terminal_failure' => false,
        'resolved' => false,
        'runtime_source' => (string) $runtimeContract['runtime_source'],
        'runtime_channel' => (string) $runtimeContract['channel'],
        'family' => (string) $runtimeContract['family'],
        'quarantine_performed' => false,
        'init_log_result' => '',
        'init_log_category' => '',
        'safe_code' => '',
        'datadir_state' => '',
    ];
    try {
        orange_restore_private_engine_init_ledger_write($workRoot, $jobId, $ledgerBase);
    } catch (Throwable) {
        return [
            'ok' => false,
            'code' => ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_PROVISION_FAILED,
            'engine_pid' => 0,
            'ready' => false,
        ];
    }

    $failProvision = static function (
        string $workRoot,
        string $jobId,
        array $ledgerBase,
        string $phase,
        string $code,
        array $extra = []
    ): array {
        $ledger = array_merge($ledgerBase, $extra, [
            'phase' => $phase,
            'terminal_failure' => true,
            'resolved' => false,
            'safe_code' => $code,
        ]);
        try {
            orange_restore_private_engine_init_ledger_write($workRoot, $jobId, $ledger);
            orange_restore_private_engine_write_state($workRoot, $jobId, [
                'ready' => false,
                'datadir_job_owned' => true,
                'loopback_only' => true,
                'runtime_source' => (string) ($ledger['runtime_source'] ?? ''),
                'runtime_channel' => (string) ($ledger['runtime_channel'] ?? ''),
                'family' => (string) ($ledger['family'] ?? ''),
                'last_safe_code' => $code,
                'init_phase' => $phase,
            ]);
        } catch (Throwable) {
        }

        return [
            'ok' => false,
            'code' => $code,
            'engine_pid' => 0,
            'ready' => false,
        ];
    };

    $root = orange_restore_private_engine_root($workRoot, $jobId);
    $ledgerBase['phase'] = 'MKDIR';
    orange_restore_private_engine_init_ledger_write($workRoot, $jobId, $ledgerBase);
    foreach (['data', 'tmp', 'run'] as $sub) {
        $dir = $root . DIRECTORY_SEPARATOR . $sub;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return $failProvision(
                $workRoot,
                $jobId,
                $ledgerBase,
                'FAILED',
                ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_MKDIR_FAILED,
                ['datadir_state' => 'ABSENT']
            );
        }
    }

    // Assert private root is outside web project tree.
    try {
        $projectReal = realpath($projectRoot) ?: $projectRoot;
        $rootReal = realpath($root) ?: $root;
        $pn = strtolower(str_replace('\\', '/', $projectReal));
        $rn = strtolower(str_replace('\\', '/', $rootReal));
        if ($rn === $pn || str_starts_with($rn, $pn . '/')) {
            return $failProvision(
                $workRoot,
                $jobId,
                $ledgerBase,
                'FAILED',
                ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_PROVISION_FAILED
            );
        }
    } catch (Throwable) {
        // continue with work-root assert already applied
    }

    $dataDir = $root . DIRECTORY_SEPARATOR . 'data';
    $tmpDir = $root . DIRECTORY_SEPARATOR . 'tmp';
    $errorLog = $root . DIRECTORY_SEPARATOR . ORANGE_RESTORE_PRIVATE_ENGINE_ERROR_LOG;
    $pidFile = $root . DIRECTORY_SEPARATOR . ORANGE_RESTORE_PRIVATE_ENGINE_PID_FILE;
    $basedir = orange_restore_private_engine_space_safe_basedir(
        $projectRoot,
        (string) $discovered['basedir']
    );
    $binDir = rtrim($basedir, "\\/") . DIRECTORY_SEPARATOR . 'bin';
    $isWin = PHP_OS_FAMILY === 'Windows';
    $mysqldCand = $binDir . DIRECTORY_SEPARATOR . ($isWin ? 'mysqld.exe' : 'mysqld');
    $mysqlCand = $binDir . DIRECTORY_SEPARATOR . ($isWin ? 'mysql.exe' : 'mysql');
    $mysqld = is_file($mysqldCand) ? $mysqldCand : (string) $discovered['mysqld'];
    $mysql = is_file($mysqlCand) ? $mysqlCand : (string) $discovered['mysql'];
    $family = (string) $discovered['family'];

    $ledgerBase['phase'] = 'CLASSIFY_DATADIR';
    $stateProbe = orange_restore_private_engine_load_state($workRoot, $jobId);
    $datadirClass = orange_restore_private_engine_classify_datadir($root, $jobId, $stateProbe);
    $ledgerBase['datadir_state'] = (string) ($datadirClass['state'] ?? 'UNKNOWN');
    orange_restore_private_engine_init_ledger_write($workRoot, $jobId, $ledgerBase);

    if (in_array((string) $datadirClass['state'], ['UNOWNED', 'UNKNOWN', 'MALFORMED_OR_UNKNOWN'], true)) {
        return $failProvision(
            $workRoot,
            $jobId,
            $ledgerBase,
            'FAILED',
            ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_DATADIR_UNOWNED,
            ['datadir_state' => (string) $datadirClass['state']]
        );
    }
    if ((string) $datadirClass['state'] === 'PARTIAL_OWNED_ACTIVE_ATTEMPT') {
        return $failProvision(
            $workRoot,
            $jobId,
            $ledgerBase,
            'FAILED',
            ORANGE_RESTORE_STEP7_TERMINAL_PARTIAL_RECOVERY_NOT_SAFE,
            ['datadir_state' => (string) $datadirClass['state']]
        );
    }

    $mysqlSystem = $dataDir . DIRECTORY_SEPARATOR . 'mysql';
    if (!is_dir($mysqlSystem)
        && in_array((string) $datadirClass['state'], [
            'PARTIAL_OWNED_TERMINAL_ATTEMPT',
            'PARTIAL_OWNED_OLDER_TERMINAL_ATTEMPT',
            'PARTIAL_OWNED_CURRENT_ATTEMPT',
        ], true)
    ) {
        $ledgerBase['phase'] = 'QUARANTINE';
        orange_restore_private_engine_init_ledger_write($workRoot, $jobId, $ledgerBase);
        // Re-classify with terminal context for historical pre-ledger partials.
        $datadirClass = orange_restore_private_engine_classify_datadir($root, $jobId, $stateProbe, [
            'active_attempt' => false,
            'latest_attempt_terminal' => true,
            'php_worker_liveness' => 'dead',
            'private_db_liveness' => orange_restore_private_engine_runtime_healthy($workRoot, $jobId) ? 'alive' : 'dead',
            'step8_depends_on_datadir' => false,
        ]);
        $q = orange_restore_private_engine_quarantine_partial_datadir($workRoot, $jobId, $datadirClass);
        if (empty($q['ok'])) {
            return $failProvision(
                $workRoot,
                $jobId,
                $ledgerBase,
                'FAILED',
                (string) ($q['code'] ?? ORANGE_RESTORE_STEP7_PRIVATE_TERMINAL_PARTIAL_RECOVERY_FAILED),
                ['datadir_state' => (string) $datadirClass['state']]
            );
        }
        $ledgerBase['quarantine_performed'] = !empty($q['quarantined']);
        $datadirClass = orange_restore_private_engine_classify_datadir($root, $jobId, $stateProbe);
        $ledgerBase['datadir_state'] = (string) ($datadirClass['state'] ?? 'EMPTY_OWNED');
        orange_restore_private_engine_init_ledger_write($workRoot, $jobId, $ledgerBase);
    }

    if (!is_dir($mysqlSystem)) {
        $ledgerBase['phase'] = 'INITIALIZE';
        orange_restore_private_engine_init_ledger_write($workRoot, $jobId, $ledgerBase);
        // Re-detect family at init time (portable MariaDB often exposes mysqld.exe).
        $family = orange_restore_private_engine_detect_family($basedir, $basedir . DIRECTORY_SEPARATOR . 'bin', $mysqld);
        $init = orange_restore_private_engine_init_with_log($mysqld, $basedir, $dataDir, $errorLog, $family);
        $ledgerBase['init_log_result'] = (string) ($init['init_log_result'] ?? 'D');
        $ledgerBase['init_log_category'] = (string) ($init['init_log_category'] ?? 'error_log_absent');
        $ledgerBase['init_method'] = (string) ($init['method'] ?? '');
        $ledgerBase['family'] = $family;
        if ((int) ($init['exit_code'] ?? 1) !== 0 || empty($init['mysql_system'])) {
            $code = ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_INITIALIZE_FAILED;
            if (($init['init_log_result'] ?? '') === 'D') {
                $code = ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_INIT_LOG_UNAVAILABLE;
            } elseif (($init['init_log_category'] ?? '') === 'initialize_insecure_unsupported') {
                $code = ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_INITIALIZE_FAILED;
            }

            return $failProvision(
                $workRoot,
                $jobId,
                $ledgerBase,
                'FAILED',
                $code,
                [
                    'init_log_result' => (string) ($init['init_log_result'] ?? 'D'),
                    'init_log_category' => (string) ($init['init_log_category'] ?? 'error_log_absent'),
                    'init_method' => (string) ($init['method'] ?? ''),
                    'datadir_state' => 'PARTIAL_OWNED_TERMINAL_ATTEMPT',
                ]
            );
        }
        orange_restore_private_engine_init_ledger_write($workRoot, $jobId, $ledgerBase);
    }

    $port = orange_restore_private_engine_allocate_loopback_port();
    $adminUser = 'pse_admin';
    $adminPass = orange_restore_private_engine_random_secret(32);
    $runtimeUser = 'pse_shadow';
    $runtimePass = orange_restore_private_engine_random_secret(32);
    $family = orange_restore_private_engine_detect_family(
        $basedir,
        $basedir . DIRECTORY_SEPARATOR . 'bin',
        $mysqld
    );
    $ledgerBase['family'] = $family;

    // Bootstrap with networking disabled where supported, then open loopback-only.
    $ledgerBase['phase'] = 'START';
    $ledgerBase['launch_started'] = true;
    orange_restore_private_engine_init_ledger_write($workRoot, $jobId, $ledgerBase);
    // Keep bootstrap flags conservative: unknown options abort MariaDB/MySQL startup.
    $bootstrapArgs = [
        '--basedir=' . $basedir,
        '--datadir=' . $dataDir,
        '--tmpdir=' . $tmpDir,
        '--pid-file=' . $pidFile,
        '--log-error=' . $errorLog,
        '--port=' . (string) $port,
        '--bind-address=127.0.0.1',
    ];
    if ($family === 'mysql') {
        $bootstrapArgs[] = '--mysqlx=0';
        $bootstrapArgs[] = '--skip-log-bin';
        $bootstrapArgs[] = '--skip-replica-start';
        $bootstrapArgs[] = '--symbolic-links=0';
    } else {
        // MariaDB portable: avoid MySQL-only flags; optional binlog skip when accepted.
        $bootstrapArgs[] = '--skip-log-bin';
    }

    try {
        $enginePid = orange_restore_private_engine_spawn_daemon($mysqld, $bootstrapArgs, $errorLog);
    } catch (Throwable $spawnError) {
        return orange_restore_private_engine_record_spawn_failure($workRoot, $jobId, $ledgerBase, $spawnError);
    }
    orange_restore_private_engine_init_ledger_write($workRoot, $jobId, $ledgerBase);

    $deadline = time() + 60;
    $up = false;
    $portStable = 0;
    $startedAt = time();
    while (time() < $deadline) {
        $portUp = orange_restore_private_engine_port_open('127.0.0.1', $port);
        $logReady = false;
        if (is_file($errorLog)) {
            $tail = strtolower((string) @file_get_contents($errorLog));
            $logReady = str_contains($tail, 'ready for connections')
                || str_contains($tail, 'server socket created on ip');
        }
        if ($portUp) {
            $portStable++;
        } else {
            $portStable = 0;
        }
        // Prefer log-ready; accept stable port after a few polls (log flush lag).
        if (($portUp && $logReady) || $portStable >= 3) {
            $up = true;
            break;
        }
        // If the daemon exited before becoming ready, fail as start (not bootstrap user).
        if ($enginePid > 0 && PHP_OS_FAMILY === 'Windows' && (time() - $startedAt) >= 5) {
            $probe = [];
            @exec('tasklist /FI "PID eq ' . (string) $enginePid . '" /NH', $probe);
            $alive = false;
            foreach ($probe as $line) {
                if (str_contains((string) $line, (string) $enginePid)) {
                    $alive = true;
                    break;
                }
            }
            if (!$alive) {
                break;
            }
        }
        usleep(300000);
    }
    if (!$up) {
        return $failProvision(
            $workRoot,
            $jobId,
            $ledgerBase,
            'FAILED',
            ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_START_FAILED
        );
    }
    if ($enginePid <= 0) {
        $enginePid = orange_restore_private_engine_read_pid_file($pidFile);
    }

    $ledgerBase['phase'] = 'BOOTSTRAP';
    orange_restore_private_engine_init_ledger_write($workRoot, $jobId, $ledgerBase);
    $bootOpt = $root . DIRECTORY_SEPARATOR . ORANGE_RESTORE_PRIVATE_ENGINE_BOOTSTRAP_OPT;
    try {
        // Bootstrap as insecure root via localhost/127.0.0.1 (initialize-insecure / install-db).
        // MySQL 8.x Windows often rejects empty-root PDO/TCP while the mysql client succeeds —
        // prefer CLI when available; keep PDO as secondary path.
        $bootstrapped = false;
        $bootDeadline = time() + 45;
        while (time() < $bootDeadline && !$bootstrapped) {
            if (is_file($mysql)) {
                $cliBoot = orange_restore_private_engine_bootstrap_users_cli(
                    $mysql,
                    $port,
                    $adminUser,
                    $adminPass,
                    $runtimeUser,
                    $runtimePass,
                    $shadowDb,
                    $tmpDir
                );
                if (!empty($cliBoot['ok'])) {
                    $bootstrapped = true;
                    $ledgerBase['bootstrap_cli_exit'] = 0;
                    break;
                }
                $ledgerBase['bootstrap_cli_exit'] = (int) ($cliBoot['exit_code'] ?? 1);
                $cliOut = strtolower((string) ($cliBoot['output'] ?? ''));
                $cliOut = preg_replace('/password[^\s]*/i', '[secret]', $cliOut) ?? $cliOut;
                $cliOut = preg_replace('/[A-Za-z]:\\\\[^\s]+/', '[path]', $cliOut) ?? $cliOut;
                $ledgerBase['bootstrap_cli_hint'] = substr(trim($cliOut), 0, 240);
            }
            $pdoBoot = null;
            foreach (['127.0.0.1', 'localhost'] as $bootHost) {
                try {
                    $pdoBoot = new PDO(
                        'mysql:host=' . $bootHost . ';port=' . (string) $port . ';charset=utf8mb4',
                        'root',
                        '',
                        [
                            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                            PDO::ATTR_TIMEOUT => 5,
                        ]
                    );
                    $pdoBoot->query('SELECT 1');
                    orange_restore_private_engine_bootstrap_users_pdo(
                        $pdoBoot,
                        $adminUser,
                        $adminPass,
                        $runtimeUser,
                        $runtimePass,
                        $shadowDb
                    );
                    $bootstrapped = true;
                    break 2;
                } catch (Throwable) {
                    $pdoBoot = null;
                }
            }
            usleep(400000);
        }
        if (!$bootstrapped) {
            throw new RuntimeException(ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_RUNTIME_USER_FAILED);
        }
        // Optional: also persist a hardened admin option file for recovery (ACL, never browser).
        orange_restore_private_engine_write_option_file($bootOpt, [
            'user' => $adminUser,
            'password' => $adminPass,
            'host' => '127.0.0.1',
            'port' => (string) $port,
        ]);
        @unlink($bootOpt);

        $secretPath = $root . DIRECTORY_SEPARATOR . ORANGE_RESTORE_PRIVATE_ENGINE_SECRET_FILE;
        orange_restore_private_engine_write_option_file($secretPath, [
            'user' => $runtimeUser,
            'password' => $runtimePass,
            'host' => '127.0.0.1',
            'port' => (string) $port,
        ]);

        // Verify runtime user can use shadow DB only on loopback (retry briefly after grants).
        $pdoRt = null;
        $rtDeadline = time() + 20;
        while (time() < $rtDeadline && !$pdoRt instanceof PDO) {
            try {
                $pdoRt = new PDO(
                    'mysql:host=127.0.0.1;port=' . (string) $port . ';dbname=' . $shadowDb . ';charset=utf8mb4',
                    $runtimeUser,
                    $runtimePass,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
                );
                $pdoRt->query('SELECT 1');
            } catch (Throwable) {
                $pdoRt = null;
                usleep(300000);
            }
        }
        if (!$pdoRt instanceof PDO) {
            throw new RuntimeException(ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_RUNTIME_USER_FAILED);
        }

        $pidFromFile = orange_restore_private_engine_read_pid_file($pidFile);
        $identity = function_exists('orange_restore_shadow_target_identity_hash')
            ? orange_restore_shadow_target_identity_hash($shadowDb, $jobId)
            : hash('sha256', strtolower($shadowDb) . '|' . $jobId);

        orange_restore_private_engine_write_state($workRoot, $jobId, [
            'ready' => true,
            'engine_pid' => $pidFromFile > 0 ? $pidFromFile : $enginePid,
            'launch_attempt_token' => (string) ($ledgerBase['attempt_token'] ?? ''),
            'loopback_only' => true,
            'port_bound' => true,
            'datadir_job_owned' => true,
            'family' => $family,
            'shadow_db_identity_hash' => $identity,
            'runtime_user_restricted' => true,
            'runtime_source' => (string) $runtimeContract['runtime_source'],
            'runtime_channel' => (string) $runtimeContract['channel'],
            'provisioned_at' => gmdate('c'),
            // Internal-only port retained in side channel file, not state JSON for browser.
        ]);
        // Persist port for worker reconnect without exposing via public state.
        $portFile = $root . DIRECTORY_SEPARATOR . '.engine_port';
        file_put_contents($portFile, (string) $port . "\n", LOCK_EX);
        orange_restore_private_engine_harden_secret_file($portFile);

        orange_restore_private_engine_init_ledger_write($workRoot, $jobId, array_merge($ledgerBase, [
            'phase' => 'READY',
            'terminal_failure' => false,
            'resolved' => true,
            'safe_code' => 'ok',
            'datadir_state' => 'READY_OWNED',
        ]));

        return [
            'ok' => true,
            'code' => 'ok',
            'engine_pid' => $pidFromFile > 0 ? $pidFromFile : $enginePid,
            'ready' => true,
        ];
    } catch (Throwable $e) {
        @unlink($bootOpt);
        $code = trim($e->getMessage());
        if (!str_starts_with($code, 'STEP7_PRIVATE_ENGINE_')) {
            $code = ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_PROVISION_FAILED;
        }
        try {
            orange_restore_private_engine_init_ledger_write($workRoot, $jobId, array_merge($ledgerBase, [
                'phase' => 'FAILED',
                'terminal_failure' => true,
                'resolved' => false,
                'safe_code' => $code,
            ]));
            orange_restore_private_engine_write_state($workRoot, $jobId, [
                'ready' => false,
                'datadir_job_owned' => true,
                'loopback_only' => true,
                'runtime_source' => (string) $runtimeContract['runtime_source'],
                'runtime_channel' => (string) $runtimeContract['channel'],
                'family' => $family,
                'last_safe_code' => $code,
                'init_phase' => 'FAILED',
            ]);
        } catch (Throwable) {
        }

        return [
            'ok' => false,
            'code' => $code,
            'engine_pid' => $enginePid,
            'ready' => false,
        ];
    }
}

/**
 * Escape a string literal for MySQL/MariaDB single-quoted SQL.
 */
function orange_restore_private_engine_sql_quote_literal(string $value): string
{
    return str_replace(["\\", "'", "\0"], ["\\\\", "''", ''], $value);
}

/**
 * Build CREATE DATABASE / USER / GRANT SQL for private-engine bootstrap.
 */
function orange_restore_private_engine_bootstrap_users_sql(
    string $adminUser,
    string $adminPass,
    string $runtimeUser,
    string $runtimePass,
    string $shadowDb
): string {
    $quotedShadow = '`' . str_replace('`', '``', $shadowDb) . '`';
    $sql = 'CREATE DATABASE IF NOT EXISTS ' . $quotedShadow
        . " CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n";
    $hosts = ['127.0.0.1', 'localhost'];
    foreach ($hosts as $host) {
        foreach (
            [
                [$adminUser, $adminPass],
                [$runtimeUser, $runtimePass],
            ] as [$u, $p]
        ) {
            $eu = orange_restore_private_engine_sql_quote_literal((string) $u);
            $ep = orange_restore_private_engine_sql_quote_literal((string) $p);
            $eh = orange_restore_private_engine_sql_quote_literal((string) $host);
            $sql .= "CREATE USER IF NOT EXISTS '{$eu}'@'{$eh}' IDENTIFIED BY '{$ep}';\n";
            $sql .= "ALTER USER '{$eu}'@'{$eh}' IDENTIFIED BY '{$ep}';\n";
        }
        $ea = orange_restore_private_engine_sql_quote_literal($adminUser);
        $er = orange_restore_private_engine_sql_quote_literal($runtimeUser);
        $eh = orange_restore_private_engine_sql_quote_literal($host);
        $sql .= "GRANT ALL PRIVILEGES ON *.* TO '{$ea}'@'{$eh}' WITH GRANT OPTION;\n";
        $sql .= "GRANT ALL PRIVILEGES ON {$quotedShadow}.* TO '{$er}'@'{$eh}';\n";
    }
    $sql .= "FLUSH PRIVILEGES;\n";

    return $sql;
}

/**
 * Bootstrap users via mysql/mariadb client (preferred on MySQL 8.x Windows when PDO root TCP fails).
 *
 * @return array{ok:bool,exit_code:int,output:string}
 */
function orange_restore_private_engine_bootstrap_users_cli(
    string $mysqlBin,
    int $port,
    string $adminUser,
    string $adminPass,
    string $runtimeUser,
    string $runtimePass,
    string $shadowDb,
    string $tmpDir
): array {
    if ($mysqlBin === '' || !is_file($mysqlBin) || $port < 1024) {
        return ['ok' => false, 'exit_code' => 1, 'output' => 'mysql_cli_unavailable'];
    }
    if (!is_dir($tmpDir) && !@mkdir($tmpDir, 0775, true) && !is_dir($tmpDir)) {
        return ['ok' => false, 'exit_code' => 1, 'output' => 'tmpdir_unavailable'];
    }
    $opt = $tmpDir . DIRECTORY_SEPARATOR . '.root_bootstrap.opt';
    $sqlFile = $tmpDir . DIRECTORY_SEPARATOR . '.root_bootstrap.sql';
    // Empty root password must be written explicitly (write_option_file skips empty values).
    $optBody = "[client]\nuser=root\npassword=\nhost=127.0.0.1\nport="
        . (string) $port
        . "\nprotocol=TCP\n";
    if (@file_put_contents($opt, $optBody, LOCK_EX) === false) {
        return ['ok' => false, 'exit_code' => 1, 'output' => 'opt_write_failed'];
    }
    orange_restore_private_engine_harden_secret_file($opt);
    $sql = orange_restore_private_engine_bootstrap_users_sql(
        $adminUser,
        $adminPass,
        $runtimeUser,
        $runtimePass,
        $shadowDb
    );
    if (@file_put_contents($sqlFile, $sql, LOCK_EX) === false) {
        @unlink($opt);

        return ['ok' => false, 'exit_code' => 1, 'output' => 'sql_write_failed'];
    }
    try {
        // Prefer proc_open argv form so Windows paths-with-spaces do not break cmd.exe redirects.
        $cmd = [
            $mysqlBin,
            '--defaults-extra-file=' . $opt,
            '--batch',
            '--force',
        ];
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $proc = @proc_open(
            $cmd,
            $descriptors,
            $pipes,
            null,
            null,
            PHP_OS_FAMILY === 'Windows' ? ['bypass_shell' => true] : []
        );
        if (!is_resource($proc)) {
            // Fallback: shell redirect (may fail on spaced basedir paths).
            $shell = orange_restore_private_engine_shell_quote($mysqlBin)
                . ' --defaults-extra-file=' . orange_restore_private_engine_shell_quote($opt)
                . ' --batch --force < '
                . orange_restore_private_engine_shell_quote($sqlFile);
            $out = [];
            $code = 1;
            @exec($shell . ' 2>&1', $out, $code);

            return [
                'ok' => $code === 0,
                'exit_code' => (int) $code,
                'output' => implode("\n", $out),
            ];
        }
        if (isset($pipes[0]) && is_resource($pipes[0])) {
            fwrite($pipes[0], $sql);
            fclose($pipes[0]);
        }
        $stdout = isset($pipes[1]) && is_resource($pipes[1]) ? (string) stream_get_contents($pipes[1]) : '';
        $stderr = isset($pipes[2]) && is_resource($pipes[2]) ? (string) stream_get_contents($pipes[2]) : '';
        if (isset($pipes[1]) && is_resource($pipes[1])) {
            fclose($pipes[1]);
        }
        if (isset($pipes[2]) && is_resource($pipes[2])) {
            fclose($pipes[2]);
        }
        $code = (int) proc_close($proc);
        $merged = trim($stdout . ((trim($stderr) !== '') ? ("\n" . $stderr) : ''));

        return [
            'ok' => $code === 0,
            'exit_code' => $code,
            'output' => $merged,
        ];
    } finally {
        @unlink($opt);
        @unlink($sqlFile);
    }
}

/**
 * @param PDO $pdo root/admin connection on private engine
 */
function orange_restore_private_engine_bootstrap_users_pdo(
    PDO $pdo,
    string $adminUser,
    string $adminPass,
    string $runtimeUser,
    string $runtimePass,
    string $shadowDb
): void {
    $quotedShadow = '`' . str_replace('`', '``', $shadowDb) . '`';
    $pdo->exec(
        'CREATE DATABASE IF NOT EXISTS ' . $quotedShadow
        . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
    );
    $hosts = ['127.0.0.1', 'localhost'];
    foreach ($hosts as $host) {
        foreach (
            [
                [$adminUser, $adminPass],
                [$runtimeUser, $runtimePass],
            ] as [$u, $p]
        ) {
            try {
                $pdo->exec("CREATE USER '{$u}'@'{$host}' IDENTIFIED BY '{$p}'");
            } catch (Throwable) {
                try {
                    $pdo->exec("ALTER USER '{$u}'@'{$host}' IDENTIFIED BY '{$p}'");
                } catch (Throwable) {
                    // continue — other host may still succeed
                }
            }
        }
        try {
            $pdo->exec("GRANT ALL PRIVILEGES ON *.* TO '{$adminUser}'@'{$host}' WITH GRANT OPTION");
        } catch (Throwable) {
            // ignore host-specific grant miss
        }
        try {
            $pdo->exec("GRANT ALL PRIVILEGES ON {$quotedShadow}.* TO '{$runtimeUser}'@'{$host}'");
        } catch (Throwable) {
            // ignore host-specific grant miss
        }
    }
    $pdo->exec('FLUSH PRIVILEGES');
}

function orange_restore_private_engine_ensure_shadow_schema(
    string $workRoot,
    string $jobId,
    string $shadowDb
): void {
    $secrets = orange_restore_private_engine_read_runtime_secrets($workRoot, $jobId);
    if ($secrets === null) {
        throw new RuntimeException(ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_NOT_READY);
    }
    // Prefer admin via separate bootstrap if needed; runtime user may already have schema.
    $dsn = 'mysql:host=127.0.0.1;port=' . (string) $secrets['port'] . ';charset=utf8mb4';
    try {
        $pdo = new PDO($dsn, $secrets['user'], $secrets['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
        $st = $pdo->prepare('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ? LIMIT 1');
        $st->execute([$shadowDb]);
        if ((string) ($st->fetchColumn() ?: '') !== '') {
            return;
        }
    } catch (Throwable) {
        // fall through
    }
    throw new RuntimeException(ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_NOT_READY);
}

/**
 * Connection credentials for Step-7 import when private engine is ready.
 *
 * @return array{ok:bool,code:string,host:string,port:int,user:string,pass:string,mode:string}
 */
function orange_restore_private_engine_connection_credentials(string $workRoot, string $jobId): array
{
    if (!orange_restore_private_engine_runtime_healthy($workRoot, $jobId)) {
        return [
            'ok' => false,
            'code' => ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_NOT_READY,
            'host' => '',
            'port' => 0,
            'user' => '',
            'pass' => '',
            'mode' => '',
        ];
    }
    $secrets = orange_restore_private_engine_read_runtime_secrets($workRoot, $jobId);
    if ($secrets === null) {
        return [
            'ok' => false,
            'code' => ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_NOT_READY,
            'host' => '',
            'port' => 0,
            'user' => '',
            'pass' => '',
            'mode' => '',
        ];
    }
    $host = (string) $secrets['host'];
    if ($host !== '127.0.0.1' && $host !== '::1') {
        return [
            'ok' => false,
            'code' => ORANGE_RESTORE_STEP7_PRIVATE_ENGINE_NETWORK_POLICY_FAILED,
            'host' => '',
            'port' => 0,
            'user' => '',
            'pass' => '',
            'mode' => '',
        ];
    }

    return [
        'ok' => true,
        'code' => 'ok',
        'host' => $host,
        'port' => (int) $secrets['port'],
        'user' => (string) $secrets['user'],
        'pass' => (string) $secrets['password'],
        'mode' => 'private_shadow_engine',
    ];
}

/**
 * Public-safe readiness snapshot (no secrets/paths/ports).
 *
 * @return array<string, mixed>
 */
function orange_restore_private_engine_public_readiness(
    string $projectRoot,
    string $workRoot,
    string $jobId
): array {
    $pre = orange_restore_private_engine_preflight($projectRoot, $workRoot, $jobId);
    $manifest = is_array($pre['manifest'] ?? null) ? $pre['manifest'] : [];

    $privateCap = (string) ($pre['private_capability'] ?? 'unavailable');
    if ($privateCap === '' || ($privateCap === 'unavailable' && !empty($pre['ok']))) {
        $privateCap = !empty($pre['engine_ready'])
            ? 'available'
            : (!empty($pre['materializable']) ? 'materializable' : (!empty($pre['binary_available']) ? 'runtime_present' : 'unavailable'));
    }

    return [
        'binary_available' => !empty($pre['binary_available']),
        'engine_ready' => !empty($pre['engine_ready']),
        'ready_token' => (string) ($pre['ready_token'] ?? ''),
        'code' => (string) ($pre['code'] ?? ''),
        'family' => (string) ($pre['family'] ?? ''),
        'loopback_only' => true,
        'datadir_job_owned' => true,
        'no_production_mysql_provisioning' => true,
        'shadow_db_identity_hash' => (string) ($pre['shadow_db_identity_hash'] ?? ''),
        'read_only_diagnostic' => true,
        'runtime_source' => (string) ($pre['runtime_source'] ?? 'unavailable'),
        'runtime_verified' => in_array((string) ($pre['runtime_source'] ?? ''), [
            'verified_portable_artifact',
            'verified_local_service_binary',
            'materializable_portable',
        ], true) || !empty($pre['engine_ready']),
        'runtime_compatible' => !empty($pre['runtime_compatible']),
        'materializable' => !empty($pre['materializable']),
        'channel' => (string) ($pre['channel'] ?? 'none'),
        'db_host_category' => (string) ($pre['db_host_category'] ?? ORANGE_RESTORE_DB_HOST_UNKNOWN),
        'tools_root_ready' => !empty($pre['tools_root_ready']),
        'process_execution_available' => !empty($pre['process_execution_available']),
        'private_capability' => $privateCap,
        'runtime_vendor' => (string) ($manifest['vendor'] ?? ''),
        'runtime_version' => (string) ($manifest['version'] ?? ''),
        'sha256_pinned' => !empty($manifest['sha256_pinned']),
        'datadir_state' => (string) ($pre['datadir_state'] ?? ''),
        'datadir_recovery_required' => !empty($pre['datadir_recovery_required']),
        'datadir_recovery_safe' => !empty($pre['datadir_recovery_safe']),
        'ownership_proven' => !empty($pre['ownership_proven']),
        'engine_state_capture_ready' => array_key_exists('engine_state_capture_ready', $pre)
            ? !empty($pre['engine_state_capture_ready'])
            : true,
        'init_error_capture_ready' => array_key_exists('init_error_capture_ready', $pre)
            ? !empty($pre['init_error_capture_ready'])
            : true,
        'init_ledger_phase' => (string) ($pre['init_ledger_phase'] ?? ''),
        'ok' => !empty($pre['ok']),
    ];
}
