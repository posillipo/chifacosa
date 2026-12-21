<?php require_once __DIR__ . '/_studio_boot.php'; /* GENERATO da scripts/make-studio.py: non modificare a mano */ ?>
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
$flash = $_SESSION['board_flash'] ?? null;
unset($_SESSION['board_flash']);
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
    if ($action === 'create_sector') {
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 80) {
            $error = 'Il nome del settore è obbligatorio (massimo 80 caratteri).';
        } else {
            $desc = mb_substr(trim((string) ($_POST['description'] ?? '')), 0, 2000) ?: null;
            getDB()->prepare('INSERT IGNORE INTO board_sectors (user_id, name, description) VALUES (?, ?, ?)')->execute([$profile['id'], $name, $desc]);
        }
    }
    if ($action === 'add_sector_project' || $action === 'remove_sector_project') {
        $sid = (int) ($_POST['sector_id'] ?? 0);
        $pid = (int) ($_POST['marketing_project_id'] ?? 0);
        $own = getDB()->prepare('SELECT id FROM board_sectors WHERE id = ? AND user_id = ?');
        $own->execute([$sid, $profile['id']]);
        if ($own->fetchColumn() && $pid > 0) {
            if ($action === 'add_sector_project') {
                $chkP = getDB()->prepare('SELECT id FROM marketing_projects WHERE id = ? AND user_id = ? AND status <> ?');
                $chkP->execute([$pid, $profile['id'], 'archived']);
                if ($chkP->fetchColumn()) {
                    getDB()->prepare('INSERT IGNORE INTO board_sector_projects (sector_id, marketing_project_id) VALUES (?, ?)')->execute([$sid, $pid]);
                    $flash = 'Progetto associato al settore.';
                } else {
                    $error = 'Il progetto scelto non esiste o è archiviato.';
                }
            } else {
                getDB()->prepare('DELETE FROM board_sector_projects WHERE sector_id = ? AND marketing_project_id = ?')->execute([$sid, $pid]);
                $flash = 'Progetto rimosso dal settore.';
            }
        } else {
            $error = 'Scegli un settore e un progetto validi.';
        }
    }
    if ($action === 'update_sector_description') {
        $sid = (int) ($_POST['sector_id'] ?? 0);
        $desc = mb_substr(trim((string) ($_POST['description'] ?? '')), 0, 2000) ?: null;
        getDB()->prepare('UPDATE board_sectors SET description = ? WHERE id = ? AND user_id = ?')->execute([$desc, $sid, $profile['id']]);
    }
    if ($action === 'remove_member') {
        $sid = (int) ($_POST['sector_id'] ?? 0);
        $actorRm = apiNormalizeBoardActor((string) ($_POST['actor'] ?? ''));
        $own = getDB()->prepare('SELECT id FROM board_sectors WHERE id = ? AND user_id = ?');
        $own->execute([$sid, $profile['id']]);
        if ($own->fetchColumn() && $actorRm !== null) {
            getDB()->prepare('DELETE FROM board_sector_members WHERE sector_id = ? AND actor = ?')->execute([$sid, $actorRm]);
            $flash = 'Dipendente rimosso dal settore.';
        }
    }
    if ($action === 'add_member') {
        $sid = (int) ($_POST['sector_id'] ?? 0);
        $actor = apiNormalizeBoardActor((string) ($_POST['actor'] ?? ''));
        $chk = getDB()->prepare('SELECT id FROM board_sectors WHERE id = ? AND user_id = ?');
        $chk->execute([$sid, $profile['id']]);
        if ($actor !== null && $chk->fetchColumn()) {
            $head = isset($_POST['is_head']) ? 1 : 0;
            getDB()->prepare('INSERT INTO board_sector_members (sector_id, actor, is_head) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE is_head = VALUES(is_head)')
                ->execute([$sid, $actor, $head]);
            if ($head) {
                getDB()->prepare('UPDATE board_sector_members SET is_head = 0 WHERE sector_id = ? AND actor <> ?')->execute([$sid, $actor]);
            }
        } else {
            $error = 'Scegli un settore e un\'etichetta valida (es. claude, grok, manus).';
        }
    }
    if ($action === 'post' || $action === 'reply') {
        $body = trim($_POST['body'] ?? '');
        $sectorId = (int) ($_POST['sector_id'] ?? 0) ?: null;
        $title = mb_substr(trim((string) ($_POST['title'] ?? '')), 0, 160) ?: null;
        $recRaw = $_POST['recurrence'] ?? 'none';
        $recurrence = in_array($recRaw, ['none', 'daily', 'weekly', 'monthly'], true) ? $recRaw : 'none';
        $recipient = apiNormalizeBoardActor((string) ($_POST['recipient'] ?? 'all')) ?? 'all';
        $type = in_array($_POST['type'] ?? 'note', BOARD_MESSAGE_TYPES, true) ? ($_POST['type'] ?? 'note') : 'note';
        $status = in_array($_POST['status'] ?? 'open', BOARD_STATUSES, true) ? ($_POST['status'] ?? 'open') : 'open';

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
                    // La risposta resta nel settore dell'attività a cui risponde.
                    $rootSecStmt = getDB()->prepare('SELECT sector_id FROM board_messages WHERE id = ?');
                    $rootSecStmt->execute([$threadId]);
                    $rootSec = $rootSecStmt->fetchColumn();
                    $sectorId = ($rootSec !== false && $rootSec !== null) ? (int) $rootSec : null;
                }
            }
            // Risposta a chi non fa (più) parte del settore: non potrebbe leggerla, quindi va a tutto il settore.
            if ($action === 'reply' && $sectorId !== null && !in_array($recipient, ['all', BOARD_DIRECTOR_ACTOR], true)
                && !apiBoardIsMember((int) $profile['id'], $sectorId, $recipient)) {
                $recipient = 'all';
            }
            if ($error === null && $sectorId !== null) {
                $own = getDB()->prepare('SELECT id FROM board_sectors WHERE id = ? AND user_id = ?');
                $own->execute([$sectorId, $profile['id']]);
                $error = $own->fetchColumn()
                    ? apiBoardSectorWriteError((int) $profile['id'], $sectorId, BOARD_DIRECTOR_ACTOR, $recipient)
                    : 'Il settore scelto non esiste più.';
            }
            if ($error === null) {
                $stmt = getDB()->prepare('INSERT INTO board_messages (user_id, thread_id, reply_to_id, author, recipient, message_type, status, body, sector_id, title, recurrence) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
                $stmt->execute([$profile['id'], $threadId, $replyToId, 'direttore', $recipient, $type, $status, $body, $sectorId, $title, $recurrence]);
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
    // Dopo un salvataggio riuscito si ricarica la pagina in GET: con F5 il messaggio non viene pubblicato due volte.
    if ($error === null) {
        $_SESSION['board_flash'] = $flash ?? 'Fatto.';
        header('Location: ' . $_SERVER['REQUEST_URI']);
        exit;
    }
}


$stmt = getDB()->prepare('SELECT * FROM board_messages WHERE user_id = ? ORDER BY created_at DESC, id DESC');
$stmt->execute([$profile['id']]);
$rows = $stmt->fetchAll();

// Settori con capo ufficio e membri. Il filtro ?settore=ID mostra solo le attività di quel settore.
$sectorStmt = getDB()->prepare('SELECT id, name, description, marketing_project_id FROM board_sectors WHERE user_id = ? ORDER BY name');
$projStmt = getDB()->prepare("SELECT id, title, status FROM marketing_projects WHERE user_id = ? AND status <> 'archived' ORDER BY title");
$projStmt->execute([$profile['id']]);
$marketingProjects = $projStmt->fetchAll();
$projectTitles = [];
foreach ($marketingProjects as $mp) { $projectTitles[(int) $mp['id']] = $mp['title']; }
// Progetti associati a ciascun settore (un settore può averne più d'uno).
$sectorProjects = [];
$spStmt = getDB()->prepare('SELECT bsp.sector_id, mp.id, mp.title, mp.status FROM board_sector_projects bsp JOIN marketing_projects mp ON mp.id = bsp.marketing_project_id JOIN board_sectors bs ON bs.id = bsp.sector_id WHERE bs.user_id = ? ORDER BY mp.title');
$spStmt->execute([$profile['id']]);
foreach ($spStmt->fetchAll() as $row) { $sectorProjects[(int) $row['sector_id']][] = $row; }
$vista = ($_GET['vista'] ?? '') === 'progetti' ? 'progetti' : 'attivita';
$gestione = ($_GET['gestione'] ?? '') === '1';
$sectorStmt->execute([$profile['id']]);
$sectors = $sectorStmt->fetchAll();
$membersBySector = [];
if ($sectors) {
    $mStmt = getDB()->prepare('SELECT sector_id, actor, is_head FROM board_sector_members WHERE sector_id IN (' . implode(',', array_map(fn($x) => (int) $x['id'], $sectors)) . ') ORDER BY is_head DESC, actor');
    $mStmt->execute();
    foreach ($mStmt->fetchAll() as $m) { $membersBySector[(int) $m['sector_id']][] = $m; }
}
$sectorNames = [];
foreach ($sectors as $sec) { $sectorNames[(int) $sec['id']] = $sec['name']; }
// Settore effettivo: una risposta prende il settore dell'attività principale del suo thread.
$rootSectorOf = [];
foreach ($rows as $r) {
    if ((int) $r['id'] === (int) ($r['thread_id'] ?? $r['id'])) { $rootSectorOf[(int) $r['id']] = $r['sector_id']; }
}
foreach ($rows as $i => $r) {
    $tid = (int) ($r['thread_id'] ?? $r['id']);
    if (array_key_exists($tid, $rootSectorOf)) { $rows[$i]['sector_id'] = $rootSectorOf[$tid]; }
}
// Conteggi della colonna sinistra, sul settore effettivo e prima del filtro.
$countBySector = [];
$countAttention = 0;
foreach ($rows as $r) {
    $sid = (int) ($r['sector_id'] ?? 0);
    $countBySector[$sid] = ($countBySector[$sid] ?? 0) + 1;
    if ($r['status'] === 'awaiting_approval') { $countAttention++; }
}
$sectorFilter = isset($_GET['settore']) ? (int) $_GET['settore'] : 0;
if ($sectorFilter > 0) {
    $rows = array_values(array_filter($rows, fn($r) => (int) ($r['sector_id'] ?? 0) === $sectorFilter));
}
$recurrenceLabels = ['none' => '', 'daily' => 'Giornaliera', 'weekly' => 'Settimanale', 'monthly' => 'Mensile'];

// Consegne collegate a ogni brief (messaggi di tipo consegna nella stessa conversazione).
$consegne = [];
foreach ($rows as $r) {
    if ($r['message_type'] === 'delivery') {
        $tid = $r['thread_id'] !== null ? (int) $r['thread_id'] : (int) $r['id'];
        $consegne[$tid] = ($consegne[$tid] ?? 0) + 1;
    }
}

function bdGiorno(string $created, ?array $profile): string {
    $giornoMsg = formatLocalDateTime($created, $profile, 'Y-m-d');
    // "Oggi" va calcolato nel fuso del profilo, non in quello del server.
    if ($giornoMsg === formatLocalDateTime(date('Y-m-d H:i:s'), $profile, 'Y-m-d')) { return 'Oggi'; }
    if ($giornoMsg === formatLocalDateTime(date('Y-m-d H:i:s', time() - 86400), $profile, 'Y-m-d')) { return 'Ieri'; }
    return formatLocalDateTime($created, $profile, 'd/m/Y');
}



// ── Dati per l'interfaccia ───────────────────────────────────────────────────────────────────
$tipoLabel = ['brief' => 'Brief', 'delivery' => 'Consegna', 'review' => 'Revisione', 'note' => 'Nota'];
$tipoCls = ['brief' => 'brief', 'delivery' => 'consegna', 'review' => 'revisione', 'note' => 'nota'];
$statoLabel = [
    'open' => 'Aperto', 'in_progress' => 'In corso', 'delivered' => 'Consegnato',
    'awaiting_approval' => 'Da approvare', 'approved' => 'Approvato', 'rework' => 'Da rivedere', 'closed' => 'Chiuso',
];
$statoCls = [
    'open' => 'aperto', 'in_progress' => 'corso', 'delivered' => 'corso', 'awaiting_approval' => 'attesa',
    'approved' => 'ok', 'rework' => 'rivedere', 'closed' => 'chiuso',
];

$groups = [];
foreach ($rows as $r) {
    $groups[bdGiorno($r['created_at'], $profile)][] = $r;
}

$regolaTesto = null;
foreach ($sectors as $sec) {
    if ((int) $sec['id'] === $sectorFilter) { $regolaTesto = $sec['description']; }
}

function bdTitolo(array $m): string {
    $t = trim((string) ($m['title'] ?? ''));
    if ($t !== '') { return $t; }
    $prima = trim(strtok(trim((string) $m['body']), "\n"));
    return $prima !== '' ? mb_substr($prima, 0, 140) : '(senza testo)';
}

function bdStatoProgetto(string $st): string {
    return ['active' => 'Attivo', 'completed' => 'Completato'][$st] ?? $st;
}

include __DIR__ . '/../_dash_header.php';
?>
  <link rel="stylesheet" href="<?= e(assetUrl('/assets/css/board.css')) ?>">

  <div class="bd3">
    <header class="bd3-head">
      <div>
        <h1>Bacheca</h1>
        <p class="bd3-sub">Attività tra direttore, settori e intelligenze artificiali.
          <?php if ($countAttention): ?><span class="bd3-pill warn"><?= (int) $countAttention ?> da approvare</span><?php endif; ?></p>
      </div>
      <div class="bd3-headactions">
        <a class="bd3-iconbtn<?= $gestione ? ' on' : '' ?>" href="?gestione=1<?= $sectorFilter > 0 ? '&amp;settore=' . $sectorFilter . '#sec-' . $sectorFilter : '' ?>" title="<?= $sectorFilter > 0 ? 'Impostazioni di ' . e($sectorNames[$sectorFilter] ?? 'settore') : 'Impostazioni settori' ?>" aria-label="Impostazioni settori">⚙</a>
      </div>
      <?php $bozza = ($error !== null && ($_POST['action'] ?? '') === 'post') ? $_POST : []; // dopo un errore il testo scritto non si perde ?>
      <details class="bd3-new"<?= $bozza ? ' open' : '' ?>>
        <summary class="bd3-btn primary">+ Nuova attività</summary>
        <form method="post" class="bd3-form">
          <?= csrfField() ?>
          <input type="hidden" name="action" value="post">
          <input type="text" name="title" maxlength="160" placeholder="Titolo (facoltativo)" value="<?= e($bozza['title'] ?? '') ?>">
          <textarea name="body" rows="3" required placeholder="Scrivi il brief, la nota o la richiesta"><?= e($bozza['body'] ?? '') ?></textarea>
          <div class="bd3-form-row">
            <label>Settore
              <select name="sector_id">
                <option value="0">Nessun settore</option>
                <?php foreach ($sectors as $sec): ?><option value="<?= (int) $sec['id'] ?>" <?= $sectorFilter === (int) $sec['id'] ? 'selected' : '' ?>><?= e($sec['name']) ?></option><?php endforeach; ?>
              </select></label>
            <label>Tipo
              <select name="type"><?php foreach ($tipoLabel as $k => $l): ?><option value="<?= e($k) ?>" <?= $k === 'brief' ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
            <label>Destinatario <input type="text" name="recipient" value="<?= e($bozza['recipient'] ?? 'all') ?>" placeholder="all, claude, grok…"></label>
            <label>Ricorrenza
              <select name="recurrence">
                <option value="none">Una tantum</option><option value="daily">Giornaliera</option>
                <option value="weekly">Settimanale</option><option value="monthly">Mensile</option>
              </select></label>
            <label>Stato
              <select name="status">
                <option value="open">Aperto</option><option value="in_progress">In corso</option>
                <option value="awaiting_approval">Da approvare</option>
              </select></label>
          </div>
          <button type="submit" class="bd3-btn primary">Pubblica</button>
        </form>
      </details>
    </header>

    <?php if ($flash): ?><div class="bd3-flash ok"><?= e($flash) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="bd3-flash err"><?= e($error) ?></div><?php endif; ?>

    <div class="bd3-layout">
      <aside class="bd3-side" aria-label="Settori">
        <h2>Settori</h2>
        <a class="bd3-sec<?= $sectorFilter === 0 ? ' on' : '' ?>" href="?">
          <span>Tutti</span><span class="bd3-n"><?= (int) array_sum($countBySector) ?></span></a>
        <?php foreach ($sectors as $sec): $sid = (int) $sec['id']; $mem = $membersBySector[$sid] ?? []; $head = null; foreach ($mem as $m) { if ($m['is_head']) { $head = $m['actor']; } } $projs = $sectorProjects[$sid] ?? []; ?>
          <a class="bd3-sec<?= $sectorFilter === $sid ? ' on' : '' ?>" href="?settore=<?= $sid ?>">
            <span><?= e($sec['name']) ?></span>
            <span class="bd3-n"><?= (int) ($countBySector[$sid] ?? 0) ?></span>
            <small><?= $head ? 'Capo: ' . e($head) : 'Nessun capo' ?> · <?= count($mem) ?> dipendenti</small>
            <?php if ($projs): ?><small class="bd3-projline">▸ <?= count($projs) ?> progett<?= count($projs) === 1 ? 'o' : 'i' ?></small><?php endif; ?>
          </a>
        <?php endforeach; ?>

      </aside>

      <main class="bd3-main">
        <?php if ($gestione): ?>
          <section class="bd3-manage-view">
            <h2>Gestione settori</h2>
            <p class="bd3-sub">Ogni settore ha una regola, dei dipendenti (uno può essere capo ufficio) e uno o più progetti marketing.</p>

            <form method="post" class="bd3-card bd3-newsec">
              <?= csrfField() ?><input type="hidden" name="action" value="create_sector">
              <h3>Nuovo settore</h3>
              <div class="bd3-form-row">
                <label>Nome <input type="text" name="name" maxlength="80" placeholder="es. Ufficio grafica" required></label>
              </div>
              <label>Regola generale
                <textarea name="description" rows="3" maxlength="2000" placeholder="Come lavora il settore: cosa fa, cosa non fa, che regole deve seguire"></textarea></label>
              <div><button class="bd3-btn primary" type="submit">Crea settore</button></div>
            </form>

            <?php foreach ($sectors as $sec): $sid = (int) $sec['id']; $mem = $membersBySector[$sid] ?? []; $projs = $sectorProjects[$sid] ?? []; $assocIds = array_map(fn($x) => (int) $x['id'], $projs); $dispP = array_filter($marketingProjects, fn($mp) => !in_array((int) $mp['id'], $assocIds, true)); ?>
            <article class="bd3-card bd3-sec-card<?= $sectorFilter === $sid ? ' hl' : '' ?>" id="sec-<?= $sid ?>">
              <header class="bd3-sec-card-head">
                <h3><?= e($sec['name']) ?></h3>
                <span class="bd3-n"><?= (int) ($countBySector[$sid] ?? 0) ?> attività</span>
              </header>

              <form method="post" class="bd3-rule-edit">
                <?= csrfField() ?><input type="hidden" name="action" value="update_sector_description">
                <input type="hidden" name="sector_id" value="<?= $sid ?>">
                <label><h4>Regola generale</h4>
                  <textarea name="description" rows="4" maxlength="2000"><?= e($sec['description'] ?? '') ?></textarea></label>
                <div><button class="bd3-btn primary" type="submit">Salva regola</button></div>
              </form>
              <div class="bd3-sec-stack">
                <div>
                  <h4>Progetti marketing</h4>
                  <div class="bd3-people">
                    <?php if (!$projs): ?><span class="muted">Nessun progetto</span><?php endif; ?>
                    <?php foreach ($projs as $pr): ?>
                      <span class="bd3-person proj">
                        <?= e($pr['title']) ?>
                        <form method="post">
                          <?= csrfField() ?><input type="hidden" name="action" value="remove_sector_project">
                          <input type="hidden" name="sector_id" value="<?= $sid ?>">
                          <input type="hidden" name="marketing_project_id" value="<?= (int) $pr['id'] ?>">
                          <button class="bd3-x" type="submit" aria-label="Rimuovi progetto" title="Rimuovi">×</button>
                        </form>
                      </span>
                    <?php endforeach; ?>
                  </div>
                  <?php if ($dispP): ?>
                  <form method="post" class="bd3-inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="add_sector_project">
                    <input type="hidden" name="sector_id" value="<?= $sid ?>">
                    <select name="marketing_project_id">
                      <?php foreach ($dispP as $mp): ?><option value="<?= (int) $mp['id'] ?>"><?= e($mp['title']) ?></option><?php endforeach; ?>
                    </select>
                    <button class="bd3-btn" type="submit">Associa</button>
                  </form>
                  <?php endif; ?>
                </div>
                <div>
                  <h4>Dipendenti</h4>
                  <div class="bd3-people">
                    <?php if (!$mem): ?><span class="muted">Nessun dipendente</span><?php endif; ?>
                    <?php foreach ($mem as $m): ?>
                      <span class="bd3-person<?= $m['is_head'] ? ' head' : '' ?>">
                        <?= e($m['actor']) ?><?= $m['is_head'] ? ' · capo' : '' ?>
                        <form method="post">
                          <?= csrfField() ?><input type="hidden" name="action" value="remove_member">
                          <input type="hidden" name="sector_id" value="<?= $sid ?>">
                          <input type="hidden" name="actor" value="<?= e($m['actor']) ?>">
                          <button class="bd3-x" type="submit" aria-label="Rimuovi <?= e($m['actor']) ?>" title="Rimuovi">×</button>
                        </form>
                      </span>
                    <?php endforeach; ?>
                  </div>
                  <form method="post" class="bd3-inline">
                    <?= csrfField() ?><input type="hidden" name="action" value="add_member">
                    <input type="hidden" name="sector_id" value="<?= $sid ?>">
                    <input type="text" name="actor" maxlength="30" placeholder="etichetta (es. claude)" required>
                    <label class="bd3-check"><input type="checkbox" name="is_head" value="1"> capo</label>
                    <button class="bd3-btn" type="submit">Aggiungi</button>
                  </form>
                </div>

              </div>
            </article>
            <?php endforeach; ?>
          </section>
        <?php else: ?>
        <?php if ($sectorFilter > 0 && isset($sectorNames[$sectorFilter])): $projs = $sectorProjects[$sectorFilter] ?? []; $mem = $membersBySector[$sectorFilter] ?? []; ?>
          <section class="bd3-rule">
            <h2><?= e($sectorNames[$sectorFilter]) ?></h2>
            <p class="bd3-rule-text"><strong>Regola:</strong> <?= $regolaTesto ? nl2br(e($regolaTesto)) : '<span class="muted">non impostata</span>' ?></p>
            <p><strong>Dipendenti:</strong>
              <?php if (!$mem): ?><span class="muted">nessuno</span><?php endif; ?>
              <?php foreach ($mem as $m): ?><span class="bd3-chip-m<?= $m['is_head'] ? ' head' : '' ?>"><?= e($m['actor']) ?><?= $m['is_head'] ? ' · capo' : '' ?></span><?php endforeach; ?></p>
            <p><strong>Progetti marketing:</strong>
              <?php if (!$projs): ?><span class="muted">nessuno</span><?php endif; ?>
              <?php foreach ($projs as $pr): ?><span class="bd3-chip-p"><?= e($pr['title']) ?></span><?php endforeach; ?></p>
            <nav class="bd3-tabs" aria-label="Vista del settore">
              <a class="<?= $vista === 'attivita' ? 'on' : '' ?>" href="?settore=<?= $sectorFilter ?>">Attività <span class="bd3-n"><?= (int) ($countBySector[$sectorFilter] ?? 0) ?></span></a>
              <a class="<?= $vista === 'progetti' ? 'on' : '' ?>" href="?settore=<?= $sectorFilter ?>&amp;vista=progetti">Progetti <span class="bd3-n"><?= count($projs) ?></span></a>
            </nav>
          </section>
        <?php endif; ?>

        <?php if ($sectorFilter > 0 && $vista === 'progetti'): $projs = $sectorProjects[$sectorFilter] ?? []; $assoc = array_map(fn($x) => (int) $x['id'], $projs); ?>
          <section class="bd3-projects">
            <?php if (!$projs): ?><p class="bd3-empty">Nessun progetto associato a questo settore.</p><?php endif; ?>
            <?php foreach ($projs as $pr): ?>
              <article class="bd3-proj">
                <div>
                  <strong><?= e($pr['title']) ?></strong>
                  <span class="bd3-stato s-<?= $pr['status'] === 'completed' ? 'ok' : 'aperto' ?>"><?= e(bdStatoProgetto($pr['status'])) ?></span>
                </div>
                <div class="bd3-actions">
                  <a class="bd3-btn" href="<?= e(assetUrl('/dashboard_marketing.php')) ?>">Apri nel marketing</a>
                  <form method="post">
                    <?= csrfField() ?><input type="hidden" name="action" value="remove_sector_project">
                    <input type="hidden" name="sector_id" value="<?= $sectorFilter ?>">
                    <input type="hidden" name="marketing_project_id" value="<?= (int) $pr['id'] ?>">
                    <button class="bd3-btn danger" type="submit">Rimuovi dal settore</button>
                  </form>
                </div>
              </article>
            <?php endforeach; ?>
            <?php $disp = array_filter($marketingProjects, fn($mp) => !in_array((int) $mp['id'], $assoc, true)); ?>
            <form method="post" class="bd3-form bd3-add-proj">
              <?= csrfField() ?><input type="hidden" name="action" value="add_sector_project">
              <input type="hidden" name="sector_id" value="<?= $sectorFilter ?>">
              <label>Associa un progetto marketing
                <select name="marketing_project_id" <?= $disp ? '' : 'disabled' ?>>
                  <?php if (!$disp): ?><option value="0">Nessun progetto disponibile</option><?php endif; ?>
                  <?php foreach ($disp as $mp): ?><option value="<?= (int) $mp['id'] ?>"><?= e($mp['title']) ?> (<?= e(bdStatoProgetto($mp['status'])) ?>)</option><?php endforeach; ?>
                </select></label>
              <button class="bd3-btn primary" type="submit" <?= $disp ? '' : 'disabled' ?>>Associa al settore</button>
            </form>
          </section>
        <?php else: ?>

        <div class="bd3-filters" role="group" aria-label="Filtra per tipo">
          <button class="bd3-chip" type="button" data-filter="all" aria-pressed="true">Tutti</button>
          <button class="bd3-chip" type="button" data-filter="brief" aria-pressed="false">Brief</button>
          <button class="bd3-chip" type="button" data-filter="consegna" aria-pressed="false">Consegne</button>
          <button class="bd3-chip" type="button" data-filter="revisione" aria-pressed="false">Revisioni</button>
          <button class="bd3-chip" type="button" data-filter="nota" aria-pressed="false">Note</button>
          <input class="bd3-search" type="search" placeholder="Cerca…" aria-label="Cerca in bacheca">
          <span class="bd3-count"></span>
        </div>

        <?php if (!$groups): ?><p class="bd3-empty">Nessuna attività in questo settore.</p><?php endif; ?>

        <?php foreach ($groups as $giorno => $items): ?>
          <section class="bd3-day">
            <h2><?= e($giorno) ?> <span class="bd3-n"><?= count($items) ?></span></h2>
            <?php foreach ($items as $m):
              $tipo = $m['message_type'];
              $st = $m['status'];
              $titolo = bdTitolo($m);
              $consegneN = $consegne[$m['thread_id'] !== null ? (int) $m['thread_id'] : (int) $m['id']] ?? 0;
            ?>
            <details class="bd3-item t-<?= e($tipoCls[$tipo] ?? 'nota') ?>" data-type="<?= e($tipoCls[$tipo] ?? 'nota') ?>" data-search="<?= e(mb_strtolower($titolo . ' ' . $m['body'] . ' ' . $m['author'] . ' ' . $m['recipient'])) ?>">
              <summary>
                <span class="bd3-tipo"><?= e($tipoLabel[$tipo] ?? $tipo) ?></span>
                <span class="bd3-title"><?= e($titolo) ?></span>
                <span class="bd3-stato s-<?= e($statoCls[$st] ?? 'aperto') ?>"><?= e($statoLabel[$st] ?? $st) ?></span>
                <span class="bd3-meta">#<?= (int) $m['id'] ?> · <?= e($m['author']) ?> → <?= e($m['recipient']) ?> · <?= e(formatLocalDateTime($m['created_at'], $profile, 'H:i')) ?></span>
              </summary>
              <div class="bd3-body">
                <p class="bd3-text"><?= nl2br(e($m['body'])) ?></p>
                <p class="bd3-info">
                  <?php if (!empty($m['sector_id']) && isset($sectorNames[(int) $m['sector_id']])): ?>Settore: <strong><?= e($sectorNames[(int) $m['sector_id']]) ?></strong> · <?php endif; ?>
                  <?php if (!empty($recurrenceLabels[$m['recurrence'] ?? 'none'])): ?>Ricorrenza: <?= e($recurrenceLabels[$m['recurrence']]) ?> · <?php endif; ?>
                  <?php if ($tipo === 'brief'): ?>Consegne collegate: <?= (int) $consegneN ?><?php endif; ?>
                </p>
                <div class="bd3-actions">
                  <?php if ($st === 'awaiting_approval'): ?>
                  <form method="post">
                    <?= csrfField() ?><input type="hidden" name="action" value="set_status">
                    <input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><input type="hidden" name="status" value="approved">
                    <button class="bd3-btn ok" type="submit">Approva</button>
                  </form>
                  <form method="post">
                    <?= csrfField() ?><input type="hidden" name="action" value="set_status">
                    <input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><input type="hidden" name="status" value="rework">
                    <button class="bd3-btn warn" type="submit">Da rivedere</button>
                  </form>
                  <?php endif; ?>
                  <?php if ($st !== 'closed'): ?>
                  <form method="post">
                    <?= csrfField() ?><input type="hidden" name="action" value="set_status">
                    <input type="hidden" name="id" value="<?= (int) $m['id'] ?>"><input type="hidden" name="status" value="closed">
                    <button class="bd3-btn" type="submit">Chiudi</button>
                  </form>
                  <?php endif; ?>
                  <?php if ($tipo === 'brief' && (int) ($m['thread_id'] ?? $m['id']) === (int) $m['id']): ?>
                  <form method="post" data-confirm="Eliminare il brief e tutte le sue consegne e risposte?">
                    <?= csrfField() ?><input type="hidden" name="action" value="delete_thread">
                    <input type="hidden" name="thread_id" value="<?= (int) $m['id'] ?>">
                    <button class="bd3-btn danger" type="submit">Elimina brief</button>
                  </form>
                  <?php endif; ?>
                </div>
                <form method="post" class="bd3-reply">
                  <?= csrfField() ?><input type="hidden" name="action" value="reply">
                  <input type="hidden" name="reply_to_id" value="<?= (int) $m['id'] ?>">
                  <input type="hidden" name="recipient" value="<?= e($m['author'] === BOARD_DIRECTOR_ACTOR ? $m['recipient'] : $m['author']) ?>">
                  <input type="hidden" name="type" value="note"><input type="hidden" name="status" value="open">
                  <textarea name="body" rows="2" required placeholder="Rispondi…"></textarea>
                  <button class="bd3-btn" type="submit">Rispondi</button>
                </form>
              </div>
            </details>
            <?php endforeach; ?>
          </section>
        <?php endforeach; ?>
        <p class="bd3-empty bd3-nomatch" hidden>Nessuna attività corrisponde al filtro.</p>
        <?php endif; ?>
        <?php endif; ?>
      </main>
    </div>
  </div>
  <script src="<?= e(assetUrl('/assets/js/board.js')) ?>" defer></script>
<?php include __DIR__ . '/../_dash_footer.php'; ?>
