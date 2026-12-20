<?php
require_once __DIR__ . '/../src/functions.php';
require_once __DIR__ . '/../src/api_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    apiError(405, 'Metodo non permesso, usa POST.');
}

$auth = authenticateApiRequest();
$data = apiReadJsonBody();
apiRequireAuthor($auth, $data);

$validated = apiValidateBlogPostPayload($data, false);
if ($validated['error'] !== null) {
    apiError(422, $validated['error'], $auth['token_id'], $auth['user_id']);
}
$v = $validated['values'];

if (empty($v['title']) || empty($v['content'])) {
    apiError(422, 'I campi "title" e "content" sono obbligatori.', $auth['token_id'], $auth['user_id']);
}

$coverPath = null;
$imageWarning = null;
if (!empty($v['image_url'])) {
    $downloaded = downloadImageFromUrlAsCover($v['image_url'], $auth['slug']);
    if ($downloaded === null) {
        $imageWarning = 'Non è stato possibile scaricare "image_url": l\'articolo è stato creato senza copertina.';
    } else {
        $coverPath = $downloaded['image_path'];
    }
}

$coverVideoPath = null;
if (!empty($v['cover_video_url'])) {
    require_once __DIR__ . '/../src/videos.php';
    $vid = blogCoverVideoFromUrl($v['cover_video_url'], $auth['slug']);
    if (isset($vid['error'])) {
        $imageWarning = 'Non è stato possibile scaricare "cover_video_url" (' . $vid['error'] . '): l\'articolo è stato creato senza copertina.';
    } else {
        $coverVideoPath = $vid['video_path'];
        $coverPath = $vid['poster_path'];
    }
}

$categoryIds = !empty($v['categories']) ? apiResolveOrCreateBlogCategories($auth['user_id'], $v['categories']) : [];
$isDraft = ($v['status'] ?? '') === 'draft';
$publishedAt = $isDraft ? null : ($v['published_at'] ?? date('Y-m-d H:i:s'));
$excerpt = textExcerpt($v['content'], 200);
$slug = generateUniquePostSlug($auth['user_id'], $v['title']);

// Firma: token (integrazione) + eventuale nome dichiarato dall'IA nel campo "author".
$createdBy = apiAuthorSignature($auth, $data);
$stmt = getDB()->prepare('INSERT INTO blog_posts (user_id, title, slug, excerpt, content, cover_path, cover_video_path, tags, published_at, in_feed, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
$stmt->execute([$auth['user_id'], $v['title'], $slug, $excerpt, $v['content'], $coverPath, $coverVideoPath, $v['tags'] ?? null, $publishedAt, $v['in_feed'] ?? 1, $createdBy]);
$postId = (int) getDB()->lastInsertId();

if ($categoryIds) {
    $insCat = getDB()->prepare('INSERT INTO blog_post_categories (post_id, category_id) VALUES (?,?)');
    foreach ($categoryIds as $cid) {
        $insCat->execute([$postId, $cid]);
    }
}

// Stessa regola della dashboard (dashboard_blog_new.php): niente notifica ai follower se
// l'articolo è programmato per il futuro.
if (!$isDraft && strtotime($publishedAt) <= time()) {
    $stmt = getDB()->prepare('SELECT display_name, slug FROM profiles p JOIN users u ON u.id = p.user_id WHERE p.user_id = ?');
    $stmt->execute([$auth['user_id']]);
    $profileRow = $stmt->fetch();
    if ($profileRow) {
        $postUrl = siteUrl(blogPostUrl($profileRow['slug'], ['published_at' => $publishedAt, 'slug' => $slug]));
        notifyFollowersNewContent($auth['user_id'], $profileRow['display_name'], $profileRow['slug'], 'blog', $v['title'], $postUrl);

        require_once __DIR__ . '/../src/telegram.php';
        telegramAutoPublishIfEnabled($auth['user_id'], 'blog', [
            'title' => $v['title'],
            'body' => $v['content'],
            'image_url' => $coverPath,
            'public_url' => $postUrl,
        ]);
    }
}

$response = [
    'success' => true,
    'post_id' => $postId,
    'message' => $isDraft ? 'Bozza salvata (non pubblicata).' : 'Articolo creato' . (strtotime($publishedAt) > time() ? ' e schedulato.' : '.'),
    'scheduled_for' => (!$isDraft && strtotime($publishedAt) > time()) ? apiFormatDateTimeRome($publishedAt) : null,
];
if ($imageWarning) {
    $response['warning'] = $imageWarning;
}

apiRespond(201, $response, $auth['token_id'], $auth['user_id']);
