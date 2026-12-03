<?php
require_once __DIR__.'/includes/auth.php';
if (!empty($_SESSION['user'])) { header('Location: '.(can_view_team() ? 'manager.php' : 'index.php')); exit; }
$error = null;
$ipHash = hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $pin = trim((string)($_POST['pin'] ?? ''));
    $companyCode = strtoupper((string)(getenv('MAT_CARBON_COMPANY_CODE') ?: 'MTCARBON'));
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT IGNORE INTO pin_login_attempts(ip_hash,attempts,window_started_at) VALUES(?,0,NOW())')->execute([$ipHash]);
        $attempt = $pdo->prepare('SELECT attempts,window_started_at,blocked_until FROM pin_login_attempts WHERE ip_hash=? FOR UPDATE');
        $attempt->execute([$ipHash]); $state = $attempt->fetch();
        if ($state && $state['blocked_until'] && strtotime((string)$state['blocked_until']) > time()) {
            $pdo->commit(); $error = 'Too many attempts. Please wait a few minutes and try again.';
        } else {
            $s = $pdo->prepare('SELECT u.*,c.name company_name FROM users u JOIN companies c ON c.id=u.company_id WHERE c.company_code=?');
            $s->execute([$companyCode]); $found = null;
            foreach ($s->fetchAll() as $candidate) if (pin_is_valid($pin) && password_verify($pin, (string)$candidate['password_hash'])) $found = $candidate;
            if ($found) {
                $pdo->prepare('DELETE FROM pin_login_attempts WHERE ip_hash=?')->execute([$ipHash]); $pdo->commit();
                session_regenerate_id(true); $_SESSION['user'] = $found;
                header('Location: '.(can_view_team() ? 'manager.php' : 'index.php')); exit;
            }
            $now = new DateTimeImmutable('now');
            $windowStart = $state ? new DateTimeImmutable((string)$state['window_started_at']) : $now;
            $expired = !$state || $windowStart < $now->modify('-15 minutes');
            $count = $expired ? 1 : (int)$state['attempts'] + 1;
            $blockedUntil = $count >= 6 ? $now->modify('+15 minutes')->format('Y-m-d H:i:s') : null;
            if ($state) {
                $save = $pdo->prepare('UPDATE pin_login_attempts SET attempts=?,window_started_at=?,blocked_until=?,updated_at=NOW() WHERE ip_hash=?');
                $save->execute([$count, $expired ? $now->format('Y-m-d H:i:s') : $state['window_started_at'], $blockedUntil, $ipHash]);
            } else {
                $save = $pdo->prepare('INSERT INTO pin_login_attempts(ip_hash,attempts,window_started_at,blocked_until) VALUES(?,?,?,?)');
                $save->execute([$ipHash, $count, $now->format('Y-m-d H:i:s'), $blockedUntil]);
            }
            $pdo->commit(); $error = 'That access code is not recognised.';
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Matt Carbon PIN sign-in failed: '.$e->getMessage());
        $error = 'Sign-in is temporarily unavailable. Please try again.';
    }
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#f36148"><link rel="manifest" href="manifest.webmanifest"><title>Matt Carbon · Team access</title><link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=IBM+Plex+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet"><link rel="stylesheet" href="assets/css/style.css?v=18"><link rel="stylesheet" href="assets/css/brand-system.css?v=4"><link rel="stylesheet" href="assets/css/workspace.css?v=2"></head><body class="sign-in-page">
<div class="login-page"><div class="login-card"><div class="site-language" role="group" aria-label="Language"><button type="button" data-language-choice="en">EN</button><button type="button" data-language-choice="ar">عربي</button></div><a class="brand" href="pin.php"><span class="brand-mark">M</span><span>Matt Carbon<small>Meetings &amp; Tasks</small></span></a><h1>Team access</h1><p>Enter your personal access PIN to open Matt Carbon.</p>
<?php if($error): ?><div class="alert error" role="alert"><?=e($error)?></div><?php endif; ?>
<form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><div class="field"><label for="pin">Personal access PIN</label><input id="pin" type="password" name="pin" inputmode="numeric" pattern="[0-9]{4,32}" maxlength="32" autocomplete="one-time-code" placeholder="••••" required autofocus></div><button class="button button-red" type="submit">Open Matt Carbon</button></form></div></div>
<script src="assets/js/app.js?v=16"></script><script src="assets/js/i18n.js"></script></body></html>
