<?php
session_start();
require_once __DIR__ . '/../src/functions.php';
$admin = requireAdmin();
$activeAdminTab = 'access_requests';
$pageTitle = 'Inviti e richieste';
$success = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    $db = getDB();
    $mailNote = fn(bool $sent, string $email) => $sent ? "Invito inviato a {$email}." : "Invito pronto per {$email}, ma l'email non è partita: copia il link qui sotto e mandalo tu.";

    if ($action === 'invite') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $st = $db->prepare('SELECT COUNT(*) FROM users WHERE email = ?');
        $st->execute([$email]);
        if ($name === '' || mb_strlen($name) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
            $error = 'Scrivi un nome e un\'email valida.';
        } elseif ((int) $st->fetchColumn() > 0) {
            $error = 'Questa email è già iscritta.';
        } else {
            // Se c'è già una richiesta o un invito non usato per questa email, si riusa quello.
            $st = $db->prepare('SELECT id FROM access_requests WHERE email = ? AND invite_used = 0 ORDER BY id DESC LIMIT 1');
            $st->execute([$email]);
            $id = (int) $st->fetchColumn();
            if (!$id) {
                $db->prepare('INSERT INTO access_requests (name, email) VALUES (?, ?)')->execute([$name, $email]);
                $id = (int) $db->lastInsertId();
            }
            $success = $mailNote(inviteApproveAndSend($id), $email);
        }
    } else {
        $st = $db->prepare('SELECT * FROM access_requests WHERE id = ? AND invite_used = 0');
        $st->execute([$id]);
        $req = $st->fetch();
        if (!$req) {
            $error = 'Richiesta non trovata o invito già usato.';
        } elseif ($action === 'approve') {
            $success = $mailNote(inviteApproveAndSend($id), $req['email']);
        } elseif ($action === 'reject') {
            $db->prepare("UPDATE access_requests SET status = 'rejected', invite_token = NULL, decided_at = NOW() WHERE id = ? AND invite_used = 0")->execute([$id]);
            $success = $req['status'] === 'approved' ? 'Invito annullato.' : 'Richiesta rifiutata.';
        }
    }
}

$requests = getDB()->query("SELECT * FROM access_requests ORDER BY (status = 'pending') DESC, COALESCE(decided_at, created_at) DESC LIMIT 300")->fetchAll();

include __DIR__ . '/_admin_header.php';
?>
  <?php if ($success): ?><div class="alert success"><?= e($success) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>

  <div class="card">
    <?php if (registrationInviteOnly()): ?>
      <p class="mb-0"><strong>Iscrizioni solo su invito.</strong> Ogni invito vale per una sola email, una volta sola, per <?= INVITE_DAYS ?> giorni. <a href="/admin_general.php">Cambia</a></p>
    <?php else: ?>
      <p class="mb-0"><strong>Iscrizioni aperte a tutti:</strong> gli inviti non sono necessari. Per far entrare solo chi decidi tu, scegli «Solo su invito» in <a href="/admin_general.php">Impostazioni generali</a>.</p>
    <?php endif; ?>
  </div>

  <form method="post" class="card">
    <?= csrfField() ?>
    <input type="hidden" name="action" value="invite">
    <strong>Invita una persona</strong>
    <label for="inv-name">Nome</label>
    <input type="text" id="inv-name" name="name" required maxlength="150">
    <label for="inv-email">Email (se usa Google, quella del suo account Google)</label>
    <input type="email" id="inv-email" name="email" required maxlength="190">
    <button type="submit" class="btn mt-3">Invia invito</button>
  </form>

  <?php foreach ($requests as $r):
      $valid = inviteIsValid($r);
      [$label, $tone] = $r['status'] === 'pending' ? ['In attesa di risposta', 'warning']
          : ($r['status'] === 'rejected' ? ['Rifiutata o annullata', 'secondary']
          : ((int) $r['invite_used'] ? ['Iscritto', 'success'] : ($valid ? ['Invitato, non ancora iscritto', 'info'] : ['Invito scaduto', 'secondary']))); ?>
    <div class="card">
      <div class="d-flex justify-content-between align-items-start flex-wrap">
        <div>
          <strong><?= e($r['name']) ?></strong> <span class="badge badge-<?= $tone ?>"><?= e($label) ?></span><br>
          <small class="text-muted"><?= e($r['email']) ?><?= $r['band_name'] ? ' · ' . e($r['band_name']) : '' ?> · <?= e(formatLocalDateTime($r['created_at'], null)) ?></small>
          <?php if ($r['message']): ?><p class="mt-2 mb-0"><?= nl2br(e($r['message'])) ?></p><?php endif; ?>
          <?php if ($valid): ?><p class="mt-2 mb-0"><small>Link personale: <code><?= e(inviteLink($r)) ?></code></small></p><?php endif; ?>
        </div>
        <?php if (!(int) $r['invite_used']): ?>
          <div class="d-flex">
            <form method="post" class="mr-2">
              <?= csrfField() ?>
              <input type="hidden" name="action" value="approve">
              <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
              <button class="btn btn-sm btn-primary" type="submit"><?= $r['status'] === 'pending' ? 'Approva e invita' : ($valid ? 'Invia di nuovo' : 'Invita') ?></button>
            </form>
            <?php if ($r['status'] === 'pending' || $valid): ?>
              <form method="post">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="reject">
                <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                <button class="btn btn-sm btn-danger" type="submit"><?= $valid ? 'Annulla invito' : 'Rifiuta' ?></button>
              </form>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
<?php include __DIR__ . '/_admin_footer.php'; ?>
