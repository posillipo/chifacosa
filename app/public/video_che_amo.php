<?php
session_start();
require_once __DIR__ . '/../src/functions.php';

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// Elenco "Video che amo": video YouTube scelti dall'artista (solo quelli pubblici e già pubblicati).
$slug = $_GET['slug'] ?? '';
$stmt = getDB()->prepare('SELECT u.id, u.slug, u.account_type, p.display_name, p.avatar_path, p.theme_color, p.page_theme, p.dashboard_theme, p.spotify_artist_id, p.spotify_show_id, p.youtube_channel_id, p.privacy_tracking_settings, p.genere, p.custom_feed_guid, p.custom_feed_guid_since, p.bio
                          FROM users u JOIN profiles p ON p.user_id = u.id
                          WHERE u.slug = ? AND u.is_active = 1');
$stmt->execute([$slug]);
$artist = $stmt->fetch();

if (!$artist) {
    http_response_code(404);
    exit('Pagina non trovata.');
}

$stmt = getDB()->prepare('SELECT * FROM fan_favorite_videos WHERE user_id=? AND is_public = 1 AND (publish_at IS NULL OR publish_at <= NOW()) ORDER BY sort_order DESC, id DESC LIMIT 100');
$stmt->execute([$artist['id']]);
$favorites = $stmt->fetchAll();

if (isPaItalia($artist['page_theme'] ?? 'colorful')) {
    echo renderPaItaliaFanFavoritePage($artist, $slug, $favorites, 'video');
    exit;
}

// Gli altri temi usano la veste AdminLTE per le liste "che amo".
echo renderAdminLteFanFavoriteListPage($artist, $slug, $favorites, 'video');
