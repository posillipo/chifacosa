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

    if ($action === 'delete_thread') {
        // Elimina un brief e tutti i messaggi della sua conversazione (solo il direttore, cioè il proprietario del profilo).
        $tid = (int) ($_POST['thread_id'] ?? 0);
        $chk = getDB()->prepare('SELECT id FROM board_messages WHERE id = ? AND user_id = ? AND message_type = ? AND (thread_id = id OR thread_id IS NULL)');
        $chk->execute([$tid, $profile['id'], 'brief']);
        if ($tid > 0 && $chk->fetchColumn()) {
            getDB()->prepare('DELETE FROM board_messages WHERE user_id = ? AND (thread_id = ? OR id = ?)')->execute([$profile['id'], $tid, $tid]);
        } else {
            $error = 'Solo un brief può essere eliminato con la sua conversazione.';
        }
    }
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
$statusLabels = [
    'open' => ['Aperto', 'aperto'],
    'in_progress' => ['In corso', 'corso'],
    'delivered' => ['Consegnato', 'corso'],
    'awaiting_approval' => ['In attesa di approvazione', 'attesa'],
    'approved' => ['Approvato', 'approvata'],
    'rework' => ['Da rivedere', 'rivedere'],
    'closed' => ['Chiuso', 'chiuso'],
];

// Consegne collegate a ogni brief (messaggi di tipo consegna nella stessa conversazione).
$consegne = [];
foreach ($rows as $r) {
    if ($r['message_type'] === 'delivery') {
        $tid = $r['thread_id'] !== null ? (int) $r['thread_id'] : (int) $r['id'];
        $consegne[$tid] = ($consegne[$tid] ?? 0) + 1;
    }
}

// Tre sezioni, come nel prototipo: da approvare, aperte/in corso, chiuse/approvate.
$sezioni = ['attention' => [], 'open' => [], 'closed' => []];
foreach ($rows as $r) {
    if ($r['status'] === 'awaiting_approval') { $sezioni['attention'][] = $r; }
    elseif (in_array($r['status'], ['open', 'in_progress', 'rework', 'delivered'], true)) { $sezioni['open'][] = $r; }
    else { $sezioni['closed'][] = $r; }
}
$n = ['attention' => count($sezioni['attention']), 'open' => count($sezioni['open']), 'closed' => count($sezioni['closed'])];

function bdGiorno(string $created, ?array $profile): string {
    $giornoMsg = formatLocalDateTime($created, $profile, 'Y-m-d');
    if ($giornoMsg === date('Y-m-d')) { return 'Oggi'; }
    if ($giornoMsg === date('Y-m-d', strtotime('-1 day'))) { return 'Ieri'; }
    return formatLocalDateTime($created, $profile, 'd/m');
}

