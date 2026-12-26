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

// Vetrina aggregata: le foto dei post Timeline (nessuna tabella propria, vedi
// getPublicTimelinePhotos()) più le copertine degli album pubblici — due contenuti diversi,
// una sola pagina.
$timelinePhotos = getPublicTimelinePhotos((int) $artist['id']);

$albums = getDB()->prepare("SELECT * FROM photo_albums WHERE user_id=? AND is_public = 1
    AND (publish_at IS NULL OR publish_at <= NOW()) ORDER BY sort_order DESC");
$albums->execute([$artist['id']]);
$albums = $albums->fetchAll();

if (isPaItalia($artist['page_theme'] ?? 'colorful')) {
    echo renderPaItaliaFotoPage($artist, $slug, $albums, $timelinePhotos);
    exit;
}

if (adminLteFamilyTheme($artist)) {
    echo renderAdminLteFotoPage($artist, $slug, $albums, $timelinePhotos);
    exit;
}

$pageUrl = siteUrl('/' . $slug . '/foto');
?>
<!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Foto di <?= e($artist['display_name']) ?> — <?= e(siteName()) ?></title>
<meta property="og:type" content="website">
<meta property="og:title" content="Foto di <?= e($artist['display_name']) ?>">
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
  <?= publicProfileHeader($artist, 'foto') ?>

  <?php if ($albums): ?>
    <div class="section-title" style="text-align:center;color:rgba(var(--text-rgb),0.6);margin:18px 0 10px;">
      Album (<?= count($albums) ?>)
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:12px;margin-bottom:24px;">
      <?php foreach ($albums as $al): ?>
        <a href="/<?= e($slug) ?>/album/<?= (int) $al['id'] ?>" class="card" style="text-align:center;text-decoration:none;color:inherit;padding:14px 8px;">
          <?php if ($al['cover_path']): ?>
            <img src="/<?= e($al['cover_path']) ?>" style="width:100%;aspect-ratio:1;border-radius:10px;object-fit:cover;margin-bottom:8px;">
          <?php endif; ?>
          <div style="font-weight:700;font-size:13px;"><i class="fa-solid fa-images"></i> <?= e($al['title']) ?></div>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($timelinePhotos): ?>
    <div class="section-title" style="text-align:center;color:rgba(var(--text-rgb),0.6);margin:18px 0 10px;">
      Foto (<?= count($timelinePhotos) ?>)
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(110px,1fr));gap:8px;">
      <?php foreach ($timelinePhotos as $i => $ph): ?>
        <a href="/<?= e($slug) ?>/timeline/<?= (int) $ph['post_id'] ?>" class="ig-grid-item" data-lightbox="foto-grid" data-index="<?= $i ?>">
          <img src="/<?= e($ph['photo']) ?>" alt="" loading="lazy" style="width:100%;aspect-ratio:1;border-radius:8px;object-fit:cover;">
        </a>
      <?php endforeach; ?>
    </div>

    <!-- Vista a tutto schermo delle foto qui sopra, navigabile con le frecce (mouse o tastiera) —
         una sola lightbox condivisa da tutta la griglia, aperta dal JS sulla foto cliccata. -->
    <div class="ig-lightbox" data-post="foto-grid">
      <button type="button" class="ig-lightbox-close" aria-label="Chiudi">✕</button>
      <div class="ig-lightbox-track">
        <?php foreach ($timelinePhotos as $ph): ?>
          <img src="/<?= e($ph['photo']) ?>" alt="" loading="lazy">
        <?php endforeach; ?>
      </div>
      <button type="button" class="ig-arrow ig-arrow-prev" aria-label="Foto precedente">‹</button>
      <button type="button" class="ig-arrow ig-arrow-next" aria-label="Foto successiva">›</button>
      <div class="ig-lightbox-counter"></div>
    </div>
  <?php endif; ?>

  <?php if (!$albums && !$timelinePhotos): ?>
    <div class="card">Nessuna foto ancora.</div>
  <?php endif; ?>

  <p style="margin-top:18px;"><a href="/<?= e($slug) ?>">← Torna alla pagina di <?= e($artist['display_name']) ?></a></p>
</div>
<?= renderFloatingButtons() ?>
<?= renderSiteFooterBar($artist) ?>

<?php if ($timelinePhotos): ?>
<link rel="stylesheet" href="<?= assetUrl('/assets/css/ig-carousel.css') ?>">
<script src="<?= assetUrl('/assets/js/ig-carousel.js') ?>"></script>
<?php endif; ?>
</body>
</html>
