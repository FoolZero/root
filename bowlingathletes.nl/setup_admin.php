<?php
declare(strict_types=1);
// Alleen via de commandoregel; dit bestand staat buiten de webroot.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/v2/nl/bootstrap.php';
$email = mb_strtolower(trim((string)(getenv('BA_ADMIN_EMAIL') ?: '')));
$password = (string)(getenv('BA_ADMIN_PASSWORD') ?: '');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12 || strlen($password) > 1024) {
    fwrite(STDERR, "Stel BA_ADMIN_EMAIL en BA_ADMIN_PASSWORD (minimaal 12 tekens) in.\n"); exit(1);
}
try {
    $db = db();
    $db->beginTransaction();
    $s = $db->prepare('SELECT id FROM users WHERE username = ? OR email = ? FOR UPDATE');
    $s->execute(['admin', $email]);
    if ($s->fetch()) { throw new RuntimeException('Accountnaam admin of e-mailadres bestaat al; bestaande accounts worden nooit overschreven.'); }
    $s = $db->prepare("INSERT INTO users (username,display_name,email,password_hash,role,is_active,email_verified_at) VALUES ('admin','admin',?,?,'administrator',1,UTC_TIMESTAMP())");
    $s->execute([$email, password_hash($password, PASSWORD_DEFAULT)]);
    $db->commit();
    echo "Administrator 'admin' is aangemaakt. Verwijder omgevingsvariabelen na gebruik.\n";
} catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    fwrite(STDERR, 'Aanmaken mislukt: ' . $e->getMessage() . "\n"); exit(1);
}
