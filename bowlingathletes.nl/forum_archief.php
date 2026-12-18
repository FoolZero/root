<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
$topicId = filter_input(INPUT_GET, 'topic', FILTER_VALIDATE_INT) ?: 0;
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?: 1;
$page = max(1, min($page, 10000));
$topics = []; $topic = null; $replies = []; $hasNext = false; $repliesNext = false;
try {
    if ($topicId) {
        $s = db()->prepare('SELECT t.id,t.category,t.title,t.body,t.created_at,u.display_name AS author FROM forum_topics t JOIN users u ON u.id=t.user_id WHERE t.id=?');
        $s->execute([$topicId]); $topic = $s->fetch() ?: null;
        if ($topic) {
            $replyOffset = ($page - 1) * 25;
            $s = db()->prepare('SELECT r.body,r.created_at,u.display_name AS author FROM forum_replies r JOIN users u ON u.id=r.user_id WHERE r.topic_id=? ORDER BY r.created_at,r.id LIMIT 26 OFFSET ' . $replyOffset);
            $s->execute([$topicId]); $replies = $s->fetchAll(); $repliesNext = count($replies) > 25;
            $replies = array_slice($replies, 0, 25);
        } else http_response_code(404);
    } else {
        $offset = ($page - 1) * 25;
        $s = db()->prepare('SELECT t.id,t.category,t.title,t.created_at,u.display_name AS author FROM forum_topics t JOIN users u ON u.id=t.user_id ORDER BY t.created_at DESC,t.id DESC LIMIT 26 OFFSET ' . $offset);
        $s->execute(); $topics = $s->fetchAll(); $hasNext = count($topics) > 25;
        $topics = array_slice($topics, 0, 25);
    }
} catch (Throwable $e) {
    error_log('BA legacy archive: ' . $e->getMessage());
    http_response_code(503); $error = 'Het archief is tijdelijk niet beschikbaar.';
}
$mybbUrl = rtrim((string)cfg('base_url', ''), '/') . '/forum/';
?>
<!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Forumarchief | Bowling Athletes 2.0</title><link rel="icon" href="bowlingathletes.ico"><link rel="stylesheet" href="assets/portal.css"></head><body><header class="top"><a href="index.php">🎳 Bowling Athletes 2.0</a><nav><a href="<?=h($mybbUrl)?>">Nieuw MyBB-forum</a><a href="forum_archief.php">Forumarchief</a></nav></header><main class="container"><h1>Forumarchief (alleen lezen)</h1><p>De eerdere discussies blijven beschikbaar. Nieuwe onderwerpen en reacties plaats je in <a href="<?=h($mybbUrl)?>">MyBB</a>.</p>
<?php if (!empty($error)): ?><p class="alert error"><?=h($error)?></p>
<?php elseif ($topicId): ?>
<?php if (!$topic): ?><p>Onderwerp niet gevonden.</p><?php else: ?><a href="forum_archief.php">← Alle onderwerpen</a><article class="panel"><p class="muted"><?=h($topic['category'])?> · <?=h($topic['created_at'])?> · <?=h($topic['author'])?></p><h2><?=h($topic['title'])?></h2><p><?=nl2br(h($topic['body']))?></p></article><h2>Reacties</h2><?php foreach ($replies as $reply): ?><article class="panel"><p class="muted"><?=h($reply['author'])?> · <?=h($reply['created_at'])?></p><p><?=nl2br(h($reply['body']))?></p></article><?php endforeach; ?><?php if (!$replies && $page === 1): ?><p>Nog geen reacties.</p><?php endif; ?><nav><?php if ($page > 1): ?><a class="button" href="forum_archief.php?topic=<?=$topicId?>&amp;page=<?=$page-1?>">← Vorige reacties</a><?php endif; ?><?php if ($repliesNext): ?><a class="button" href="forum_archief.php?topic=<?=$topicId?>&amp;page=<?=$page+1?>">Volgende reacties →</a><?php endif; ?></nav><?php endif; ?>
<?php else: ?>
<?php foreach ($topics as $t): ?><article class="panel"><p class="muted"><?=h($t['category'])?> · <?=h($t['author'])?> · <?=h($t['created_at'])?></p><h2><a href="forum_archief.php?topic=<?=(int)$t['id']?>"><?=h($t['title'])?></a></h2></article><?php endforeach; ?>
<?php if (!$topics): ?><p>Geen onderwerpen gevonden.</p><?php endif; ?>
<nav><?php if ($page > 1): ?><a class="button" href="forum_archief.php?page=<?=$page-1?>">← Vorige</a><?php endif; ?><?php if ($hasNext): ?><a class="button" href="forum_archief.php?page=<?=$page+1?>">Volgende →</a><?php endif; ?></nav>
<?php endif; ?></main></body></html>
