<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/mailer.php';
$action = (string)($_POST['action'] ?? $_GET['action'] ?? 'login');
if (!in_array($action, ['login', 'register', 'resend', 'logout'], true)) $action = 'login';
$error = ''; $message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        check_csrf();
        if ($action === 'logout') {
            unset($_SESSION['user_id']); session_regenerate_id(true);
            $_SESSION['flash'] = 'Je bent uitgelogd.'; go('index.php');
        }
        rate_limit($action . '-ip', client_ip(), 12, 15);
        if ($action === 'register') {
            $name = trim((string)($_POST['display_name'] ?? ''));
            $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
            $password = (string)($_POST['password'] ?? '');
            if (mb_strlen($name) < 2 || mb_strlen($name) > 40 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254 || strlen($password) < 12 || strlen($password) > 1024) {
                throw new RuntimeException('Vul een naam (2–40 tekens), geldig e-mailadres en wachtwoord van minimaal 12 tekens in.');
            }
            rate_limit('register-email', $email, 3, 60);
            $db = db();
            $stmt = $db->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            if (!$stmt->fetch()) {
                $stmt = $db->prepare("INSERT INTO users (display_name, email, password_hash, role, is_active) VALUES (?, ?, ?, 'user', 1)");
                try { $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]); $id = (int)$db->lastInsertId(); }
                catch (PDOException $e) { if ($e->getCode() !== '23000') throw $e; $id = 0; }
                if ($id > 0) {
                    $token = issue_token($id);
                    try { email_confirmation($email, $name, $token); }
                    catch (Throwable $e) { error_log('BA confirmation email failed: ' . $e->getMessage()); }
                }
            }
            // Generic message avoids exposing the existence of other accounts.
            $message = 'Als registratie voor dit adres mogelijk is, ontvang je een bevestigingsmail. Controleer ook je spammap. Ontvang je niets, gebruik dan ‘Opnieuw versturen’.';
            $action = 'resend';
        } elseif ($action === 'login') {
            $identity = mb_strtolower(trim((string)($_POST['email'] ?? '')));
            $password = (string)($_POST['password'] ?? '');
            if (!filter_var($identity, FILTER_VALIDATE_EMAIL) && !preg_match('/^[a-z0-9_.-]{2,40}$/D', $identity)) throw new RuntimeException('Vul een geldig e-mailadres of gebruikersnaam in.');
            rate_limit('login-email', $identity, 8, 15);
            $stmt = db()->prepare('SELECT id, password_hash, email_verified_at, is_active FROM users WHERE email = ? OR username = ? LIMIT 1');
            $stmt->execute([$identity, $identity]); $row = $stmt->fetch();
            if (!$row || !password_verify($password, $row['password_hash'])) throw new RuntimeException('E-mailadres of wachtwoord onjuist.');
            if (!(int)$row['is_active']) throw new RuntimeException('Dit account is uitgeschakeld.');
            if (!$row['email_verified_at']) throw new RuntimeException('Bevestig eerst je e-mailadres. Gebruik zo nodig ‘Opnieuw versturen’.');
            session_regenerate_id(true); $_SESSION['user_id'] = (int)$row['id'];
            $_SESSION['flash'] = 'Welkom terug!'; go('index.php#community');
        } elseif ($action === 'resend') {
            $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Vul een geldig e-mailadres in.');
            rate_limit('resend-email', $email, 3, 60);
            $stmt = db()->prepare('SELECT id, display_name FROM users WHERE email = ? AND email_verified_at IS NULL LIMIT 1');
            $stmt->execute([$email]); $user = $stmt->fetch();
            if ($user) {
                $token = issue_token((int)$user['id']);
                try { email_confirmation($email, $user['display_name'], $token); }
                catch (Throwable $e) { error_log('BA resend confirmation failed: ' . $e->getMessage()); }
            }
            $message = 'Als het adres een onbevestigd account heeft, wordt een nieuwe bevestigingsmail verstuurd.';
        }
    } catch (RuntimeException $e) { $error = $e->getMessage(); }
    catch (Throwable $e) { error_log('BA auth error: ' . $e->getMessage()); $error = 'Er is een fout opgetreden. Probeer het later opnieuw.'; }
}
if ($action === 'logout') go('index.php');
$title = ['register'=>'Registreren','login'=>'Inloggen','resend'=>'Bevestigingsmail opnieuw versturen'][$action];
?>
<!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=h($title)?> | Bowling Athletes 2.0</title><link rel="icon" href="bowlingathletes.ico" type="image/x-icon"><link rel="stylesheet" href="assets/auth.css"></head>
<body><main class="auth-card"><a class="brand" href="index.php">🎳 BOWLING ATHLETES <strong>2.0</strong></a><h1><?=h($title)?></h1><p>Word lid van de Nederlandstalige 10-pin bowlingcommunity. Voor het MyBB-forum gebruik je een apart forumaccount.</p>
<?php if ($error): ?><p class="alert error" role="alert"><?=h($error)?></p><?php endif; ?>
<?php if ($message): ?><p class="alert success" role="status"><?=h($message)?></p><?php endif; ?>
<form method="post" action="auth.php" autocomplete="on"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="<?=h($action)?>">
<?php if ($action === 'register'): ?><label for="display_name">Naam op het forum</label><input id="display_name" name="display_name" minlength="2" maxlength="40" required autocomplete="nickname"><?php endif; ?>
<label for="email"><?= $action === 'login' ? 'E-mailadres of gebruikersnaam' : 'E-mailadres' ?></label><input id="email" type="<?= $action === 'login' ? 'text' : 'email' ?>" name="email" maxlength="254" required autocomplete="email" value="<?=h((string)($_POST['email'] ?? ''))?>">
<?php if ($action !== 'resend'): ?><label for="password">Wachtwoord <?= $action === 'register' ? '(minimaal 12 tekens)' : '' ?></label><input id="password" type="password" name="password" minlength="<?= $action === 'register' ? '12' : '1' ?>" required autocomplete="<?= $action === 'register' ? 'new-password' : 'current-password' ?>"><?php endif; ?>
<button type="submit"><?=h($title)?></button></form>
<nav><a href="auth.php?action=login">Inloggen</a><a href="auth.php?action=register">Registreren</a><a href="auth.php?action=resend">Mail opnieuw versturen</a><a href="index.php">Terug naar de website</a></nav></main></body></html>
