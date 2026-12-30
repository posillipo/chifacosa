<?php
session_start();
require_once __DIR__ . '/../src/functions.php';
require_once __DIR__ . '/../src/turnstile.php';

$refSlug = trim((string) ($_GET['ref'] ?? $_POST['ref'] ?? ''));
// Con le iscrizioni aperte questa pagina rimanda alla registrazione (vecchi link già condivisi).
if (!registrationInviteOnly()) {
    header('Location: /register.php' . ($refSlug !== '' ? ('?ref=' . urlencode($refSlug)) : ''));
    exit;
}

$google = $_SESSION['invite_google'] ?? null; // arriva da "Accedi con Google" con un'email non invitata
$sent = false;
$error = null;
$name = trim((string) ($_POST['name'] ?? $google['name'] ?? ''));
$email = trim((string) ($_POST['email'] ?? $google['email'] ?? ''));
$message = trim((string) ($_POST['message'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    if ($name === '' || mb_strlen($name) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $error = 'Scrivi il tuo nome e un\'email valida.';
    } elseif (mb_strlen($message) > 1000) {
        $error = 'Il messaggio può avere al massimo 1000 caratteri.';
    } elseif (!verifyTurnstileToken()) {
        $error = 'Verifica antispam non riuscita, riprova.';
    } else {
        $db = getDB();
        // Risposta uguale in ogni caso: non si rivela se quell'email è già iscritta, invitata o in attesa.
        $st = $db->prepare("SELECT (SELECT COUNT(*) FROM users WHERE email = ?) + (SELECT COUNT(*) FROM access_requests WHERE email = ? AND status = 'pending')");
        $st->execute([$email, $email]);
        $recent = (int) $db->query("SELECT COUNT(*) FROM access_requests WHERE status = 'pending' AND created_at > NOW() - INTERVAL 1 HOUR")->fetchColumn();
        if ((int) $st->fetchColumn() === 0 && !inviteForEmail($email) && $recent < 50) {
            $st = $db->prepare('SELECT id FROM users WHERE slug = ? AND is_active = 1');
            $st->execute([$refSlug]);
            $db->prepare('INSERT INTO access_requests (name, email, message, referrer_user_id) VALUES (?,?,?,?)')
                ->execute([$name, $email, $message ?: null, $st->fetchColumn() ?: null]);
            if ($recent < 10) { // oltre, niente email a raffica: le richieste restano in Admin
                inviteNotifyAdmins($name, $email, $message);
            }
        }
        unset($_SESSION['invite_google']);
        $sent = true;
    }
}
?>
<!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Chiedi un invito — <?= e(siteName()) ?></title>
<link rel="stylesheet" href="<?= assetUrl('/assets/css/style.css') ?>">
<?= embedPrivacyScript() ?>
</head>
<body>
<div class="auth-split">
  <div class="auth-split-brand">
    <div class="logo"><?= e(siteName()) ?></div>
    <h1>Si entra <span class="highlight">su invito</span>.</h1>
  </div>
  <div class="auth-split-form">
    <div class="auth-split-form-inner">
      <?php if ($sent): ?>
        <div class="alert success"><strong>Richiesta ricevuta.</strong><br>Se viene approvata riceverai un'email con il link per creare la tua pagina.</div>
      <?php else: ?>
        <?php if ($google && !$error): ?>
          <div class="alert error"><strong><?= e($google['email']) ?></strong> non ha un invito attivo. Se l'hai ricevuto su un altro indirizzo, <a href="/auth_google_start.php">entra con quell'account Google</a>.</div>
        <?php elseif (isset($_GET['invito'])): ?>
          <div class="alert error">Questo invito non è più valido: è scaduto, è già stato usato o è stato annullato.</div>
        <?php endif; ?>
        <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
        <p>Per creare una pagina su <?= e(siteName()) ?> serve un invito. Chiedilo qui.</p>
        <form method="post">
          <?= csrfField() ?>
          <input type="hidden" name="ref" value="<?= e($refSlug) ?>">
          <label for="ra-name">Nome / Nome d'arte</label>
          <input type="text" id="ra-name" name="name" required maxlength="150" value="<?= e($name) ?>">
          <label for="ra-email">Email (meglio quella del tuo account Google)</label>
          <input type="email" id="ra-email" name="email" required maxlength="190" value="<?= e($email) ?>">
          <label for="ra-msg">Chi sei e perché vuoi entrare (facoltativo)</label>
          <textarea id="ra-msg" name="message" rows="4" maxlength="1000"><?= e($message) ?></textarea>
          <?= renderTurnstileWidget() ?>
          <button type="submit" class="btn-dark">Chiedi un invito</button>
        </form>
      <?php endif; ?>
      <p>Hai già un account? <a href="/login.php">Accedi</a></p>
    </div>
  </div>
</div>
</body>
</html>
