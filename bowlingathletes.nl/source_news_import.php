<?php
declare(strict_types=1);
/**
 * Vier vaste, gecontroleerde uitgevers. Alleen inladen na bootstrap.php en news_helpers.php
 * vanuit de CSRF-beveiligde administratoractie. Geen URL's uit POST of AI vertrouwen.
 */

function ba_source_definitions(): array {
    return [
        'pba' => ['name'=>'PBA', 'category'=>'Internationaal', 'host'=>'www.pba.com', 'aliases'=>['pba.com'], 'list'=>'https://www.pba.com/press-media-gallery/news'],
        'btm' => ['name'=>'Bowling This Month', 'category'=>'Techniek & tactiek', 'host'=>'www.bowlingthismonth.com', 'aliases'=>['bowlingthismonth.com'], 'list'=>'https://www.bowlingthismonth.com/bowling-tips/'],
        'nbf' => ['name'=>'Nederlandse Bowling Federatie', 'category'=>'Nederland', 'host'=>'nbf.bowlen.nl', 'aliases'=>[], 'list'=>'https://nbf.bowlen.nl/news'],
        'sbt' => ['name'=>'Sportbowling.nl', 'category'=>'Nederland', 'host'=>'sportbowling.nl', 'aliases'=>['www.sportbowling.nl'], 'list'=>'https://sportbowling.nl/'],
    ];
}

function ba_source_url(string $value, array $source, ?string $base = null): ?string {
    $value = trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($value === '' || str_starts_with($value, '#') || preg_match('~^(?:javascript|data|mailto):~i', $value)) return null;
    if (str_starts_with($value, '//')) $value = 'https:'.$value;
    elseif (str_starts_with($value, '/')) $value = 'https://'.$source['host'].$value;
    elseif (!preg_match('~^https://~i', $value)) {
        if ($base === null) return null;
        $basePath = (string)(parse_url($base, PHP_URL_PATH) ?: '/');
        $value = 'https://'.$source['host'].(str_ends_with($basePath, '/') ? $basePath : dirname($basePath).'/').$value;
    }
    $p = parse_url($value);
    if (!$p || strtolower((string)($p['scheme'] ?? '')) !== 'https' ||
        !in_array(strtolower((string)($p['host'] ?? '')), array_merge([$source['host']], $source['aliases']), true) ||
        isset($p['user']) || isset($p['pass']) || isset($p['port'])) return null;
    $path = (string)($p['path'] ?? '/');
    if (str_contains($path, '\\') || preg_match('~(?:^|/)(?:\.{1,2}|%2e|%2f)(?:/|$)~i', $path)) return null;
    // Verwijder trackingparameters en fragmenten, zodat dezelfde bronlink één hash krijgt.
    return 'https://'.$source['host'].($path === '' ? '/' : $path);
}

function ba_source_get(string $url, array $source, string $accept = 'text/html,application/rss+xml,application/xml,application/json'): string {
    if (ba_source_url($url, $source) !== $url) throw new RuntimeException('Niet-toegestane bron-URL.');
    if (!function_exists('curl_init')) throw new RuntimeException('PHP cURL ontbreekt.');
    $body = ''; $oversize = false;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => false, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 12,
        CURLOPT_FOLLOWLOCATION => false, CURLOPT_MAXREDIRS => 0,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_USERAGENT => 'BowlingAthletes-NewsImporter/2.0 (+https://www.bowlingathletes.nl/)',
        CURLOPT_HTTPHEADER => ['Accept: '.$accept, 'Accept-Language: nl,en;q=0.8'],
        CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$body, &$oversize): int {
            if (strlen($body) + strlen($chunk) > 1200000) { $oversize = true; return 0; }
            $body .= $chunk; return strlen($chunk);
        },
    ]);
    $ok = curl_exec($ch); $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($oversize) throw new RuntimeException('Bronantwoord groter dan 1,2 MB.');
    if (!$ok || $status !== 200) throw new RuntimeException('Bron niet bereikbaar: HTTP '.($status ?: 'netwerkfout').'.');
    return $body;
}

function ba_source_text(string $text, int $max = 900): string {
    $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return mb_substr(trim(preg_replace('/\s+/u', ' ', $text) ?? ''), 0, $max);
}

