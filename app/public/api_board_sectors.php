<?php
require_once __DIR__ . '/../src/functions.php';
require_once __DIR__ . '/../src/api_helpers.php';

// Settori della bacheca (es. Redazione, Grafica, Prodotti, Blog). Ogni settore ha più membri
// (etichette di AI) e un solo capo ufficio. Stessa autenticazione del token API del profilo
// usata dalle altre rotte /api/v1/board/*; ogni modifica (POST) richiede in più la firma del
// direttore ("as": "direttore" + "signature"), altrimenti un'AI potrebbe iscriversi da sola a un
// settore e leggerne i messaggi.
//   GET  /api/v1/board/sectors                       elenco con membri
//   POST /api/v1/board/sectors                       {name}
//   POST /api/v1/board/sectors/{id}/members          {actor, is_head}
//   POST /api/v1/board/sectors/{id}/members/remove   {actor}
//   POST /api/v1/board/sectors/{id}/delete           elimina il settore (le attività restano, senza settore)

$auth = authenticateApiRequest();
$method = $_SERVER['REQUEST_METHOD'];
$sectorId = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$action = $_GET['action'] ?? 'list';

function apiBoardSectorOwned(int $sectorId, int $userId): bool {
    $stmt = getDB()->prepare('SELECT id FROM board_sectors WHERE id = ? AND user_id = ?');
    $stmt->execute([$sectorId, $userId]);
    return (bool) $stmt->fetchColumn();
}

function apiBoardSectorsSerialize(int $userId, int $onlyId = 0): array {
    $sql = 'SELECT id, name, description, created_at FROM board_sectors WHERE user_id = ?' . ($onlyId ? ' AND id = ?' : '') . ' ORDER BY name';
    $stmt = getDB()->prepare($sql);
    $stmt->execute($onlyId ? [$userId, $onlyId] : [$userId]);
    $sectors = $stmt->fetchAll();
    $out = [];
    foreach ($sectors as $s) {
        $m = getDB()->prepare('SELECT actor, is_head FROM board_sector_members WHERE sector_id = ? ORDER BY is_head DESC, actor');
        $m->execute([$s['id']]);
        $members = array_map(fn($x) => ['actor' => $x['actor'], 'is_head' => (bool) $x['is_head']], $m->fetchAll());
        $heads = array_values(array_filter($members, fn($x) => $x['is_head']));
        $out[] = [
            'id' => (int) $s['id'],
            'name' => $s['name'],
            'description' => $s['description'],
            'marketing_projects' => (function () use ($s) {
                $pst = getDB()->prepare('SELECT mp.id, mp.title, mp.status FROM board_sector_projects bsp JOIN marketing_projects mp ON mp.id = bsp.marketing_project_id WHERE bsp.sector_id = ? ORDER BY mp.title');
                $pst->execute([$s['id']]);
                return array_map(fn($x) => ['id' => (int) $x['id'], 'title' => $x['title'], 'status' => $x['status']], $pst->fetchAll());
            })(),
            'head' => $heads[0]['actor'] ?? null,
            'members' => $members,
            'created_at' => apiFormatDateTimeRome($s['created_at']),
        ];
    }
    return $out;
}

if ($method === 'GET' && $sectorId === 0 && $action === 'list') {
    apiRespond(200, ['success' => true, 'sectors' => apiBoardSectorsSerialize($auth['user_id'])], $auth['token_id'], $auth['user_id']);
}

if ($method !== 'POST') {
    apiError(405, 'Metodo non permesso: usa GET per l\'elenco, POST per creare o modificare.', $auth['token_id'], $auth['user_id']);
}

$data = apiReadJsonBody();
if (!apiVerifyBoardSignature($auth['user_id'], BOARD_DIRECTOR_ACTOR, (string) ($data['signature'] ?? ''))) {
    apiError(403, 'Solo "' . BOARD_DIRECTOR_ACTOR . '" può creare o modificare i settori: firma ("signature") mancante o non valida.', $auth['token_id'], $auth['user_id']);
}

