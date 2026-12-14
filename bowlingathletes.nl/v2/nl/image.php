<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
$type=(string)($_GET['type']??'');
if (!in_array($type,['avatar','photo'],true)) { http_response_code(400);exit; }
$column=$type.'_file';
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
if ($id) {
    $s=db()->prepare("SELECT u.{$column} AS filename FROM users u WHERE u.id=? AND u.is_active=1 AND u.email_verified_at IS NOT NULL AND EXISTS (SELECT 1 FROM blog_posts b WHERE b.author_id=u.id) LIMIT 1");
    $s->execute([$id]); $file=$s->fetchColumn();
    header('Cache-Control: public, max-age=3600');
} else {
    header('Cache-Control: private, no-store');
    try { $u=require_account(); } catch (Throwable $e) { http_response_code(401); exit; }
    $file=$u[$column];
}
if (!$file || !preg_match('/^[a-f0-9]{40}\.png$/D',(string)$file)) { http_response_code(404);exit; }
$path=dirname(__DIR__).'/storage/profile/'.$file;
if (!is_file($path)) { http_response_code(404);exit; }
header('Content-Type: image/png');
header('Content-Disposition: inline; filename="profile.png"');
header('Content-Length: '.filesize($path));
readfile($path);
