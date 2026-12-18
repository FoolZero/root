<?php
declare(strict_types=1);
// Alleen in te laden na bootstrap.php en news_helpers.php, via het admin-dashboard.
// Gemini zoekt niet zelfstandig op internet: uitsluitend door uitgevers verstrekte RSS/Atom-items worden verwerkt.

function ba_feed_excerpt(string $value, int $limit = 700): string {
    $text = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    return mb_substr($text, 0, $limit);
}

function ba_feed_date(string $value): ?string {
    if (trim($value) === '') return null;
    try { return (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d'); }
    catch (Throwable $e) { return null; }
}

function ba_feed_items(array $feed, int $lookback): array {
    $url = news_url((string)($feed['url'] ?? ''));
    $source = trim((string)($feed['source'] ?? ''));
    if (mb_strlen($source) < 2 || mb_strlen($source) > 160) throw new RuntimeException('Vul voor iedere feed een uitgever (source) in.');
    if (!function_exists('simplexml_load_string')) throw new RuntimeException('De PHP-extensie SimpleXML ontbreekt.');
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 18,
        CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXREDIRS => 0,
        CURLOPT_USERAGENT => 'BowlingAthletes-NewsImporter/2.0 (+RSS)',
        CURLOPT_HTTPHEADER => ['Accept: application/rss+xml, application/atom+xml, application/xml, text/xml'],
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
    ]);
    $xmlText = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if (!is_string($xmlText) || $status !== 200 || strlen($xmlText) > 1024 * 1024) {
        throw new RuntimeException('Nieuwsfeed niet bereikbaar of te groot (HTTP '.($status ?: 'netwerk').').');
    }
    $old = libxml_use_internal_errors(true);
    try { $xml = simplexml_load_string($xmlText, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA); }
    finally { libxml_clear_errors(); libxml_use_internal_errors($old); }
    if ($xml === false) throw new RuntimeException('De bron is geen geldige RSS/Atom-XML.');
    $items = [];
    $root = strtolower($xml->getName());
    if ($root === 'rss' || $root === 'rdf' || $root === 'rdf:rdf') {
        $entries = $root === 'rss' ? ($xml->channel->item ?? []) : ($xml->children('http://purl.org/rss/1.0/')->item ?? []);
        foreach ($entries as $entry) {
            $items[] = [
                'title' => (string)$entry->title, 'url' => (string)$entry->link,
                'date' => (string)$entry->pubDate !== '' ? (string)$entry->pubDate : (string)$entry->children('http://purl.org/dc/elements/1.1/')->date,
                'excerpt' => (string)$entry->description,
            ];
        }
    } elseif ($root === 'feed') {
        foreach ($xml->entry as $entry) {
            $link = '';
            foreach ($entry->link as $node) {
                $attr = $node->attributes();
                if ((string)($attr['rel'] ?? 'alternate') === 'alternate') { $link = (string)($attr['href'] ?? ''); break; }
            }
            $items[] = [
                'title' => (string)$entry->title, 'url' => $link,
                'date' => (string)$entry->published !== '' ? (string)$entry->published : (string)$entry->updated,
                'excerpt' => (string)$entry->summary !== '' ? (string)$entry->summary : (string)$entry->content,
            ];
        }
    } else throw new RuntimeException('Onbekend feedformaat (RSS of Atom vereist).');
    $recent = [];
    $oldest = gmdate('Y-m-d', time() - $lookback * 86400);
    foreach (array_slice($items, 0, 80) as $item) {
        $date = ba_feed_date($item['date']);
        if (!$date || $date < $oldest || $date > gmdate('Y-m-d')) continue;
        try { $articleUrl = news_url($item['url']); }
        catch (RuntimeException $e) { continue; }
        $title = ba_feed_excerpt($item['title'], 180);
        $excerpt = ba_feed_excerpt($item['excerpt']);
        if (mb_strlen($title) < 5 || mb_strlen($excerpt) < 20) continue;
        $recent[] = [
            'title' => $title, 'url' => $articleUrl, 'news_date' => $date,
            'source' => $source, 'region' => (string)$feed['region'], 'excerpt' => $excerpt,
        ];
    }
    return $recent;
}

