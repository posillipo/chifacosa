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
// Filtri a schede (come le sezioni di Marketing): gruppi di stati.
$filtri = [
    'tutte' => ['Tutte', null],
    'da_fare' => ['Da fare', ['open', 'in_progress', 'rework']],
    'in_attesa' => ['In attesa', ['delivered', 'awaiting_approval']],
    'chiuse' => ['Chiuse', ['approved', 'closed']],
];
$filtro = array_key_exists($_GET['f'] ?? '', $filtri) ? $_GET['f'] : 'tutte';
// Conversazioni: ogni brief (o nota) è una scheda, con sotto tutti i suoi messaggi in ordine di tempo.
$perThread = [];
foreach ($rows as $r) {
    $tid = $r['thread_id'] !== null ? (int) $r['thread_id'] : (int) $r['id'];
    $perThread[$tid][] = $r;
}
$conversazioni = [];
foreach ($perThread as $tid => $msgs) {
    usort($msgs, fn($a, $b) => strcmp($a['created_at'], $b['created_at']) ?: ((int) $a['id'] <=> (int) $b['id']));
    $root = null;
    foreach ($msgs as $m) { if ((int) $m['id'] === (int) $tid) { $root = $m; break; } }
    if ($root === null) { $root = $msgs[0]; }
    $ultimo = end($msgs);
    $conversazioni[] = ['tid' => (int) $tid, 'root' => $root, 'msgs' => $msgs, 'ultimo' => $ultimo];
}
// Più recenti in alto.
usort($conversazioni, fn($a, $b) => strcmp($b['ultimo']['created_at'], $a['ultimo']['created_at']));

$filtro_stati = $filtri[$filtro][1];
$visibili = $filtro_stati === null ? $conversazioni : array_values(array_filter($conversazioni, fn($c) => in_array($c['ultimo']['status'], $filtro_stati, true)));
$perGiorno = [];
foreach ($visibili as $c) {
    $perGiorno[date('Y-m-d', strtotime($c['root']['created_at']))][] = $c;
}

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

  <?php
  $conteggi = [];
  foreach ($filtri as $k => [$nome, $stati]) {
      $conteggi[$k] = $stati === null ? count($conversazioni) : count(array_filter($conversazioni, fn($c) => in_array($c['ultimo']['status'], $stati, true)));
  }
  ?>
  <nav class="mkt-ptabs board-tabs" aria-label="Filtra le conversazioni">
    <?php foreach ($filtri as $k => [$nome, $stati]): ?>
      <a href="?f=<?= e($k) ?>" class="<?= $filtro === $k ? 'on' : '' ?>"><?= e($nome) ?> <small>(<?= (int) $conteggi[$k] ?>)</small></a>
    <?php endforeach; ?>
  </nav>

  <?php if (!$visibili): ?>
    <div class="card" style="color:var(--text-muted);">Nessuna conversazione in questa sezione.</div>
  <?php endif; ?>

  <?php foreach ($perGiorno as $chiave => $dayConv): ?>
    <div class="mkt-h"><?= e(boardEtichettaGiorno($chiave, $giorni)) ?> <span class="mkt-tag">· <?= count($dayConv) ?> <?= count($dayConv) === 1 ? 'conversazione' : 'conversazioni' ?></span></div>
    <?php foreach ($dayConv as $c):
      $root = $c['root'];
      $ultimo = $c['ultimo'];
      $stR = $statusLabels[$ultimo['status']] ?? [$ultimo['status'], 'open'];
      $tipoR = $typeLabels[$root['message_type']] ?? $root['message_type'];
      $titolo = trim(preg_replace('/^[#*\s_-]+|[*_#]+/u', '', strtok(trim((string) $root['body']), "\n") ?: ''));
      $testoR = trim((string) $root['body']);
    ?>
    <article class="board-conv" id="conv-<?= (int) $c['tid'] ?>">
      <header class="board-conv-head">
        <span class="board-brief-tag"><?= e($tipoR) ?></span>
        <h3 class="board-conv-title"><?= e(mb_substr($titolo !== '' ? $titolo : '(senza testo)', 0, 140)) ?></h3>
        <span class="board-badge board-status-<?= e($stR[1]) ?>"><?= e($stR[0]) ?></span>
        <span class="mkt-tag">#<?= (int) $root['id'] ?> · <?= e($root['author']) ?> → <?= e($root['recipient']) ?> · <?= e(date('d/m/Y H:i', strtotime($root['created_at']))) ?></span>
      </header>
      <?php if (mb_strlen($testoR) > 320): ?>
        <div class="board-brief-body"><?= e(mb_substr($testoR, 0, 320)) ?>…</div>
        <details class="more"><summary>Mostra il brief completo</summary><div class="board-brief-body"><?= nl2br(e($testoR)) ?></div></details>
      <?php else: ?>
        <div class="board-brief-body"><?= nl2br(e($testoR)) ?></div>
      <?php endif; ?>

      <?php $risposte = array_slice($c['msgs'], 1); if ($risposte): ?>
      <div class="board-replies-label">Messaggi (<?= count($risposte) ?>)</div>
      <div class="mkt-timeline">
        <?php foreach ($risposte as $m):
          $st = $statusLabels[$m['status']] ?? [$m['status'], 'open'];
          $tipo = $typeLabels[$m['message_type']] ?? $m['message_type'];
          $t = trim((string) $m['body']);
        ?>
          <div class="mkt-ev s-<?= e($m['status']) ?>" id="msg-<?= (int) $m['id'] ?>">
            <div class="top">
              <span class="what"><?= e($m['author']) ?> → <?= e($m['recipient']) ?></span>
              <span class="mkt-tag">· #<?= (int) $m['id'] ?> · <?= e($tipo) ?> · <?= e($st[0]) ?></span>
              <time><?= e(date('d/m/Y H:i', strtotime($m['created_at']))) ?></time>
            </div>
            <?php if (mb_strlen($t) > 320): ?>
              <div class="body"><?= e(mb_substr($t, 0, 320)) ?>…</div>
              <details class="more"><summary>Mostra il testo completo</summary><div class="body"><?= e($t) ?></div></details>
            <?php else: ?>
              <div class="body"><?= e($t) ?></div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <details class="more board-conv-actions">
        <summary>Rispondi o cambia stato</summary>
        <form method="post" class="board-action-form">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="reply">
          <input type="hidden" name="reply_to_id" value="<?= (int) $ultimo['id'] ?>">
          <input type="hidden" name="recipient" value="<?= e($ultimo['author']) ?>">
          <input type="hidden" name="type" value="review">
          <input type="hidden" name="status" value="open">
          <input type="text" name="body" placeholder="Rispondi in questa conversazione..." required>
          <button type="submit" class="btn small">Rispondi</button>
        </form>
        <form method="post" class="board-action-form">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="set_status">
          <input type="hidden" name="id" value="<?= (int) $ultimo['id'] ?>">
          <select name="status">
            <?php foreach ($statusLabels as $k => [$l, $cc]): ?>
              <option value="<?= e($k) ?>" <?= $k === $ultimo['status'] ? 'selected' : '' ?>><?= e($l) ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit" class="btn small">Aggiorna stato</button>
        </form>
      </details>
    </article>
    <?php endforeach; ?>
  <?php endforeach; ?>
<?php include __DIR__ . '/../_dash_footer.php'; ?>
