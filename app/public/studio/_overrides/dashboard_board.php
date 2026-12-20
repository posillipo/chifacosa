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

$giorni = ['mesi' => ['', 'gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'],
           'giorni' => ['domenica', 'lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato']];
function boardEtichettaGiorno(string $chiave, array $giorni): string {
    $ts = strtotime($chiave);
    if ($chiave === date('Y-m-d')) { return 'Oggi · ' . date('j', $ts) . ' ' . $giorni['mesi'][(int) date('n', $ts)] . ' ' . date('Y', $ts); }
    if ($chiave === date('Y-m-d', strtotime('-1 day'))) { return 'Ieri · ' . date('j', $ts) . ' ' . $giorni['mesi'][(int) date('n', $ts)] . ' ' . date('Y', $ts); }
    return ucfirst($giorni['giorni'][(int) date('w', $ts)]) . ' ' . date('j', $ts) . ' ' . $giorni['mesi'][(int) date('n', $ts)] . ' ' . date('Y', $ts);
}
// Raggruppa per giorno (il più recente in alto).
$perGiorno = [];
foreach ($rows as $r) {
    $perGiorno[date('Y-m-d', strtotime($r['created_at']))][] = $r;
}

// Attività selezionata: da ?id=, altrimenti la più recente.
$selId = (int) ($_GET['id'] ?? 0);
$sel = null;
foreach ($rows as $r) {
    if ((int) $r['id'] === $selId) { $sel = $r; break; }
}
if ($sel === null && $rows) { $sel = $rows[0]; }
$threadRows = [];
if ($sel) {
    $tid = $sel['thread_id'] !== null ? (int) $sel['thread_id'] : (int) $sel['id'];
    foreach (array_reverse($rows) as $r) {
        $rt = $r['thread_id'] !== null ? (int) $r['thread_id'] : (int) $r['id'];
        if ($rt === $tid) { $threadRows[] = $r; }
    }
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

  <?php if (!$rows): ?>
    <div class="card">Nessuna attività ancora. Scrivi la prima qui sopra, oppure aspetta che una AI configurata scriva qui.</div>
  <?php else: ?>
  <div class="board-split">
    <aside class="board-timeline" aria-label="Cronologia delle attività">
      <?php foreach ($perGiorno as $chiave => $dayRows): ?>
        <h2 class="board-day-title"><?= e(boardEtichettaGiorno($chiave, $giorni)) ?> <span class="board-day-count"><?= count($dayRows) ?></span></h2>
        <ol class="board-list">
          <?php foreach ($dayRows as $m):
            $st = $statusLabels[$m['status']] ?? [$m['status'], 'open'];
            $anteprima = trim(mb_substr(strtok(trim($m['body']), "\n") ?: '', 0, 90));
            $attivo = $sel && (int) $sel['id'] === (int) $m['id'];
          ?>
            <li class="board-row<?= $attivo ? ' is-active' : '' ?>">
              <a href="?id=<?= (int) $m['id'] ?>#dettaglio">
                <time class="board-row-time"><?= e(date('H:i', strtotime($m['created_at']))) ?></time>
                <span class="board-dot board-status-<?= e($st[1]) ?>" aria-hidden="true"></span>
                <span class="board-row-main">
                  <span class="board-row-title"><?= e($anteprima !== '' ? $anteprima : '(senza testo)') ?></span>
                  <span class="board-row-meta">#<?= (int) $m['id'] ?> · <?= e($m['author']) ?> → <?= e($m['recipient']) ?> · <?= e($st[0]) ?></span>
                </span>
              </a>
            </li>
          <?php endforeach; ?>
        </ol>
      <?php endforeach; ?>
    </aside>

    <?php if ($sel):
      $st = $statusLabels[$sel['status']] ?? [$sel['status'], 'open'];
      $tipo = $typeLabels[$sel['message_type']] ?? $sel['message_type'];
      $titolo = trim(mb_substr(strtok(trim($sel['body']), "\n") ?: '', 0, 120));
    ?>
    <section class="board-detail" id="dettaglio" aria-label="Dettaglio attività">
      <h2 class="board-detail-title"><?= e($titolo !== '' ? $titolo : '(senza testo)') ?></h2>
      <p class="board-badges">
        <span class="board-badge board-status-<?= e($st[1]) ?>"><?= e($st[0]) ?></span>
        <span class="board-badge"><?= e($tipo) ?></span>
      </p>

      <h3 class="board-section-label">Testo</h3>
      <?php foreach (preg_split('/\n\s*\n/', trim((string) $sel['body'])) as $par): if (trim($par) === '') continue; ?>
        <p class="board-body"><?= nl2br(e(trim($par))) ?></p>
      <?php endforeach; ?>

      <dl class="board-facts">
        <dt>ID</dt><dd>#<?= (int) $sel['id'] ?></dd>
        <dt>Autore</dt><dd><?= e($sel['author']) ?></dd>
        <dt>Destinatario</dt><dd><?= e($sel['recipient']) ?></dd>
        <dt>Data e ora</dt><dd><?= e(date('d/m/Y H:i', strtotime($sel['created_at']))) ?></dd>
        <?php if ($sel['ref_type'] && $sel['ref_id']): ?>
        <dt>Collegato</dt><dd><?= e($sel['ref_type']) ?> #<?= (int) $sel['ref_id'] ?></dd>
        <?php endif; ?>
      </dl>

      <details class="board-actions" open>
        <summary>Rispondi o cambia stato</summary>
        <form method="post" class="board-action-form">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="reply">
          <input type="hidden" name="reply_to_id" value="<?= (int) $sel['id'] ?>">
          <input type="hidden" name="recipient" value="<?= e($sel['author']) ?>">
          <input type="hidden" name="type" value="review">
          <input type="hidden" name="status" value="open">
          <input type="text" name="body" placeholder="Rispondi in questa conversazione..." required>
          <button type="submit" class="btn small">Rispondi</button>
        </form>
        <form method="post" class="board-action-form">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="set_status">
          <input type="hidden" name="id" value="<?= (int) $sel['id'] ?>">
          <select name="status">
            <?php foreach ($statusLabels as $k => [$l, $c]): ?>
              <option value="<?= e($k) ?>" <?= $k === $sel['status'] ? 'selected' : '' ?>><?= e($l) ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit" class="btn small">Aggiorna stato</button>
        </form>
      </details>

      <?php if (count($threadRows) > 1): ?>
      <h3 class="board-section-label">Conversazione (<?= count($threadRows) ?>)</h3>
      <ol class="board-thread">
        <?php foreach ($threadRows as $t): ?>
          <li>
            <a href="?id=<?= (int) $t['id'] ?>#dettaglio"><time><?= e(date('d/m H:i', strtotime($t['created_at']))) ?></time> <strong><?= e($t['author']) ?></strong> → <?= e($t['recipient']) ?>: <?= e(mb_substr(trim($t['body']), 0, 140)) ?></a>
          </li>
        <?php endforeach; ?>
      </ol>
      <?php endif; ?>
    </section>
    <?php endif; ?>
  </div>
  <?php endif; ?>
<?php include __DIR__ . '/../_dash_footer.php'; ?>
