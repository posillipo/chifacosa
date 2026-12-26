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

$isAdminLte = ($artist['page_theme'] ?? 'colorful') === 'adminlte-profile';
$sql = 'SELECT * FROM favorite_tracks WHERE user_id=? AND is_public = 1 AND (publish_at IS NULL OR publish_at <= NOW()) ORDER BY sort_order DESC, id DESC' . ($isAdminLte ? ' LIMIT 20' : '');
$tracks = getDB()->prepare($sql);
$tracks->execute([$artist['id']]);
$tracks = $tracks->fetchAll();

if (isPaItalia($artist['page_theme'] ?? 'colorful')) {
    echo renderPaItaliaBraniList($artist, $slug, $tracks);
    exit;
}

if ($isAdminLte) {
    echo renderAdminLteBraniListPage($artist, $slug, $tracks);
    exit;
}

$pageUrl = siteUrl('/' . $slug . '/brani');
?>
<!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Brani che amo di <?= e($artist['display_name']) ?> — <?= e(siteName()) ?></title>
<meta property="og:type" content="website">
<meta property="og:title" content="Brani che amo di <?= e($artist['display_name']) ?>">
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
  <?= publicProfileHeader($artist, 'brani') ?>

  <?php if (!$tracks): ?>
    <div class="card">Nessun brano aggiunto ancora.</div>
  <?php endif; ?>

  <?php foreach ($tracks as $t): ?>
    <div class="card" style="display:flex;gap:14px;align-items:center;">
      <a href="/<?= e($slug) ?>/brani/<?= (int) $t['id'] ?>/scheda"
         style="display:flex;gap:14px;align-items:center;text-decoration:none;color:inherit;flex:1;min-width:0;">
        <?php if ($t['track_image']): ?>
          <img src="<?= e($t['track_image']) ?>" alt="<?= e($t['track_name']) ?>"
               style="width:72px;height:72px;border-radius:10px;object-fit:cover;flex-shrink:0;">
        <?php else: ?>
          <div style="width:72px;height:72px;border-radius:10px;opacity:0.15;background:currentColor;flex-shrink:0;"></div>
        <?php endif; ?>
        <div style="flex:1;min-width:0;">
          <strong><?= e($t['track_name']) ?></strong><br>
          <small style="opacity:0.7;"><?= e($t['artist_name']) ?></small><br>
          <?php $trackStats = getTrackRatingStats((int) $t['id']); ?>
          <small><?= renderCromeRating($trackStats['avg']) ?><?php if ($trackStats['count'] > 0): ?> <span style="opacity:0.55;">(<?= $trackStats['count'] ?>)</span><?php endif; ?></small><br>
          <small style="opacity:0.6;"><?= e(publishedAtLabel($t['publish_at'], $t['created_at'], $artist)) ?></small>
        </div>
        <i class="fa-brands fa-spotify" style="color:#1DB954;font-size:22px;flex-shrink:0;"></i>
      </a>
      <div style="display:flex;align-items:center;gap:10px;flex-shrink:0;">
        <?php if (!empty($t['lyrics'])): ?>
          <a href="/<?= e($slug) ?>/brani/<?= (int) $t['id'] ?>/testo" title="Testo e ascolto" style="font-size:19px;color:inherit;">📝</a>
        <?php endif; ?>
        <a href="/<?= e($slug) ?>/brani/<?= (int) $t['id'] ?>/votazioni" title="Vota questo brano" style="font-size:24px;color:var(--accent);line-height:1;">★</a>
      </div>
    </div>
  <?php endforeach; ?>
</div>
<?= renderFloatingButtons() ?>
<?= renderSiteFooterBar($artist) ?>
</body>
</html>
