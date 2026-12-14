<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
$error = ''; 
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        check_csrf(); $u=require_moderator();
        rate_limit('create-blog', (string)$u['id'], 10, 60);
        $title=trim((string)($_POST['title'] ?? ''));
        $body=trim((string)($_POST['body'] ?? ''));
        if (mb_strlen($title)<5 || mb_strlen($title)>140 || mb_strlen($body)<20 || mb_strlen($body)>20000) throw new RuntimeException('Titel 5–140 tekens; blogtekst 20–20.000 tekens.');
        $s=db()->prepare('INSERT INTO blog_posts (author_id, title, body) VALUES (?,?,?)');
        $s->execute([$u['id'],$title,$body]);
        $_SESSION['flash']='Blogbericht gepubliceerd.';
        go('index.php#blog');
    } catch (RuntimeException $e) { $error=$e->getMessage(); }
    catch (Throwable $e) { error_log('BA blog: '.$e->getMessage());$error='Publiceren mislukt. Probeer het later opnieuw.'; }
}
try { $u=account(); } catch (Throwable $e) { $u=null; }
if (!$u || !can_moderate($u)) { http_response_code(403);exit('Alleen administrators en moderators kunnen een blogbericht plaatsen.'); }
?><!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Blog publiceren | Bowling Athletes 2.0</title><link rel="icon" type="image/svg+xml" href="assets/smarticon.svg"><link rel="stylesheet" href="assets/portal.css"></head><body><header class="top"><a href="index.php">🎳 Bowling Athletes 2.0</a><nav><?php if($u['role']==='administrator'): ?><a href="admin.php">Beheerscherm</a><?php endif; ?><a href="index.php#blog">Blog</a><a href="profile.php">Mijn profiel</a><a href="users.php">Gebruikersbeheer</a></nav></header><main class="container"><div class="panel"><h1>Nieuw blogbericht</h1><p>Alleen administrators en moderators kunnen berichten publiceren. Berichten worden als tekst getoond.</p><?php if($error): ?><p class="alert error" role="alert"><?=h($error)?></p><?php endif; ?><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><label>Titel<input name="title" maxlength="140" minlength="5" required value="<?=h($_POST['title'] ?? '')?>"></label><label>Bericht<textarea name="body" minlength="20" maxlength="20000" required rows="15"><?=h($_POST['body'] ?? '')?></textarea></label><button type="submit">Blog publiceren</button></form></div></main></body></html>
