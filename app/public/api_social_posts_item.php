<?php
require_once __DIR__ . '/../src/functions.php';
require_once __DIR__ . '/../src/api_helpers.php';

$auth = authenticateApiRequest();

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    apiError(400, 'ID post mancante o non valido.', $auth['token_id'], $auth['user_id']);
}

$stmt = getDB()->prepare('SELECT * FROM timeline_posts WHERE id = ? AND user_id = ?');
$stmt->execute([$id, $auth['user_id']]);
$post = $stmt->fetch();
if (!$post) {
    apiError(404, 'Post non trovato.', $auth['token_id'], $auth['user_id']);
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    apiRespond(200, ['success' => true, 'data' => apiSerializePost($post, $auth['slug'])], $auth['token_id'], $auth['user_id']);
}

// POST /social-posts/{id}/photos: aggiunge foto in coda, anche a un post già pubblicato.
if (($_GET['op'] ?? '') === 'photos') {
    if ($method !== 'POST') {
        apiError(405, 'Metodo non permesso, usa POST.', $auth['token_id'], $auth['user_id']);
    }
    $data = apiReadJsonBody();
    $check = apiValidateTimelineImageUrls($data['image_urls'] ?? null);
    if ($check['error'] !== null || !$check['urls']) {
        apiError(422, $check['error'] ?? 'Fornisci almeno una foto in "image_urls".', $auth['token_id'], $auth['user_id']);
    }
    if (!empty($post['youtube_video_id'])) {
        apiError(409, 'Questo post contiene un video YouTube: non si possono aggiungere foto.', $auth['token_id'], $auth['user_id']);
    }
    $current = ($post['image_path'] ? 1 : 0) + count(getTimelinePostPhotos($id));
    if ($current + count($check['urls']) > TIMELINE_MAX_PHOTOS) {
        apiError(422, 'Un post può avere al massimo ' . TIMELINE_MAX_PHOTOS . " foto: questo ne ha già $current.", $auth['token_id'], $auth['user_id']);
    }
    $dl = apiDownloadTimelinePhotos($check['urls'], $auth['slug']);
    if (!$dl['photos']) {
        apiError(422, 'Nessuna foto scaricata: controlla che gli URL siano immagini pubbliche.', $auth['token_id'], $auth['user_id']);
    }
    $append = [];
    foreach ($dl['photos'] as $photo) {
        if (!$post['image_path']) {
            getDB()->prepare('UPDATE timeline_posts SET image_path = ?, image_thumb_path = ? WHERE id = ?')->execute([$photo['image_path'], $photo['thumb_path'] ?? null, $id]);
            $post['image_path'] = $photo['image_path'];
            continue;
        }
        $append[] = $photo['image_path'];
        deleteCoverFile($photo['thumb_path'] ?? null);
    }
    apiAppendTimelinePhotos($id, $append);
    $response = ['success' => true, 'message' => count($dl['photos']) . ' foto aggiunte.', 'data' => apiSerializePost($post, $auth['slug'])];
    if ($dl['failed']) {
        $response['warning'] = 'Foto non scaricate: ' . implode(', ', $dl['failed']);
    }
    apiRespond(200, $response, $auth['token_id'], $auth['user_id']);
}

if ($method === 'PUT') {
    $currentStatus = apiDerivePostStatus($post);
    if (!in_array($currentStatus, ['draft', 'scheduled'], true)) {
        apiError(409, 'Solo i post con status "draft" o "scheduled" possono essere modificati (questo è già "published").', $auth['token_id'], $auth['user_id']);
    }

    $data = apiReadJsonBody();
    $validated = apiValidateSocialPostPayload($data, true);
    if ($validated['error'] !== null) {
        apiError(422, $validated['error'], $auth['token_id'], $auth['user_id']);
    }
    $v = $validated['values'];

    // image_urls sostituisce tutte le foto del post; image_url solo la copertina.
    $photoWarning = null;
    if (!empty($v['image_urls'])) {
        $dl = apiDownloadTimelinePhotos($v['image_urls'], $auth['slug']);
        if (!$dl['photos']) {
            apiError(422, 'Nessuna foto scaricata da "image_urls": il post non è stato modificato.', $auth['token_id'], $auth['user_id']);
        }
        deleteCoverFile($post['image_path'] ?? null);
        deleteFeedShareImage($post['image_path'] ?? null);
        deleteCoverFile($post['image_thumb_path'] ?? null);
        foreach (getTimelinePostPhotos($id) as $old) {
            deleteCoverFile($old);
        }
        getDB()->prepare('DELETE FROM timeline_post_photos WHERE post_id = ?')->execute([$id]);
        $v['image_path'] = $dl['photos'][0]['image_path'];
        $v['image_thumb_path'] = $dl['photos'][0]['thumb_path'] ?? null;
        $extra = [];
        foreach (array_slice($dl['photos'], 1) as $photo) {
            $extra[] = $photo['image_path'];
            deleteCoverFile($photo['thumb_path'] ?? null);
        }
        apiAppendTimelinePhotos($id, $extra);
        if ($dl['failed']) {
            $photoWarning = 'Foto non scaricate: ' . implode(', ', $dl['failed']);
        }
    } elseif (array_key_exists('image_url', $v)) {
        $downloaded = downloadImageFromUrlAsCover($v['image_url'], $auth['slug']);
        if ($downloaded === null) {
            apiError(422, 'Non è stato possibile scaricare la nuova "image_url".', $auth['token_id'], $auth['user_id']);
        }
        deleteCoverFile($post['image_path'] ?? null);
        deleteCoverFile($post['image_thumb_path'] ?? null);
        $v['image_path'] = $downloaded['image_path'];
        $v['image_thumb_path'] = $downloaded['thumb_path'];
        unset($v['image_url']);
    }

    $columnMap = ['title', 'testo', 'hashtags', 'call_to_action', 'redirect_link', 'visibility', 'publish_at', 'image_path', 'image_thumb_path'];
    $sets = [];
    $params = [];
    foreach ($columnMap as $col) {
        if (array_key_exists($col, $v)) {
            $sets[] = "{$col} = ?";
            $params[] = $v[$col];
        }
    }
    if ($sets) {
        $params[] = $id;
        getDB()->prepare('UPDATE timeline_posts SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);
    }

    apiApplyAuthorOnUpdate('timeline_posts', (int) $id, $auth, $data);
    $stmt = getDB()->prepare('SELECT * FROM timeline_posts WHERE id = ?');
    $stmt->execute([$id]);
    $updated = $stmt->fetch();
    apiRespond(200, ['success' => true, 'data' => apiSerializePost($updated, $auth['slug'])] + ($photoWarning ? ['warning' => $photoWarning] : []), $auth['token_id'], $auth['user_id']);
}

if ($method === 'DELETE') {
    deleteCoverFile($post['image_path'] ?? null);
    deleteFeedShareImage($post['image_path'] ?? '');
    deleteCoverFile($post['image_thumb_path'] ?? null);
    foreach (getTimelinePostPhotos($id) as $extraPath) {
        deleteCoverFile($extraPath);
    }
    getDB()->prepare('DELETE FROM timeline_posts WHERE id = ? AND user_id = ?')->execute([$id, $auth['user_id']]);
    apiRespond(200, ['success' => true, 'message' => 'Post eliminato.'], $auth['token_id'], $auth['user_id']);
}

apiError(405, 'Metodo non permesso, usa GET, PUT o DELETE.', $auth['token_id'], $auth['user_id']);
