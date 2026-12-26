<?php
require_once __DIR__ . '/../src/functions.php';

header('Content-Type: application/rss+xml; charset=UTF-8');

$slug = $_GET['slug'] ?? '';
$stmt = getDB()->prepare('SELECT u.id, u.slug, u.account_type, p.display_name, p.bio
                          FROM users u JOIN profiles p ON p.user_id = u.id
                          WHERE u.slug = ? AND u.is_active = 1');
$stmt->execute([$slug]);
$artist = $stmt->fetch();

if (!$artist) {
    http_response_code(404);
    exit;
}

// Il link personalizzato impostato in Dashboard → Timeline NON viene messo qui nel <link> XML: se
// puntasse già al sito esterno, uno strumento che legge solo <link>/og:image (invece che
// l'allegato RSS) prenderebbe l'immagine sbagliata (o nessuna). <link> e <guid> restano quindi
// sempre il permalink interno (sul dominio proprio del profilo, se impostato), che ha gli og:image/og:title corretti; è la pagina di
// destinazione stessa (timeline_post.php, blog_post.php, evento.php) a reindirizzare i visitatori
// reali all'URL esterno via JS — vedi emitCustomFeedLinkRedirect() in functions.php.
// Nota sull'immagine usata da automazioni come Metricool: non è garantito se leggano l'allegato
// RSS (enclosure/media) o l'og:image della pagina di destinazione — per sicurezza sono allineati
// entrambi (per i post con più foto, entrambi puntano alla versione con la scritta "Link Album in
// Descrizione": vedi getFeedShareImage() qui sotto e in timeline_post.php/viaggio_item.php).

// I Brani che amo ora hanno una loro pagina di dettaglio con og:image propria (come gli altri
// tipi "che amo"), quindi da qui in poi restano nel feed invece di essere esclusi.
//
// A differenza della Timeline pubblica del sito (che mostra tutto ciò che è Pubblico), questo RSS
// — letto da automazioni come Metricool per pubblicare sui social — mostra solo gli elementi con
// "Includi nel Feed" spuntato (in_feed): un contenuto può restare Pubblico e visibile sul sito
// senza per questo finire anche sui social. Si prende un pool più ampio di quanto serve (100
// invece di 30) prima di filtrare, altrimenti il taglio ai primi 30 elementi avvenuto dentro
// getTimelineFeedForUsers() potrebbe escludere elementi "in feed" arrivati dopo qualche elemento
// pubblico-ma-non-in-feed, restituendo meno di 30 voci anche quando ce ne sarebbero abbastanza.
$feed = getTimelineFeedForUsers([$artist['id']], 100);
$feed = array_values(array_filter($feed, fn ($item) => ($item['in_feed'] ?? 1) == 1));
$feed = array_slice($feed, 0, 30);

// Profilo con dominio proprio (Dashboard → Profilo): tutti gli indirizzi del feed usano quel dominio.
$domain = profileCustomDomain((int) $artist['id']);
$slug = $artist['slug'];
$channelUrl = customDomainUrl($domain, $slug, '/' . $slug);
$feedUrl = customDomainUrl($domain, $slug, '/' . $slug . '/feed');
$channelTitle = htmlspecialchars($artist['display_name'] . ' — ' . siteName(), ENT_XML1, 'UTF-8');
$channelDesc = htmlspecialchars($artist['bio'] ? textExcerpt($artist['bio'], 200) : ('Ultimi aggiornamenti di ' . $artist['display_name']), ENT_XML1, 'UTF-8');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:media="http://search.yahoo.com/mrss/">
<channel>
<title><?= $channelTitle ?></title>
<link><?= e($channelUrl) ?></link>
<atom:link href="<?= e($feedUrl) ?>" rel="self" type="application/rss+xml" />
<description><?= $channelDesc ?></description>
<language>it-it</language>
<lastBuildDate><?= date(DATE_RSS) ?></lastBuildDate>
<?php foreach ($feed as $item): ?>
<?php $itemUrl = customDomainUrl($domain, $slug, $item['url']); ?>
<item>
<title><?= htmlspecialchars($item['titolo'], ENT_XML1, 'UTF-8') ?></title>
<link><?= e($itemUrl) ?></link>
<guid isPermaLink="true"><?= e($itemUrl) ?></guid>
<pubDate><?= date(DATE_RSS, strtotime($item['data'])) ?></pubDate>
<description><?= htmlspecialchars($item['titolo'], ENT_XML1, 'UTF-8') ?></description>
<?php
    // Con più di una foto (post Timeline/Viaggi con carosello), l'immagine esposta qui è la
    // versione con "Link Album in Descrizione" scritta in basso — vedi getFeedShareImage() in
    // functions.php e il commento più sopra sul perché serve anche qui, non solo su og:image:
    // per come effettivamente si comporta Metricool con questo feed, legge questa immagine (e
    // non solo l'og:image della pagina di destinazione, come si presumeva in origine).
    $feedCover = (!empty($item['has_multi_photo']) && !empty($item['raw_image_path']))
        ? getFeedShareImage($item['raw_image_path'])
        : $item['cover'];
?>
<?php if ($feedCover): ?>
<?php
    $coverUrl = str_starts_with($feedCover, 'http') ? $feedCover : customDomainUrl($domain, $slug, $feedCover);
    $coverExt = strtolower(pathinfo(parse_url($coverUrl, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION));
    $coverMime = ['png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'][$coverExt] ?? 'image/jpeg';
    // "length" (byte del file) è obbligatorio in RSS: Search Console segnala errore se manca. Per le
    // immagini esterne (es. copertine Spotify) il peso non è noto: in quel caso si scrive 0.
    $coverFile = str_starts_with($feedCover, 'http') ? '' : __DIR__ . '/' . ltrim((string) parse_url($feedCover, PHP_URL_PATH), '/');
    $coverLength = $coverFile !== '' && is_file($coverFile) ? (int) filesize($coverFile) : 0;
?>
<enclosure url="<?= e($coverUrl) ?>" length="<?= $coverLength ?>" type="<?= e($coverMime) ?>" />
<media:content url="<?= e($coverUrl) ?>" type="<?= e($coverMime) ?>" medium="image" />
<media:thumbnail url="<?= e($coverUrl) ?>" />
<?php endif; ?>
</item>
<?php endforeach; ?>
</channel>
</rss>
