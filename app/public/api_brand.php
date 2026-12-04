<?php
/**
 * /api/v1/brand — identità del brand del profilo del token (solo token di un amministratore del sito).
 *   GET  → kit completo (loghi, colori, font, voce, regole, temi).
 *   POST → modifica parziale in JSON; i campi assenti restano invariati. Campi: logos.{logo,logo_light,logo_dark,icon}
 *          (URL pubblico dell'immagine), colors.{primary,accent,background,text} (#RRGGBB), fonts.{title,body},
 *          voice.{words,say,avoid,examples}, platform_rules, editorial_themes. Ogni modifica è registrata nel log.
 */
require_once __DIR__ . '/../src/functions.php';
require_once __DIR__ . '/../src/api_helpers.php';

$auth = authenticateApiRequest();
$uid = (int) $auth['user_id'];

$admin = getDB()->prepare('SELECT is_admin FROM users WHERE id = ?');
$admin->execute([$uid]);
if (empty($admin->fetchColumn())) {
    apiError(403, 'Il brand è riservato agli amministratori del sito.', $auth['token_id'], $uid);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    apiRespond(200, ['success' => true, 'data' => brandKitForApi($uid, $auth['slug'])], $auth['token_id'], $uid);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    apiError(405, 'Metodo non permesso, usa GET o POST.', $auth['token_id'], $uid);
}
$body = json_decode((string) file_get_contents('php://input'), true);
if (!is_array($body)) {
    apiError(400, 'Corpo JSON non valido.', $auth['token_id'], $uid);
}
$res = brandKitApplyPatch($uid, $auth['slug'], $auth['token_label'], $body);
if (isset($res['error'])) {
    apiError(422, $res['error'], $auth['token_id'], $uid);
}
apiRespond(200, ['success' => true, 'changed' => $res['changed'], 'data' => brandKitForApi($uid, $auth['slug'])], $auth['token_id'], $uid);
