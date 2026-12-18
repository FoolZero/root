# Bowling Athletes 2.0 — MyBB-forum (nieuwe integratie)
> **Nieuwe versie:** De fysieke installatie blijft onder `v2/nl/forum/`, maar Cloud86 publiceert `v2/nl/` als documentroot: de publieke MyBB-URL wordt **`https://www.bowlingathletes.nl/forum/`**. Bij een bestaande MyBB-installatie verander je in het MyBB ACP de Board URL naar `/forum`, het MyBB-cookiepad naar `/forum/` en test je de logins. Voor alle root-migratiestappen zie `ROOT_MIGRATIE_EN_PBA.md`.


## Wat deze versie doet

De website verwijst vanuit de navigatie, het forumblok en het beheerscherm naar **MyBB op `/forum/`**. Oudere links naar `/forum.php` worden bij GET/HEAD naar MyBB omgeleid; het oude JSON-forum is niet langer beschrijfbaar. **Eerdere onderwerpen/reacties blijven ongewijzigd in `forum_topics` en `forum_replies` en zijn te lezen via `/forum_archief.php`**. Ze zijn niet automatisch naar MyBB gemigreerd. Nieuws, Gemini, links, blogs, Cloud86-verificatie en profielen blijven in de eigen website aanwezig.

Deze ZIP bevat **geen originele MyBB-softwarebestanden**, omdat de officiële download niet in de bouwomgeving opgehaald kon worden. Wel inbegrepen: een gecontroleerd installatiescript met de officiële downloadlink en SHA-512-verificatie, website-integratie en optionele huisstijl. **Het MyBB-forum werkt pas na het installeren van de officiële distributie, database-inrichting en accountconfiguratie op Cloud86.**

## Installatie op Cloud86 (staging eerst)

