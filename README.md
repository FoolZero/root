# Bowling Athletes 2.0 — smarticon, beheerscherm en nieuwsdatabank

Volledig pakket voor de bestaande Nederlandstalige PHP/MySQL-site. Bestaande functies blijven aanwezig: accountregistratie en e-mailverificatie via Cloud86, forum, rollen, gebruikersbeheer, profielen, avatars/foto's, blog, handige bowlinglinks en de Nederlandstalige landingspagina.

## Vereisten

- HTTPS; PHP 8.1+ met PDO MySQL, mbstring, cURL, OpenSSL, fileinfo en GD.
- MySQL 8.0.16+ / MariaDB met ondersteuning voor `CHECK`-constraints.
- Eigen OpenAI API-sleutel voor een model met `web_search` in de Responses API, inclusief webzoektoegang en API-budget. **Een ChatGPT/Copilot-abonnement is geen API-sleutel**.
- Alleen `website/public` is de documentroot. De configuratie, SQL en profielfoto-opslag moeten buiten de webroot liggen.

## Update van een bestaande installatie

1. **Maak eerst een backup** van de bestaande MySQL-database en alle websitebestanden.
2. Als je de vorige versie met `migration_2.sql` al hebt, voer **alleen `migration_3.sql`** eenmaal uit op diezelfde database. Dit voegt de tabel `news` toe zonder bestaande berichten te wissen. Gebruik `schema.sql` **alleen op een compleet nieuwe, lege database**: die bevat alle tabellen, inclusief `news`. Als je de vroegste basisversie gebruikt, voer eerst `migration_2.sql` en daarna `migration_3.sql` uit. Voer `migration_2.sql` niet opnieuw uit als de rollen en blogtabel er al zijn.
3. Vervang de PHP-, CSS-, JS- en pictogrambestanden onder `website/public` door die uit dit pakket. Behoud eigen serverconfiguratie, bestaande opslag en gegevens.
4. De configuratie blijft exact **`__DIR__ . '/../../../config/ba_config.php'`**, gezien vanuit `website/public/bootstrap.php` (bijvoorbeeld `/home/hosting/config/ba_config.php`, naast `/home/hosting/bowling-athletes-2.0/`). Zet API-sleutels nooit onder de publieke webmap.
5. Voeg in je bestaande configuratie de `news_ai`-instellingen toe (zie voorbeeld hieronder). De rest van je werkende database- en Cloud86 SMTP-instellingen blijven ongewijzigd.
6. Optioneel: voer `seed_news.sql` eenmaal uit **na** de migratie om de drie oude statische nieuwskaarten als historische berichten toe te voegen. Dit zijn geen nieuw opgezochte of opnieuw geverifieerde feiten; controleer desgewenst de bronvermeldingen.
7. Log in met je bestaande account `admin` (rol `administrator`) en klik **Beheerscherm**. Een nieuw adminaccount aanmaken is niet nodig als je het al hebt. Voor een nieuwe installatie is er `setup_admin.php`, uitsluitend via CLI buiten de webroot.

Voorbeeld van het extra configuratieveld in `ba_config.php`:

```php
'news_ai' => [
    'api_key' => 'JE_EIGEN_OPENAI_API_SLEUTEL',
    'model' => 'gpt-4.1-mini',
],
```

Controleer of het geconfigureerde model de Responses API met de ingebouwde `web_search`-tool ondersteunt. Als je hosting de API niet mag bereiken, of je account geen webzoektoegang heeft, toont het beheerscherm een fout en wordt er geen nieuw AI-nieuws opgeslagen. De webzoekactie wordt pas uitgevoerd wanneer de administrator op de knop klikt: er draait geen cronjob of achtergrondsynchronisatie.

## Nieuwe functies

- **Smarticon**: `assets/smarticon.svg`, plus PNG-versies 32, 180 (Apple touch) en 512 pixels. Favicon gekoppeld aan de pagina's.
- **Admin-dashboard** (`admin.php`): alleen administrator heeft toegang. Toont nieuwsstatistieken en aantal gebruikers, biedt links naar gebruikersbeheer en blog, een nieuwsformulier en een AI-knop.
- **Nieuwsdatabank** (`news`): `news_date`, `category`, `url`, `source`, `shortstory`, `longstory`, plus titel, auteur, artikeltype, publicatiestatus en tijdstempels. De homepage toont de nieuwste 12 gepubliceerde artikelen uit MySQL.
- **Externe link**: vereist HTTPS-URL en bronvermelding; `longstory` blijft `NULL`, ook in de database. **Eigen artikel**: vereist `longstory`, géén externe URL. Het volledige eigen artikel verschijnt op `news.php?id=...`.
- **AI-import**: een expliciete knop start via OpenAI Responses API een webzoekactie. Het resultaat bevat maximaal 8 recente artikelen (laatste 14 dagen, met originele bron-URL en bronvermelding). Alleen bronlinks die in de webzoekresultaten/citaties zijn geretourneerd worden ingevoerd. Ongeldige items worden geweigerd en dubbele URLs overgeslagen via een unieke URL-hash. De AI maakt **onuitgegeven concepten**: controleer tekst, datum en bron en publiceer handmatig via `admin.php`. Dit voorkomt onbedoeld publiceren van mogelijk onjuiste AI-inhoud. Een gevonden bron-URL is geen garantie dat de samenvatting juist is.
- **Zelfgeschreven nieuws**: maak een artikel met een shortstory en longstory, los van de bestaande blogfunctionaliteit. Je kunt berichten opslaan als concept of direct publiceren.

## Testen op hosting

Test de volgende scenario's op een stagingomgeving: (1) bestaande accounts, Cloud86-verificatie en forum; (2) toegang `admin.php` geweigerd voor `user`, `moderator` en uitgeschakelde gebruiker; (3) eigen artikel met longstory en zonder URL; (4) extern artikel mét URL, zonder longstory; (5) bewerken, offline halen en opnieuw publiceren; (6) AI-import met geldige API-sleutel, webzoektoegang en voldoende tegoed; (7) deduplicatie bij tweede import; (8) bronlinks op de homepage, inhoud van `news.php`, de favicon en mobiel ontwerp.

**Status van dit pakket:** code en schema zijn gegenereerd. Live server-tests met PHP, MySQL, Cloud86 en OpenAI zijn niet uitgevoerd; voer die vóór productie uit. Een AI-import haalt pas daadwerkelijk nieuws op wanneer de API-toegang geconfigureerd is en de beheerder de knop gebruikt. Er zijn geen live resultaten vooraf geïmporteerd.
