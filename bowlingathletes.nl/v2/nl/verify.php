<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
$token = (string)($_GET['token'] ?? '');
$success = false;
if (preg_match('/^[a-f0-9]{64}$/D', $token)) {
    try {
        $db = db(); $db->beginTransaction();
        $s = $db->prepare('SELECT id, user_id FROM email_verifications WHERE token_hash = ? AND expires_at > UTC_TIMESTAMP() FOR UPDATE');
        $s->execute([hash('sha256', $token)]); $row = $s->fetch();
        if ($row) {
            $up=$db->prepare('UPDATE users SET email_verified_at = UTC_TIMESTAMP() WHERE id = ? AND email_verified_at IS NULL AND is_active = 1');
            $up->execute([(int)$row['user_id']]);
            $success=$up->rowCount() === 1;
            if ($success) $db->prepare('DELETE FROM email_verifications WHERE user_id = ?')->execute([(int)$row['user_id']]);
        } else {
            $s = $db->prepare('SELECT user_id, new_email FROM pending_email_changes WHERE token_hash=? AND expires_at>UTC_TIMESTAMP() FOR UPDATE');
            $s->execute([hash('sha256',$token)]); $change=$s->fetch();
            if ($change) {
                $up = $db->prepare('UPDATE users SET email=?, email_verified_at=UTC_TIMESTAMP() WHERE id=? AND is_active=1');
                $up->execute([$change['new_email'],$change['user_id']]);
                $success = $up->rowCount()===1;
                if ($success) $db->prepare('DELETE FROM pending_email_changes WHERE user_id=?')->execute([$change['user_id']]);
            }
        }
        $db->commit();
    } catch (Throwable $e) {
        if (isset($db) && $db->inTransaction()) $db->rollBack();
        error_log('BA verification failed: ' . $e->getMessage());
    }
}
?><!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>E-mail bevestigen | Bowling Athletes 2.0</title><link rel="icon" href="bowlingathletes.ico" type="image/x-icon"><link rel="stylesheet" href="assets/auth.css"></head><body><main class="auth-card"><a class="brand" href="index.php">🎳 BOWLING ATHLETES <strong>2.0</strong></a><h1>E-mailbevestiging</h1><?php if ($success): ?><p class="alert success">Je e-mailadres is bevestigd. Je kunt nu inloggen en deelnemen aan het forum.</p><a class="primary-link" href="auth.php?action=login">Naar inloggen</a><?php else: ?><p class="alert error">Deze bevestigingslink is ongeldig of verlopen. Vraag zo nodig een nieuwe bevestiging aan.</p><a class="primary-link" href="auth.php?action=resend">Nieuwe bevestigingsmail aanvragen</a><?php endif; ?></main></body></html>
