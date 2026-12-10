<?php
// Scroll infinito del Blog con il tema PA Italia: restituisce le card successive alla prima pagina,
// con gli stessi filtri (parola chiave, categorie, tag) della pagina Blog. Vedi renderPaItaliaBlogIndex().
require_once __DIR__ . '/../src/functions.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

const PA_BLOG_PAGE_SIZE = 12;

$slug = $_GET['slug'] ?? '';
$offset = max(0, (int) ($_GET['offset'] ?? 0));

$stmt = getDB()->prepare('SELECT u.id, u.slug, u.account_type, p.display_name, p.avatar_path, p.page_theme
                          FROM users u JOIN profiles p ON p.user_id = u.id
                          WHERE u.slug = ? AND u.is_active = 1');
$stmt->execute([$slug]);
$artist = $stmt->fetch();

if (!$artist || ($artist['page_theme'] ?? '') !== 'pa-italia') {
    http_response_code(404);
    echo json_encode(['html' => '', 'count' => 0]);
    exit;
}

$uid = (int) $artist['id'];
[$filterSql, $filterParams] = blogFilterSql(blogFilterFromRequest($uid, $_GET));
$stmt = getDB()->prepare('SELECT * FROM blog_posts WHERE user_id=? AND published_at <= NOW()' . $filterSql
    . ' ORDER BY published_at DESC LIMIT ' . PA_BLOG_PAGE_SIZE . ' OFFSET ' . $offset);
$stmt->execute(array_merge([$uid], $filterParams));
$posts = $stmt->fetchAll();

$html = '';
foreach ($posts as $p) {
    $html .= paItaliaListCard([
        'url' => blogPostUrl($slug, $p),
        'title' => $p['title'],
        'description' => $p['excerpt'] ?: textExcerpt($p['content'], 160),
        'img' => $p['cover_path'] ?: null,
        'date' => formatItalianDate($p['published_at'], $artist),
        'link' => "Leggi l'articolo",
    ]);
}

echo json_encode(['html' => $html, 'count' => count($posts)], JSON_UNESCAPED_UNICODE);