function ba_gemini_news(array $candidates, array $settings, int $maxItems): array {
    $key = trim((string)($settings['api_key'] ?? ''));
    if ($key === '' || str_contains($key, 'VUL_HIER') || str_contains($key, 'JE_API_KEY')) {
        throw new RuntimeException('Stel news_ai.api_key in ../config/ba_config.php in (Google AI Studio).');
    }
    $model = (string)($settings['model'] ?? 'gemini-2.5-flash-lite');
    if (!preg_match('/^[a-zA-Z0-9._-]{2,80}$/D', $model)) throw new RuntimeException('Ongeldige Gemini-modelnaam.');
    $input = [];
    foreach ($candidates as $id => $item) {
        $input[] = ['id' => (string)$id, 'title' => $item['title'], 'source' => $item['source'], 'region' => $item['region'], 'date' => $item['news_date'], 'excerpt' => $item['excerpt']];
    }
    $schema = [
        'type' => 'OBJECT', 'properties' => ['articles' => [
            'type' => 'ARRAY', 'items' => ['type' => 'OBJECT', 'properties' => [
                'id' => ['type' => 'STRING'], 'title' => ['type' => 'STRING'],
                'category' => ['type' => 'STRING'], 'shortstory' => ['type' => 'STRING'],
            ], 'required' => ['id','title','category','shortstory']],
        ]], 'required' => ['articles'],
    ];
    $instruction = "Je bent redacteur voor een Nederlandstalige 10-pin bowlingsite. Hieronder staan bestaande RSS/Atom-items met ID, titel, datum, uitgever en een korte bronbeschrijving. Kies maximaal {$maxItems} relevante, feitelijke nieuwsitems over sportbowling (geen reclame of andere sport). Gebruik alleen deze items en hun exacte IDs. Schrijf per item een Nederlandstalige, informatieve titel, categorie (Nederland, Internationaal, Techniek of Materiaal) en een feitelijke shortstory van 35 tot 65 woorden (maximaal 580 tekens) gebaseerd UITSLUITEND op het aangeleverde bronfragment. Laat items met onvoldoende inhoud weg. Verzin nooit feiten, uitslagen, citaten, URL's of datums. Antwoord uitsluitend met JSON volgens het schema.\n\nBronitems:\n".json_encode($input, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $request = [
        'contents' => [['role' => 'user', 'parts' => [['text' => $instruction]]]],
        'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 4096, 'responseMimeType' => 'application/json', 'responseSchema' => $schema],
    ];
    $ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($model).':generateContent');
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-goog-api-key: '.$key],
        CURLOPT_POSTFIELDS => json_encode($request, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 100,
        CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
    ]);
    $response = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if (!is_string($response) || $status < 200 || $status >= 300) {
        error_log('BA Gemini request HTTP '.($status ?: 'network').' (no response content logged)');
        throw new RuntimeException('Google Gemini is niet bereikbaar (HTTP '.($status ?: 'netwerk').'). Controleer model, sleutel, API-limiet en gratis gebruik.');
    }
    $data = json_decode($response, true);
    $candidate = $data['candidates'][0] ?? null;
    if (!is_array($candidate) || ($candidate['finishReason'] ?? '') !== 'STOP') {
        throw new RuntimeException('Gemini leverde geen volledig antwoord. Controleer het model en de uitvoerlimiet.');
    }
    $text = '';
    foreach (($candidate['content']['parts'] ?? []) as $part) if (is_string($part['text'] ?? null)) $text .= $part['text'];
    $parsed = json_decode(trim($text), true);
    if (!is_array($parsed) || !is_array($parsed['articles'] ?? null)) throw new RuntimeException('Gemini leverde geen geldig JSON-nieuwsoverzicht.');
    return $parsed['articles'];
}

function ai_search_news(int $adminId, string $region = 'all'): array {
    if (!in_array($region, ['nl', 'international', 'all'], true)) throw new RuntimeException('Ongeldige nieuwsregio.');
    if (!function_exists('curl_init')) throw new RuntimeException('PHP cURL ontbreekt voor de nieuwsimport.');
    $settings = cfg('news_ai', []);
    if (($settings['provider'] ?? 'gemini') !== 'gemini') throw new RuntimeException('news_ai.provider moet gemini zijn.');
    $max = max(1, min(8, (int)($settings['max_items'] ?? 8)));
    $lookback = max(1, min(30, (int)($settings['lookback_days'] ?? 14)));
    $key = trim((string)($settings['api_key'] ?? ''));
    if ($key === '' || str_contains($key, 'VUL_HIER') || str_contains($key, 'JE_API_KEY')) {
        throw new RuntimeException('Vul eerst een Google AI Studio API-sleutel in ba_config.php in.');
    }
    $feeds = $settings['feeds'] ?? [];
    if (!is_array($feeds)) throw new RuntimeException('news_ai.feeds moet een lijst met feeds zijn.');
    $candidates = []; $failures = 0; $configured = 0;
    foreach (array_slice($feeds, 0, 12) as $feed) {
        if (!is_array($feed)) continue;
        $type = (string)($feed['region'] ?? '');
        if (!in_array($type, ['nl','international'], true)) continue;
        if ($region !== 'all' && $type !== $region) continue;
        $configured++;
        try {
            foreach (array_slice(ba_feed_items($feed, $lookback), 0, 12) as $item) {
                $candidates[$item['url']] = $item;
                if (count($candidates) >= 32) break;
            }
        } catch (Throwable $e) { $failures++; error_log('BA RSS feed failed: '.$e->getMessage()); }
        if (count($candidates) >= 32) break;
    }
    if (!$configured) throw new RuntimeException('Geen RSS/Atom-bronnen ingesteld voor deze regio. Zie ba_config_example.php.');
    if (!$candidates) throw new RuntimeException('Geen recente artikelen gevonden in de ingestelde feeds (mislukte feeds: '.$failures.'). Controleer feed-URL’s en datums.');
    $byId = array_values($candidates);
    $output = ba_gemini_news($byId, $settings, $max);
    $counts = ['imported' => 0, 'duplicates' => 0, 'rejected' => 0, 'feed_errors' => $failures];
    $seen = [];
    foreach (array_slice($output, 0, $max) as $result) {
        try {
            if (!is_array($result)) throw new RuntimeException('Ongeldige respons.');
            $id = (string)($result['id'] ?? '');
            if (!preg_match('/^(0|[1-9][0-9]*)$/D', $id) || (int)$id >= count($byId) || isset($seen[$id])) {
                throw new RuntimeException('Gemini noemde een onbekende of dubbele ID.');
            }
            $seen[$id] = true;
            $original = $byId[(int)$id];
            $article = [
                'title' => (string)($result['title'] ?? ''), 'category' => (string)($result['category'] ?? ''),
                'shortstory' => (string)($result['shortstory'] ?? ''),
                'news_date' => $original['news_date'], 'source' => $original['source'], 'url' => $original['url'],
                'kind' => 'ai_external', 'longstory' => '', 'is_published' => '0',
            ];
            $validated = news_validate($article);
            try { news_store($validated, $adminId); $counts['imported']++; }
            catch (PDOException $e) {
                if ($e->getCode() === '23000') { $counts['duplicates']++; continue; }
                throw $e;
            }
        } catch (RuntimeException $e) { $counts['rejected']++; }
    }
    return $counts;
}
