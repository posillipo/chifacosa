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

$typeLabels = ['brief' => 'Brief', 'delivery' => 'Consegna', 'review' => 'Revisione', 'note' => 'Nota'];
$typeColors = ['brief' => '#f59e0b', 'delivery' => '#2563eb', 'review' => '#7c3aed', 'note' => '#9ca3af'];
$statusLabels = [
    'open' => ['Aperto', 'open'],
    'in_progress' => ['In corso', 'in-progress'],
    'delivered' => ['Consegnato', 'delivered'],
    'awaiting_approval' => ['In attesa di approvazione', 'awaiting'],
    'approved' => ['Approvato', 'approved'],
    'rework' => ['Da rivedere', 'rework'],
    'closed' => ['Chiuso', 'closed'],
];
$filtri = [
    'tutte' => ['Tutte', null],
    'da_fare' => ['Da fare', ['open', 'in_progress', 'rework']],
    'in_attesa' => ['In attesa di approvazione', ['delivered', 'awaiting_approval']],
    'chiuse' => ['Chiuse', ['approved', 'closed']],
];
$filtro = array_key_exists($_GET['f'] ?? '', $filtri) ? $_GET['f'] : 'tutte';
$soloTesto = (int) ($_GET['t'] ?? 0); // conversazione scelta da "Apri brief"

// Consegne collegate a ogni brief (messaggi di tipo consegna nella stessa conversazione).
$consegne = [];
foreach ($rows as $r) {
    if ($r['message_type'] === 'delivery') {
        $tid = $r['thread_id'] !== null ? (int) $r['thread_id'] : (int) $r['id'];
        $consegne[$tid] = ($consegne[$tid] ?? 0) + 1;
    }
}

// Orari e giorni in ora di Roma (profilo), non nel fuso del server.
$giorniIt = ['mesi' => ['', 'gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'],
             'giorni' => ['domenica', 'lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato']];
function boardEtichettaGiornoRoma(string $chiave, array $giorni): string {
    $ts = strtotime($chiave);
    if ($chiave === date('Y-m-d')) { return 'Oggi · ' . date('j', $ts) . ' ' . $giorni['mesi'][(int) date('n', $ts)]; }
    if ($chiave === date('Y-m-d', strtotime('-1 day'))) { return 'Ieri · ' . date('j', $ts) . ' ' . $giorni['mesi'][(int) date('n', $ts)]; }
    return ucfirst($giorni['giorni'][(int) date('w', $ts)]) . ' ' . date('j', $ts) . ' ' . $giorni['mesi'][(int) date('n', $ts)];
}

// Conteggi per le pillole e colonne per giorno.
$conteggi = [];
foreach ($filtri as $k => [$nome, $stati]) {
    $conteggi[$k] = 0;
    foreach ($rows as $r) {
        if ($stati === null || in_array($r['status'], $stati, true)) { $conteggi[$k]++; }
    }
}
$perGiorno = [];
foreach ($rows as $r) {
    $tid = $r['thread_id'] !== null ? (int) $r['thread_id'] : (int) $r['id'];
    if ($soloTesto && $tid !== $soloTesto) { continue; }
    $stati = $filtri[$filtro][1];
    if ($stati !== null && !in_array($r['status'], $stati, true)) { continue; }
    $chiave = formatLocalDateTime($r['created_at'], $profile, 'Y-m-d');
    $perGiorno[$chiave][] = $r;
}
krsort($perGiorno);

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

  <div class="bd-head">
    <div>
      <div class="bd-kicker">Bacheca del profilo <?= e($profile['slug'] ?? '') ?></div>
      <h1 class="bd-title">Bacheca</h1>
    </div>
    <div class="bd-tz">Orari in ora di Roma</div>
  </div>

  <nav class="bd-pills" aria-label="Filtra le attività">
    <?php foreach ($filtri as $k => [$nome, $stati]): ?>
      <a href="?f=<?= e($k) ?>" class="bd-pill<?= $filtro === $k ? ' on' : '' ?>"><?= e($nome) ?> · <?= (int) $conteggi[$k] ?></a>
    <?php endforeach; ?>
    <?php if ($soloTesto): ?><a href="?f=<?= e($filtro) ?>" class="bd-pill">Mostra tutte le conversazioni ✕</a><?php endif; ?>
  </nav>

  <?php if (!$perGiorno): ?>
    <div class="card" style="color:var(--text-muted);">Nessuna attività in questa sezione.</div>
  <?php endif; ?>

  <?php $totVecchi = 0; $idx = 0; foreach ($perGiorno as $k2 => $d2) { if ($idx++ >= 2) { $totVecchi += count($d2); } } ?>
  <div class="bd-cols">
    <?php $idx = 0; foreach ($perGiorno as $chiave => $dayRows): ?>
      <?php if ($idx === 2): ?></div><details class="bd-older"><summary>Giorni precedenti · <?= (int) $totVecchi ?> attività</summary><div class="bd-cols"><?php endif; $idx++; ?>
      <section class="bd-col">
        <h2 class="bd-col-head"><?= e(boardEtichettaGiornoRoma($chiave, $giorniIt)) ?> <span><?= count($dayRows) ?></span></h2>
        <?php foreach ($dayRows as $m):
          $tid = $m['thread_id'] !== null ? (int) $m['thread_id'] : (int) $m['id'];
          $tipo = $m['message_type'];
          $colore = $typeColors[$tipo] ?? '#9ca3af';
          $st = $statusLabels[$m['status']] ?? [$m['status'], 'open'];
          $testo = trim((string) $m['body']);
          $titolo = trim(preg_replace('/^[#*\s_-]+|[*_#]+/u', '', strtok($testo, "\n") ?: ''));
          $corto = mb_strlen($testo) > 240;
        ?>
        <article class="bd-card" style="border-left-color:<?= e($colore) ?>;">
          <div class="bd-top">
            <span class="bd-type" style="color:<?= e($colore) ?>;"><?= e(strtoupper($typeLabels[$tipo] ?? $tipo)) ?></span>
            <span class="bd-meta">#<?= (int) $m['id'] ?> · <?= e($m['author']) ?> → <?= e($m['recipient']) ?></span>
            <span class="bd-time"><?= e(formatLocalDateTime($m['created_at'], $profile, 'H:i')) ?> · <?= e($st[0]) ?></span>
          </div>
          <div class="bd-ttl"><?= e(mb_substr($titolo !== '' ? $titolo : '(senza testo)', 0, 160)) ?></div>
          <details class="bd-more"><summary>Testo</summary><div class="bd-body bd-full"><?= nl2br(e($testo)) ?></div></details>

          <div class="bd-actions">
            <?php if ($tipo === 'brief'): ?>
              <a class="bd-btn primary" href="?t=<?= (int) $tid ?>&amp;f=tutte">Apri brief</a>
              <span class="bd-btn">Consegne collegate: <?= (int) ($consegne[$tid] ?? 0) ?></span>
            <?php endif; ?>
            <?php if ($tipo !== 'brief' && (int) $m['id'] !== $tid): ?>
              <a class="bd-btn" href="?t=<?= (int) $tid ?>&amp;f=tutte">Apri conversazione</a>
            <?php endif; ?>
          </div>

          <details class="bd-more">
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
                <?php foreach ($statusLabels as $k => [$l, $cc]): ?>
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
    <?php if ($idx > 2): ?></div></details><?php else: ?></div><?php endif; ?>
<?php include __DIR__ . '/../_dash_footer.php'; ?>
