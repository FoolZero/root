<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
header('Cache-Control: private, no-store');
try { $u=require_account(); } catch (Throwable $e) { http_response_code(401); exit; }
$type=(string)($_GET['type']??'');
if (!in_array($type,['avatar','photo'],true)) { http_response_code(400);exit; }
$file=$u[$type.'_file'];
if (!$file || !preg_match('/^[a-f0-9]{40}\.png$/D',(string)$file)) { http_response_code(404);exit; }
$path=dirname(__DIR__).'/storage/profile/'.$file;
if (!is_file($path)) { http_response_code(404);exit; }
header('Content-Type: image/png');
header('Content-Disposition: inline; filename="profile.png"');
header('Content-Length: '.filesize($path));
readfile($path);
