<?php
// Compatibele ingang voor oude links naar forum.php.
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'HEAD') {
    http_response_code(410);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Dit forum is vervangen door MyBB. Oude berichten kunnen niet meer worden gewijzigd.');
}
$base = rtrim((string)cfg('base_url', ''), '/');
if (!preg_match('~^https://[^/?#]+(?:/[^?#]*)?$~i', $base)) {
    http_response_code(503);
    exit('Controleer base_url in ba_config.php.');
}
header('Location: ' . $base . '/forum/', true, 302);
exit;