function ba_source_day(string $value): ?string {
    $value = trim($value);
    if ($value === '') return null;
    try {
        // Geen kale jaren of maanden: voor die gevallen is een precieze datum onbekend.
        if (preg_match('/\b(20\d\d-\d\d-\d\d)\b/', $value, $m)) $day = $m[1];
        elseif (preg_match('/\b(\d{1,2})\s+(januari|februari|maart|april|mei|juni|juli|augustus|september|oktober|november|december)\s+(20\d\d)\b/iu', $value, $m)) {
            $months = ['januari'=>1,'februari'=>2,'maart'=>3,'april'=>4,'mei'=>5,'juni'=>6,'juli'=>7,'augustus'=>8,'september'=>9,'oktober'=>10,'november'=>11,'december'=>12];
            $day = sprintf('%04d-%02d-%02d', (int)$m[3], $months[mb_strtolower($m[2])], (int)$m[1]);
        } elseif (preg_match('/\b(January|February|March|April|May|June|July|August|September|October|November|December)\s+(\d{1,2}),?\s+(20\d\d)\b/i', $value, $m)) {
            $dt = DateTimeImmutable::createFromFormat('!F j Y', ucfirst(strtolower($m[1])).' '.$m[2].' '.$m[3]);
            $day = $dt ? $dt->format('Y-m-d') : null;
        } elseif (preg_match('/^(?:Mon|Tue|Wed|Thu|Fri|Sat|Sun),?\s/i', $value)) {
            $day = (new DateTimeImmutable($value))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d');
        } else return null;
        $dt = $day ? DateTimeImmutable::createFromFormat('!Y-m-d', $day, new DateTimeZone('UTC')) : false;
        return $dt && $dt->format('Y-m-d') === $day && $day <= gmdate('Y-m-d') ? $day : null;
    } catch (Throwable $e) { return null; }
}

function ba_source_dom(string $html): DOMXPath {
    if (!class_exists(DOMDocument::class)) throw new RuntimeException('PHP DOM/XML ontbreekt.');
    $old = libxml_use_internal_errors(true);
    try {
        $d = new DOMDocument();
        if (!$d->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) throw new RuntimeException('Onleesbare HTML.');
    } finally { libxml_clear_errors(); libxml_use_internal_errors($old); }
    return new DOMXPath($d);
}

function ba_source_meta(DOMXPath $xp, array $keys): string {
    foreach ($xp->query('//meta[@content]') as $tag) {
        if (!($tag instanceof DOMElement)) continue;
        $name = strtolower($tag->getAttribute('name') ?: $tag->getAttribute('property'));
        if (in_array($name, $keys, true)) return $tag->getAttribute('content');
    }
    return '';
}

function ba_source_article(string $url, array $source, ?string $hintDate = null, string $hintTitle = '', string $hintExcerpt = ''): ?array {
    $xp = ba_source_dom(ba_source_get($url, $source));
    $date = ba_source_day(ba_source_meta($xp, ['article:published_time','datepublished','date','pubdate','dc.date','date.created'])) ?: $hintDate;
    if (!$date) {
        foreach ($xp->query('//time[@datetime]|//time|//*[contains(@class,"date")]') as $tag) {
            $date = ba_source_day($tag instanceof DOMElement && $tag->hasAttribute('datetime') ? $tag->getAttribute('datetime') : mb_substr($tag->textContent, 0, 130));
            if ($date) break;
        }
    }
    if (!$date) {
        // Uitgevers (o.a. WordPress) vermelden vaak de datum in JSON-LD.
        foreach ($xp->query('//script[@type="application/ld+json"]') as $node) {
            $data=json_decode($node->textContent, true);
            if (!is_array($data)) continue;
            $records=isset($data['@graph']) && is_array($data['@graph']) ? $data['@graph'] : [$data];
            foreach ($records as $record) {
                if (!is_array($record)) continue;
                $date=ba_source_day((string)($record['datePublished'] ?? ''));
                if ($date) break 2;
            }
        }
    }
    if (!$date) return null;
    $title = ba_source_text(ba_source_meta($xp, ['og:title','twitter:title']), 180);
    if (!$title) {
        $nodes = $xp->query('//h1');
        $title = $nodes->length ? ba_source_text($nodes->item(0)->textContent, 180) : ba_source_text($hintTitle, 180);
    }
    if (mb_strlen($title) < 5) return null;
    $excerpt = ba_source_text(ba_source_meta($xp, ['description','og:description','twitter:description']), 1000);
    if (mb_strlen($excerpt) < 55) $excerpt = ba_source_text($hintExcerpt, 1000);
    if (mb_strlen($excerpt) < 55) {
        foreach ($xp->query('//article//p|//main//p') as $tag) {
            $text = ba_source_text($tag->textContent, 850);
            if (mb_strlen($text) >= 55) { $excerpt = $text; break; }
        }
    }
    // Geen (paywalled of ontbrekende) inhoud gebruiken om feitelijke samenvattingen te verzinnen.
    if (mb_strlen($excerpt) < 35) return null;
    return ['title'=>$title, 'url'=>$url, 'news_date'=>$date, 'excerpt'=>$excerpt];
}

