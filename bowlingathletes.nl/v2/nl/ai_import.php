<?php
declare(strict_types=1);
// Server-side OpenAI webzoekactie. Deze module is niet rechtstreeks voor bezoekers toegankelijk.
function ai_search_news(int $adminId): array {
    $ai = cfg('news_ai', []);
    $key = (string)($ai['api_key'] ?? '');
    if ($key === '' || str_contains($key, 'VUL_HIER')) throw new RuntimeException('Stel eerst news_ai.api_key in ba_config.php in.');
    if (!function_exists('curl_init')) throw new RuntimeException('PHP cURL is vereist voor de AI-nieuwsimport.');
    $model = (string)($ai['model'] ?? 'gpt-4.1-mini');
    if (!preg_match('/^[a-zA-Z0-9._-]{2,80}$/D', $model)) throw new RuntimeException('Ongeldige AI-modelnaam in de configuratie.');
    $schema = [
      'type'=>'object','additionalProperties'=>false,'required'=>['articles'],
      'properties'=>['articles'=>['type'=>'array','items'=>[
        'type'=>'object','additionalProperties'=>false,
        'required'=>['title','news_date','category','source','url','shortstory'],
        'properties'=>[
          'title'=>['type'=>'string'],'news_date'=>['type'=>'string'],
          'category'=>['type'=>'string'],'source'=>['type'=>'string'],
          'url'=>['type'=>'string'],'shortstory'=>['type'=>'string']
        ]
      ]]]
    ];
    $request = [
      'model'=>$model,
      'tools'=>[['type'=>'web_search']],
      'tool_choice'=>'required',
      'include'=>['web_search_call.action.sources'],
      'text'=>['format'=>['type'=>'json_schema','name'=>'bowling_news','strict'=>true,'schema'=>$schema]],
      'input'=>"Zoek op het openbare internet naar recente, controleerbare berichten over 10-pin bowling, zoals PBA, PWBA, NBF, EBF, IBF en bowlingmateriaal. Zoek op actuele publicatiedatum, vandaag is ".gmdate('Y-m-d')." (UTC). Geef maximaal 8 verschillende artikelen van de afgelopen 14 dagen, of minder als er onvoldoende gevonden zijn. Gebruik UITSLUITEND echte originele HTTPS-publicatie-URL's die je webzoekfunctie heeft gevonden (geen zoekpagina's, verzonnen links, homepages of aggregators). Vermeld de naam van de originele uitgever als source. Geef een Nederlandstalige feitelijke samenvatting van 40–90 woorden (shortstory), een beschrijvende Nederlandstalige titel, categorie en de originele publicatiedatum in YYYY-MM-DD. Nooit een longstory. Is de datum of bron onzeker, neem het artikel niet op. Retourneer alleen een JSON-object met articles."
    ];
    $ch = curl_init('https://api.openai.com/v1/responses');
    curl_setopt_array($ch, [CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$key,'Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode($request,JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>100,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_FOLLOWLOCATION=>false]);
    $response = curl_exec($ch); $status = curl_getinfo($ch,CURLINFO_RESPONSE_CODE); $error = curl_error($ch); curl_close($ch);
    if (!is_string($response) || $status < 200 || $status >= 300) {
        error_log('BA AI request failed: status='.$status.' curl='.$error.' body='.substr((string)$response,0,400));
        throw new RuntimeException('AI-nieuws ophalen mislukt (HTTP '.($status ?: 'netwerk').'). Controleer API-toegang en webzoekfunctionaliteit.');
    }
    $data = json_decode($response,true);
    if (!is_array($data) || ($data['status'] ?? '') !== 'completed') throw new RuntimeException('AI-nieuwsimport gaf geen volledig antwoord.');
    $cited = []; $text = '';
    foreach (($data['output'] ?? []) as $item) {
        if (($item['type'] ?? '') === 'web_search_call') {
            foreach (($item['action']['sources'] ?? []) as $source) {
                if (is_string($source['url'] ?? null)) $cited[$source['url']] = true;
            }
        }
        if (($item['type'] ?? '') === 'message' && ($item['role'] ?? '') === 'assistant') {
            foreach (($item['content'] ?? []) as $c) {
                if (($c['type'] ?? '') === 'output_text') $text .= (string)($c['text'] ?? '');
                foreach (($c['annotations'] ?? []) as $a) {
                    if (($a['type'] ?? '') === 'url_citation' && is_string($a['url'] ?? null)) $cited[$a['url']] = true;
                }
            }
        }
    }
    $parsed = json_decode(trim($text),true);
    if (!is_array($parsed) || !isset($parsed['articles']) || !is_array($parsed['articles'])) throw new RuntimeException('AI leverde geen geldig nieuwsoverzicht aan.');
    if (!$cited) throw new RuntimeException('AI leverde geen controleerbare webbronnen aan: er is niets opgeslagen.');
    $counts=['imported'=>0,'duplicates'=>0,'rejected'=>0];
    foreach (array_slice($parsed['articles'],0,8) as $article) {
        if (!is_array($article)) { $counts['rejected']++; continue; }
        try {
            $url = trim((string)($article['url'] ?? ''));
            // Import uitsluitend links die daadwerkelijk als webzoekbron zijn geretourneerd.
            if (!isset($cited[$url])) throw new RuntimeException('Link ontbreekt in webbronnen.');
            $date = (string)($article['news_date'] ?? '');
            $oldest = gmdate('Y-m-d',time()-14*86400);
            if ($date < $oldest || $date > gmdate('Y-m-d')) throw new RuntimeException('Publicatie buiten nieuwsperiode.');
            $article['kind']='ai_external'; $article['longstory']=''; $article['is_published']='0';
            $n=news_validate($article);
            if (str_contains(strtolower((string)parse_url($n['url'], PHP_URL_HOST)), 'news.google.')) throw new RuntimeException('Geen originele nieuwsbron.');
            try { news_store($n,$adminId); $counts['imported']++; }
            catch (PDOException $e) {
                if ($e->getCode()==='23000') { $counts['duplicates']++; continue; }
                throw $e;
            }
        } catch (RuntimeException $e) { $counts['rejected']++; }
    }
    return $counts;
}
