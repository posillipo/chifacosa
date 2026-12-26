<?php
session_start();
require_once __DIR__ . '/../src/functions.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$slug = $_GET['slug'] ?? '';
$eventId = (int) ($_GET['id'] ?? 0);

$stmt = getDB()->prepare('SELECT u.slug, u.account_type, p.display_name, p.avatar_path, p.theme_color, p.page_theme, p.dashboard_theme, p.spotify_artist_id, p.spotify_show_id, p.genere, p.youtube_channel_id, p.privacy_tracking_settings, p.custom_feed_guid, p.custom_feed_guid_since, ev.*
                          FROM events ev
                          JOIN users u ON u.id = ev.user_id
                          JOIN profiles p ON p.user_id = u.id
                          WHERE u.slug = ? AND ev.id = ? AND u.is_active = 1 AND (ev.publish_at IS NULL OR ev.publish_at <= NOW())');
$stmt->execute([$slug, $eventId]);
$event = $stmt->fetch();

if (!$event) {
    http_response_code(404);
    exit('Evento non trovato.');
}

$artist = [
    'id' => $event['user_id'],
    'slug' => $slug,
    'display_name' => $event['display_name'],
    'avatar_path' => $event['avatar_path'],
    'spotify_artist_id' => $event['spotify_artist_id'],
    'spotify_show_id' => $event['spotify_show_id'],
    'account_type' => $event['account_type'] ?? 'band',
    'page_theme' => $event['page_theme'] ?? 'colorful',
    'genere' => $event['genere'],
    'youtube_channel_id' => $event['youtube_channel_id'],
    'privacy_tracking_settings' => $event['privacy_tracking_settings'] ?? null,
    'dashboard_theme' => $event['dashboard_theme'] ?? null,
];

$resMsg = $_GET['res_msg'] ?? '';
$resErr = ($_GET['res_err'] ?? '0') === '1';
$scheduleLabel = eventScheduleLabel($event['recurrence'] ?? 'none', (bool) ($event['is_perpetual'] ?? false));

// Tema "PA Italia": dettaglio evento con la veste istituzionale (vedi fn_pa_italia.php).
// Tema "Proof": stessa scheda della versione PA Italia, nello stile Proof (vedi fn_proof_item_pages.php).
if (in_array($artist['page_theme'] ?? '', ['proof', 'ostro'], true) && empty($_GET['classic'])) {
    echo renderProofEventDetail($artist, $slug, $event, $scheduleLabel);
    exit;
}

if (isPaItalia($artist['page_theme'] ?? 'colorful') && empty($_GET['classic'])) {
    echo renderPaItaliaEventDetail($artist, $slug, $event, $scheduleLabel);
    exit;
}

if (adminLteFamilyTheme($artist)) {
    echo renderAdminLteEventoDetailPage($artist, $slug, $event, $scheduleLabel, $resMsg, $resErr);
    exit;
}

$pageUrl = siteUrl('/' . $slug . '/eventi/' . $eventId);
$ogImage = $event['cover_path'] ? siteUrl($event['cover_path']) : ($event['avatar_path'] ? siteUrl($event['avatar_path']) : null);
$locationLine = trim(($event['venue'] ?: '') . ($event['venue'] && $event['city'] ? ', ' : '') . ($event['city'] ?: ''));
$ogDescription = trim($event['display_name'] . ' — ' . formatLocalDateTime($event['event_date'], $artist) . ($locationLine ? ' · ' . $locationLine : ''));
?>
<!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($event['title']) ?> — <?= e($event['display_name']) ?> — <?= e(siteName()) ?></title>
<meta name="description" content="<?= e($ogDescription) ?>">

<meta property="og:type" content="website">
<meta property="og:title" content="<?= e($event['title']) ?>">
<meta property="og:description" content="<?= e($ogDescription) ?>">
<meta property="og:url" content="<?= e(canonicalUrl($pageUrl)) ?>">
<meta property="og:site_name" content="<?= e(siteName()) ?>">
<?php if ($ogImage): ?>
<meta property="og:image" content="<?= e($ogImage) ?>">
<?php endif; ?>

<meta name="twitter:card" content="<?= $ogImage ? 'summary_large_image' : 'summary' ?>">
<meta name="twitter:title" content="<?= e($event['title']) ?>">
<meta name="twitter:description" content="<?= e($ogDescription) ?>">
<?php if ($ogImage): ?><meta name="twitter:image" content="<?= e($ogImage) ?>"><?php endif; ?>

<link rel="canonical" href="<?= e(canonicalUrl($pageUrl)) ?>">
<link rel="stylesheet" href="<?= assetUrl('/assets/css/style.css') ?>">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.5.1/css/all.min.css">
<style>:root { --accent: <?= e($event['theme_color'] ?: '#6C5CE7') ?>; --accent-text: <?= e(getContrastTextColor($event['theme_color'])) ?>; }</style>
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

  <div class="card" style="text-align:center;">
    <?php if ($event['cover_path']): ?>
      <div style="position:relative;display:inline-block;max-width:100%;margin:0 auto 16px;">
        <img src="/<?= e($event['cover_path']) ?>" alt="<?= e($event['title']) ?>"
             style="max-width:100%;max-height:480px;display:block;border-radius:16px;box-shadow:0 8px 24px rgba(0,0,0,0.18);">
        <?php if ($scheduleLabel): ?>
          <span style="position:absolute;top:10px;left:10px;background:var(--accent);color:var(--accent-text);font-size:12.5px;font-weight:700;padding:4px 12px;border-radius:999px;box-shadow:0 2px 6px rgba(0,0,0,0.3);">
            <i class="fa-solid fa-repeat"></i> <?= e($scheduleLabel) ?>
          </span>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <h1 style="font-size:22px;margin:0 0 6px;"><?= e($event['title']) ?></h1>
    <p style="color:rgba(var(--text-rgb),0.7);margin:0 0 4px;"><?= e(formatLocalDateTime($event['event_date'], $artist)) ?></p>
    <?php if ($locationLine): ?>
      <p style="color:rgba(var(--text-rgb),0.7);margin:0 0 12px;"><?= e($locationLine) ?></p>
    <?php endif; ?>
    <?php if ($scheduleLabel && !$event['cover_path']): ?>
      <p style="margin:0 0 12px;"><span style="background:var(--accent);color:var(--accent-text);font-size:12.5px;font-weight:700;padding:4px 12px;border-radius:999px;"><i class="fa-solid fa-repeat"></i> <?= e($scheduleLabel) ?></span></p>
    <?php endif; ?>
    <?php if (!empty($event['description'])): ?>
      <p style="text-align:left;color:rgba(var(--text-rgb),0.9);margin:0 0 16px;"><?= nl2br(e($event['description'])) ?></p>
    <?php endif; ?>
    <?php if ($event['ticket_url']): ?>
      <a class="btn" href="<?= e($event['ticket_url']) ?>" target="_blank" rel="noopener">Biglietti →</a>
    <?php endif; ?>
    <?= renderAddToCalendarLinks($event, $slug, $artist, 'btn secondary') ?>
  </div>

  <?php if ($resMsg): ?>
    <div class="alert <?= $resErr ? 'error' : 'success' ?>"><?= e($resMsg) ?></div>
  <?php endif; ?>

  <?php if ((int) $event['accepts_reservations'] === 1): ?>
    <div class="card">
      <div class="section-title" style="margin-top:0;">Prenota</div>
      <form method="post" action="/reserve_table.php">
        <?= csrfField() ?>
        <input type="hidden" name="slug" value="<?= e($slug) ?>">
        <input type="hidden" name="event_id" value="<?= (int) $eventId ?>">
        <label>Nome e cognome</label>
        <input type="text" name="guest_name" required>
        <label>Email</label>
        <input type="email" name="guest_email" required>
        <label>Telefono (facoltativo)</label>
        <input type="tel" name="guest_phone">
        <label>Numero di persone</label>
        <input type="number" name="party_size" min="1" max="50" value="2" required>
        <label>Note (facoltative)</label>
        <input type="text" name="notes" placeholder="es. seggiolone, allergie, ...">
        <label style="display:flex;align-items:center;gap:8px;font-weight:normal;margin:4px 0 16px;">
          <input type="checkbox" name="marketing_opt_in" value="1" style="width:auto;margin-bottom:0;">
          Voglio ricevere aggiornamenti su nuovi eventi e offerte da <?= e($event['display_name']) ?>
        </label>
        <?= renderTurnstileWidget() ?>
        <button type="submit" class="btn">Prenota</button>
      </form>
    </div>
  <?php endif; ?>

  <p><a href="/<?= e($slug) ?>/eventi">← Tutti gli eventi di <?= e($event['display_name']) ?></a></p>
</div>
<?= renderFloatingButtons() ?>
<?= renderSiteFooterBar($artist) ?>
</body>
</html>
