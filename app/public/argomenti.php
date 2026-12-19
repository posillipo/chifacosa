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

if (!isPaItalia($artist['page_theme'] ?? 'colorful') && !in_array($artist['page_theme'] ?? '', ['proof', 'ostro'], true)) {
    header('Location: /' . $slug . '/blog', true, 302);
    exit;
}

echo in_array($artist['page_theme'] ?? '', ['proof', 'ostro'], true) ? renderProofArgomentiPage($artist, $slug) : renderPaItaliaArgomentiPage($artist, $slug);
