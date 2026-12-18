# Bowling Athletes 2.0 — PHP/MySQL, MyBB en PBA-nieuwsimport

De nieuwe publieke homepage is **https://www.bowlingathletes.nl/**. Zie **ROOT_MIGRATIE_EN_PBA.md** voor het volledige stappenplan, de Cloud86-documentrootinstelling, MyBB-aanpassingen, redirecttests en de nieuwe PBA-importknop. De historische `/v2/nl`-URL is niet langer canoniek.

## Bestanden en installatie

- **`v2/nl/`** is de complete publieke websitecode. Stel deze fysieke map in Cloud86 in als documentroot voor `bowlingathletes.nl` en `www.bowlingathletes.nl`. Publiceer nooit de hele ZIP-projectmap als documentroot.
- `v2/nl/admin.php` bevat gebruikers-/nieuwsbeheer, de nieuwe directe PBA-import en de bestaande Gemini/RSS-import. Alleen administrators mogen PBA-nieuws importeren.
- `v2/nl/pba_import.php` haalt op verzoek de officiële PBA-nieuwsreferenties op; alle nieuwe artikelen worden direct gepubliceerd met een bronlink op de homepage, zonder eigen longstory.
- `v2/nl/.htaccess` beschermt interne modules en leidt oude websitepaden naar de root om, met tijdelijke 302-statuscodes.
- **`v2/storage/profile/`** bevat bestaande profieluploads en blijft fysiek op dezelfde plek, buiten de webroot.
- `config/ba_config_example.php` is het configuratievoorbeeld. Het **werkelijke** configuratiebestand blijft extern: vanaf `v2/nl/bootstrap.php` is dat `../../../config/ba_config.php`. Niet meeleveren met echte wachtwoorden. Zet de basis-URL op `https://www.bowlingathletes.nl`.
- `schema.sql` en `migration_2.sql`–`migration_4.sql` bevatten het bestaande datamodel. Deze update heeft geen nieuwe databasetabel nodig. `seed_news.sql` is optioneel historisch voorbeeldmateriaal.
- `setup_admin.php` is uitsluitend een CLI-script voor een nieuwe installatie, nooit uitvoeren via internet.
- `tools/install_mybb.sh` bereidt een afzonderlijke officiële MyBB-installatie voor in de fysieke map `v2/nl/forum/`, zichtbaar via `/forum/`. De officiële MyBB-code maakt geen deel uit van dit pakket. Bestaande MyBB-installaties/gegevens nooit overschrijven; zie `MYBB_INSTALLATIE.md`.

## Features

- Nederlandse homepage met nieuws, bowlingtechniek, tactiek, nieuwslinks en favicon.
- Accountregistratie met Cloud86 SMTP-e-mailbevestiging; rollen administrator, moderator en user.
- Profielbeheer met avatar en profielfoto.
- Blogbeheermogelijkheden voor moderators/administrators.
- MySQL-onderhouden externe links, broniconen en nieuws.
- Directe PBA-import zonder AI-sleutel; bestaande Gemini/Google AI Studio-RSS-import als concept behouden.
- MyBB-forumnavigatie met afzonderlijke MyBB-accounts totdat SSO wordt ontwikkeld.

## Belangrijke beperking

Er is geen directe deployment uitgevoerd op de Cloud86-hosting. PHP/MySQL, het ophalen van PBA-data, de MyBB-installatie, domeininstellingen en Cloud86-mail moeten op de echte host worden gecontroleerd. PBA kan HTTP-verzoeken door automatische importeurs weigeren of de nieuwspagina aanpassen.
