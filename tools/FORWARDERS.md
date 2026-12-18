# Redirects na verhuizing naar de domeinroot

De website moet vanaf nu onder `https://www.bowlingathletes.nl/` worden gepubliceerd. De fysieke map `v2/nl/` blijft bestaan en wordt de documentroot. De oude root-`.htaccess` met doel `/v2/nl/` mag niet actief zijn in die vhost. Alle actieve regels voor legacy-URL’s staan in **`v2/nl/.htaccess`** en leiden juist van `/v2/nl/` naar `/` (302). Daarmee wordt `/nl/nl/...` niet verder aangevuld.

Voorbeeld: `/v2/nl/auth.php?action=login` → `/auth.php?action=login`; `/v2/nl/` → `/`. Geen paden onder de nieuwe website worden naar `/v2/nl/` gestuurd. Dezelfde Apache-documentroot moet voor beide hostnamen zijn ingesteld. Houd de oude 302 tijdelijk aan voor tests; verwerk geen POSTs via een verouderde URL.

Zie **ROOT_MIGRATIE_EN_PBA.md** voor installatie en controle van homepage, redirects, MyBB, login en configuratie.
