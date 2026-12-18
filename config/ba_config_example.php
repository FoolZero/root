<?php
// Voorbeeldconfiguratie voor Bowling Athletes 2.0 — GEEN echte sleutels opslaan in de website.
// Vanaf v2/nl/bootstrap.php wordt ../../../config/ba_config.php ingelezen.
// Met de pakketstructuur moet dit bestand dus BUITEN de projectmap / webroot staan:
// /home/account/config/ba_config.php (naast /home/account/bowling-athletes-2.0/).
// KOPIEER het voorbeeld naar deze plek, vul alle eigen instellingen in.
return [
    // Nieuwe publieke URL: alleen domeinroot; de fysieke map v2/nl is de documentroot.
    'base_url' => 'https://www.bowlingathletes.nl',
    // MyBB gebruikt https://www.bowlingathletes.nl/forum/ (afgeleid van base_url).
    // MyBB heeft een afzonderlijke installer, database/tabelprefix en eigen login.
    // MyBB-configuratie en Cloud86 SMTP voor het forum stel je in via MyBB ACP.
    // Directe PBA-import zonder AI. Maximaal 12 items, maximaal 90 dagen terug.
    'pba_max_items' => 8,
    'pba_lookback_days' => 30,
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'ba_database',
        'user' => 'ba_db_user',
        'password' => 'VUL_HIER_EEN_STERK_DB_WACHTWOORD_IN',
    ],

    // Google AI Studio: https://aistudio.google.com/apikey
    // De site verstuurt uitsluitend geselecteerde RSS/Atom-titels en korte fragmenten
    // naar Gemini; geen automatische zoek-grounding of betaalde zoektool.
    'news_ai' => [
        'provider' => 'gemini',
        'api_key' => 'VUL_HIER_JE_API_KEY_IN',
        // Voorbeeld: kies IN AI STUDIO een model met (op jouw account) free-tier API-toegang.
        // Modelaanbod en gratis quotum kunnen wijzigen; pas de modelnaam zo nodig aan.
        'model' => 'gemini-2.5-flash-lite',
        'max_items' => 8,        // 1 t/m 8 nieuwe items per import; als concept.
        'lookback_days' => 14, // 1 t/m 30 dagen terug.

        // RSS/Atom-feeds van ECHTE uitgevers; alleen HTTPS.
        // Feed-URL's zijn hieronder ILLUSTRATIEF en NIET live geverifieerd.
        // Controleer zelf dat de URL bereikbaar is en RSS/Atom XML teruggeeft.
        // Laat 'feeds' leeg totdat je gecontroleerde feed-URL's hebt ingevuld.
        'feeds' => [
            // ['region' => 'nl', 'source' => 'Nederlandse bowlinguitgever',
            //  'url' => 'https://jouw-nederlandse-uitgever.nl/nieuws/feed/'],
            // ['region' => 'international', 'source' => 'Internationale bowlinguitgever',
            //  'url' => 'https://jouw-internationale-uitgever.example/news/feed/'],
        ],
    ],
    'smtp' => [
        'host' => 'VUL_JE_CLOUD86_SMTP_HOST_IN',
        'port' => 587,             // 587 = STARTTLS; 465 = SSL/TLS.
        'encryption' => 'tls',    // tls of ssl.
        'username' => 'no-reply@bowlingathletes.nl',
        'password' => 'VUL_HIER_JE_CLOUD86_MAILWACHTWOORD_IN',
        'from_email' => 'no-reply@bowlingathletes.nl',
        'from_name' => 'Bowling Athletes 2.0',
    ],
];
