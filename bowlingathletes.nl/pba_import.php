<?php
declare(strict_types=1);
// Alleen inladen vanuit admin.php na bootstrap.php en news_helpers.php.
// PBA is de bron van URL, datum en titel. Geen AI-sleutel of herpublicatie van artikelen nodig.

function pba_request(string $url): string {
    $parts = parse_url($url);
    if (!$parts || strtolower((string)($parts['scheme'] ?? '')) !== 'https'
        || strtolower((string)($parts['host'] ?? '')) !== 'www.pba.com'
        || isset($parts['port']) || isset($parts['user']) || isset($parts['pass'])
        || !function_exists('curl_init')) {
        throw new RuntimeException('Ongeldige PBA-bron of PHP cURL ontbreekt.');
    }
    $body = '';
    $tooLarge = false;
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => false,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT => 'BowlingAthletes-NewsImporter/2.0 (site: bowlingathletes.nl; public-news-preview)',
        CURLOPT_HTTPHEADER => ['Accept: text/html', 'Accept-Language: en-US,en;q=0.8'],
        CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, &$tooLarge): int {
            if (strlen($body) + strlen($chunk) > 1500000) { $tooLarge = true; return 0; }
            $body .= $chunk;
            return strlen($chunk);
        },
    ]);
    $ok = curl_exec($curl);
    $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    curl_close($curl);
    if ($tooLarge) throw new RuntimeException('PBA-pagina is te groot om te verwerken.');
    if (!$ok || $status !== 200) {
        throw new RuntimeException('PBA reageerde met HTTP '.($status ?: 'netwerkfout').'. De website kan tijdelijk imports blokkeren; probeer later opnieuw.');
    }
    if (!str_contains(strtolower($body), '<html')) throw new RuntimeException('PBA leverde geen HTML-nieuwspagina.');
    return $body;
}

function pba_dom(string $html): DOMXPath {
    if (!class_exists(DOMDocument::class)) throw new RuntimeException('PHP-extensie DOM/XML ontbreekt.');
    $previous = libxml_use_internal_errors(true);
    try {
        $doc = new DOMDocument();
        if (!$doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new RuntimeException('PBA-HTML kan niet worden gelezen.');
        }
    } finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
    return new DOMXPath($doc);
}

function pba_text(string $value, int $limit): string {
    $text = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    return mb_substr($text, 0, $limit);
}

