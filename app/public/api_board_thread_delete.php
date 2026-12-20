<?php
require_once __DIR__ . '/../src/functions.php';
require_once __DIR__ . '/../src/api_helpers.php';

// Eliminazione di un brief e di tutti i messaggi della sua conversazione. Riservata al direttore:
// la firma deve essere quella di "direttore". Gli altri messaggi della bacheca restano un registro.
$auth = authenticateApiRequest();
$method = $_SERVER['REQUEST_METHOD'];
if ($method !== 'POST') {
    apiError(405, 'Usa POST per eliminare una conversazione della bacheca.', $auth['token_id'], $auth['user_id']);
}

$tid = (int) ($_GET['id'] ?? 0);
if ($tid <= 0) {
    apiError(400, 'ID conversazione mancante o non valido.', $auth['token_id'], $auth['user_id']);
}

$data = apiReadJsonBody();
$as = apiNormalizeBoardActor((string) ($data['as'] ?? ''));
if ($as !== BOARD_DIRECTOR_ACTOR) {
    apiError(403, 'Solo "' . BOARD_DIRECTOR_ACTOR . '" può eliminare un brief e la sua conversazione. Indica "as": "' . BOARD_DIRECTOR_ACTOR . '".', $auth['token_id'], $auth['user_id']);
}
if (!apiVerifyBoardSignature($auth['user_id'], $as, (string) ($data['signature'] ?? ''))) {
    apiError(403, 'Firma mancante o non valida per "' . $as . '".', $auth['token_id'], $auth['user_id']);
}

$stmt = getDB()->prepare('SELECT id, message_type FROM board_messages WHERE id = ? AND user_id = ? AND (thread_id = id OR thread_id IS NULL)');
$stmt->execute([$tid, $auth['user_id']]);
$root = $stmt->fetch();
if (!$root) {
    apiError(404, 'Conversazione non trovata: l\'ID deve essere quello del messaggio di partenza (il brief).', $auth['token_id'], $auth['user_id']);
}

$del = getDB()->prepare('DELETE FROM board_messages WHERE user_id = ? AND (thread_id = ? OR id = ?)');
$del->execute([$auth['user_id'], $tid, $tid]);
apiRespond(200, ['success' => true, 'thread_id' => $tid, 'deleted' => $del->rowCount()], $auth['token_id'], $auth['user_id']);
