<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require __DIR__ . '/mailer.php';
try { $user = require_account(); }
catch (Throwable $e) { go('auth.php?action=login'); }
$error = ''; $message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        check_csrf();
        rate_limit('profile-change', (string)$user['id'], 30, 15);
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'details') {
            $name = trim((string)($_POST['display_name'] ?? ''));
            $bio = trim((string)($_POST['bio'] ?? ''));
            if (mb_strlen($name) < 2 || mb_strlen($name) > 40 || mb_strlen($bio) > 500) throw new RuntimeException('Naam: 2–40 tekens; beschrijving: maximaal 500 tekens.');
            db()->prepare('UPDATE users SET display_name=?, bio=? WHERE id=?')->execute([$name,$bio,$user['id']]);
            $message='Je profiel is bijgewerkt.';
        } elseif ($action === 'password') {
            $old = (string)($_POST['current_password'] ?? '');
            $new = (string)($_POST['new_password'] ?? '');
            if (strlen($new)<12 || strlen($new)>1024) throw new RuntimeException('Gebruik een wachtwoord van minimaal 12 tekens.');
            $s=db()->prepare('SELECT password_hash FROM users WHERE id=?'); $s->execute([$user['id']]);
            if (!password_verify($old, (string)$s->fetchColumn())) throw new RuntimeException('Je huidige wachtwoord is onjuist.');
            db()->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($new,PASSWORD_DEFAULT),$user['id']]);
            session_regenerate_id(true); $message='Je wachtwoord is gewijzigd.';
        } elseif ($action === 'email') {
            $email = mb_strtolower(trim((string)($_POST['new_email'] ?? '')));
            $password = (string)($_POST['current_password'] ?? '');
            if (!filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($email)>254 || $email === $user['email']) throw new RuntimeException('Vul een nieuw geldig e-mailadres in.');
            $s=db()->prepare('SELECT password_hash FROM users WHERE id=?'); $s->execute([$user['id']]);
            if (!password_verify($password,(string)$s->fetchColumn())) throw new RuntimeException('Je huidige wachtwoord is onjuist.');
            $token=bin2hex(random_bytes(32));
            $db=db();
            $db->prepare('DELETE FROM pending_email_changes WHERE user_id=?')->execute([$user['id']]);
            $db->prepare('INSERT INTO pending_email_changes (user_id,new_email,token_hash,expires_at) VALUES (?,?,?,DATE_ADD(UTC_TIMESTAMP(),INTERVAL 24 HOUR))')->execute([$user['id'],$email,hash('sha256',$token)]);
            try {
                email_confirmation($email, $user['display_name'], $token);
            } catch (Throwable $e) {
                $db->prepare('DELETE FROM pending_email_changes WHERE user_id=?')->execute([$user['id']]);
                throw $e;
            }
            $message='Een bevestigingsmail is verstuurd naar je nieuwe adres. Je bestaande e-mailadres blijft actief tot bevestiging.';
        } elseif (in_array($action, ['avatar','photo'],true)) {
            $file=$_FILES['image'] ?? null;
            if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name'] ?? ''))) throw new RuntimeException('Kies een geldig afbeeldingsbestand.');
            if ($file['size'] > 3*1024*1024 || $file['size'] <= 0) throw new RuntimeException('De afbeelding mag maximaal 3 MB zijn.');
            $tmp=$file['tmp_name'];
            $info=@getimagesize($tmp);
            $mime=(new finfo(FILEINFO_MIME_TYPE))->file($tmp);
            $types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
            if (!$info || !isset($types[$mime]) || $info['mime'] !== $mime || $info[0]<1 || $info[1]<1 || $info[0]>4000 || $info[1]>4000) throw new RuntimeException('Alleen geldige JPG-, PNG- of WebP-afbeeldingen (max. 4000 × 4000) zijn toegestaan.');
            // Opnieuw coderen met GD verwijdert eventueel ingesloten actieve inhoud en EXIF.
            if (!extension_loaded('gd')) throw new RuntimeException('Voor afbeeldingen moet de PHP GD-extensie geïnstalleerd zijn.');
            $source=match($mime){'image/jpeg'=>@imagecreatefromjpeg($tmp),'image/png'=>@imagecreatefrompng($tmp),'image/webp'=>@imagecreatefromwebp($tmp)};
            if (!$source) throw new RuntimeException('De afbeelding kon niet worden verwerkt.');
            $maxDim=$action==='avatar'?500:1400;
            $scale=min(1,$maxDim/max($info[0],$info[1]));
            $w=max(1,(int)round($info[0]*$scale));$h=max(1,(int)round($info[1]*$scale));
            $dest=imagecreatetruecolor($w,$h);
            imagealphablending($dest,false);imagesavealpha($dest,true);
            imagecopyresampled($dest,$source,0,0,0,0,$w,$h,$info[0],$info[1]);imagedestroy($source);
            $dir=dirname(__DIR__).'/storage/profile';
            if (!is_dir($dir) && !mkdir($dir,0700,true)) throw new RuntimeException('Uploadmap is niet beschikbaar.');
            $filename=bin2hex(random_bytes(20)).'.png';$target=$dir.'/'.$filename;
            if (!imagepng($dest,$target,7)) { imagedestroy($dest);throw new RuntimeException('Opslaan mislukt.'); }
            imagedestroy($dest);chmod($target,0600);
            $column=$action==='avatar'?'avatar_file':'photo_file';
            try { db()->prepare("UPDATE users SET {$column}=? WHERE id=?")->execute([$filename,$user['id']]); }
            catch (Throwable $e) { @unlink($target); throw $e; }
            $old=$user[$column] ?? null;
            if ($old && preg_match('/^[a-f0-9]{40}\.png$/D',$old)) @unlink($dir.'/'.$old);
            $message=$action==='avatar'?'Je avatar is gewijzigd.':'Je profielfoto is gewijzigd.';
        } else { throw new RuntimeException('Onbekende bewerking.'); }
        $user=account();
    } catch (RuntimeException $e) { $error=$e->getMessage(); }
    catch (PDOException $e) {
        if ($e->getCode()==='23000') $error='Dit e-mailadres is al geregistreerd.';
        else { error_log('BA profile DB: '.$e->getMessage());$error='Opslaan mislukt. Probeer het later opnieuw.'; }
    } catch (Throwable $e) { error_log('BA profile: '.$e->getMessage());$error='Opslaan mislukt. Probeer het later opnieuw.'; }
}
?><!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Mijn profiel | Bowling Athletes 2.0</title><link rel="icon" type="image/svg+xml" href="assets/smarticon.svg"><link rel="stylesheet" href="assets/portal.css"></head>
<body><header class="top"><a href="index.php">🎳 Bowling Athletes 2.0</a><nav><a href="index.php#blog">Blog</a><a href="index.php#community">Forum</a><a href="profile.php" aria-current="page">Mijn profiel</a><?php if($user['role']==='administrator'): ?><a href="admin.php">Beheerscherm</a><?php endif; ?><?php if(can_moderate($user)): ?><a href="users.php">Gebruikersbeheer</a><?php endif; ?></nav></header><main class="container"><h1>Mijn profiel</h1><p>Ingelogd als <strong><?=h($user['username'] ?: $user['display_name'])?></strong> · Rol: <?=h($user['role'])?> · <?=h($user['email'])?></p>
<?php if($error): ?><p class="alert error" role="alert"><?=h($error)?></p><?php endif; ?><?php if($message): ?><p class="alert good" role="status"><?=h($message)?></p><?php endif; ?>
<div class="columns"><section class="panel"><h2>Gegevens wijzigen</h2><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="details"><label>Weergavenaam<input name="display_name" required minlength="2" maxlength="40" value="<?=h($user['display_name'])?>"></label><label>Over mij<textarea name="bio" maxlength="500" rows="5"><?=h($user['bio'])?></textarea></label><button>Profiel opslaan</button></form></section>
<section class="panel"><h2>Avatar</h2><?php if($user['avatar_file']): ?><img class="avatar" alt="Je avatar" src="image.php?type=avatar"><?php endif; ?><p>Een kleine vierkante afbeelding voor je profiel.</p><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="avatar"><label>Nieuwe avatar<input type="file" name="image" accept="image/jpeg,image/png,image/webp" required></label><button>Avatar uploaden</button></form></section>
<section class="panel"><h2>Profielfoto</h2><?php if($user['photo_file']): ?><img class="profile-photo" alt="Je profielfoto" src="image.php?type=photo"><?php endif; ?><p>Een aparte grotere foto voor je profiel.</p><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="photo"><label>Nieuwe foto<input type="file" name="image" accept="image/jpeg,image/png,image/webp" required></label><button>Foto uploaden</button></form></section>
<section class="panel"><h2>Wachtwoord wijzigen</h2><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="password"><label>Huidig wachtwoord<input type="password" name="current_password" required autocomplete="current-password"></label><label>Nieuw wachtwoord (minimaal 12 tekens)<input type="password" name="new_password" minlength="12" required autocomplete="new-password"></label><button>Wachtwoord wijzigen</button></form><hr><h2>E-mailadres wijzigen</h2><p>Na wijziging moet je het nieuwe adres via Cloud86 bevestigen voordat je opnieuw kunt inloggen.</p><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="email"><label>Nieuw e-mailadres<input type="email" name="new_email" maxlength="254" required></label><label>Huidig wachtwoord<input type="password" name="current_password" required></label><button>E-mailadres wijzigen</button></form></section></div></main></body></html>
