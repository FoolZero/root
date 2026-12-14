<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
try { $admin = require_moderator(); }
catch (Throwable $e) { http_response_code(403); exit('Geen toegang tot gebruikersbeheer.'); }
$error = ''; $message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        check_csrf();
        rate_limit('manage-users', (string)$admin['id'], 50, 15);
        $id = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
        $action = (string)($_POST['action'] ?? '');
        if (!$id) throw new RuntimeException('Selecteer een geldige gebruiker.');
        $db = db(); $db->beginTransaction();
        $s=$db->prepare('SELECT id, username, display_name, role, is_active FROM users WHERE id=? FOR UPDATE');
        $s->execute([$id]); $target=$s->fetch();
        if (!$target) throw new RuntimeException('Gebruiker niet gevonden.');
        if ($action === 'toggle') {
            if ((int)$id === (int)$admin['id']) throw new RuntimeException('Je kunt je eigen account niet uitschakelen.');
            if ($target['role']==='administrator') throw new RuntimeException('Een administrator mag niet via gebruikersbeheer worden uitgeschakeld.');
            if ($admin['role']==='moderator' && $target['role']!=='user') throw new RuntimeException('Een moderator kan alleen gewone gebruikers beheren.');
            $new=(int)$target['is_active']===1?0:1;
            $db->prepare('UPDATE users SET is_active=? WHERE id=?')->execute([$new,$id]);
            $message=$new?'Account ingeschakeld.':'Account uitgeschakeld; actieve sessies worden bij de volgende aanvraag geweigerd.';
        } elseif ($action === 'role') {
            if ($admin['role']!=='administrator') throw new RuntimeException('Alleen administrators mogen rollen wijzigen.');
            if ((int)$id === (int)$admin['id']) throw new RuntimeException('Je kunt je eigen rol niet wijzigen.');
            if ($target['role']==='administrator') throw new RuntimeException('Administratoraccounts worden niet via deze pagina gewijzigd.');
            $role=(string)($_POST['role'] ?? '');
            if (!in_array($role,['moderator','user'],true)) throw new RuntimeException('Ongeldige rol.');
            $db->prepare('UPDATE users SET role=? WHERE id=?')->execute([$role,$id]);
            $message='Rol gewijzigd naar '.$role.'.';
        } else throw new RuntimeException('Onbekende actie.');
        $db->commit();
    } catch (Throwable $e) {
        if (isset($db) && $db->inTransaction()) $db->rollBack();
        if ($e instanceof RuntimeException) $error=$e->getMessage();
        else { error_log('BA users: '.$e->getMessage()); $error='De wijziging is mislukt.'; }
    }
}
$users=db()->query('SELECT id, username, display_name, email, role, is_active, email_verified_at, created_at FROM users ORDER BY id ASC LIMIT 1000')->fetchAll();
?><!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Gebruikersbeheer | Bowling Athletes 2.0</title><link rel="icon" type="image/svg+xml" href="assets/smarticon.svg"><link rel="stylesheet" href="assets/portal.css"></head><body><header class="top"><a href="index.php">🎳 Bowling Athletes 2.0</a><nav><?php if($admin['role']==='administrator'): ?><a href="admin.php">Beheerscherm</a><?php endif; ?><a href="index.php#blog">Blog</a><a href="profile.php">Mijn profiel</a><a href="users.php" aria-current="page">Gebruikersbeheer</a></nav></header><main class="container"><h1>Gebruikersbeheer</h1><p>Administrators en moderators kunnen gebruikers in- en uitschakelen. Alleen administrators kunnen leden moderator maken. Moderatorrechten gelden uitsluitend voor gewone gebruikers.</p>
<?php if($error): ?><p class="alert error" role="alert"><?=h($error)?></p><?php endif; ?><?php if($message): ?><p class="alert good" role="status"><?=h($message)?></p><?php endif; ?>
<div style="overflow-x:auto"><table><thead><tr><th>Gebruiker</th><th>E-mail</th><th>Rol</th><th>Status</th><th>Acties</th></tr></thead><tbody>
<?php foreach($users as $u): ?><tr><td><?=h($u['display_name'])?><?php if($u['username']): ?><br><small><?=h($u['username'])?></small><?php endif; ?></td><td><?=h($u['email'])?></td><td><?=h($u['role'])?></td><td><?= $u['is_active'] ? 'Actief' : 'Uitgeschakeld' ?><?php if(!$u['email_verified_at']): ?> · niet bevestigd<?php endif; ?></td><td>
<?php if ((int)$u['id']!==(int)$admin['id'] && $u['role']!=='administrator' && ($admin['role']==='administrator'||$u['role']==='user')): ?>
<form class="inline" method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="user_id" value="<?=h($u['id'])?>"><input type="hidden" name="action" value="toggle"><button><?= $u['is_active'] ? 'Uitschakelen' : 'Inschakelen' ?></button></form>
<?php endif; ?>
<?php if ($admin['role']==='administrator' && $u['role']!=='administrator'): ?>
<form class="inline" method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="user_id" value="<?=h($u['id'])?>"><input type="hidden" name="action" value="role"><select name="role" aria-label="Rol van <?=h($u['display_name'])?>"><option value="user" <?= $u['role']==='user'?'selected':'' ?>>user</option><option value="moderator" <?= $u['role']==='moderator'?'selected':'' ?>>moderator</option></select><button>Rol opslaan</button></form>
<?php endif; ?>
</td></tr><?php endforeach; ?></tbody></table></div></main></body></html>