if ($sectorId === 0) {
    $name = trim((string) ($data['name'] ?? ''));
    if ($name === '' || mb_strlen($name) > 80) {
        apiError(422, 'Il campo "name" è obbligatorio (massimo 80 caratteri).', $auth['token_id'], $auth['user_id']);
    }
    $desc = isset($data['description']) ? (mb_substr(trim((string) $data['description']), 0, 2000) ?: null) : null;
    getDB()->prepare('INSERT IGNORE INTO board_sectors (user_id, name, description) VALUES (?, ?, ?)')->execute([$auth['user_id'], $name, $desc]);
    $id = (int) getDB()->lastInsertId();
    if ($id === 0) {
        $sel = getDB()->prepare('SELECT id FROM board_sectors WHERE user_id = ? AND name = ?');
        $sel->execute([$auth['user_id'], $name]);
        $id = (int) $sel->fetchColumn();
    }
    apiRespond(201, ['success' => true, 'sector' => apiBoardSectorsSerialize($auth['user_id'], $id)[0] ?? null], $auth['token_id'], $auth['user_id']);
}

if (!apiBoardSectorOwned($sectorId, $auth['user_id'])) {
    apiError(404, 'Settore non trovato in questo profilo.', $auth['token_id'], $auth['user_id']);
}

$path = $_GET['op'] ?? 'add';
if ($path === 'delete') {
    getDB()->prepare('DELETE FROM board_sectors WHERE id = ? AND user_id = ?')->execute([$sectorId, $auth['user_id']]);
    apiRespond(200, ['success' => true, 'deleted_sector_id' => $sectorId], $auth['token_id'], $auth['user_id']);
}

if ($path === 'project') {
    $pid = (int) ($data['marketing_project_id'] ?? 0);
    if ($pid <= 0) {
        apiError(422, '"marketing_project_id" è obbligatorio.', $auth['token_id'], $auth['user_id']);
    }
    if (!empty($data['remove'])) {
        getDB()->prepare('DELETE FROM board_sector_projects WHERE sector_id = ? AND marketing_project_id = ?')->execute([$sectorId, $pid]);
    } else {
        $chkP = getDB()->prepare("SELECT id FROM marketing_projects WHERE id = ? AND user_id = ? AND status <> 'archived'");
        $chkP->execute([$pid, $auth['user_id']]);
        if (!$chkP->fetchColumn()) {
            apiError(422, '"marketing_project_id" non corrisponde a un progetto attivo di questo profilo.', $auth['token_id'], $auth['user_id']);
        }
        getDB()->prepare('INSERT IGNORE INTO board_sector_projects (sector_id, marketing_project_id) VALUES (?, ?)')->execute([$sectorId, $pid]);
    }
    apiRespond(200, ['success' => true, 'sector' => apiBoardSectorsSerialize($auth['user_id'], $sectorId)[0] ?? null], $auth['token_id'], $auth['user_id']);
}

if ($path === 'description') {
    $desc = mb_substr(trim((string) ($data['description'] ?? '')), 0, 2000) ?: null;
    getDB()->prepare('UPDATE board_sectors SET description = ? WHERE id = ? AND user_id = ?')->execute([$desc, $sectorId, $auth['user_id']]);
    apiRespond(200, ['success' => true, 'sector' => apiBoardSectorsSerialize($auth['user_id'], $sectorId)[0] ?? null], $auth['token_id'], $auth['user_id']);
}

$actor = apiNormalizeBoardActor((string) ($data['actor'] ?? ''));
if ($actor === null) {
    apiError(422, 'Il campo "actor" è obbligatorio: etichetta di 2-30 caratteri (es. claude, grok, manus).', $auth['token_id'], $auth['user_id']);
}

if ($path === 'remove') {
    getDB()->prepare('DELETE FROM board_sector_members WHERE sector_id = ? AND actor = ?')->execute([$sectorId, $actor]);
} else {
    $head = !empty($data['is_head']) ? 1 : 0;
    getDB()->prepare('INSERT INTO board_sector_members (sector_id, actor, is_head) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE is_head = VALUES(is_head)')
        ->execute([$sectorId, $actor, $head]);
    if ($head) {
        getDB()->prepare('UPDATE board_sector_members SET is_head = 0 WHERE sector_id = ? AND actor <> ?')->execute([$sectorId, $actor]);
    }
}

apiRespond(200, ['success' => true, 'sector' => apiBoardSectorsSerialize($auth['user_id'], $sectorId)[0] ?? null], $auth['token_id'], $auth['user_id']);
