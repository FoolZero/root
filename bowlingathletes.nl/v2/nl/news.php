<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
if (!$id) { http_response_code(404);exit('Nieuwsartikel niet gevonden.'); }
$s=db()->prepare("SELECT n.title,n.news_date,n.category,n.source,n.shortstory,n.longstory,n.kind,u.display_name AS author FROM news n LEFT JOIN users u ON u.id=n.author_id WHERE n.id=? AND n.kind='original' AND n.is_published=1 LIMIT 1");
$s->execute([$id]); $article=$s->fetch();
if (!$article) { http_response_code(404);exit('Nieuwsartikel niet gevonden.'); }
?><!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=h($article['title'])?> | Bowling Athletes 2.0</title><link rel="stylesheet" href="assets/portal.css"><link rel="icon" href="assets/smarticon.svg" type="image/svg+xml"></head><body><header class="top"><a href="index.php"><img src="assets/smarticon.svg" width="28" height="28" alt=""> Bowling Athletes 2.0</a><nav><a href="index.php#news">Terug naar nieuws</a><a href="index.php#community">Forum</a></nav></header><main class="container"><article class="post"><p class="muted"><?=h($article['category'])?> · <?=h(date('d-m-Y',strtotime($article['news_date'])))?> · <?=h($article['source'])?></p><h1><?=h($article['title'])?></h1><p><strong><?=h($article['shortstory'])?></strong></p><hr><p><?=nl2br(h($article['longstory']))?></p><?php if($article['author']): ?><p class="muted">Geschreven door <?=h($article['author'])?></p><?php endif; ?></article><p><a class="button" href="index.php#news">← Naar het nieuws</a></p></main></body></html>
