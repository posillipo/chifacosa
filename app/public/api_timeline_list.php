<?php
// GET /api/v1/timeline/list — tutti gli elementi del Feed della dashboard (dashboard_timeline.php) del
// profilo del token: post, blog, eventi, moduli Che Amo, album, video, offerte, servizi. Sola lettura.
// Filtri: type (anche più valori separati da virgola), status, from/to, author. Non considera la coda social.
require_once __DIR__ . '/../src/functions.php';
require_once __DIR__ . '/../src/api_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    apiError(405, 'Metodo non permesso, usa GET.');
}
$auth = authenticateApiRequest();
$uid = (int) $auth['user_id'];
$fail = fn(string $msg) => apiError(422, $msg, $auth['token_id'], $auth['user_id']);

$types = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) ($_GET['type'] ?? ''))))));
foreach ($types as $t) {
    if (!isset(PINNABLE_CONTENT_TYPES[$t])) {
        $fail('Il parametro "type" accetta: ' . implode(', ', array_keys(PINNABLE_CONTENT_TYPES)) . '.');
    }
}
$status = trim((string) ($_GET['status'] ?? ''));
if ($status === 'pending') {
    $status = 'draft';
}
if ($status !== '' && !in_array($status, ['draft', 'scheduled', 'published'], true)) {
    $fail('Il parametro "status" deve essere uno tra draft (o pending), scheduled, published.');
}
// Le date senza ora sono giorni interi, ora italiana.
$bounds = [];
foreach (['from' => '00:00:00', 'to' => '23:59:59'] as $k => $time) {
    $raw = trim((string) ($_GET[$k] ?? ''));
    if ($raw === '') {
        continue;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}(T.+)?$/', $raw)) {
        $fail("Il parametro \"$k\" deve essere una data YYYY-MM-DD (o ISO 8601).");
    }
    try {
        apiParseDate($raw);
        $bounds[$k] = (new DateTime(strlen($raw) === 10 ? "$raw $time" : $raw, new DateTimeZone('Europe/Rome')))->getTimestamp();
    } catch (Exception $e) {
        $fail("Il parametro \"$k\" non è una data valida (usa YYYY-MM-DD).");
    }
}
$author = mb_strtolower(trim((string) ($_GET['author'] ?? '')));
$withText = in_array((string) ($_GET['include_text'] ?? ''), ['1', 'true'], true);
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = min(100, max(1, (int) ($_GET['per_page'] ?? 20)));

// Righe complete delle tabelle di origine, per tipo e id.
$loadRows = function (array $items, ?array $cols) use ($uid): array {
    $ids = [];
    foreach ($items as $it) {
        $ids[$it['tipo']][] = (int) $it['item_id'];
    }
    $rows = [];
    foreach ($ids as $tipo => $list) {
        $select = $cols === null ? '*' : implode(', ', array_merge($cols,
            in_array($tipo, ['blog', 'pensiero', 'album_foto', 'servizio', 'evento', 'video'], true) ? ['created_by'] : [],
            $tipo === 'pensiero' ? ['visibility'] : []));
        foreach (array_chunk($list, 500) as $chunk) {
            $st = getDB()->prepare("SELECT $select FROM `" . PINNABLE_CONTENT_TYPES[$tipo]['table'] . '` WHERE user_id = ? AND id IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')');
            $st->execute(array_merge([$uid], $chunk));
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $rows[$tipo][(int) $r['id']] = $r;
            }
        }
    }
    return $rows;
};

$items = getTimelineFeedForUsers([$uid], 20000, 0, $uid);
if ($types) {
    $items = array_values(array_filter($items, fn($it) => in_array($it['tipo'], $types, true)));
}
$light = $loadRows($items, ['id', 'created_at']);
$out = [];
foreach ($items as $it) {
    $r = $light[$it['tipo']][(int) $it['item_id']] ?? [];
    $isDraft = $it['tipo'] === 'blog' ? empty($it['data']) : ($r['visibility'] ?? '') === 'draft';
    $it['_created'] = $r['created_at'] ?? null;
    $it['_author'] = $r['created_by'] ?? null;
    $it['_status'] = $isDraft ? 'draft' : (strtotime((string) $it['data']) > time() ? 'scheduled' : 'published');
    // Le bozze non hanno una data di pubblicazione: per filtro e ordine vale quella di creazione.
    $it['_ts'] = strtotime((string) ($isDraft ? $it['_created'] : $it['data']));
    if ($status !== '' && $it['_status'] !== $status) {
        continue;
    }
    if ((isset($bounds['from']) && $it['_ts'] < $bounds['from']) || (isset($bounds['to']) && $it['_ts'] > $bounds['to'])) {
        continue;
    }
    $sign = trim((string) $it['_author']);
    if ($author === 'none' ? $sign !== '' : ($author !== '' && mb_strpos(mb_strtolower($sign), $author) === false)) {
        continue;
    }
    $out[] = $it;
}
usort($out, fn($a, $b) => [$b['_ts'], $b['item_id']] <=> [$a['_ts'], $a['item_id']]);
$total = count($out);
$out = array_slice($out, ($page - 1) * $perPage, $perPage);
$full = $loadRows($out, null);

$data = [];
foreach ($out as $it) {
    $r = $full[$it['tipo']][(int) $it['item_id']] ?? [];
    $text = trim((string) ($r['testo'] ?? $r['content'] ?? $r['description'] ?? $r['note'] ?? ''));
    $details = [];
    foreach ($r as $col => $v) {
        if (in_array($col, ['id', 'user_id', 'created_by', 'created_at', 'in_feed', 'sort_order', 'testo', 'content', 'excerpt'], true) || $v === null || $v === '') {
            continue;
        }
        if (str_ends_with($col, '_path')) {
            $details[substr($col, 0, -5) . '_url'] = apiPinnedItemCoverUrl($v);
        } elseif (in_array($col, ['publish_at', 'published_at', 'event_date', 'valid_from', 'valid_until'], true)) {
            $details[$col] = apiFormatDateTimeRome($v);
        } else {
            $details[$col] = (!$withText && is_string($v) && mb_strlen($v) > 300) ? mb_substr($v, 0, 300) . '…' : $v;
        }
    }
    if ($it['tipo'] === 'blog') {
        $details['categories'] = array_column(getBlogPostCategories((int) $it['item_id']), 'name');
    }
    $row = [
        'type' => $it['tipo'],
        'type_label' => PINNABLE_CONTENT_TYPES[$it['tipo']]['label'],
        'id' => (int) $it['item_id'],
        'title' => trim((string) ($r['title'] ?? '')) ?: $it['titolo'],
        'excerpt' => $text === '' ? null : textExcerpt($text, 200),
        'status' => $it['_status'],
        'visibility' => $it['_status'] === 'draft' || (int) ($it['x_pub'] ?? 1) === 0 ? 'private' : 'public',
        'author' => $it['_author'] ?: null,
        'publication_date' => $it['_status'] === 'draft' ? null : apiFormatDateTimeRome($it['data']),
        'created_at' => apiFormatDateTimeRome($it['_created']),
        'include_in_feed' => isset($it['in_feed']) ? (bool) $it['in_feed'] : null,
        'cover_url' => apiPinnedItemCoverUrl($it['cover'] ?? null),
        'url' => siteUrl($it['url']),
        'edit_url' => siteUrl($it['edit_url']),
        'details' => $details,
    ];
    if ($withText) {
        $row['text'] = $text === '' ? null : $text;
    }
    $data[] = $row;
}

apiRespond(200, [
    'success' => true,
    'data' => $data,
    'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total],
], $auth['token_id'], $auth['user_id']);
