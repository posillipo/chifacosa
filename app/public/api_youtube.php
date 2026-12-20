<?php
require_once __DIR__ . '/../src/functions.php';
require_once __DIR__ . '/../src/api_helpers.php';
require_once __DIR__ . '/../src/youtube.php';

// Video YouTube via token Bearer (stesse regole dell'interfaccia web):
//   GET  /api/v1/youtube/search?q=...         cerca per titolo o accetta link/ID (max 8 risultati)
//   GET  /api/v1/youtube/che-amo              elenco "Video che amo" (anche nascosti)
//   POST /api/v1/youtube/che-amo              {youtube, note?, is_public?} aggiunge un video
//   POST /api/v1/youtube/che-amo-remove       {id} rimuove un video
//   POST /api/v1/youtube/timeline             {youtube, testo?, visibility?} pubblica un post con il video

$action = (string) ($_GET['action'] ?? '');
$method = $_SERVER['REQUEST_METHOD'];

$auth = authenticateApiRequest();
$uid = (int) $auth['user_id'];
$tid = $auth['token_id'];

function ytApiVideoFromBody(array $d, int $tid, int $uid): array {
    $vid = youtubeVideoIdFromInput((string) ($d['youtube'] ?? ''));
    if (!$vid) {
        apiError(422, 'Il campo "youtube" deve contenere un link o un ID di video YouTube.', $tid, $uid);
    }
    $found = youtubeVideoById($vid);
    if (!$found) {
        apiError(404, 'Video YouTube non trovato (o chiave API non configurata sul sito).', $tid, $uid);
    }
    return $found[0];
}

if ($action === 'search') {
    if ($method !== 'GET') { apiError(405, 'Metodo non consentito.', $tid, $uid); }
    $q = trim((string) ($_GET['q'] ?? ''));
    if (mb_strlen($q) < 2) { apiError(422, 'Il parametro "q" deve avere almeno 2 caratteri.', $tid, $uid); }
    apiRespond(200, ['success' => true, 'results' => youtubeSearchVideos(mb_substr($q, 0, 100), 8)], $tid, $uid);
}

if ($action === 'che-amo-list') {
    if ($method !== 'GET') { apiError(405, 'Metodo non consentito.', $tid, $uid); }
    $st = getDB()->prepare('SELECT * FROM fan_favorite_videos WHERE user_id = ? ORDER BY sort_order DESC, id DESC');
    $st->execute([$uid]);
    $items = array_map(fn($r) => [
        'id' => (int) $r['id'], 'youtube_video_id' => $r['youtube_video_id'], 'title' => $r['video_title'],
        'channel' => $r['video_channel'], 'thumbnail' => $r['video_thumb'], 'note' => $r['note'],
        'is_public' => (bool) $r['is_public'], 'url' => siteUrl('/' . $auth['slug'] . '/video-che-amo/' . (int) $r['id']),
    ], $st->fetchAll());
    apiRespond(200, ['success' => true, 'items' => $items], $tid, $uid);
}

if ($action === 'che-amo') {
    if ($method !== 'POST') { apiError(405, 'Metodo non consentito.', $tid, $uid); }
    $d = apiReadJsonBody();
    $v = ytApiVideoFromBody($d, $tid, $uid);
    $note = trim((string) ($d['note'] ?? ''));
    $isPublic = array_key_exists('is_public', $d) ? (bool) $d['is_public'] : true;
    getDB()->prepare('INSERT INTO fan_favorite_videos (user_id, youtube_video_id, video_title, video_channel, video_thumb, note, is_public, sort_order)
        VALUES (?, ?, ?, ?, ?, ?, ?, (SELECT n FROM (SELECT COALESCE(MAX(sort_order),0)+1 AS n FROM fan_favorite_videos WHERE user_id=?) t))
        ON DUPLICATE KEY UPDATE video_title = VALUES(video_title), video_channel = VALUES(video_channel), video_thumb = VALUES(video_thumb)')
        ->execute([$uid, $v['video_id'], mb_substr($v['title'], 0, 200), $v['channel'] ?: null, $v['thumbnail'] ?: null, $note !== '' ? $note : null, $isPublic ? 1 : 0, $uid]);
    apiRespond(201, ['success' => true, 'youtube_video_id' => $v['video_id'], 'title' => $v['title']], $tid, $uid);
}

if ($action === 'che-amo-remove') {
    if ($method !== 'POST') { apiError(405, 'Metodo non consentito.', $tid, $uid); }
    $d = apiReadJsonBody();
    $st = getDB()->prepare('DELETE FROM fan_favorite_videos WHERE id = ? AND user_id = ?');
    $st->execute([(int) ($d['id'] ?? 0), $uid]);
    apiRespond(200, ['success' => true, 'deleted' => $st->rowCount() > 0], $tid, $uid);
}

if ($action === 'timeline') {
    if ($method !== 'POST') { apiError(405, 'Metodo non consentito.', $tid, $uid); }
    $d = apiReadJsonBody();
    $v = ytApiVideoFromBody($d, $tid, $uid);
    $testo = trim((string) ($d['testo'] ?? ''));
    $visibility = in_array(($d['visibility'] ?? 'public'), ['public', 'private', 'draft'], true) ? $d['visibility'] : 'public';
    getDB()->prepare('INSERT INTO timeline_posts (user_id, testo, visibility, in_feed, youtube_video_id, youtube_title, youtube_thumb, source)
        VALUES (?, ?, ?, 1, ?, ?, ?, ?)')
        ->execute([$uid, $testo !== '' ? $testo : null, $visibility, $v['video_id'], mb_substr($v['title'], 0, 200), $v['thumbnail'] ?: null, 'api']);
    $id = (int) getDB()->lastInsertId();
    apiRespond(201, ['success' => true, 'id' => $id, 'youtube_video_id' => $v['video_id'], 'url' => siteUrl('/' . $auth['slug'] . '/timeline/' . $id)], $tid, $uid);
}

apiError(404, 'Azione non valida.', $tid, $uid);