function pba_article_url(string $href): ?string {
    $href = html_entity_decode(trim($href), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if (str_starts_with($href, '/')) $href = 'https://www.pba.com'.$href;
    $parsed = parse_url($href);
    if (!$parsed || strtolower((string)($parsed['scheme'] ?? '')) !== 'https'
        || !in_array(strtolower((string)($parsed['host'] ?? '')), ['pba.com', 'www.pba.com'], true)
        || isset($parsed['port']) || isset($parsed['user']) || isset($parsed['pass'])) return null;
    $path = (string)($parsed['path'] ?? '');
    if (!preg_match('~^/20[0-9]{2}/(?:january|february|march|april|may|june|july|august|september|october|november|december)/[a-z0-9-]+/?$~iD', $path)) return null;
    return 'https://www.pba.com'.rtrim(strtolower($path), '/');
}

function pba_parse_date(string $raw): ?string {
    $raw = trim($raw);
    if ($raw === '') return null;
    try {
        if (preg_match('/\b(20\d{2}-\d{2}-\d{2})\b/', $raw, $m)) $date = $m[1];
        elseif (preg_match('/\b(January|February|March|April|May|June|July|August|September|October|November|December)\s+(\d{1,2}),?\s+(20\d{2})\b/i', $raw, $m)) {
            $dt = DateTimeImmutable::createFromFormat('!F j Y', ucfirst(strtolower($m[1])).' '.$m[2].' '.$m[3], new DateTimeZone('UTC'));
            $date = $dt ? $dt->format('Y-m-d') : null;
        } else return null;
        if (!$date) return null;
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
        return ($dt && $dt->format('Y-m-d') === $date && $date <= gmdate('Y-m-d')) ? $date : null;
    } catch (Throwable $e) { return null; }
}

function pba_article_date(DOMXPath $xp, ?string $listingDate): ?string {
    $meta = $xp->query('//meta[@content]');
    foreach ($meta as $node) {
        if (!($node instanceof DOMElement)) continue;
        $key = strtolower($node->getAttribute('property').' '.$node->getAttribute('name'));
        if (str_contains($key, 'published') || preg_match('/\bdate\b/', $key)) {
            $date = pba_parse_date($node->getAttribute('content'));
            if ($date) return $date;
        }
    }
    foreach ($xp->query('//time[@datetime]') as $node) {
        if ($node instanceof DOMElement && ($date = pba_parse_date($node->getAttribute('datetime')))) return $date;
    }
    foreach ($xp->query('//time|//*[contains(@class, "date")]') as $node) {
        if ($date = pba_parse_date(mb_substr($node->textContent, 0, 150))) return $date;
    }
    // Sommige nieuwssites plaatsen de datum alleen als zichtbare tekst op de overzichtspagina.
    return $listingDate;
}

function pba_list_articles(string $html, int $lookback): array {
    $xp = pba_dom($html);
    $entries = [];
    $oldest = gmdate('Y-m-d', time() - $lookback * 86400);
    foreach ($xp->query('//a[@href]') as $node) {
        if (!($node instanceof DOMElement)) continue;
        $url = pba_article_url($node->getAttribute('href'));
        if (!$url || isset($entries[$url])) continue;
        $title = pba_text($node->textContent, 180);
        if (mb_strlen($title) < 5) continue;
        $context = $node;
        $date = null;
        for ($i = 0; $i < 4 && $context instanceof DOMNode; $i++, $context = $context->parentNode) {
            // Gebruik geen volledige pagina-tekst: dat kan de datum van een ander artikel bevatten.
            $snippet = mb_substr($context->textContent, 0, 750);
            if (preg_match('/\b(?:January|February|March|April|May|June|July|August|September|October|November|December)\s+\d{1,2},?\s+20\d{2}\b/i', $snippet, $match)) {
                $date = pba_parse_date($match[0]);
                if ($date) break;
            }
        }
        if ($date && $date < $oldest) continue;
        $entries[$url] = ['title' => $title, 'url' => $url, 'date' => $date];
        if (count($entries) >= 60) break;
    }
    $sorted = array_values($entries);
    usort($sorted, static fn(array $a, array $b): int => strcmp($b['date'] ?? '', $a['date'] ?? ''));
    return $sorted;
}

function pba_fetch_article(array $entry, int $lookback): ?array {
    $html = pba_request($entry['url']);
    $xp = pba_dom($html);
    $date = pba_article_date($xp, $entry['date']);
    $oldest = gmdate('Y-m-d', time() - $lookback * 86400);
    if (!$date || $date < $oldest) return null;
    $headline = $xp->query('//h1');
    $title = $headline->length ? pba_text($headline->item(0)->textContent, 180) : $entry['title'];
    if (mb_strlen($title) < 5 || mb_strlen($title) > 180) $title = $entry['title'];
    if (mb_strlen($title) < 5) return null;
    // Uitsluitend een neutrale, eigen teaser. Geen auteursrechtelijk artikel overnemen.
    $short = 'De Professional Bowlers Association (PBA) publiceerde een nieuw bericht met de titel: “'.mb_substr($title, 0, 140).'”. Lees het originele artikel op pba.com voor alle details en achtergrond.';
    return news_validate([
        'title' => $title, 'news_date' => $date, 'category' => 'Internationaal',
        'url' => $entry['url'], 'source' => 'PBA', 'shortstory' => mb_substr($short, 0, 600),
        'longstory' => '', 'kind' => 'external', 'is_published' => '1',
    ]);
}

function pba_import_news(int $adminId): array {
    $max = max(1, min(12, (int)cfg('pba_max_items', 8)));
    $lookback = max(1, min(90, (int)cfg('pba_lookback_days', 30)));
    $entries = pba_list_articles(pba_request('https://www.pba.com/press-media-gallery/news'), $lookback);
    if (!$entries) throw new RuntimeException('Op de PBA-nieuwspagina zijn geen herkenbare artikelverwijzingen gevonden. Mogelijk is de pagina-indeling gewijzigd.');
    $result = ['imported' => 0, 'duplicates' => 0, 'rejected' => 0, 'fetch_errors' => 0];
    foreach ($entries as $entry) {
        if ($result['imported'] >= $max) break;
        $exists = db()->prepare('SELECT id FROM news WHERE url_hash=? LIMIT 1');
        $exists->execute([hash('sha256', $entry['url'])]);
        if ($exists->fetchColumn()) { $result['duplicates']++; continue; }
        try {
            $article = pba_fetch_article($entry, $lookback);
            if (!$article) { $result['rejected']++; continue; }
            try { news_store($article, $adminId); $result['imported']++; }
            catch (PDOException $e) {
                if ($e->getCode() === '23000') { $result['duplicates']++; continue; }
                throw $e;
            }
        } catch (RuntimeException $e) { $result['rejected']++; error_log('BA PBA item: '.$e->getMessage()); }
        catch (PDOException $e) { throw $e; }
        catch (Throwable $e) { $result['fetch_errors']++; error_log('BA PBA item: '.$e->getMessage()); }
    }
    return $result;
}