1. **Back-up** alle bestanden en de bestaande MySQL-database. Vervang alleen de websitecode, behoud `../../../config/ba_config.php` (relatief aan `v2/nl/bootstrap.php`) en `v2/storage/profile`. Laat het huidige `schema.sql` en `migration_2/3/4.sql` ongemoeid: voor de MyBB-koppeling is geen BA-migratie nodig.
2. Controleer dat de bestaande configuratie `base_url => 'https://www.bowlingathletes.nl'` bevat. De website-links wijzen naar `${base_url}/forum/`. De Apache-documentroot moet naar de fysieke map v2/nl wijzen. Gebruik uitsluitend de actieve `v2/nl/.htaccess` voor oude URL-redirects; eerdere forwarders naar `/v2/nl/` uitschakelen.
3. Controleer PHP-extensies `mysqli` of MySQL-driver, `mbstring`, `gd`, `SimpleXML`; controleer de huidige MyBB-vereisten. Zorg voor HTTPS en actuele PHP-versie op Cloud86. De bestaande site gebruikt PHP 8.1+ en PDO.
4. Download de officiële MyBB-distributie [MyBB 1.8.41](https://mybb.com/versions/1.8.41/) en upload de inhoud van de map `Upload/` naar `v2/nl/forum/` **of** voer vanaf de hoofdmap op de host `bash tools/install_mybb.sh` uit. Dat script downloadt `mybb_1841.zip` via HTTPS, verifieert de officiële SHA-512-checksum en stopt als `v2/nl/forum/` al bestaat. Het script maakt geen accounts of databases aan. Geen SSH? Download vanaf de officiële site, controleer de SHA-512 en upload via SFTP.
5. Gebruik voor MyBB bij voorkeur een **afzonderlijke MySQL-database** op dezelfde MySQL-server. De installatie kan ook dezelfde database gebruiken mits een eigen tabelprefix zoals `mybb_` en voldoende rechten; de bestaande tabellen `users`, `news`, `forum_topics` enz. mogen **niet** door de MyBB-installer worden gebruikt of hernoemd. Noteer de MyBB-databasegegevens apart. Er is **geen koppeling** tussen het BA-`users`-schema en MyBB-`mybb_users`.
6. Open `https://www.bowlingathletes.nl/forum/install/` en doorloop de MyBB-installer. Voer als forum-URL exact `https://www.bowlingathletes.nl/forum` in en maak een sterk **apart MyBB-beheerdersaccount** aan (de BA-admin is geen MyBB-admin). Stel een unieke cookieprefix in als andere MyBB-installaties op dezelfde host staan; gebruik cookiepad `/forum/` en domeininstelling voor `www.bowlingathletes.nl`. Test login, registratie en uitloggen.
7. Na afronding de map `forum/install/` **verwijderen of afdoende beveiligen volgens de MyBB-documentatie**. Maak `forum/inc/config.php` niet publiek leesbaar, controleer rechten van `cache/`, `cache/themes/`, `uploads/`, `uploads/avatars/` en bestanden die de installer aanpast. Verwijder ongebruikte scripts en volg MyBB-beveiligingsupdates.
8. Open MyBB ACP via `/forum/admin/`. Maak forumcategorieën en subfora aan: **Techniek, Baancondities, Materiaal, Algemeen**. Stel MyBB-gebruikersgroepen en rechten in: **Administrator**, **Moderator**, **Registered** (de standaard gebruikersgroep), en gasttoegang naar wens. Wijs alleen vertrouwde personen moderatie- en beheerrechten toe. Rollen in de BA-website (`administrator`, `moderator`, `user`) synchroniseren **niet automatisch** met MyBB-rechten of banstatus.
9. Configureer onder MyBB ACP e-mail via de Cloud86 SMTP-server (host, poort, TLS, gebruikersnaam, wachtwoord), plus registratie-e-mailverificatie. Deze MyBB-mailinstellingen zijn **gescheiden van** de Cloud86-configuratie van de BA-website. Gebruik dezelfde werkende serverwaarden maar stel ze handmatig in MyBB in; zet SMTP-geheimen nooit in de webcode. Controleer verzenden en wachtwoordherstel.
10. Geef MyBB de merknaam "Bowling Athletes 2.0 Forum", stel de NL-taal in wanneer een **met deze MyBB-versie compatibel** vertaalpakket is geïnstalleerd, en voeg de optionele huisstijl `tools/mybb-theme.css` via ACP > Themes toe. Voeg vanuit de MyBB-header een link naar `/index.php` toe. Test na iedere wijziging de mobiele weergave en toegankelijkheid.

## Accounts, forumdata en moderatie

- **Geen single sign-on:** De bestaande BA-accountlogin blijft voor de site (profiel, blog, admin). MyBB krijgt eigen login/registratie, wachtwoordreset, moderatie en aparte rollen. Een BA-admin is dus **niet automatisch** forumadministrator. De homepage legt dit expliciet uit. Deel geen wachtwoordhashes of sessiecookies tussen beide systemen.
- **Geen ongeteste automatische datamigratie:** De huidige `forum_topics` en `forum_replies` blijven als leesbaar archief bestaan. Omdat MyBB een eigen gebruikers-ID-model heeft, moeten eventuele conversie van auteurs, topics en reacties en de bijbehorende rechten zorgvuldig worden gepland, getest en geverifieerd op een kopie van de database. Deze versie verwijdert de oude records niet.
- `forum.php` blijft als compatibiliteitsroute bestaan: GET/HEAD => HTTP 302 naar MyBB. POST geeft HTTP 410; oude browsers kunnen niet meer naar de BA-forumtabellen schrijven. De oorspronkelijke API wordt niet meer gebruikt op de homepage.
- De gewone BA-admin kan nieuws, links en accounts blijven beheren; via het nieuwe MyBB-blok ga je door naar MyBB-ACP. Aanpassingen in één systeem gelden niet automatisch in het andere.

## Acceptatietest

1. `GET /` laadt homepage; `GET /forum.php` redirect naar `/forum/` **zonder** `/nl/nl/`-lus. `POST /forum.php` geeft 410.
2. `GET /forum/` toont MyBB; registratie, verificatiemail (Cloud86), login, logout, herstelmail en nieuwe topics/antwoorden werken in het MyBB-schema.
3. `GET /forum_archief.php` toont eerdere topics; topic bekijken werkt; nieuwe berichten kunnen niet in het archief geplaatst worden.
4. BA-inloggen en profiel, blogs, linkbeheer, nieuwsbeheer en Gemini blijven werken, ongeacht MyBB-sessiestatus.
5. Bezoeker kan niet bij MyBB-ACP; moderator kan modereren, maar heeft niet onterecht ACP-rechten; BA-rollen blijven gescheiden.
6. Bevestig op Cloud86 PHP-versie/extensies, databasegebruikers, e-mail, SSL, bestandsrechten, directe toegang tot gevoelige bestanden en caching van oude redirects.

## Officiële referenties

- Download: https://mybb.com/download/
- Versie en SHA-512: https://mybb.com/versions/1.8.41/
- Installatie: https://docs.mybb.com/1.8/install/
- Requirements: https://docs.mybb.com/1.8/install/requirements/

**Status**: Websitecode en scripts zijn offline aangepast. MyBB zelf is niet meegeleverd of op Cloud86 geïnstalleerd; database, SMTP, forumrollen en live inloggen kunnen pas daar worden getest.