function ba_source_rss(string $xml, array $source): array {
    if (!function_exists('simplexml_load_string')) throw new RuntimeException('PHP SimpleXML ontbreekt.');
    $old = libxml_use_internal_errors(true);
    try { $root = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA); }
    finally { libxml_clear_errors(); libxml_use_internal_errors($old); }
    if ($root === false) throw new RuntimeException('Geen geldige RSS/Atom-feed.');
    $items = [];
    if ($root->getName() === 'rss') {
        foreach (($root->channel->item ?? []) as $entry) {
            $items[] = ['url'=>(string)$entry->link, 'title'=>(string)$entry->title,
                'date'=>(string)$entry->pubDate ?: (string)$entry->children('http://purl.org/dc/elements/1.1/')->date,
                'excerpt'=>(string)$entry->description];
        }
    } elseif ($root->getName() === 'feed') {
        foreach ($root->entry as $entry) {
            $url='';
            foreach ($entry->link as $link) {
                if ((string)($link->attributes()['rel'] ?? 'alternate') === 'alternate') { $url=(string)$link->attributes()['href']; break; }
            }
            $items[] = ['url'=>$url, 'title'=>(string)$entry->title,
                'date'=>(string)$entry->published ?: (string)$entry->updated,
                'excerpt'=>(string)$entry->summary ?: (string)$entry->content];
        }
    } else throw new RuntimeException('Onbekend feedformaat.');
    $out=[];
    foreach (array_slice($items, 0, 45) as $item) {
        $url=ba_source_url($item['url'], $source); $date=ba_source_day($item['date']);
        $title=ba_source_text($item['title'], 180); $excerpt=ba_source_text($item['excerpt'], 900);
        if ($url && $date && mb_strlen($title)>=5 && mb_strlen($excerpt)>=35) {
            $out[$url] = ['title'=>$title, 'url'=>$url, 'news_date'=>$date, 'excerpt'=>$excerpt];
        }
    }
    return array_values($out);
}

