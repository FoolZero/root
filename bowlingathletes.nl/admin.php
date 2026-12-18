<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
require __DIR__.'/news_helpers.php';
require __DIR__.'/link_helpers.php';
require __DIR__.'/site_icons.php';
try { $admin = require_admin(); } catch (Throwable $e) { http_response_code(403); exit('Alleen administrators hebben toegang tot dit beheerscherm.'); }
$error = ''; $message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        check_csrf();
        $action = (string)($_POST['action'] ?? '');
        if ($action === 'save') {
            rate_limit('news-save', (string)$admin['id'], 60, 15);
            $n=news_validate($_POST);
            $id = filter_var($_POST['news_id'] ?? null,FILTER_VALIDATE_INT);
            if ($id) {
                $s=db()->prepare('SELECT id FROM news WHERE id=?'); $s->execute([$id]);
                if (!$s->fetch()) throw new RuntimeException('Bericht niet gevonden.');
            }
            news_store($n,(int)$admin['id'],$id?:null);
            $_SESSION['admin_flash']=$id?'Bericht bijgewerkt.':'Nieuwsbericht toegevoegd.';
            go('admin.php');
        } elseif ($action === 'toggle') {
            rate_limit('news-toggle', (string)$admin['id'], 100, 15);
            $id = filter_var($_POST['news_id'] ?? null,FILTER_VALIDATE_INT);
            if (!$id) throw new RuntimeException('Ongeldig bericht.');
            $s=db()->prepare('UPDATE news SET is_published=1-is_published WHERE id=?'); $s->execute([$id]);
            if (!$s->rowCount()) throw new RuntimeException('Bericht niet gevonden.');
            $_SESSION['admin_flash']='Publicatiestatus aangepast.';
            go('admin.php');
         } elseif ($action === 'link_save') {
            rate_limit('link-save', (string)$admin['id'], 60, 15);
            $data=link_validate($_POST);
            $id=filter_var($_POST['link_id'] ?? null, FILTER_VALIDATE_INT);
            if ($id) {
                $s=db()->prepare('UPDATE site_links SET title=?,description=?,url=?,url_hash=?,sort_order=?,is_active=? WHERE id=?');
                $s->execute([...$data,$id]);
                if (!$s->rowCount()) { $s=db()->prepare('SELECT id FROM site_links WHERE id=?');$s->execute([$id]);if (!$s->fetch()) throw new RuntimeException('Link niet gevonden.'); }
            } else {
                db()->prepare('INSERT INTO site_links (title,description,url,url_hash,sort_order,is_active) VALUES (?,?,?,?,?,?)')->execute($data);
            }
            $_SESSION['admin_flash']=$id?'Link bijgewerkt.':'Link toegevoegd.';
            go('admin.php#linkbeheer');
        } elseif ($action === 'link_toggle' || $action === 'link_delete') {
            rate_limit('link-action', (string)$admin['id'], 80, 15);
            $id=filter_var($_POST['link_id'] ?? null,FILTER_VALIDATE_INT);
            if (!$id) throw new RuntimeException('Ongeldige link.');
            $s=db()->prepare($action==='link_delete'?'DELETE FROM site_links WHERE id=?':'UPDATE site_links SET is_active=1-is_active WHERE id=?');
            $s->execute([$id]);
            if (!$s->rowCount()) throw new RuntimeException('Link niet gevonden.');
            $_SESSION['admin_flash']=$action==='link_delete'?'Link verwijderd.':'Linkstatus gewijzigd.';
            go('admin.php#linkbeheer');
        } elseif ($action === 'source_news_import') {
            rate_limit('news-sources', (string)$admin['id'], 3, 60);
            require __DIR__.'/source_news_import.php';
            $r = ba_source_import((int)$admin['id']);
            $_SESSION['admin_flash'] = 'Vierbronnenimport: '.$r['imported'].' nieuwe berichten gepubliceerd; '.$r['duplicates'].' al aanwezig; '.$r['rejected'].' afgewezen; '.$r['sources_failed'].' bronnen zonder resultaat. '.implode(' · ', $r['status']).'. Samenvatting: '.$r['summary_mode'].'.';
            go('admin.php#bronnen-import');
        } elseif ($action === 'pba_import') {
            rate_limit('news-pba', (string)$admin['id'], 3, 60);
            require __DIR__.'/pba_import.php';
            $r = pba_import_news((int)$admin['id']);
            $_SESSION['admin_flash'] = 'PBA-import: '.$r['imported'].' nieuwe berichten gepubliceerd, '.$r['duplicates'].' reeds aanwezig, '.$r['rejected'].' overgeslagen, '.$r['fetch_errors'].' fouten bij lezen. De originele PBA-artikelen zijn direct gelinkt.';
            go('admin.php#pba-import');
        } elseif ($action === 'ai_import') {
            rate_limit('news-ai', (string)$admin['id'], 3, 60);
            require __DIR__.'/ai_import.php';
            $region = (string)($_POST['region'] ?? 'all');
            $r=ai_search_news((int)$admin['id'], $region);
            $_SESSION['admin_flash']='AI-import: '.$r['imported'].' concepten, '.$r['duplicates'].' dubbele links, '.$r['rejected'].' afgewezen, '.$r['feed_errors'].' feedfouten. Controleer de bron en tekst voordat je publiceert.';
            go('admin.php');
        } else throw new RuntimeException('Onbekende handeling.');
    } catch (PDOException $e) {
        if ($e->getCode()==='23000') $error='Deze URL bestaat al in de nieuws- of linkdatabase.';
        else { error_log('BA news DB: '.$e->getMessage()); $error='Databaseactie mislukt.'; }
    } catch (RuntimeException $e) { $error=$e->getMessage(); }
    catch (Throwable $e) { error_log('BA admin: '.$e->getMessage()); $error='De handeling is mislukt.'; }
}
if (!empty($_SESSION['admin_flash'])) { $message=(string)$_SESSION['admin_flash'];unset($_SESSION['admin_flash']); }
$linkEdit=null;
$linkId=filter_input(INPUT_GET,'link_edit',FILTER_VALIDATE_INT);
if ($linkId) { $s=db()->prepare('SELECT * FROM site_links WHERE id=?');$s->execute([$linkId]);$linkEdit=$s->fetch() ?: null; }
$siteLinks=db()->query('SELECT id,title,description,url,sort_order,is_active FROM site_links ORDER BY sort_order,id')->fetchAll();
$edit=null;
$id=filter_input(INPUT_GET,'edit',FILTER_VALIDATE_INT);
if ($id) { $s=db()->prepare('SELECT * FROM news WHERE id=?');$s->execute([$id]);$edit=$s->fetch() ?: null; }
$news=db()->query('SELECT id,title,news_date,category,source,url,kind,is_published FROM news ORDER BY news_date DESC,id DESC LIMIT 200')->fetchAll();
$stats=db()->query('SELECT COUNT(*) AS total, COALESCE(SUM(is_published=1),0) AS published, COALESCE(SUM(is_published=0),0) AS drafts FROM news')->fetch();
$members=(int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
$kind=(string)($edit['kind'] ?? ($_POST['kind'] ?? 'external'));
?><!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Beheerscherm | Bowling Athletes 2.0</title><link rel="icon" href="bowlingathletes.ico" type="image/x-icon"><link rel="stylesheet" href="assets/portal.css"><style>.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:15px}.stats strong{font-size:34px;color:#086f68}.note{background:#e6f5f1;padding:15px;border-radius:10px}.actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center}.actions form{margin:0}.actions a{padding:8px}.wrap-table{overflow-x:auto}th{white-space:nowrap}.muted{font-size:13px}.site-favicon{width:26px;height:26px;object-fit:contain;vertical-align:middle;margin-right:5px}</style></head>
<body><header class="top"><a href="index.php"><img src="assets/smarticon.svg" width="30" height="30" alt=""> Bowling Athletes 2.0</a><nav><a href="index.php">Website</a><a href="admin.php" aria-current="page">Beheerscherm</a><a href="users.php">Gebruikersbeheer</a><a href="blog.php">Blog</a><a href="<?=h(rtrim((string)cfg('base_url', ''), '/'))?>/forum/admin/">MyBB beheer ↗</a><a href="profile.php">Profiel</a></nav></header><main class="container"><h1>Administrator · Beheerscherm</h1><p>Welkom, <?=h($admin['display_name'])?>. Beheer nieuws, AI-concepten en je bowlingcommunity.</p>
<?php if($error): ?><p class="alert error" role="alert"><?=h($error)?></p><?php endif; ?><?php if($message): ?><p class="alert good" role="status"><?=h($message)?></p><?php endif; ?>
<div class="stats"><div class="panel"><strong><?=h($stats['total'])?></strong><div>Nieuwsberichten</div></div><div class="panel"><strong><?=h($stats['published'])?></strong><div>Gepubliceerd</div></div><div class="panel"><strong><?=h($stats['drafts'])?></strong><div>Concepten</div></div><div class="panel"><strong><?=h($members)?></strong><div>Gebruikers</div></div></div>
<div class="columns"><section class="panel"><h2><?= $edit?'Nieuwsbericht aanpassen':'Zelf nieuwsbericht toevoegen' ?></h2><p class="muted">Een extern artikel heeft een bronlink, bronvermelding en shortstory maar <strong>geen longstory</strong>. Een eigen artikel heeft juist een longstory zonder externe link.</p>
<form method="post" id="news-form"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="save"><input type="hidden" name="news_id" value="<?=h($edit['id'] ?? '')?>">
<label>Type<select name="kind" id="kind"><option value="external" <?= $kind==='external'?'selected':'' ?>>Extern artikel</option><option value="original" <?= $kind==='original'?'selected':'' ?>>Eigen artikel</option><?php if($kind==='ai_external'): ?><option value="ai_external" selected>AI-gevonden externe bron</option><?php endif; ?></select></label>
<label>Titel<input name="title" minlength="5" maxlength="180" required value="<?=h($edit['title'] ?? $_POST['title'] ?? '')?>"></label>
<label>Publicatiedatum<input type="date" name="news_date" required max="<?=gmdate('Y-m-d')?>" value="<?=h($edit['news_date'] ?? $_POST['news_date'] ?? gmdate('Y-m-d'))?>"></label>
<label>Categorie<input name="category" maxlength="60" required value="<?=h($edit['category'] ?? $_POST['category'] ?? 'Algemeen')?>"></label>
<label>Bron<input name="source" maxlength="160" required value="<?=h($edit['source'] ?? $_POST['source'] ?? 'Bowling Athletes 2.0')?>"></label>
<div id="url-box"><label>URL naar externe bron (HTTPS)<input type="url" id="url" name="url" maxlength="2048" value="<?=h($edit['url'] ?? $_POST['url'] ?? '')?>"></label></div>
<label>Shortstory · samenvatting voor voorpagina<textarea name="shortstory" minlength="20" maxlength="600" rows="4" required><?=h($edit['shortstory'] ?? $_POST['shortstory'] ?? '')?></textarea></label>
<div id="long-box"><label>Longstory · uitsluitend voor eigen artikel<textarea id="longstory" name="longstory" minlength="40" maxlength="50000" rows="10"><?=h($edit['longstory'] ?? $_POST['longstory'] ?? '')?></textarea></label></div>
<label><input type="checkbox" name="is_published" value="1" <?=isset($edit)?((int)$edit['is_published']?'checked':''):''?>> Direct publiceren</label>
<button type="submit"><?= $edit?'Wijzigingen opslaan':'Nieuwsbericht opslaan' ?></button><?php if($edit): ?><a class="button" href="admin.php">Nieuw bericht</a><?php endif; ?>
</form></section>
<section class="panel"><h2 id="bronnen-import">Laatste nieuws van vier bowlingsites</h2><p>Haal de nieuwste berichten op van <strong>PBA.com</strong>, <strong>Bowling This Month</strong>, <strong>Nederlandse Bowling Federatie</strong> en <strong>Sportbowling.nl</strong>. De import gebruikt de originele publicatiedatum en bronlink, maakt waar mogelijk een Nederlandstalige shortstory en zet nieuwe artikelen rechtstreeks bij <strong>Laatste nieuws</strong>. Externe artikelen krijgen geen longstory. Bestaande bron-URL’s worden niet opnieuw gepubliceerd.</p><form method="post" action="admin.php#bronnen-import" onsubmit="return confirm('Nieuws van alle vier de bronnen ophalen en direct publiceren?');"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="source_news_import"><button type="submit">🌐 Nieuws van vier bronnen ophalen</button></form><p class="muted">Via Google Gemini (als een geldige sleutel is ingesteld) worden shortstories gegenereerd. Zonder Gemini wordt een korte brongebonden beschrijving gemaakt. Per bron maximaal het ingestelde aantal berichten. Websites kunnen geautomatiseerde verzoeken blokkeren of hun indeling veranderen; artikelen zonder controleerbare datum of inhoud worden overgeslagen. De links en favicons verschijnen op de homepage, indien beschikbaar.</p><hr><h2 id="pba-import">Alleen PBA-nieuws</h2><p>De bestaande PBA-import blijft afzonderlijk beschikbaar.</p><form method="post" action="admin.php#pba-import" onsubmit="return confirm('Nieuwe PBA-berichten ophalen en direct publiceren?');"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="pba_import"><button type="submit">🎳 Alleen PBA-nieuws ophalen</button></form><p class="muted">Geen AI-sleutel nodig. Dit haalt alleen de artikelverwijzing op; de volledige tekst blijft bij PBA. Vereist PHP cURL en DOM/XML. Maximaal 3 acties per uur per administrator; PBA kan automatische toegang beperken.</p><hr><h2>Google Gemini · Bowlingnieuws ophalen</h2><p>Lees recente berichten uit ingestelde RSS/Atom-feeds van uitgevers. Google Gemini via Google AI Studio maakt hiervan Nederlandstalige samenvattingen. De echte bronlink en publicatiedatum komen uitsluitend uit de feed, niet van het AI-model.</p><p class="note">Resultaten worden <strong>als concept</strong> bewaard in MySQL, zonder longstory. De administrator controleert bron, datum, tekst en publicatierechten vóór publicatie. Dubbele links worden overgeslagen.</p><form method="post" onsubmit="return confirm('Nieuwsfeeds ophalen en via Gemini samenvatten? Mogelijk zijn API-kosten van toepassing.');"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="ai_import"><label>Nieuwsregio<select name="region"><option value="all">Nederland en internationaal</option><option value="nl">Nederland</option><option value="international">Internationaal</option></select></label><button type="submit">🌐 Nieuwsfeeds ophalen met Gemini</button></form><p class="muted">Vereist een Google AI Studio API-sleutel en geldige RSS/Atom-feeds onder <code>news_ai</code> in de serverconfiguratie. De beschikbaarheid en limieten van gratis Gemini-modellen kunnen veranderen. Maximaal 3 importacties per uur per administrator; er is geen automatische cronjob.</p><hr><h2>Snel naar beheer</h2><p class="muted">MyBB heeft eigen accounts, moderatoren en beheerders. Je BA-rollen worden niet automatisch in het forum overgenomen.</p><p><a class="button" href="users.php">Gebruikers beheren</a> <a class="button" href="blog.php">Blog schrijven</a> <a class="button" href="#linkbeheer">Links onderhouden</a> <a class="button" href="<?=h(rtrim((string)cfg('base_url', ''), '/'))?>/forum/admin/">MyBB forumbeheer ↗</a></p></section></div>
<section class="panel"><h2>Nieuwsdatabank <small>(nieuwste 200)</small></h2><div class="wrap-table"><table><thead><tr><th>Datum</th><th>Titel</th><th>Categorie</th><th>Bron</th><th>Type</th><th>Status</th><th>Beheer</th></tr></thead><tbody><?php foreach($news as $n): ?><tr><td><?=h($n['news_date'])?></td><td><?=h($n['title'])?></td><td><?=h($n['category'])?></td><td><?=site_icon_img($n['url'], (string)$n['source'])?> <?=h($n['source'])?><?php if($n['url']): ?> <a href="<?=h($n['url'])?>" target="_blank" rel="noopener noreferrer">↗</a><?php endif; ?></td><td><?=h($n['kind'])?></td><td><?= $n['is_published']?'Gepubliceerd':'Concept' ?></td><td><div class="actions"><a href="admin.php?edit=<?=h($n['id'])?>">Bewerken</a><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="toggle"><input type="hidden" name="news_id" value="<?=h($n['id'])?>"><button type="submit"><?= $n['is_published']?'Offline halen':'Publiceren' ?></button></form></div></td></tr><?php endforeach; ?></tbody></table></div><?php if(!$news): ?><p>Nog geen nieuws in de database. Voeg een artikel toe of start een AI-import.</p><?php endif; ?></section>
<section class="panel" id="linkbeheer"><h2>Onderhoud links</h2><p>Beheer de nuttige links op de voorpagina. Alleen actieve links worden getoond. Het pictogram wordt, indien beschikbaar, van het HTTPS-domein geladen.</p>
<div class="columns"><div><h3><?= $linkEdit?'Link bewerken':'Link toevoegen' ?></h3>
<form method="post" action="admin.php#linkbeheer"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="link_save"><input type="hidden" name="link_id" value="<?=h($linkEdit['id'] ?? '')?>">
<label>Naam<input name="title" minlength="2" maxlength="140" required value="<?=h($linkEdit['title'] ?? '')?>"></label>
<label>Omschrijving<textarea name="description" maxlength="500" rows="3"><?=h($linkEdit['description'] ?? '')?></textarea></label>
<label>HTTPS-URL<input name="url" type="url" required maxlength="2048" value="<?=h($linkEdit['url'] ?? '')?>"></label>
<label>Sorteervolgorde (laagste eerst)<input name="sort_order" type="number" min="-100000" max="100000" required value="<?=h($linkEdit['sort_order'] ?? '100')?>"></label>
<label><input name="is_active" type="checkbox" value="1" <?= !$linkEdit || $linkEdit['is_active']?'checked':'' ?>> Zichtbaar op website</label>
<button type="submit"><?= $linkEdit?'Wijzigingen opslaan':'Link toevoegen' ?></button> <?php if($linkEdit): ?><a class="button" href="admin.php#linkbeheer">Annuleren</a><?php endif; ?>
</form></div><div class="wrap-table"><h3>Bestaande links (<?=count($siteLinks)?>)</h3>
<table><thead><tr><th>Link</th><th>Volgorde</th><th>Status</th><th>Acties</th></tr></thead><tbody>
<?php foreach($siteLinks as $link): ?><tr><td><?=site_icon_img($link['url'], $link['title'])?> <strong><?=h($link['title'])?></strong><br><a href="<?=h($link['url'])?>" target="_blank" rel="noopener noreferrer"><?=h($link['url'])?></a></td><td><?=h($link['sort_order'])?></td><td><?= $link['is_active']?'Actief':'Verborgen' ?></td><td><div class="actions"><a href="admin.php?link_edit=<?=(int)$link['id']?>#linkbeheer">Bewerken</a><form method="post" action="admin.php#linkbeheer"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="link_toggle"><input type="hidden" name="link_id" value="<?=(int)$link['id']?>"><button><?= $link['is_active']?'Verbergen':'Activeren' ?></button></form><form method="post" action="admin.php#linkbeheer" onsubmit="return confirm('Deze link definitief verwijderen?');"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="link_delete"><input type="hidden" name="link_id" value="<?=(int)$link['id']?>"><button>Verwijderen</button></form></div></td></tr><?php endforeach; ?>
</tbody></table><?php if (!$siteLinks): ?><p>Nog geen links.</p><?php endif; ?></div></div></section></main>
<script>const kind=document.getElementById('kind'),urlBox=document.getElementById('url-box'),longBox=document.getElementById('long-box'),url=document.getElementById('url'),long=document.getElementById('longstory');function updateType(){const own=kind.value==='original';urlBox.hidden=own;longBox.hidden=!own;url.required=!own;long.required=own;url.disabled=own;long.disabled=!own;}kind.addEventListener('change',updateType);updateType();</script></body></html>
