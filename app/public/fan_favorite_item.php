<?php
session_start();
require_once __DIR__ . '/../src/functions.php';
require_once __DIR__ . '/../src/spotify.php';
require_once __DIR__ . '/../src/tmdb.php';
require_once __DIR__ . '/../src/googlebooks.php';
require_once __DIR__ . '/../src/spoonacular.php';
require_once __DIR__ . '/../src/thesportsdb.php';
require_once __DIR__ . '/../src/crossref.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// Pagina di dettaglio condivisa dai tre moduli "che amo" (Band/Attori/Film) — un solo file
// invece di tre pressoché identici, dato che aumenteranno: la configurazione per tipo (tabella,
// nomi colonna, link esterno, dettagli live dall'API) è tutta qui sotto; aggiungere un quarto
// modulo in futuro significa solo aggiungere una voce a questo array.
const FAN_FAVORITE_KINDS = [
    'band' => [
        'table' => 'fan_favorite_bands',
        'external_id_col' => 'spotify_artist_id',
        'name_col' => 'spotify_artist_name',
        'image_col' => 'artist_image',
        'label' => 'Band che amo',
        'nav_key' => 'bandcheamo',
        'list_url_segment' => 'band-che-amo',
        'external_label' => 'Vedi su Spotify',
        'external_url' => 'https://open.spotify.com/artist/',
    ],
    'actor' => [
        'table' => 'fan_favorite_actors',
        'external_id_col' => 'tmdb_person_id',
        'name_col' => 'actor_name',
        'image_col' => 'actor_image',
        'label' => 'Attori che amo',
        'nav_key' => 'attorichamo',
        'list_url_segment' => 'attori-che-amo',
        'external_label' => 'Vedi su TMDb',
        'external_url' => 'https://www.themoviedb.org/person/',
    ],
    'movie' => [
        'table' => 'fan_favorite_movies',
        'external_id_col' => 'tmdb_movie_id',
        'name_col' => 'movie_title',
        'image_col' => 'movie_image',
        'label' => 'Film che amo',
        'nav_key' => 'filmcheamo',
        'list_url_segment' => 'film-che-amo',
        'external_label' => 'Vedi su TMDb',
        'external_url' => 'https://www.themoviedb.org/movie/',
    ],
    'book' => [
        'table' => 'fan_favorite_books',
        'external_id_col' => 'google_books_id',
        'name_col' => 'book_title',
        'image_col' => 'book_image',
        'label' => 'Libri che amo',
        'nav_key' => 'libricheamo',
        'list_url_segment' => 'libri-che-amo',
        'external_label' => 'Vedi su Google Books',
        'external_url' => 'https://books.google.com/books?id=',
        'image_shape' => 'book', // copertina rettangolare invece del cerchio, più adatta a un libro
    ],
    'playlist' => [
        'table' => 'fan_favorite_playlists',
        'external_id_col' => 'spotify_playlist_id',
        'name_col' => 'playlist_name',
        'image_col' => 'playlist_image',
        'label' => 'Playlist che amo',
        'nav_key' => 'playlistcheamo',
        'list_url_segment' => 'playlist-che-amo',
        'external_label' => 'Ascolta su Spotify',
        'external_url' => 'https://open.spotify.com/playlist/',
        'image_shape' => 'square', // copertina quadrata, come su Spotify
    ],
    'video' => [
        'table' => 'fan_favorite_videos',
        'external_id_col' => 'youtube_video_id',
        'name_col' => 'video_title',
        'image_col' => 'video_thumb',
        'label' => 'Video che amo',
        'nav_key' => 'videocheamo',
        'list_url_segment' => 'video-che-amo',
        'external_label' => 'Guarda su YouTube',
        'external_url' => 'https://www.youtube.com/watch?v=',
        'image_shape' => 'square',
    ],
    'album' => [
        'table' => 'fan_favorite_albums',
        'external_id_col' => 'spotify_album_id',
        'name_col' => 'album_name',
        'image_col' => 'album_image',
        'label' => 'Album che amo',
        'nav_key' => 'albumcheamo',
        'list_url_segment' => 'album-che-amo',
        'external_label' => 'Ascolta su Spotify',
        'external_url' => 'https://open.spotify.com/album/',
        'image_shape' => 'square', // copertina quadrata, come su Spotify
    ],
    'recipe' => [
        'table' => 'fan_favorite_recipes',
        'external_id_col' => 'spoonacular_recipe_id',
        'name_col' => 'recipe_title',
        'image_col' => 'recipe_image',
        'label' => 'Ricette che amo',
        'nav_key' => 'ricettecheamo',
        'list_url_segment' => 'ricette-che-amo',
        'external_label' => 'Vedi ricetta completa',
        'external_url' => 'https://spoonacular.com/recipes/-',
        'image_shape' => 'square',
    ],
    'team' => [
        'table' => 'fan_favorite_teams',
        'external_id_col' => 'thesportsdb_team_id',
        'name_col' => 'team_name',
        'image_col' => 'team_badge',
        'label' => 'Squadre che amo',
        'nav_key' => 'squadrecheamo',
        'list_url_segment' => 'squadre-che-amo',
        'external_label' => 'Vedi su TheSportsDB',
        'external_url' => 'https://www.thesportsdb.com/team/',
        'image_shape' => 'square',
    ],
    'footballer' => [
        'table' => 'fan_favorite_players',
        'external_id_col' => 'thesportsdb_player_id',
        'name_col' => 'player_name',
        'image_col' => 'player_photo',
        'label' => 'Calciatori che amo',
        'nav_key' => 'calciatoricheamo',
        'list_url_segment' => 'calciatori-che-amo',
        'external_label' => 'Vedi su TheSportsDB',
        'external_url' => 'https://www.thesportsdb.com/player/',
        'image_shape' => 'circle',
    ],
    'match' => [
        'table' => 'fan_favorite_matches',
        'external_id_col' => 'thesportsdb_event_id',
        'name_col' => 'match_title',
        'image_col' => 'match_image',
        'label' => 'Partite che amo',
        'nav_key' => 'partitecheamo',
        'list_url_segment' => 'partite-che-amo',
        'external_label' => 'Vedi su TheSportsDB',
        'external_url' => 'https://www.thesportsdb.com/event/',
        'image_shape' => 'square',
    ],
    'publication' => [
        'table' => 'fan_favorite_publications',
        'external_id_col' => 'crossref_doi',
        'name_col' => 'publication_title',
        'image_col' => 'publication_image',
        'label' => 'Pubblicazioni che amo',
        'nav_key' => 'pubblicazionicheamo',
        'list_url_segment' => 'pubblicazioni-che-amo',
        'external_label' => 'Apri pubblicazione (DOI)',
        'external_url' => 'https://doi.org/',
        'image_shape' => 'book',
    ],
];

