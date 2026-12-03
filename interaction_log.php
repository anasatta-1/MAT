<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
require_auth();
header('Content-Type: application/json; charset=utf-8');

function interaction_response(int $status, array $body): void {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') interaction_response(405, ['ok' => false]);
$raw = file_get_contents('php://input');
if (!is_string($raw) || strlen($raw) > 30000) interaction_response(413, ['ok' => false]);
$data = json_decode($raw, true);
if (!is_array($data) || !hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($data['csrf'] ?? ''))) {
    interaction_response(403, ['ok' => false]);
}
$events = $data['events'] ?? null;
if (!is_array($events) || count($events) > 25) interaction_response(400, ['ok' => false]);

$user = current_user();
$userId = (int)($user['id'] ?? 0);
$companyId = (int)($user['company_id'] ?? 0);
if ($userId < 1 || $companyId < 1) interaction_response(401, ['ok' => false]);
$allowedTypes = ['page_view', 'click', 'focus', 'input', 'change', 'submit', 'keyboard_activate'];
$clip = static function ($value, int $length): ?string {
    if (!is_string($value) || $value === '') return null;
    $value = trim($value);
    if (function_exists('mb_substr')) return mb_substr($value, 0, $length, 'UTF-8');
    if (preg_match_all('/./us', $value, $characters)) return implode('', array_slice($characters[0], 0, $length));
    return substr($value, 0, $length);
};
$deviceId = $clip($data['device_id'] ?? null, 36);
if ($deviceId !== null && !preg_match('/^[a-f0-9-]{36}$/i', $deviceId)) $deviceId = null;
$path = $clip($data['page_path'] ?? null, 255) ?? '/';
if ($path[0] !== '/' || substr($path, 0, 2) === '//') $path = '/';
$platform = $clip($data['platform'] ?? null, 100);
$viewport = $clip($data['viewport'] ?? null, 32);
$language = $clip($data['language'] ?? null, 32);
$timezone = $clip($data['timezone'] ?? null, 80);
$ip = isset($_SERVER['REMOTE_ADDR']) ? (string)$_SERVER['REMOTE_ADDR'] : null;
if ($ip && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
    $parts = explode('.', $ip);
    $ip = $parts[0].'.'.$parts[1].'.'.$parts[2].'.0/24';
} elseif ($ip && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
    $packed = inet_pton($ip);
    if ($packed !== false) {
        for ($i = 6; $i < 16; $i++) $packed[$i] = "\0";
        $ip = (inet_ntop($packed) ?: 'unknown').'/48';
    } else $ip = null;
}
$agent = isset($_SERVER['HTTP_USER_AGENT']) ? substr((string)$_SERVER['HTTP_USER_AGENT'], 0, 512) : null;
$sql = 'INSERT INTO user_interaction_logs (company_id,user_id,user_code,account_name,interaction_type,page_path,element_type,element_id,element_name,element_label,device_id,ip_address,user_agent,device_platform,viewport,language,timezone) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
$written = 0;
try {
    $insert = $pdo->prepare($sql);
    foreach ($events as $event) {
        if (!is_array($event) || !in_array($event['type'] ?? '', $allowedTypes, true)) continue;
        $insert->execute([
            $companyId, $userId,
            $clip($user['user_code'] ?? '', 50) ?? '',
            $clip($user['full_name'] ?? '', 150) ?? '',
            $event['type'], $path,
            $clip($event['element_type'] ?? null, 32),
            $clip($event['element_id'] ?? null, 120),
            $clip($event['element_name'] ?? null, 120),
            $clip($event['element_label'] ?? null, 255),
            $deviceId, $ip, $agent, $platform, $viewport, $language, $timezone,
        ]);
        $written++;
    }
} catch (Throwable $e) {
    error_log('Interaction logging failed: ' . $e->getMessage());
    interaction_response(503, ['ok' => false]);
}
interaction_response(200, ['ok' => true, 'written' => $written]);
