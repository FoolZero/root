<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
try { $u=require_moderator(); } catch (Throwable $e) { http_response_code(403); exit('Alleen administrators en moderators hebben toegang tot blogbeheer.'); }
$error=''; $edit=null;
function blog_owned_post(int $id,array $user): array {
    $s=db()->prepare('SELECT id,author_id,title,body FROM blog_posts WHERE id=?'); $s->execute([$id]);
    $post=$s->fetch();
    if (!$post) throw new RuntimeException('Blogbericht niet gevonden.');
    if ($user['role']!=='administrator' && (int)$post['author_id']!==(int)$user['id']) {
        http_response_code(403); throw new RuntimeException('Je kunt uitsluitend je eigen berichten wijzigen of verwijderen.');
    }
    return $post;
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    try {
        check_csrf();rate_limit('manage-blog',(string)$u['id'],40,15);
        $action=(string)($_POST['action'] ?? 'save');
        if ($action==='delete') {
            $id=filter_var($_POST['post_id'] ?? null,FILTER_VALIDATE_INT);
            if (!$id) throw new RuntimeException('Ongeldig blogbericht.');
            blog_owned_post($id,$u);
            db()->prepare('DELETE FROM blog_posts WHERE id=?')->execute([$id]);
            $_SESSION['flash']='Blogbericht verwijderd.'; go('index.php#blog');
        }
        if ($action!=='save') throw new RuntimeException('Onbekende handeling.');
        $id=filter_var($_POST['post_id'] ?? null,FILTER_VALIDATE_INT);
        if ($id) blog_owned_post($id,$u);
        $title=trim((string)($_POST['title'] ?? ''));
        $body=trim((string)($_POST['body'] ?? ''));
        if (mb_strlen($title)<5 || mb_strlen($title)>140 || mb_strlen($body)<20 || mb_strlen($body)>20000) throw new RuntimeException('Titel 5–140 tekens; blogtekst 20–20.000 tekens.');
        if ($id) db()->prepare('UPDATE blog_posts SET title=?,body=? WHERE id=?')->execute([$title,$body,$id]);
        else db()->prepare('INSERT INTO blog_posts (author_id,title,body) VALUES (?,?,?)')->execute([$u['id'],$title,$body]);
        $_SESSION['flash']=$id?'Blogbericht aangepast.':'Blogbericht gepubliceerd.';
        go('index.php#blog');
    } catch (RuntimeException $e) { $error=$e->getMessage(); }
    catch (Throwable $e) { error_log('BA blog: '.$e->getMessage()); $error='Opslaan mislukt. Probeer het later opnieuw.'; }
}
try {
    $editId=filter_input(INPUT_GET,'edit',FILTER_VALIDATE_INT);
    if ($editId) $edit=blog_owned_post($editId,$u);
} catch (RuntimeException $e) { $error=$e->getMessage(); }
$title=$edit?'Blogbericht aanpassen':'Nieuw blogbericht';
?><!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=h($title)?> | Bowling Athletes 2.0</title><link rel="icon" type="image/x-icon" href="bowlingathletes.ico"><link rel="stylesheet" href="assets/portal.css"></head><body><header class="top"><a href="index.php">🎳 Bowling Athletes 2.0</a><nav><?php if($u['role']==='administrator'): ?><a href="admin.php">Beheerscherm</a><?php endif; ?><a href="index.php#blog">Blog</a><a href="profile.php">Mijn profiel</a><a href="users.php">Gebruikersbeheer</a></nav></header><main class="container"><div class="panel"><h1><?=h($title)?></h1><p>Administrators mogen alle berichten aanpassen en verwijderen. Moderators mogen hun eigen berichten beheren.</p>
<?php if($error): ?><p class="alert error" role="alert"><?=h($error)?></p><?php endif; ?>
<form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="save"><input type="hidden" name="post_id" value="<?=h($edit['id'] ?? '')?>"><label>Titel<input name="title" maxlength="140" minlength="5" required value="<?=h($_POST['title'] ?? $edit['title'] ?? '')?>"></label><label>Bericht<textarea name="body" minlength="20" maxlength="20000" required rows="15"><?=h($_POST['body'] ?? $edit['body'] ?? '')?></textarea></label><button type="submit"><?= $edit?'Wijzigingen opslaan':'Blog publiceren' ?></button><a class="button" href="index.php#blog">Annuleren</a></form>
<?php if($edit): ?><form method="post" onsubmit="return confirm('Dit blogbericht definitief verwijderen?');"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="post_id" value="<?=(int)$edit['id']?>"><button type="submit">Bericht verwijderen</button></form><?php endif; ?>
</div></main></body></html>