$slug = $_GET['slug'] ?? '';
$kind = $_GET['kind'] ?? '';
$itemId = (int) ($_GET['id'] ?? 0);

if (!isset(FAN_FAVORITE_KINDS[$kind])) {
    http_response_code(404);
    exit('Pagina non trovata.');
}
$cfg = FAN_FAVORITE_KINDS[$kind];

$stmt = getDB()->prepare('SELECT u.id, u.slug, u.account_type, p.display_name, p.avatar_path, p.theme_color, p.page_theme, p.dashboard_theme, p.spotify_artist_id, p.spotify_show_id, p.youtube_channel_id, p.privacy_tracking_settings, p.genere, p.custom_feed_guid, p.custom_feed_guid_since
                          FROM users u JOIN profiles p ON p.user_id = u.id
                          WHERE u.slug = ? AND u.is_active = 1');
$stmt->execute([$slug]);
$artist = $stmt->fetch();

if (!$artist) {
    http_response_code(404);
    exit('Pagina non trovata.');
}

$stmt = getDB()->prepare("SELECT * FROM {$cfg['table']} WHERE id = ? AND user_id = ?");
$stmt->execute([$itemId, $artist['id']]);
$item = $stmt->fetch();

if (!$item) {
    http_response_code(404);
    exit('Elemento non trovato.');
}

// Un elemento "Solo io" o ancora programmato per il futuro non è raggiungibile da nessun altro,
// nemmeno con il link diretto — stessa regola già in uso per Album (album_item.php) e Servizi
// (servizio_item.php). Il proprietario continua a vederlo (con un avviso), per poterlo controllare
// prima che diventi davvero pubblico.
$isOwner = !empty($_SESSION['user_id']) && (int) $_SESSION['user_id'] === (int) $item['user_id'];
$isScheduledFuture = $item['publish_at'] && strtotime($item['publish_at']) > time();
$previewType = fanFavoritePreviewType($kind);
$isPreview = !$isOwner && previewTokenValid($previewType, (int) $item['id'], $_GET['preview'] ?? null);
if (!$isOwner && !$isPreview && (!(int) $item['is_public'] || $isScheduledFuture)) {
    http_response_code(404);
    exit('Elemento non trovato.');
}

$name = $item[$cfg['name_col']];
$image = ($item['image_path'] ?? null) ?: ($item[$cfg['image_col']] ?? null);
$imageUrl = $image ? (str_starts_with($image, 'http') ? $image : siteUrl($image)) : null;
$note = trim($item['note'] ?? '');
$externalUrl = $cfg['external_url'] . $item[$cfg['external_id_col']];

// Altri elementi dello stesso modulo pubblicati lo stesso giorno di questo — così chi arriva
// da un link personale a un solo elemento (es. una foto condivisa) vede subito anche gli altri
// della stessa giornata, senza dover andare a sfogliare la Timeline.
$sameDayItems = getSameDayFavorites($cfg['table'], $artist['id'], $item['publish_at'], $item['created_at'], $itemId);

// Info aggiuntive recuperate in tempo reale dall'API (biografia, generi, ecc.) — non salvate nel
// nostro database: restano sempre aggiornate, e se l'API non risponde la pagina funziona
// comunque con solo nome/immagine/nota già salvati.
$apiDetails = null;
if ($kind === 'band') {
    $apiDetails = spotifyGetArtist($item[$cfg['external_id_col']]);
} elseif ($kind === 'actor') {
    $apiDetails = tmdbGetPersonDetails($item[$cfg['external_id_col']]);
} elseif ($kind === 'movie') {
    $apiDetails = tmdbGetMovieDetails($item[$cfg['external_id_col']]);
} elseif ($kind === 'book') {
    $apiDetails = googleBooksGetVolumeDetails($item[$cfg['external_id_col']]);
} elseif ($kind === 'playlist') {
    $apiDetails = spotifyGetPlaylist($item[$cfg['external_id_col']]);
} elseif ($kind === 'album') {
    $apiDetails = spotifyGetAlbum($item[$cfg['external_id_col']]);
} elseif ($kind === 'recipe') {
    // A differenza degli altri moduli "che amo", qui i dettagli vengono messi in cache nel
    // database (fan_favorite_recipes.cached_details) invece di richiamare l'API a ogni visita:
    // il piano gratuito di Spoonacular concede solo 150 richieste/giorno, che una ricetta un po'
    // condivisa esaurirebbe in fretta. La prima visita di ciascuna ricetta (o l'aggiunta stessa,
    // da dashboard_fan_recipes.php) fa la chiamata vera e la salva; le successive leggono solo
    // dal database. Il contenuto di una ricetta non cambia comunque nel tempo, a differenza di
    // una prossima partita o di un profilo Spotify.
    $apiDetails = !empty($item['cached_details']) ? json_decode($item['cached_details'], true) : null;
    if ($apiDetails === null) {
        $apiDetails = spoonacularGetRecipeDetails($item[$cfg['external_id_col']]);
        if ($apiDetails) {
            $stmt = getDB()->prepare('UPDATE fan_favorite_recipes SET cached_details=? WHERE id=?');
            $stmt->execute([json_encode($apiDetails), $item['id']]);
        }
    }
} elseif ($kind === 'team') {
    $apiDetails = thesportsdbGetTeamDetails($item[$cfg['external_id_col']]);
} elseif ($kind === 'footballer') {
    $apiDetails = thesportsdbGetPlayerDetails($item[$cfg['external_id_col']]);
} elseif ($kind === 'match') {
    $apiDetails = thesportsdbGetEventDetails($item[$cfg['external_id_col']]);
} elseif ($kind === 'publication') {
    $apiDetails = crossrefGetWorkDetails($item[$cfg['external_id_col']]);
}

// Le ricette non hanno una pagina Spoonacular canonica raggiungibile solo dall'id: il link
// migliore è quello del sito originale della ricetta (sourceUrl, dai dettagli live dell'API) —
// l'URL fisso di Spoonacular resta solo un ripiego per quando l'API non risponde.
if ($kind === 'recipe' && !empty($apiDetails['source_url'])) {
    $externalUrl = $apiDetails['source_url'];
}

if (($artist['page_theme'] ?? 'colorful') === 'adminlte-profile') {
    echo renderAdminLteFanFavoriteDetailPage($artist, $slug, $kind, $item, $sameDayItems, $apiDetails, $isOwner, $isScheduledFuture, $isPreview);
    exit;
}

// Tema "Proof": stessa scheda della versione PA Italia, nello stile Proof (vedi fn_proof_item_pages.php).
if (in_array($artist['page_theme'] ?? '', ['proof', 'ostro'], true)) {
    $links = (!empty($cfg['external_label']) && $externalUrl) ? [[$cfg['external_label'], $externalUrl]] : [];
    echo renderProofItemPage($artist, $slug, ['id' => $itemId, 'title' => $name, 'back_label' => $cfg['label'], 'back_url' => '/' . $slug . '/' . $cfg['list_url_segment'], 'youtube_video_id' => $item['youtube_video_id'] ?? null, 'image' => $image, 'subtitle' => $kind === 'album' ? (string) ($item['album_artist_name'] ?? '') : '', 'date' => publishedAtLabel($item['publish_at'], $item['created_at'], $artist), 'note' => $note, 'links' => $links, 'canonical' => '/' . $slug . '/' . $cfg['list_url_segment'] . '/' . $itemId, 'description' => $note !== '' ? $note : $name]);
    exit;
}

if (isPaItalia($artist['page_theme'] ?? 'colorful')) {
    $links = (!empty($cfg['external_label']) && $externalUrl) ? [[$cfg['external_label'], $externalUrl]] : [];
    echo renderPaItaliaItemPage($artist, $slug, ['id' => $itemId, 'title' => $name, 'back_label' => $cfg['label'], 'back_url' => '/' . $slug . '/' . $cfg['list_url_segment'], 'youtube_video_id' => $item['youtube_video_id'] ?? null, 'image' => $image, 'subtitle' => $kind === 'album' ? (string) ($item['album_artist_name'] ?? '') : '', 'date' => publishedAtLabel($item['publish_at'], $item['created_at'], $artist), 'note' => $note, 'links' => $links, 'canonical' => '/' . $slug . '/' . $cfg['list_url_segment'] . '/' . $itemId, 'description' => $note !== '' ? $note : $name]);
    exit;
}

$pageUrl = siteUrl('/' . $slug . '/' . $cfg['list_url_segment'] . '/' . $itemId);
if (!(int) $item['is_public'] || $isScheduledFuture) {
    $pageUrl = withPreviewToken($pageUrl, $previewType, $itemId);
}
$ogDescription = $note !== '' ? $note : ($apiDetails['biography'] ?? $apiDetails['overview'] ?? ($artist['display_name'] . ' ama ' . $name . ' — scoprilo su ' . siteName()));
?>
<!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($name) ?> — <?= e($cfg['label']) ?> di <?= e($artist['display_name']) ?> — <?= e(siteName()) ?></title>
<meta name="description" content="<?= e(textExcerpt($ogDescription, 200)) ?>">

<!-- Open Graph / condivisione social -->
<meta property="og:type" content="website">
<meta property="og:title" content="<?= e($name) ?> — <?= e($cfg['label']) ?> di <?= e($artist['display_name']) ?>">
<meta property="og:description" content="<?= e(textExcerpt($ogDescription, 200)) ?>">
<meta property="og:url" content="<?= e(canonicalUrl($pageUrl)) ?>">
<meta property="og:site_name" content="<?= e(siteName()) ?>">
<?php if ($imageUrl): ?>
<meta property="og:image" content="<?= e($imageUrl) ?>">
<?php endif; ?>

<meta name="twitter:card" content="<?= $imageUrl ? 'summary_large_image' : 'summary' ?>">
<meta name="twitter:title" content="<?= e($name) ?> — <?= e($cfg['label']) ?> di <?= e($artist['display_name']) ?>">
<meta name="twitter:description" content="<?= e(textExcerpt($ogDescription, 200)) ?>">
<?php if ($imageUrl): ?><meta name="twitter:image" content="<?= e($imageUrl) ?>"><?php endif; ?>

<link rel="canonical" href="<?= e(canonicalUrl($pageUrl)) ?>">
<link rel="stylesheet" href="<?= assetUrl('/assets/css/style.css') ?>">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.5.1/css/all.min.css">
<style>:root { --accent: <?= e($artist['theme_color'] ?: '#6C5CE7') ?>; --accent-text: <?= e(getContrastTextColor($artist['theme_color'])) ?>; }</style>
<?= embedPrivacyScript($artist) ?>
<?= embedTrackingHead($artist) ?>
<?= embedGoogleAnalytics($artist) ?>
</head>
<body class="<?= e(getPageThemeClass($artist['page_theme'] ?? 'colorful')) ?>">
<?php if (str_starts_with($artist['page_theme'] ?? 'colorful', 'wave')): ?><?= renderWaveBackground($artist['theme_color'] ?? '#6C5CE7', $artist['page_theme']) ?><?php endif; ?>
<?php if (($artist['page_theme'] ?? 'colorful') === 'circuit'): ?><?= renderCircuitBackground($artist['theme_color'] ?? '#6C5CE7') ?><?php endif; ?>
<?php if (($artist['page_theme'] ?? 'colorful') === 'napoli'): ?><?= renderNapoliBackground() ?><?php endif; ?>
<?php if (($artist['page_theme'] ?? 'colorful') === 'cinemapop'): ?><?= renderCinemaPopBackground() ?><?php endif; ?>
<?php if (($artist['page_theme'] ?? 'colorful') === 'startrek'): ?><?= renderStarTrekBackground() ?><?php endif; ?>
<?php if (($artist['page_theme'] ?? 'colorful') === 'galactic'): ?><?= renderGalacticBackground() ?><?php endif; ?>
<?= embedTrackingBodyStart($artist) ?>
<div class="container">
  <?= publicProfileHeader($artist, $cfg['nav_key']) ?>

  <?php if (($isOwner || $isPreview) && (!(int) $item['is_public'] || $isScheduledFuture)): ?>
    <div class="card" style="border:1px solid #dc3545;color:#dc3545;">Questo elemento non è visibile al pubblico al momento (Solo io, o programmato per il futuro) — <?= e(previewNoticeSuffix($isOwner)) ?></div>
  <?php endif; ?>

  <div class="card" style="text-align:center;">
    <?php if ($imageUrl): ?>
      <?php if (($cfg['image_shape'] ?? 'circle') === 'book'): ?>
        <img src="<?= e($imageUrl) ?>" alt="<?= e($name) ?>"
             style="width:140px;height:190px;border-radius:8px;object-fit:cover;box-shadow:0 8px 24px rgba(0,0,0,0.18);margin-bottom:16px;">
      <?php elseif (($cfg['image_shape'] ?? 'circle') === 'square'): ?>
        <img src="<?= e($imageUrl) ?>" alt="<?= e($name) ?>"
             style="width:170px;height:170px;border-radius:14px;object-fit:cover;box-shadow:0 8px 24px rgba(0,0,0,0.18);margin-bottom:16px;">
      <?php else: ?>
        <img src="<?= e($imageUrl) ?>" alt="<?= e($name) ?>"
             style="width:160px;height:160px;border-radius:50%;object-fit:cover;box-shadow:0 8px 24px rgba(0,0,0,0.18);margin-bottom:16px;">
      <?php endif; ?>
    <?php endif; ?>
    <h1 style="font-size:22px;margin:0 0 4px;"><?= e($name) ?></h1>
    <p style="opacity:0.75;margin-top:0;">
      <?= e($cfg['label']) ?> di <?= e($artist['display_name']) ?>
      <?php if (!empty($apiDetails['authors'])): ?> · <?= e($apiDetails['authors']) ?><?php endif; ?>
      <?php if ($kind === 'album' && !empty($item['album_artist_name'])): ?> · <?= e($item['album_artist_name']) ?><?php endif; ?>
      <?php if ($kind === 'playlist' && !empty($apiDetails['owner'])): ?> · di <?= e($apiDetails['owner']) ?> su Spotify<?php endif; ?>
      <?php if (!empty($apiDetails['tracks_total'])): ?> · <?= (int) $apiDetails['tracks_total'] ?> brani<?php endif; ?>
      <?php if (!empty($apiDetails['release_date'])): ?> · <?= e(substr($apiDetails['release_date'], 0, 4)) ?><?php endif; ?>
      <?php if (!empty($apiDetails['known_for_department'])): ?> · <?= e($apiDetails['known_for_department']) ?><?php endif; ?>
      <?php if ($kind === 'recipe' && !empty($apiDetails['ready_in_minutes'])): ?> · <?= (int) $apiDetails['ready_in_minutes'] ?> min<?php endif; ?>
      <?php if ($kind === 'recipe' && !empty($apiDetails['servings'])): ?> · <?= (int) $apiDetails['servings'] ?> porzioni<?php endif; ?>
      <?php if ($kind === 'team' && !empty($apiDetails['league'])): ?> · <?= e($apiDetails['league']) ?><?php endif; ?>
      <?php if ($kind === 'team' && !empty($apiDetails['country'])): ?> · <?= e($apiDetails['country']) ?><?php endif; ?>
      <?php if ($kind === 'team' && !empty($apiDetails['founded_year'])): ?> · dal <?= e($apiDetails['founded_year']) ?><?php endif; ?>
      <?php if ($kind === 'footballer' && !empty($apiDetails['team'])): ?> · <?= e($apiDetails['team']) ?><?php endif; ?>
      <?php if ($kind === 'footballer' && !empty($apiDetails['position'])): ?> · <?= e($apiDetails['position']) ?><?php endif; ?>
      <?php if ($kind === 'footballer' && !empty($apiDetails['nationality'])): ?> · <?= e($apiDetails['nationality']) ?><?php endif; ?>
      <?php if ($kind === 'match' && !empty($apiDetails['league'])): ?> · <?= e($apiDetails['league']) ?><?php endif; ?>
      <?php if ($kind === 'match' && !empty($apiDetails['venue'])): ?> · <?= e($apiDetails['venue']) ?><?php endif; ?>
      <?php if ($kind === 'publication' && !empty($apiDetails['journal'])): ?> · <?= e($apiDetails['journal']) ?><?php endif; ?>
    </p>
    <small style="color:rgba(var(--text-rgb),0.6);"><?= e(publishedAtLabel($item['publish_at'], $item['created_at'], $artist)) ?></small>
    <?php if ($kind === 'album' && !empty($apiDetails['genres'])): ?>
      <p style="margin-top:2px;opacity:0.85;"><em><?= e(implode(', ', $apiDetails['genres'])) ?></em></p>
    <?php endif; ?>
    <?php if ($kind === 'playlist' && !empty($apiDetails['description'])): ?>
      <p style="text-align:left;margin-top:10px;opacity:0.9;"><?= nl2br(e(strip_tags($apiDetails['description']))) ?></p>
    <?php endif; ?>

    <?php if ($note !== ''): ?>
      <div class="card" style="text-align:left;margin-top:14px;">
        <strong>Perché <?= e($artist['display_name']) ?> lo ama</strong>
        <p style="margin:6px 0 0;"><?= nl2br(e($note)) ?></p>
      </div>
    <?php endif; ?>

    <?php if (!empty($apiDetails['genres'])): ?>
      <p style="margin-top:14px;opacity:0.85;"><em><?= e(implode(', ', $apiDetails['genres'])) ?></em></p>
    <?php endif; ?>
    <?php if (!empty($apiDetails['overview'])): ?>
      <p style="text-align:left;margin-top:10px;opacity:0.9;"><?= nl2br(e($apiDetails['overview'])) ?></p>
    <?php elseif (!empty($apiDetails['biography'])): ?>
      <p style="text-align:left;margin-top:10px;opacity:0.9;"><?= nl2br(e(textExcerpt($apiDetails['biography'], 500))) ?></p>
    <?php endif; ?>
    <?php if ($kind === 'recipe' && !empty($apiDetails['ingredients'])): ?>
      <div class="card" style="text-align:left;margin-top:14px;">
        <strong>Ingredienti</strong>
        <ul style="margin:6px 0 0;padding-left:20px;">
          <?php foreach ($apiDetails['ingredients'] as $ing): ?><li><?= e($ing) ?></li><?php endforeach; ?>
        </ul>
      </div>
    <?php endif; ?>
    <?php if ($kind === 'team' && !empty($apiDetails['stadium'])): ?>
      <p style="color:rgba(var(--text-rgb),0.6);font-size:13.5px;margin-top:10px;">📍 <?= e($apiDetails['stadium']) ?></p>
    <?php endif; ?>
    <?php if ($kind === 'team' && !empty($apiDetails['next_event'])): ?>
      <div class="card" style="text-align:left;margin-top:14px;">
        <strong>Prossima partita</strong>
        <p style="margin:6px 0 0;"><?= e($apiDetails['next_event']) ?></p>
      </div>
    <?php endif; ?>
    <?php if ($kind === 'footballer' && !empty($apiDetails['born'])): ?>
      <?php // Data di nascita pura (senza orario): niente conversione di fuso orario qui, vedi commento sull'equivalente AdminLTE. ?>
      <p style="color:rgba(var(--text-rgb),0.6);font-size:13.5px;margin-top:10px;">🎂 Nato il <?= e(date('d/m/Y', strtotime($apiDetails['born']))) ?></p>
    <?php endif; ?>
    <?php if ($kind === 'match'): ?>
      <div class="card" style="text-align:center;margin-top:14px;">
        <?php if (!empty($apiDetails['result'])): ?>
          <div style="font-size:19px;font-weight:700;"><?= e($apiDetails['home_team']) ?> <?= e($apiDetails['result']) ?> <?= e($apiDetails['away_team']) ?></div>
        <?php else: ?>
          <div style="opacity:0.75;">Partita in programma</div>
        <?php endif; ?>
        <?php if (!empty($apiDetails['match_date'])): ?><small style="color:rgba(var(--text-rgb),0.6);"><?= e(trim($apiDetails['match_date'])) ?></small><?php endif; ?>
      </div>
    <?php endif; ?>

    <p style="margin-top:16px;"><a href="<?= e($externalUrl) ?>" target="_blank" rel="noopener" class="btn small"><?= e($cfg['external_label']) ?></a></p>
  </div>

  <?php if ($sameDayItems): ?>
    <div class="section-title" style="text-align:center;color:rgba(var(--text-rgb),0.6);margin:22px 0 10px;">
      Altri di questa giornata (<?= count($sameDayItems) ?>)
    </div>
    <?php foreach ($sameDayItems as $s): ?>
      <?php
        // Stessa grafica del post principale sopra (foto, titolo, nota) — niente però le info
        // live dall'API esterna (generi, biografia...) per ciascun elemento della giornata: qui
        // richiederebbe una chiamata API in più per ogni elemento a ogni visita della pagina,
        // rischioso per i limiti di quota (vedi Spotify) per un dettaglio secondario.
        $sName = $s[$cfg['name_col']];
        $sImage = $s['image_path'] ?: ($s[$cfg['image_col']] ?? null);
        $sImageUrl = $sImage ? (str_starts_with($sImage, 'http') ? $sImage : siteUrl($sImage)) : null;
        $sNote = trim($s['note'] ?? '');
        $sExternalUrl = $cfg['external_url'] . $s[$cfg['external_id_col']];
      ?>
      <div class="card" style="text-align:center;">
        <a href="/<?= e($slug) ?>/<?= e($cfg['list_url_segment']) ?>/<?= (int) $s['id'] ?>" style="text-decoration:none;color:inherit;">
          <?php if ($sImageUrl): ?>
            <?php if (($cfg['image_shape'] ?? 'circle') === 'book'): ?>
              <img src="<?= e($sImageUrl) ?>" alt="<?= e($sName) ?>"
                   style="width:140px;height:190px;border-radius:8px;object-fit:cover;box-shadow:0 8px 24px rgba(0,0,0,0.18);margin-bottom:16px;">
            <?php elseif (($cfg['image_shape'] ?? 'circle') === 'square'): ?>
              <img src="<?= e($sImageUrl) ?>" alt="<?= e($sName) ?>"
                   style="width:170px;height:170px;border-radius:14px;object-fit:cover;box-shadow:0 8px 24px rgba(0,0,0,0.18);margin-bottom:16px;">
            <?php else: ?>
              <img src="<?= e($sImageUrl) ?>" alt="<?= e($sName) ?>"
                   style="width:160px;height:160px;border-radius:50%;object-fit:cover;box-shadow:0 8px 24px rgba(0,0,0,0.18);margin-bottom:16px;">
            <?php endif; ?>
          <?php endif; ?>
          <h2 style="font-size:20px;margin:0 0 4px;"><?= e($sName) ?></h2>
          <p style="opacity:0.75;margin-top:0;">
            <?= e($cfg['label']) ?> di <?= e($artist['display_name']) ?>
            <?php if ($kind === 'album' && !empty($s['album_artist_name'])): ?> · <?= e($s['album_artist_name']) ?><?php endif; ?>
          </p>
          <small style="color:rgba(var(--text-rgb),0.6);"><?= e(publishedAtLabel($s['publish_at'], $s['created_at'], $artist)) ?></small>
        </a>
        <?php if ($sNote !== ''): ?>
          <div class="card" style="text-align:left;margin-top:14px;">
            <strong>Perché <?= e($artist['display_name']) ?> lo ama</strong>
            <p style="margin:6px 0 0;"><?= nl2br(e($sNote)) ?></p>
          </div>
        <?php endif; ?>
        <p style="margin-top:16px;"><a href="<?= e($sExternalUrl) ?>" target="_blank" rel="noopener" class="btn small"><?= e($cfg['external_label']) ?></a></p>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>

  <p><a href="/<?= e($slug) ?>/<?= e($cfg['list_url_segment']) ?>">← Tutti gli elementi di <?= e(strtolower($cfg['label'])) ?> di <?= e($artist['display_name']) ?></a></p>
</div>
<?= renderFloatingButtons() ?>
<?= renderSiteFooterBar($artist) ?>
</body>
</html>
