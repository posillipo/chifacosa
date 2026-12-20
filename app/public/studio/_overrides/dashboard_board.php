<?php require_once __DIR__ . '/_studio_boot.php'; /* Override di Studio: logica identica alla pagina originale, cambia solo la parte visiva */ ?>
<?php
session_start();
require_once __DIR__ . '/../../src/functions.php';
require_once __DIR__ . '/../../src/api_helpers.php';
$user = requireLogin();
if (!siteToolEnabled('bacheca')) {
    http_response_code(404);
    exit('Questa funzione non è attiva su questo sito.');
}
$profile = getActingProfile($user); requireFullOwnerAccess($user, $profile);
$activeTab = 'board';
$pageTitle = 'Bacheca';
$error = null;

// Interfaccia umana sulla stessa bacheca condivisa con le AI (board_messages), finora
// raggiungibile solo via API/MCP con firma per-attore (vedi api_board_*.php). Qui chi scrive è
// sempre e solo "direttore": l'autenticazione è la sessione dashboard già loggata (login + CSRF +
// requireFullOwnerAccess), più forte di qualunque firma — niente firma da inserire, niente scelta
// di "author", per costruzione non è impersonabile. Scrive direttamente sulla tabella, non passa
// dall'endpoint pubblico (quello resta per i chiamanti esterni col solo token API).
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'post' || $action === 'reply') {
        $body = trim($_POST['body'] ?? '');
        $recipient = apiNormalizeBoardActor((string) ($_POST['recipient'] ?? 'all')) ?? 'all';
        $type = in_array($_POST['type'] ?? 'note', BOARD_MESSAGE_TYPES, true) ? $_POST['type'] : 'note';
        $status = in_array($_POST['status'] ?? 'open', BOARD_STATUSES, true) ? $_POST['status'] : 'open';

        if ($body === '') {
            $error = 'Scrivi qualcosa prima di pubblicare.';
        } else {
            $threadId = null;
            $replyToId = null;
            if ($action === 'reply') {
                $replyToId = (int) ($_POST['reply_to_id'] ?? 0);
                $stmt = getDB()->prepare('SELECT id, thread_id FROM board_messages WHERE id = ? AND user_id = ?');
                $stmt->execute([$replyToId, $profile['id']]);
                $parent = $stmt->fetch();
                if (!$parent) {
                    $error = 'Il messaggio a cui stai rispondendo non esiste più.';
                    $replyToId = null;
                } else {
                    $threadId = $parent['thread_id'] !== null ? (int) $parent['thread_id'] : (int) $parent['id'];
                }
            }
            if ($error === null) {
                $stmt = getDB()->prepare('INSERT INTO board_messages (user_id, thread_id, reply_to_id, author, recipient, message_type, status, body) VALUES (?,?,?,?,?,?,?,?)');
                $stmt->execute([$profile['id'], $threadId, $replyToId, 'direttore', $recipient, $type, $status, $body]);
                $newId = (int) getDB()->lastInsertId();
                if ($threadId === null) {
                    getDB()->prepare('UPDATE board_messages SET thread_id = ? WHERE id = ?')->execute([$newId, $newId]);
                }
            }
        }
    } elseif ($action === 'set_status') {
        $id = (int) ($_POST['id'] ?? 0);
        $status = (string) ($_POST['status'] ?? '');
        if (in_array($status, BOARD_STATUSES, true)) {
            getDB()->prepare('UPDATE board_messages SET status = ? WHERE id = ? AND user_id = ?')->execute([$status, $id, $profile['id']]);
        }
    }
}


$stmt = getDB()->prepare('SELECT * FROM board_messages WHERE user_id = ? ORDER BY created_at DESC, id DESC');
$stmt->execute([$profile['id']]);
$rows = $stmt->fetchAll();

// Raggruppa per giorno (il più recente in alto); dentro al giorno, le attività in ordine di ora.
$giorni = ['mesi' => ['', 'gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'],
           'giorni' => ['domenica', 'lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato']];
