<?php
declare(strict_types=1);

// ../../../config is outside de publieke webroot. Laat geheimen buiten de webmap.
$configFile = __DIR__ . '/../../../config/ba_config.php';
if (!is_file($configFile)) {
    http_response_code(503);
    exit('De website is nog niet geconfigureerd. Plaats ../../../config/ba_config.php.');
}
$config = require $configFile;
if (!is_array($config)) {
    http_response_code(503);
    exit('De configuratie is ongeldig.');
}
$secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('ba_session');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax']);
    ini_set('session.use_strict_mode', '1');
    session_start();
}
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: DENY');
header('Content-Security-Policy: default-src \'self\'; img-src https: \'self\' data:; style-src \'self\' \'unsafe-inline\'; script-src \'self\' \'unsafe-inline\'; connect-src \'self\'; base-uri \'self\'; form-action \'self\'; frame-ancestors \'none\'');

function cfg(string $key, mixed $fallback = null): mixed {
    global $config;
    return $config[$key] ?? $fallback;
}
function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $c = cfg('db', []);
    $host = $c['host'] ?? 'localhost'; $port = (int)($c['port'] ?? 3306);
    $dsn = 'mysql:host=' . $host . ';port=' . $port . ';dbname=' . ($c['name'] ?? '') . ';charset=utf8mb4';
    $pdo = new PDO($dsn, (string)($c['user'] ?? ''), (string)($c['password'] ?? ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $pdo->exec("SET time_zone = '+00:00'");
    return $pdo;
}
function h(mixed $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function check_csrf(): void {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals(csrf(), $_POST['csrf'])) {
        http_response_code(403); throw new RuntimeException('Ongeldige formulierbeveiliging. Vernieuw de pagina.');
    }
}
function go(string $path): never { header('Location: ' . $path, true, 303); exit; }
function account(): ?array {
    if (empty($_SESSION['user_id'])) return null;
    $s = db()->prepare('SELECT id, username, display_name, email, email_verified_at, role, is_active, bio, avatar_file, photo_file FROM users WHERE id = ? LIMIT 1');
    $s->execute([(int)$_SESSION['user_id']]); $user = $s->fetch();
    if (!$user || !$user['email_verified_at'] || !(int)$user['is_active']) { unset($_SESSION['user_id']); return null; }
    return $user;
}
function require_account(): array {
    $user = account();
    if (!$user) { http_response_code(401); throw new RuntimeException('Log in met een bevestigd account om mee te praten.'); }
    return $user;
}
function can_moderate(array $u): bool { return in_array($u['role'], ['administrator', 'moderator'], true); }
function require_moderator(): array {
    $u = require_account();
    if (!can_moderate($u)) { http_response_code(403); throw new RuntimeException('Je hebt hiervoor geen rechten.'); }
    return $u;
}
function require_admin(): array {
    $u = require_account();
    if ($u['role'] !== 'administrator') { http_response_code(403); throw new RuntimeException('Alleen een administrator kan dit uitvoeren.'); }
    return $u;
}
function client_ip(): string { return substr((string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'), 0, 45); }
function rate_limit(string $action, string $identity, int $max = 5, int $minutes = 15): void {
    $db = db();
    // Purge old events periodically so the table does not grow without limit.
    if (random_int(1, 100) === 1) $db->exec('DELETE FROM auth_attempts WHERE created_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 2 DAY)');
    $s = $db->prepare('SELECT COUNT(*) FROM auth_attempts WHERE action_name = ? AND identity_hash = ? AND created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL ' . (int)$minutes . ' MINUTE)');
    $identityHash = hash('sha256', $identity);
    $s->execute([$action, $identityHash]);
    if ((int)$s->fetchColumn() >= $max) { http_response_code(429); throw new RuntimeException('Te veel pogingen. Probeer het over een kwartier opnieuw.'); }
    $s = $db->prepare('INSERT INTO auth_attempts (action_name, identity_hash, created_at) VALUES (?, ?, UTC_TIMESTAMP())');
    $s->execute([$action, $identityHash]);
}
function issue_token(int $userId): string {
    $token = bin2hex(random_bytes(32));
    // Only the hash of a token is stored.
    $db = db();
    $db->prepare('DELETE FROM email_verifications WHERE user_id = ?')->execute([$userId]);
    $db->prepare('INSERT INTO email_verifications (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 24 HOUR))')->execute([$userId, hash('sha256', $token)]);
    return $token;
}
function url_for_verify(string $token): string {
    $base = rtrim((string)cfg('base_url', ''), '/');
    if (!preg_match('~^https://[^/?#]+(?:/[^?#]*)?$~i', $base)) throw new RuntimeException('De HTTPS-base_url in de configuratie is ongeldig.');
    return $base . '/verify.php?token=' . rawurlencode($token);
}
function email_confirmation(string $email, string $name, string $token): void {
    $url = url_for_verify($token);
    send_smtp_mail($email, 'Bevestig je account - Bowling Athletes 2.0',
        "Hallo {$name},\r\n\r\nWelkom bij Bowling Athletes 2.0!\r\nBevestig je e-mailadres met de volgende link (24 uur geldig):\r\n\r\n{$url}\r\n\r\nHeb je geen account aangemaakt? Negeer dan dit bericht.\r\n\r\nBowling Athletes 2.0\r\n");
}
