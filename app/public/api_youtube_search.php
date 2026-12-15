<?php
// Ricerca video YouTube per il composer della Timeline (Studio). GET ?q=testo → JSON.
// Solo utenti collegati; la chiave API è quella del sito (admin → YouTube).
session_start();
require_once __DIR__ . '/../src/functions.php';
require_once __DIR__ . '/../src/youtube.php';
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

$user = currentUser();
if (!$user) {
    http_response_code(401);
    exit(json_encode(['results' => [], 'error' => 'Accedi per cercare video.']));
}
$q = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($q) < 2) {
    exit(json_encode(['results' => []]));
}
if (mb_strlen($q) > 100) {
    $q = mb_substr($q, 0, 100);
}
$results = youtubeSearchVideos($q, 8);
if (!$results && !getYoutubeApiKey()) {
    exit(json_encode(['results' => [], 'error' => 'La ricerca YouTube non è ancora configurata dall\'amministratore.']));
}
echo json_encode(['results' => $results]);