$perGiorno = [];
$contaStati = [];
foreach ($rows as $r) {
    $ts = strtotime($r['created_at']);
    $chiave = date('Y-m-d', $ts);
    $perGiorno[$chiave][] = $r;
    $contaStati[$r['status']] = ($contaStati[$r['status']] ?? 0) + 1;
}
$threadCount = count(array_unique(array_map(fn($r) => (int) $r['thread_id'], $rows)));
function boardEtichettaGiorno(string $chiave, array $giorni): string {
    $ts = strtotime($chiave);
    $oggi = date('Y-m-d');
    if ($chiave === $oggi) { return 'Oggi · ' . date('j', $ts) . ' ' . $giorni['mesi'][(int) date('n', $ts)] . ' ' . date('Y', $ts); }
    if ($chiave === date('Y-m-d', strtotime('-1 day'))) { return 'Ieri · ' . date('j', $ts) . ' ' . $giorni['mesi'][(int) date('n', $ts)] . ' ' . date('Y', $ts); }
    return ucfirst($giorni['giorni'][(int) date('w', $ts)]) . ' ' . date('j', $ts) . ' ' . $giorni['mesi'][(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

$typeLabels = ['brief' => 'Incarico', 'delivery' => 'Consegna', 'review' => 'Revisione', 'note' => 'Nota'];
$statusLabels = [
    'open' => ['Aperto', 'open'],
    'in_progress' => ['In corso', 'in-progress'],
    'delivered' => ['Consegnato', 'delivered'],
    'awaiting_approval' => ['In attesa di approvazione', 'awaiting'],
    'approved' => ['Approvato', 'approved'],
    'rework' => ['Da rivedere', 'rework'],
    'closed' => ['Chiuso', 'closed'],
];

include __DIR__ . '/../_dash_header.php';
?>

  <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>

  <form method="post" class="card board-composer">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="post">
    <label>Nuova attività</label>
    <textarea name="body" rows="3" required placeholder="Scrivi un brief, una nota, una richiesta..."></textarea>
    <div class="board-composer-row">
      <div>
        <label class="board-field-label">Destinatario</label>
        <input type="text" name="recipient" placeholder="all, claude, grok, manus..." value="all">
      </div>
      <div>
        <label class="board-field-label">Tipo</label>
        <select name="type">
          <?php foreach ($typeLabels as $k => $l): ?>
            <option value="<?= e($k) ?>" <?= $k === 'brief' ? 'selected' : '' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="board-field-label">Stato iniziale</label>
        <select name="status">
          <?php foreach ($statusLabels as $k => [$l, $c]): ?>
            <option value="<?= e($k) ?>" <?= $k === 'open' ? 'selected' : '' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <button type="submit" class="btn">Pubblica</button>
  </form>

  <div class="board-summary">
    <span><strong><?= count($rows) ?></strong> attività</span>
    <span><strong><?= $threadCount ?></strong> conversazioni</span>
    <?php foreach (['open', 'in_progress', 'awaiting_approval'] as $sk): if (!empty($contaStati[$sk])): ?>
      <span class="board-badge board-status-<?= e($statusLabels[$sk][1]) ?>"><?= e($statusLabels[$sk][0]) ?>: <?= (int) $contaStati[$sk] ?></span>
    <?php endif; endforeach; ?>
  </div>

  <?php if (!$rows): ?>
    <div class="card">Nessuna attività ancora. Scrivi la prima qui sopra, oppure aspetta che una AI configurata scriva qui.</div>
  <?php endif; ?>

  <?php foreach ($perGiorno as $chiave => $dayRows): ?>
    <section class="board-day" aria-label="<?= e(boardEtichettaGiorno($chiave, $giorni)) ?>">
      <h2 class="board-day-title">
        <?= e(boardEtichettaGiorno($chiave, $giorni)) ?>
        <span class="board-day-count"><?= count($dayRows) ?> <?= count($dayRows) === 1 ? 'attività' : 'attività' ?></span>
      </h2>
      <?php foreach (array_reverse($dayRows) as $m):
        $st = $statusLabels[$m['status']] ?? [$m['status'], 'open'];
        $tipo = $typeLabels[$m['message_type']] ?? $m['message_type'];
        $ora = date('H:i', strtotime($m['created_at']));
      ?>
        <article class="board-item" id="msg-<?= (int) $m['id'] ?>">
          <header class="board-item-head">
            <span class="board-id" title="ID attività">#<?= (int) $m['id'] ?></span>
            <strong class="board-author"><?= e($m['author']) ?></strong>
            <span class="board-arrow">→</span>
            <span class="board-recipient"><?= e($m['recipient']) ?></span>
            <span class="board-badge board-type"><?= e($tipo) ?></span>
            <span class="board-badge board-status-<?= e($st[1]) ?>"><?= e($st[0]) ?></span>
            <time class="board-time" datetime="<?= e(date('c', strtotime($m['created_at']))) ?>"><?= e(date('d/m/Y', strtotime($m['created_at']))) ?> · <?= e($ora) ?></time>
          </header>
          <p class="board-body"><?= nl2br(e($m['body'])) ?></p>
          <?php if ($m['ref_type'] && $m['ref_id']): ?>
            <small class="board-ref">Collegato: <?= e($m['ref_type']) ?> #<?= (int) $m['ref_id'] ?></small>
          <?php endif; ?>
          <?php if ($m['thread_id'] !== null && (int) $m['thread_id'] !== (int) $m['id']): ?>
            <small class="board-thread">Conversazione #<?= (int) $m['thread_id'] ?></small>
          <?php endif; ?>

          <details class="board-actions">
            <summary>Rispondi o cambia stato</summary>
            <form method="post" class="board-action-form">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="reply">
              <input type="hidden" name="reply_to_id" value="<?= (int) $m['id'] ?>">
              <input type="hidden" name="recipient" value="<?= e($m['author']) ?>">
              <input type="hidden" name="type" value="review">
              <input type="hidden" name="status" value="open">
              <input type="text" name="body" placeholder="Rispondi in questa conversazione..." required>
              <button type="submit" class="btn small">Rispondi</button>
            </form>
            <form method="post" class="board-action-form">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="set_status">
              <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
              <select name="status">
                <?php foreach ($statusLabels as $k => [$l, $c]): ?>
                  <option value="<?= e($k) ?>" <?= $k === $m['status'] ? 'selected' : '' ?>><?= e($l) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="submit" class="btn small">Aggiorna stato</button>
            </form>
          </details>
        </article>
      <?php endforeach; ?>
    </section>
  <?php endforeach; ?>
<?php include __DIR__ . '/../_dash_footer.php'; ?>
