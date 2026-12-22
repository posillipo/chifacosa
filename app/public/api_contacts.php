<?php
// Richieste arrivate dal modulo Contatti del profilo, stesse regole di dashboard_contacts.php.
//   GET  /api/v1/contacts/list[?unread=1]
//   GET  /api/v1/contacts/{id}                   richiesta e risposte già date
//   POST /api/v1/contacts/{id}/reply {body, author}  salva la risposta e la invia per email
//   POST /api/v1/contacts/{id}/read
require_once __DIR__ . '/../src/functions.php';
require_once __DIR__ . '/../src/api_helpers.php';

$auth = authenticateApiRequest();
[$tid, $uid] = [$auth['token_id'], $auth['user_id']];
$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$db = getDB();
$needGet = in_array($action, ['list', 'item'], true);
if ($method !== ($needGet ? 'GET' : 'POST')) {
    apiError(405, 'Metodo non permesso, usa ' . ($needGet ? 'GET' : 'POST') . '.', $tid, $uid);
}

function apiSerializeContact(array $r): array {
    return [
        'id' => (int) $r['id'],
        'sender_name' => $r['sender_name'],
        'sender_email' => $r['sender_email'],
        'message' => $r['message'],
        'read' => (bool) (int) $r['is_read'],
        'created_at' => apiFormatDateTimeRome($r['created_at']),
    ];
}

if ($action === 'list') {
    $where = 'user_id = ?' . (in_array(strtolower((string) ($_GET['unread'] ?? '')), ['1', 'true'], true) ? ' AND is_read = 0' : '');
    $perPage = min(100, max(1, (int) ($_GET['per_page'] ?? 30)));
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $stmt = $db->prepare("SELECT COUNT(*) FROM contact_requests WHERE $where");
    $stmt->execute([$uid]);
    $total = (int) $stmt->fetchColumn();
    $stmt = $db->prepare("SELECT c.*, (SELECT COUNT(*) FROM contact_replies r WHERE r.contact_request_id = c.id) AS replies
        FROM contact_requests c WHERE $where ORDER BY c.id DESC LIMIT $perPage OFFSET " . ($page - 1) * $perPage);
    $stmt->execute([$uid]);
    apiRespond(200, ['success' => true, 'data' => array_map(fn ($r) => apiSerializeContact($r) + ['replies_count' => (int) $r['replies']], $stmt->fetchAll()),
        'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => $total]], $tid, $uid);
}

$stmt = $db->prepare('SELECT * FROM contact_requests WHERE id = ? AND user_id = ?');
$stmt->execute([(int) ($_GET['id'] ?? 0), $uid]);
$req = $stmt->fetch();
if (!$req) {
    apiError(404, 'Richiesta di contatto non trovata.', $tid, $uid);
}
$id = (int) $req['id'];

if ($action === 'item') {
    $stmt = $db->prepare('SELECT * FROM contact_replies WHERE contact_request_id = ? ORDER BY id');
    $stmt->execute([$id]);
    apiRespond(200, ['success' => true, 'data' => apiSerializeContact($req) + ['replies' => array_map(fn ($r) => [
        'id' => (int) $r['id'], 'body' => $r['body'], 'author' => $r['created_by'], 'email_sent' => (bool) (int) $r['sent_ok'], 'created_at' => apiFormatDateTimeRome($r['created_at']),
    ], $stmt->fetchAll())]], $tid, $uid);
}

if ($action === 'read') {
    $db->prepare('UPDATE contact_requests SET is_read = 1 WHERE id = ?')->execute([$id]);
    apiRespond(200, ['success' => true, 'id' => $id, 'read' => true], $tid, $uid);
}

if ($action === 'reply') {
    $d = apiReadJsonBody();
    apiRequireAuthor($auth, $d);
    $text = trim((string) ($d['body'] ?? ''));
    if ($text === '' || mb_strlen($text) > 5000) {
        apiError(422, 'Il campo "body" è obbligatorio (massimo 5000 caratteri).', $tid, $uid);
    }
    $stmt = $db->prepare('SELECT u.id, u.slug, u.email, p.* FROM users u JOIN profiles p ON p.user_id = u.id WHERE u.id = ?');
    $stmt->execute([$uid]);
    $owner = $stmt->fetch();
    // La risposta si memorizza SEMPRE, anche se l'invio non va a buon fine (come nella dashboard).
    $db->prepare('INSERT INTO contact_replies (contact_request_id, user_id, body, created_by) VALUES (?,?,?,?)')
        ->execute([$id, $uid, $text, apiAuthorSignature($auth, $d)]);
    $replyId = (int) $db->lastInsertId();
    try {
        $sent = notifyContactReply($req, $owner, $text);
    } catch (Throwable $e) {
        error_log('api_contacts reply: ' . $e->getMessage());
        $sent = false;
    }
    if ($sent) {
        $db->prepare('UPDATE contact_replies SET sent_ok = 1, sent_at = NOW() WHERE id = ?')->execute([$replyId]);
    }
    $db->prepare('UPDATE contact_requests SET is_read = 1 WHERE id = ?')->execute([$id]);
    apiRespond(201, ['success' => true, 'reply_id' => $replyId, 'email_sent' => $sent,
        'message' => $sent ? 'Risposta inviata per email e salvata.' : 'Risposta salvata, ma l\'email NON è partita: si può reinviare dalla pagina Contatti, senza scriverla di nuovo.'], $tid, $uid);
}

apiError(404, 'Azione non trovata.', $tid, $uid);