include __DIR__ . '/../_dash_header.php';
?>

  <link rel="stylesheet" href="<?= e(assetUrl('/assets/css/board.css')) ?>">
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
          <?php foreach (['open' => 'Aperto', 'in_progress' => 'In corso', 'awaiting_approval' => 'In attesa di approvazione'] as $k => $l): ?>
            <option value="<?= e($k) ?>" <?= $k === 'open' ? 'selected' : '' ?>><?= e($l) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <button type="submit" class="btn">Pubblica</button>
  </form>

  <div class="bd2" id="bd2">
    <div class="bd2-counters">
      <a class="bd2-counter alert" href="#sec-attention"><span class="num"><?= (int) $n['attention'] ?></span><span><b>In attesa di approvazione</b><br><small>Consegne da approvare o rifiutare</small></span></a>
      <a class="bd2-counter" href="#sec-open"><span class="num"><?= (int) $n['open'] ?></span><span><b>Aperte e in corso</b><br><small>Brief e note da seguire</small></span></a>
      <a class="bd2-counter" href="#sec-closed"><span class="num"><?= (int) $n['closed'] ?></span><span><b>Chiuse</b><br><small>Completate e approvate</small></span></a>
    </div>

    <div class="bd2-filters" role="group" aria-label="Filtra per tipo">
      <button class="bd2-chip" type="button" data-filter="all" aria-pressed="true">Tutti</button>
      <button class="bd2-chip" type="button" data-filter="brief" aria-pressed="false">Brief</button>
      <button class="bd2-chip" type="button" data-filter="consegna" aria-pressed="false">Consegne</button>
      <button class="bd2-chip" type="button" data-filter="revisione" aria-pressed="false">Revisioni</button>
      <button class="bd2-chip" type="button" data-filter="nota" aria-pressed="false">Note</button>
      <input class="bd2-search" type="search" placeholder="Cerca in bacheca…" aria-label="Cerca in bacheca">
      <span class="bd2-count"></span>
    </div>

    <?php
    $titoli = [
        'attention' => ['Richiede la tua attenzione', 'Consegne da approvare o da rifare: parti da qui.', 'bd2-attention'],
        'open' => ['Aperte e in corso', 'Brief e note ancora da seguire.', ''],
        'closed' => ['Chiuse recenti', 'Completate o approvate, in ordine di orario.', ''],
    ];
    foreach ($titoli as $sec => [$titolo, $hint, $extra]):
      $cls = $sec === 'closed' ? 'grid' : '';
    ?>
    <section class="bd2-section <?= e($extra) ?>" id="sec-<?= e($sec) ?>">
      <div class="bd2-section-head">
        <h2><?= e($titolo) ?></h2>
        <span class="n"><?= (int) $n[$sec] ?></span>
        <span class="hint"><?= e($hint) ?></span>
      </div>
      <?php if (!$sezioni[$sec]): ?>
        <div class="card bd2-muted">Nessuna attività in questa sezione.</div>
      <?php endif; ?>
      <div class="bd2-cards <?= e($cls) ?>">
        <?php foreach ($sezioni[$sec] as $m):
          $tid = $m['thread_id'] !== null ? (int) $m['thread_id'] : (int) $m['id'];
          $tipo = $m['message_type'];
          $st = $statusLabels[$m['status']] ?? [$m['status'], 'aperto'];
          $testo = trim((string) $m['body']);
          $titolo = trim(preg_replace('/^[#*\s_-]+|[*_#]+/u', '', strtok($testo, "\n") ?: ''));
          $tipoCls = ['brief' => 'brief', 'delivery' => 'consegna', 'review' => 'revisione', 'note' => 'nota'][$tipo] ?? 'nota';
          $dataSearch = mb_strtolower($titolo . ' ' . $testo . ' ' . $m['author'] . ' ' . $m['recipient'] . ' #' . $m['id']);
        ?>
        <article class="bd2-card t-<?= e($tipoCls) ?><?= $sec === 'attention' ? ' attention' : '' ?>" data-type="<?= e($tipoCls) ?>" data-search="<?= e($dataSearch) ?>">
          <div class="bd2-top">
            <span class="bd2-type"><?= e($typeLabels[$tipo] ?? $tipo) ?></span>
            <span class="bd2-id">#<?= (int) $m['id'] ?></span>
            <span class="bd2-status s-<?= e($st[1]) ?>"><?= e($st[0]) ?></span>
          </div>
          <h3><?= e(mb_substr($titolo !== '' ? $titolo : '(senza testo)', 0, 160)) ?></h3>
          <p class="bd2-excerpt"><?= e(mb_substr($testo, 0, 260)) ?></p>
          <?php if (mb_strlen($testo) > 260): ?>
          <details class="bd2-full"><summary>Mostra testo completo</summary><div class="bd2-fulltext"><?= e($testo) ?></div></details>
          <?php endif; ?>
          <div class="bd2-meta">
            <span><?= e($m['author']) ?></span> → <span><?= e($m['recipient']) ?></span>
            <span>· <?= e(bdGiorno($m['created_at'], $profile)) ?> alle <?= e(formatLocalDateTime($m['created_at'], $profile, 'H:i')) ?></span>
          </div>
          <div class="bd2-actions">
            <?php if ($m['status'] === 'awaiting_approval'): ?>
              <form method="post" class="bd2-inline">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="set_status">
                <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                <input type="hidden" name="status" value="approved">
                <button class="bd2-btn approve" type="submit">Approva</button>
              </form>
            <?php endif; ?>
            <?php if ($tipo === 'brief'): ?>
              <span class="bd2-linked">Consegne collegate: <?= (int) ($consegne[$tid] ?? 0) ?></span>
              <form method="post" class="bd2-inline" data-confirm="Eliminare il brief #<?= (int) $tid ?> e tutti i messaggi collegati? L'operazione non si può annullare.">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="delete_thread">
                <input type="hidden" name="thread_id" value="<?= (int) $tid ?>">
                <button class="bd2-btn danger" type="submit">Elimina brief</button>
              </form>
            <?php endif; ?>
          </div>
          <details class="bd2-more">
            <summary>Rispondi o cambia stato</summary>
            <form method="post">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="reply">
              <input type="hidden" name="reply_to_id" value="<?= (int) $m['id'] ?>">
              <input type="hidden" name="recipient" value="<?= e($m['author']) ?>">
              <input type="hidden" name="type" value="review">
              <input type="hidden" name="status" value="open">
              <input type="text" name="body" placeholder="Rispondi in questa conversazione..." required>
              <button type="submit" class="bd2-btn">Rispondi</button>
            </form>
            <form method="post">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="set_status">
              <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
              <select name="status">
                <?php foreach ($statusLabels as $k => [$l, $cc]): ?>
                  <option value="<?= e($k) ?>" <?= $k === $m['status'] ? 'selected' : '' ?>><?= e($l) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="submit" class="bd2-btn">Aggiorna stato</button>
            </form>
          </details>
        </article>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endforeach; ?>

    <div class="bd2-empty">Nessuna attività corrisponde al filtro. Prova con «Tutti».</div>
  </div>
  <script src="<?= e(assetUrl('/assets/js/board.js')) ?>" defer></script>
<?php include __DIR__ . '/../_dash_footer.php'; ?>
