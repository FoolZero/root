# Bowling Athletes 2.0 — domeinroot en PBA-nieuwsimport

Deze release is gebaseerd op de nieuwste MyBB-voorbereide PHP/MySQL-versie. De publieke URL wordt `https://www.bowlingathletes.nl/` in plaats van `/v2/nl/`. De applicatiebestanden blijven in de **fysieke** map `v2/nl`: die map wordt de Apache-documentroot. Dit houdt `../../../config/ba_config.php` (vanaf `bootstrap.php`) en `v2/storage/profile` op hun bestaande plek, zonder database- of opslagmigratie.

## Uitrollen op Cloud86

1. Maak volledige back-ups van de websitebestanden, de MySQL-database, `v2/storage/profile` en de bestaande MyBB-map (indien MyBB daadwerkelijk geïnstalleerd is). Controleer waar Cloud86 de huidige documentroot laat uitkomen.
2. Upload/overschrijf de **websitecode** uit `v2/nl/` in de overeenkomstige fysieke map, inclusief `v2/nl/.htaccess`. **Verwijder geen bestaande `v2/nl/forum/` (MyBB), uploads, databasegegevens of `v2/storage/profile`.** Het pakket bevat de MyBB-installatiebestanden zelf niet.
3. Stel bij Cloud86 de **documentroot van bowlingathletes.nl én www.bowlingathletes.nl in op de fysieke map `.../v2/nl/`**. Bij twee afzonderlijke vhosts moeten beide naar diezelfde map wijzen. Pas de webhostingconfiguratie aan, niet enkel DNS. De oude bovenliggende `.htaccess` met `/v2/nl`-forwarders mag niet langer actief zijn in deze vhost. Zorg dat `AllowOverride`-rewrite in `v2/nl/.htaccess` werkt.
4. Pas de bestaande **externe** configuratie `../../../config/ba_config.php` aan: zet `'base_url' => 'https://www.bowlingathletes.nl'`. Voorbeeld: `config/ba_config_example.php`. Laat database- en Cloud86 SMTP-sleutels intact. Optioneel: `'pba_max_items' => 8` (1–12), `'pba_lookback_days' => 30` (1–90).
5. In MyBB, indien al geïnstalleerd, controleer/werk **Board URL** bij naar `https://www.bowlingathletes.nl/forum` en de cookie-instellingen naar **pad `/forum/`** en het gekozen domein. Check eventuele absolute verwijzingen in MyBB-thema, plugins of serverconfiguratie. Is MyBB nog niet geïnstalleerd, dan kan het worden geïnstalleerd in de bestaande fysieke map `v2/nl/forum`, zichtbaar op `/forum/`.
6. Voor deze release is **geen nieuwe SQL-migratie nodig** als `migration_4.sql` al uitgevoerd is en de `news`-tabel bestaat. Bij een nieuwe installatie: voer `schema.sql` uit; voor bestaande oude versies eerst de voor die versie ontbrekende migraties toepassen.
7. Controleer de invoer- en uitgaande URL’s (hieronder). Als alles klopt kun je de 302-redirects in `v2/nl/.htaccess` eventueel naar 301 veranderen. Gebruik eerst tijdelijk 302 zodat browsers een eventuele fout niet cachen.

## PBA-nieuwsimport

In `admin.php` verschijnt een nieuwe knop **Laatste PBA-nieuws ophalen**. Alleen een ingelogde administrator kan de actie uitvoeren; het formulier heeft CSRF-controle en een limiet van drie acties per uur per beheerder. De import gebruikt de openbare PBA-nieuwsoverzichtspagina `https://www.pba.com/press-media-gallery/news`. Per item wordt de artikelpagina opgevraagd om de titel en publicatiedatum te controleren. Alleen directe HTTPS-artikellinks onder `pba.com/<jaar>/<maand>/<artikel>` tellen mee.

Nieuw in de bestaande MySQL-`news`-tabel:
- Datum en titel op basis van PBA, categorie `Internationaal`, bron `PBA`.
- Directe `url` naar de oorspronkelijke PBA-pagina; `longstory` blijft `NULL`.
- Een eigen korte verwijstekst in `shortstory`, zonder overnemen van het volledige artikel.
- `kind = external`, `is_published = 1`: het bericht verschijnt meteen onder **Laatste nieuws** op de homepage, met een link naar PBA.
- URL-hash met bestaande unieke index voorkomt dubbele berichten, ook bij herhaalde imports.

Standaard maximaal acht **nieuwe** artikelen per handmatige actie uit de laatste 30 dagen. Werkt zonder Gemini-sleutel. De bestaande Gemini-import blijft afzonderlijk beschikbaar en maakt nog steeds concepten. De import heeft PHP-extensies cURL, DOM/XML en mbstring nodig. PBA kan bots blokkeren of de HTML-indeling wijzigen: de beheerder ziet dan een foutmelding en er worden geen onjuiste/gefingeerde berichten geplaatst. De live-toegang tot pba.com kon vanuit de ontwikkelomgeving niet worden bevestigd. Test het ophalen op Cloud86.

## URL-tests na deployment

```text
https://www.bowlingathletes.nl/                         => homepage (geen redirect naar /v2/nl/)
https://www.bowlingathletes.nl/admin.php                => beheerscherm na login
https://www.bowlingathletes.nl/forum/                   => bestaand MyBB, indien geïnstalleerd
https://www.bowlingathletes.nl/auth.php?action=login    => inloggen
https://www.bowlingathletes.nl/v2/nl/                   => 302 naar /
https://www.bowlingathletes.nl/v2/nl/auth.php?action=login => 302 naar /auth.php?action=login
```

Controleer ook registratie en Cloud86-verificatiemails, profielen/avatars, blog en de PBA-import. Met `curl -I -L --max-redirs 5 https://www.bowlingathletes.nl/v2/nl/` mag geen herhaling van `/nl/` ontstaan. Bij een echte PHP POST naar een oude URL wordt een 302 gebruikt; oude POST-adressen niet blijven gebruiken. Het nieuwe domeinpad is de canonieke ingang.

**Belangrijk:** De nieuwe code en installatie-instructies wijzigen niet automatisch de instellingen of bestanden op de live Cloud86-server. De verhuizing naar de root is pas live als de bestanden geüpload én de documentroot/serverinstellingen aangepast zijn.
