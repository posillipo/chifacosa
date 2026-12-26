<?php
session_start();
require_once __DIR__ . '/../src/functions.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$slug = $_GET['slug'] ?? '';
$stmt = getDB()->prepare('SELECT u.id, u.slug, u.account_type, p.display_name, p.avatar_path, p.theme_color, p.page_theme, p.dashboard_theme, p.spotify_artist_id, p.spotify_show_id, p.genere, p.youtube_channel_id, p.privacy_tracking_settings
                          FROM users u JOIN profiles p ON p.user_id = u.id
                          WHERE u.slug = ? AND u.is_active = 1');
$stmt->execute([$slug]);
$artist = $stmt->fetch();

if (!$artist) {
    http_response_code(404);
    exit('Pagina non trovata.');
}

// Un evento "perpetuo" (nessuna data di fine, es. ricorrente ogni settimana) resta sempre tra i
// prossimi eventi, indipendentemente da event_date — vedi eventScheduleLabel() in functions.php.
$isAdminLte = adminLteFamilyTheme($artist);

// provincia (opzionale): filtro cliccabile dal widget "Eventi per provincia" della colonna destra
// (renderAdminLteEventiByProvinciaCard()) — stesso valore esatto salvato in dashboard_events.php,
// confronto diretto (non LIKE), niente normalizzazione maiuscole/minuscole.
$provinciaFilter = trim((string) ($_GET['provincia'] ?? ''));
// città (opzionale): secondo filtro della pagina (menu in alto), combinabile con la provincia; confronto esatto.
$cittaFilter = trim((string) ($_GET['citta'] ?? ''));

$sql = 'SELECT * FROM events WHERE user_id=? AND (event_date >= NOW() OR is_perpetual = 1) AND (publish_at IS NULL OR publish_at <= NOW())';
$params = [$artist['id']];
if ($provinciaFilter !== '') {
    $sql .= ' AND provincia = ?';
    $params[] = $provinciaFilter;
}
if ($cittaFilter !== '') {
    $sql .= ' AND city = ?';
    $params[] = $cittaFilter;
}
$sql .= ' ORDER BY is_perpetual DESC, event_date ASC' . ($isAdminLte ? ' LIMIT 20' : '');
$events = getDB()->prepare($sql);
$events->execute($params);
$events = $events->fetchAll();

// Eventi già passati della stessa provincia: spariscono dall'elenco principale appena scaduti,
// ma restano consultabili sotto un separatore solo quando si sta filtrando per provincia.
$expiredEvents = [];
if (($isAdminLte || isPaItalia($artist['page_theme'] ?? 'colorful')) && ($provinciaFilter !== '' || $cittaFilter !== '')) {
    $expSql = 'SELECT * FROM events WHERE user_id=? AND event_date < NOW() AND is_perpetual = 0 AND (publish_at IS NULL OR publish_at <= NOW())';
    $expParams = [$artist['id']];
    if ($provinciaFilter !== '') { $expSql .= ' AND provincia = ?'; $expParams[] = $provinciaFilter; }
    if ($cittaFilter !== '') { $expSql .= ' AND city = ?'; $expParams[] = $cittaFilter; }
    $expiredStmt = getDB()->prepare($expSql . ' ORDER BY event_date DESC LIMIT 20');
    $expiredStmt->execute($expParams);
    $expiredEvents = $expiredStmt->fetchAll();
}

// Tema "PA Italia": elenco eventi con card istituzionali (vedi fn_pa_italia.php).
if (isPaItalia($artist['page_theme'] ?? 'colorful')) {
    require_once __DIR__ . '/../src/event_geo.php';
    echo renderPaItaliaEventsPage($artist, $slug, $events, $provinciaFilter !== '' ? $provinciaFilter : null, $cittaFilter, $expiredEvents, eventMapPoints((int) $artist['id'], $artist, $provinciaFilter !== '' ? $provinciaFilter : null, $cittaFilter !== '' ? $cittaFilter : null), eventFilterOptions((int) $artist['id']));
    exit;
}

if ($isAdminLte) {
    require_once __DIR__ . '/../src/event_geo.php';
    echo renderAdminLteEventiListPage($artist, $slug, $events, $provinciaFilter !== '' ? $provinciaFilter : null, $expiredEvents, eventMapPoints((int) $artist['id'], $artist, $provinciaFilter !== '' ? $provinciaFilter : null, $cittaFilter !== '' ? $cittaFilter : null), $cittaFilter, eventFilterOptions((int) $artist['id']));
    exit;
}

$pageUrl = siteUrl('/' . $slug . '/eventi');
?>
<!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Eventi di <?= e($artist['display_name']) ?> — <?= e(siteName()) ?></title>
<meta property="og:type" content="website">
<meta property="og:title" content="Eventi di <?= e($artist['display_name']) ?>">
<meta property="og:url" content="<?= e(canonicalUrl($pageUrl)) ?>">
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
  <?= publicProfileHeader($artist, 'eventi') ?>

  <?php if (!$events): ?>
    <div class="card">Nessun evento in programma al momento.</div>
  <?php endif; ?>

  <?php foreach ($events as $i => $ev): ?>
    <a href="/<?= e($slug) ?>/eventi/<?= (int)$ev['id'] ?>" class="color-link-btn"
       style="background:<?= e(COLORFUL_PALETTE[$i % count(COLORFUL_PALETTE)]) ?>;">
      <?php if ($ev['cover_path']): ?>
        <img src="/<?= e($ev['cover_path']) ?>" class="btn-cover-icon">
      <?php endif; ?>
      <small style="display:block;opacity:.75;"><?= e(formatLocalDateTime($ev['event_date'], $artist)) ?></small>
      <strong style="display:block;"><?= e($ev['title']) ?></strong>
      <?php if ($ev['venue'] || $ev['city']): ?>
        <small style="opacity:.75;"><?= e($ev['venue']) ?><?= $ev['venue'] && $ev['city'] ? ', ' : '' ?><?= e($ev['city']) ?></small>
      <?php endif; ?>
      <?php $scheduleLabel = eventScheduleLabel($ev['recurrence'] ?? 'none', (bool) ($ev['is_perpetual'] ?? false)); ?>
      <?php if ($scheduleLabel): ?>
        <small style="display:block;font-weight:700;"><i class="fa-solid fa-repeat"></i> <?= e($scheduleLabel) ?></small>
      <?php endif; ?>
    </a>
  <?php endforeach; ?>
</div>
<?= renderFloatingButtons() ?>
<?= renderSiteFooterBar($artist) ?>
</body>
</html>