function ba_source_listing(string $html, string $key, array $source): array {
    $xp = ba_source_dom($html); $found = [];
    foreach ($xp->query('//a[@href]') as $node) {
        if (!($node instanceof DOMElement)) continue;
        $url = ba_source_url($node->getAttribute('href'), $source, $source['list']);
        if (!$url || isset($found[$url])) continue;
        $path = (string)parse_url($url, PHP_URL_PATH);
        // Alleen uitgeversartikelen. Geen categorieoverzichten, registratie of forumlinks.
        $match = match ($key) {
            'pba' => preg_match('~^/20\d\d/(?:january|february|march|april|may|june|july|august|september|october|november|december)/[\w-]+/?$~iD', $path),
            'btm' => preg_match('~^/bowling-tips/(?!topic/)[a-z0-9-]+/?$~iD', $path),
            'nbf' => preg_match('~^/news/nieuwsberichten/[a-z0-9-]+/?$~iD', $path),
            'sbt' => preg_match('~^/(?!informatie|inschrijven|uitslagen|historie|contact|feed|wp-)[a-z0-9-]+/?$~iD', $path),
            default => false,
        };
        if (!$match) continue;
        $title = ba_source_text($node->textContent, 180);
        if (mb_strlen($title) < 5 || preg_match('/^(lees meer|read more|continue reading)/i', $title)) {
            $title = ba_source_text($node->getAttribute('title'), 180);
        }
        if (mb_strlen($title) < 5) {
            $ancestor=$node->parentNode;
            for ($up=0;$up<3 && $ancestor instanceof DOMNode;$up++,$ancestor=$ancestor->parentNode) {
                if (!($ancestor instanceof DOMElement)) continue;
                $headers=(new DOMXPath($node->ownerDocument))->query('.//h2|.//h3|.//h4', $ancestor);
                if ($headers && $headers->length) { $title=ba_source_text($headers->item(0)->textContent,180); break; }
            }
        }
        if (mb_strlen($title) < 5) continue;
        $context = $node; $hintDate = null; $excerpt = '';
        for ($level=0; $level<4 && $context instanceof DOMNode; $level++, $context=$context->parentNode) {
            $text=ba_source_text($context->textContent, 1100);
            if (mb_strlen($text) > 45 && mb_strlen($text) < 950) $excerpt=$text;
            if (!$hintDate) {
                if (preg_match('/\b\d{1,2}\s+(?:januari|februari|maart|april|mei|juni|juli|augustus|september|oktober|november|december)\s+20\d\d\b/iu', $text, $m) ||
                    preg_match('/\b(?:January|February|March|April|May|June|July|August|September|October|November|December)\s+\d{1,2},?\s+20\d\d\b/i', $text, $m)) {
                    $hintDate=ba_source_day($m[0]);
                }
            }
        }
        $found[$url]=['url'=>$url,'title'=>$title,'date'=>$hintDate,'excerpt'=>$excerpt];
        if (count($found)>=30) break;
    }
    return array_values($found);
}

function ba_source_candidates(string $key, array $source, int $lookback): array {
    $candidate=[]; $failure=[];
    // Gepubliceerde RSS-items hebben voorrang en vereisen geen artikel-download.
    $feeds = match ($key) {
        'btm' => ['https://www.bowlingthismonth.com/feed/'],
        'sbt' => ['https://sportbowling.nl/feed/'],
        default => [],
    };
    foreach ($feeds as $feed) {
        try {
            foreach (ba_source_rss(ba_source_get($feed, $source), $source) as $item) $candidate[$item['url']]=$item;
        } catch (Throwable $e) { $failure[]='RSS: '.$e->getMessage(); }
    }
    if (count($candidate) < 8) {
        try {
            $entries=ba_source_listing(ba_source_get($source['list'], $source), $key, $source);
            foreach (array_slice($entries, 0, 8) as $entry) {
                if (isset($candidate[$entry['url']])) continue;
                // Eerder gepubliceerde links hoeven niet opnieuw te worden gedownload.
                $known=db()->prepare('SELECT id FROM news WHERE url_hash=? LIMIT 1');
                $known->execute([hash('sha256',$entry['url'])]);
                if ($known->fetchColumn()) continue;
                try {
                    $item=ba_source_article($entry['url'], $source, $entry['date'], $entry['title'], $entry['excerpt']);
                    if ($item) $candidate[$item['url']]=$item;
                } catch (Throwable $e) { $failure[]='Artikel: '.$e->getMessage(); }
            }
        } catch (Throwable $e) { $failure[]='Overzicht: '.$e->getMessage(); }
    }
    $oldest=gmdate('Y-m-d', time()-$lookback*86400);
    $candidate=array_filter($candidate, static fn($i)=>$i['news_date'] >= $oldest && $i['news_date'] <= gmdate('Y-m-d'));
    uasort($candidate, static fn($a,$b)=>strcmp($b['news_date'], $a['news_date']));
    return ['items'=>array_values($candidate), 'errors'=>$failure];
}

function ba_source_story(array $article, string $source): string {
    $excerpt=ba_source_text($article['excerpt'], 900);
    // Conservatieve, brongebonden tekst zonder verzonnen details of gekopieerd volledig artikel.
    $sentences=preg_split('/(?<=[.!?])\s+/u', $excerpt, 3);
    $lead=trim((string)($sentences[0] ?? ''));
    if (mb_strlen($lead) < 25) $lead=mb_substr($excerpt, 0, 350);
    $lead=mb_substr($lead, 0, 440);
    $end=' Lees het volledige bericht bij '.$source.'.';
    return mb_substr(rtrim($lead, ' .').'.'.$end, 0, 600);
}

