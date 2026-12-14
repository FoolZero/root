<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function respond(array $data, int $status = 200): never { http_response_code($status); echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit; }
try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $topicId = filter_input(INPUT_GET, 'topic_id', FILTER_VALIDATE_INT);
        if ($topicId) {
            $s = db()->prepare('SELECT t.id, t.category, t.title, t.body, t.created_at, u.display_name AS author FROM forum_topics t JOIN users u ON u.id=t.user_id WHERE t.id=?');
            $s->execute([$topicId]); $topic = $s->fetch();
            if (!$topic) respond(['error'=>'Onderwerp niet gevonden.'], 404);
            $s = db()->prepare('SELECT r.id, r.body, r.created_at, u.display_name AS author FROM forum_replies r JOIN users u ON u.id=r.user_id WHERE r.topic_id=? ORDER BY r.created_at ASC, r.id ASC LIMIT 500');
            $s->execute([$topicId]); respond(['topic'=>$topic,'replies'=>$s->fetchAll()]);
        }
        $s = db()->query('SELECT t.id,t.category,t.title,t.created_at,u.display_name AS author,COUNT(r.id) AS reply_count FROM forum_topics t JOIN users u ON u.id=t.user_id LEFT JOIN forum_replies r ON r.topic_id=t.id GROUP BY t.id,t.category,t.title,t.created_at,u.display_name ORDER BY t.created_at DESC, t.id DESC LIMIT 100');
        respond(['topics'=>$s->fetchAll()]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(['error'=>'Methode niet toegestaan.'], 405);
    check_csrf(); $user = require_account();
    rate_limit('forum-' . $user['id'], (string)$user['id'], 30, 15);
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'topic') {
        $title = trim((string)($_POST['title'] ?? '')); $body = trim((string)($_POST['body'] ?? '')); $category = (string)($_POST['category'] ?? '');
        if (mb_strlen($title) < 5 || mb_strlen($title) > 100 || mb_strlen($body) < 5 || mb_strlen($body) > 1500 || !in_array($category, ['Techniek','Baancondities','Materiaal','Algemeen'], true)) throw new RuntimeException('Controleer de titel (5–100 tekens), categorie en tekst (5–1500 tekens).');
        $s = db()->prepare('INSERT INTO forum_topics (user_id, category, title, body) VALUES (?, ?, ?, ?)');
        $s->execute([$user['id'], $category, $title, $body]); respond(['ok'=>true,'topic_id'=>(int)db()->lastInsertId()], 201);
    }
    if ($action === 'reply') {
        $topicId = filter_var($_POST['topic_id'] ?? '', FILTER_VALIDATE_INT);
        $body = trim((string)($_POST['body'] ?? ''));
        if (!$topicId || mb_strlen($body) < 2 || mb_strlen($body) > 1000) throw new RuntimeException('Vul een antwoord van 2–1000 tekens in.');
        $s = db()->prepare('INSERT INTO forum_replies (topic_id,user_id,body) VALUES (?, ?, ?)');
        try { $s->execute([$topicId, $user['id'], $body]); }
        catch (PDOException $e) { if ($e->getCode()==='23000') respond(['error'=>'Onderwerp bestaat niet.'], 404); throw $e; }
        respond(['ok'=>true], 201);
    }
    respond(['error'=>'Onbekende actie.'], 400);
} catch (RuntimeException $e) { respond(['error'=>$e->getMessage()], http_response_code() >= 400 ? http_response_code() : 400); }
catch (Throwable $e) { error_log('BA forum error: ' . $e->getMessage()); respond(['error'=>'Er is een fout opgetreden. Probeer het later opnieuw.'], 500); }
