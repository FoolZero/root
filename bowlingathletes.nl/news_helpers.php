<?php
declare(strict_types=1);
// Wordt ingeladen NA bootstrap.php, nooit als openbaar eindpunt.
function news_url(string $url): string {
    $url = trim($url);
    if (strlen($url) > 2048 || !filter_var($url, FILTER_VALIDATE_URL)) throw new RuntimeException('Vul een geldige externe HTTPS-bronlink in.');
    $p = parse_url($url);
    if (!$p || strtolower((string)($p['scheme'] ?? '')) !== 'https' || empty($p['host']) || isset($p['user']) || isset($p['pass']) || isset($p['port'])) {
        throw new RuntimeException('Alleen publieke HTTPS-bronlinks zonder poort of inloggegevens zijn toegestaan.');
    }
    $host = strtolower($p['host']);
    if ($host === 'localhost' || !str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP) || str_ends_with($host, '.local')) {
        throw new RuntimeException('Gebruik een publiek brondomein.');
    }
    return $url;
}
function news_validate(array $input): array {
    $title = trim((string)($input['title'] ?? ''));
    $date = trim((string)($input['news_date'] ?? ''));
    $category = trim((string)($input['category'] ?? ''));
    $short = trim((string)($input['shortstory'] ?? ''));
    $long = trim((string)($input['longstory'] ?? ''));
    $source = trim((string)($input['source'] ?? ''));
    $url = trim((string)($input['url'] ?? ''));
    $kind = (string)($input['kind'] ?? 'original');
    if (!in_array($kind, ['original','external','ai_external'], true)) throw new RuntimeException('Onjuist artikeltype.');
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
    if (!$d || $d->format('Y-m-d') !== $date || $date > gmdate('Y-m-d')) throw new RuntimeException('Gebruik een geldige publicatiedatum, niet in de toekomst.');
    if (mb_strlen($title) < 5 || mb_strlen($title) > 180 || mb_strlen($category) < 2 || mb_strlen($category) > 60 || mb_strlen($short) < 20 || mb_strlen($short) > 600 || mb_strlen($source) < 2 || mb_strlen($source) > 160) {
        throw new RuntimeException('Controleer titel (5–180), categorie (2–60), bron (2–160) en shortstory (20–600 tekens).');
    }
    if ($kind === 'original') {
        if ($url !== '' || mb_strlen($long) < 40 || mb_strlen($long) > 50000) throw new RuntimeException('Een eigen artikel heeft geen externe URL en vereist een longstory van 40–50.000 tekens.');
        $url = null; $hash = null;
    } else {
        if ($long !== '') throw new RuntimeException('Externe artikelen hebben geen longstory.');
        $url = news_url($url); $hash = hash('sha256', $url); $long = null;
    }
    return ['title'=>$title,'news_date'=>$date,'category'=>$category,'url'=>$url,'url_hash'=>$hash,'source'=>$source,'shortstory'=>$short,'longstory'=>$long,'kind'=>$kind,'is_published'=>isset($input['is_published']) && (string)$input['is_published']==='1'?1:0];
}
function news_store(array $n, ?int $author, ?int $id = null): int {
    $params = [$author,$n['title'],$n['news_date'],$n['category'],$n['url'],$n['url_hash'],$n['source'],$n['shortstory'],$n['longstory'],$n['kind'],$n['is_published']];
    if ($id === null) {
        $s = db()->prepare('INSERT INTO news (author_id,title,news_date,category,url,url_hash,source,shortstory,longstory,kind,is_published) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        $s->execute($params); return (int)db()->lastInsertId();
    }
    // Bij het wijzigen blijft de oorspronkelijke auteur behouden.
    $params = array_slice($params,1); $params[] = $id;
    $s=db()->prepare('UPDATE news SET title=?,news_date=?,category=?,url=?,url_hash=?,source=?,shortstory=?,longstory=?,kind=?,is_published=? WHERE id=?');
    $s->execute($params); return $id;
}
