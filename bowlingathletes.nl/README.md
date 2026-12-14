# Bowling Athletes 2.0 — nieuws, linkbeheer en communityblog

Volledig pakket voor de bestaande Nederlandstalige PHP/MySQL-site. Bestaande functies blijven aanwezig: accountregistratie en e-mailverificatie via Cloud86, forum, rollen, gebruikersbeheer, profielen, avatars/foto's, blog, handige bowlinglinks en de Nederlandstalige landingspagina.

## Vereisten

- HTTPS; PHP 8.1+ met PDO MySQL, mbstring, cURL, OpenSSL, fileinfo en GD.
- MySQL 8.0.16+ / MariaDB met ondersteuning voor `CHECK`-constraints.
- Eigen OpenAI API-sleutel voor een model met `web_search` in de Responses API, inclusief webzoektoegang en API-budget. **Een ChatGPT/Copilot-abonnement is geen API-sleutel**.
- Alleen `v2/nl` is de documentroot. De configuratie, SQL en profielfoto-opslag moeten buiten de webroot liggen.

## Update van een bestaande installatie

1. **Maak eerst een backup** van de bestaande MySQL-database en alle websitebestanden.
2. Als je de vorige versie met `migration_2.sql` al hebt, voer **`migration_3.sql` en daarna `migration_4.sql`** eenmaal uit op diezelfde database. Dit voegt de tabel `news` toe zonder bestaande berichten te wissen. Gebruik `schema.sql` **alleen op een compleet nieuwe, lege database**: die bevat alle tabellen, inclusief `news` en `site_links`. Als je de vroegste basisversie gebruikt, voer eerst `migration_2.sql`, daarna `migration_3.sql` en tenslotte `migration_4.sql` uit. Voer `migration_2.sql` niet opnieuw uit als de rollen en blogtabel er al zijn.
3. Vervang de PHP-, CSS-, JS- en pictogrambestanden onder `v2/nl` door die uit dit pakket. Behoud eigen serverconfiguratie, bestaande opslag en gegevens.
4. De configuratie blijft exact **`__DIR__ . '/../../../config/ba_config.php'`**, gezien vanuit `v2/nl/bootstrap.php` (bijvoorbeeld `/home/hosting/config/ba_config.php`, naast `/home/hosting/bowling-athletes-2.0/`). Zet API-sleutels nooit onder de publieke webmap.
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

## Update 4 — Linkbeheer, site-iconen en blogbeheer (14 december 2026)

Deze versie bevat alle bestanden van de vorige uitgave plus:

- `migration_4.sql` maakt de tabel `site_links` en importeert de **11 bestaande** links (inclusief Nederlandse Bowling Federatie, Sportbowling.nl en Bowling Shop Europe). De migratie gebruikt `CREATE TABLE IF NOT EXISTS` en deduplicatie op een URL-hash; bestaande eigen links blijven bewaard. Bij een volledig nieuwe installatie bevat `schema.sql` deze tabel en voorbeeldlinks al.
- Het **beheerscherm voor administrators** (`admin.php#linkbeheer`) laat links toevoegen, wijzigen, sorteren, verbergen, opnieuw activeren en verwijderen. Alleen actieve links verschijnen op de homepage, rechtstreeks uit MySQL.
- Externe links en externe nieuwsartikelen proberen het **sitepictogram** via `https://domein/favicon.ico` te laden. Ontbreekt het pictogram of ondersteunt het domein dat pad niet, dan verschijnt het lokale bowlinglogo. Er worden geen externe scripts ingeladen. De HTTP Content Security Policy staat voor deze afbeeldingen HTTPS toe. Voor zelfgeschreven nieuws blijft het lokale pictogram zichtbaar.
- Het eigen browserpictogram staat als **`v2/nl/bowlingathletes.ico`** (16, 32, 48, 64, 128, 256 pixels); ook de Apple Touch-pictogrammen blijven beschikbaar.
- Bij blogberichten verschijnen de **avatar** en **profielfoto** van de auteur als die zijn ingesteld. Hiervoor kan `image.php` afbeeldingen van actieve, geverifieerde blogauteurs lezen zonder inloggen. Profielen zonder blog blijven uitsluitend via de eigen ingelogde sessie beschikbaar. De blogfoto's komen uit het bestaande profielbeheer, niet uit een aparte blog-upload.
- Blogberichten hebben **Bewerken** en **Verwijderen**. Administrators kunnen elk bericht beheren; moderators uitsluitend hun **eigen** berichten. Verwijderen vraagt bevestiging en gebruikt POST + CSRF; berichten verdwijnen definitief. De datum/auteur blijven bij bewerken behouden.

### Installatie op een bestaande versie

1. Maak een back-up van database, webbestanden en `v2/storage/profile`.
2. Voer na `migration_3.sql` **`migration_4.sql` eenmaal** uit. `schema.sql` is alleen voor een nieuwe installatie, niet opnieuw importeren voor updates.
3. Vervang `v2/nl` met de bestanden van dit ZIP-pakket. Sla bestaande uploads en je configuratie niet over. `v2/storage/profile` blijft behouden.
4. De configuratielocatie blijft **`../../../config/ba_config.php`** vanuit `v2/nl/bootstrap.php`. Cloud86 SMTP en OpenAI-sleutel blijven onveranderd.
5. Controleer onder het administratoraccount: linkbeheer, een nieuwe link, wijzigen, sorteren, verbergen en verwijderen; de site-iconen bij links/extern nieuws; avatar en foto bij bestaande blogberichten; en bewerken/verwijderen als administrator en moderator. Controleer ook de browserfavicon.

**Let op:** Pictogrammen worden alleen gebruikt als de externe website ze openbaar aanbiedt op `/favicon.ico`. Sites met alleen een afwijkend `<link rel="icon">`-pad tonen het lokale pictogram. De externe afbeeldingen kunnen browseraanvragen naar die sites veroorzaken. Live tests op Cloud86 (PHP/MySQL, rechten en externe sites) blijven noodzakelijk.