function ba_source_import(int $adminId): array {
    // Sommige bronnen zijn traag; voorkom dat een import met meerdere bronnen
    // op de standaard PHP-timeout van 30 seconden al wordt afgebroken.
    if (function_exists('set_time_limit')) @set_time_limit(240);
    $config=cfg('source_news', []);
    if (!is_array($config)) $config=[];
    $max=max(1,min(16,(int)($config['max_items'] ?? 8)));
    $lookback=max(1,min(90,(int)($config['lookback_days'] ?? 30)));
    $count=['imported'=>0,'duplicates'=>0,'rejected'=>0,'sources_failed'=>0,'status'=>[]];
    $ai=cfg('news_ai', []);
    $canUseGemini=is_array($ai) && ($ai['provider'] ?? '') === 'gemini' &&
        trim((string)($ai['api_key'] ?? '')) !== '' &&
        !str_contains((string)($ai['api_key'] ?? ''), 'VUL_HIER');
    if ($canUseGemini) require_once __DIR__.'/ai_import.php';
    $count['summary_mode']=$canUseGemini ? 'Gemini waar beschikbaar, anders bronfragment' : 'bronfragment (geen Gemini-sleutel)';
    foreach (ba_source_definitions() as $key=>$source) {
        $added=0; $errors=0;
        $found=ba_source_candidates($key,$source,$lookback);
        if (!$found['items']) { $count['sources_failed']++; $count['status'][]=$source['name'].': geen recente artikelen (of bron blokkeert toegang)'; continue; }
        $pending=[];
        foreach ($found['items'] as $item) {
            $check=db()->prepare('SELECT id FROM news WHERE url_hash=? LIMIT 1');
            $check->execute([hash('sha256',$item['url'])]);
            if ($check->fetchColumn()) { $count['duplicates']++; continue; }
            $pending[]=$item;
            if (count($pending) >= $max) break;
        }
        $aiStories=[];
        if ($pending && $canUseGemini) {
            $input=[];
            foreach ($pending as $item) $input[]=['title'=>$item['title'],'source'=>$source['name'],
                'region'=>in_array($key,['nbf','sbt'],true)?'nl':'international',
                'news_date'=>$item['news_date'],'excerpt'=>ba_source_text($item['excerpt'],600)];
            try {
                foreach (ba_gemini_news($input,$ai,count($input)) as $summary) {
                    $id=(string)($summary['id'] ?? ''); $text=ba_source_text((string)($summary['shortstory'] ?? ''),600);
                    if (ctype_digit($id) && (int)$id<count($pending) && mb_strlen($text)>=40 && mb_strlen($text)<=600) {
                        $aiStories[(int)$id]=$text;
                    }
                }
            } catch (Throwable $e) { error_log('BA Gemini summaries for '.$key.': '.$e->getMessage()); }
        }
        foreach ($pending as $position=>$item) {
            if ($added >= $max) break;
            try {
                $short=$aiStories[$position] ?? ba_source_story($item, $source['name']);
                $valid=news_validate(['title'=>$item['title'],'news_date'=>$item['news_date'],
                    'category'=>$source['category'],'url'=>$item['url'],'source'=>$source['name'],
                    'shortstory'=>$short,'longstory'=>'','kind'=>'external','is_published'=>'1']);
                try { news_store($valid,$adminId); $count['imported']++; $added++; }
                catch (PDOException $e) {
                    if ($e->getCode()==='23000') { $count['duplicates']++; continue; }
                    throw $e;
                }
            } catch (RuntimeException $e) { $count['rejected']++; $errors++; error_log('BA source news: '.$e->getMessage()); }
        }
        $count['status'][]=$source['name'].': '.$added.' gepubliceerd'.($errors ? ', '.$errors.' overgeslagen' : '');
        if ($found['errors']) error_log('BA source '.$key.': '.implode('; ',array_slice($found['errors'],0,3)));
    }
    return $count;
}
