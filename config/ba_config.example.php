<?php
// Kopieer dit naar config/ba_config.php (NIET naar de openbare webmap).
// Gebruik je ECHTE Cloud86 SMTP-host, poort en accountgegevens uit het controlepaneel.
return [
    'base_url' => 'https://www.jouw-domein.nl', // Publieke HTTPS-URL; zonder afsluitende slash.
    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'ba_database',
        'user' => 'ba_db_user',
        'password' => 'VUL_HIER_EEN_STERK_DB_WACHTWOORD_IN',
    ],
    'smtp' => [
        'host' => 'VUL_JE_CLOUD86_SMTP_HOST_IN',
        'port' => 587,             // 587 voor STARTTLS; 465 voor impliciete TLS.
        'encryption' => 'tls',    // 'tls' (STARTTLS) of 'ssl' (poort 465).
        'username' => 'no-reply@jouw-domein.nl',
        'password' => 'VUL_HIER_JE_CLOUD86_MAILWACHTWOORD_IN',
        'from_email' => 'no-reply@jouw-domein.nl',
        'from_name' => 'Bowling Athletes 2.0',
    ],
];
