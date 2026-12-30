<?php
session_start();
require_once __DIR__ . '/../src/functions.php';
$user = requireLogin();
$profile = getActingProfile($user);
$activeTab = 'invite';
$pageTitle = 'Invita';

$inviteLink = siteUrl('/register.php?ref=' . $profile['slug']);

$stmt = getDB()->prepare("SELECT COUNT(*) c FROM access_requests WHERE referrer_user_id = ? AND invite_used = 1");
$stmt->execute([$profile['id']]);
$totalJoined = (int) $stmt->fetch()['c'];

include __DIR__ . '/_dash_header.php';
?>

  <div class="card">
    <strong>Il tuo link di invito</strong>
    <?php if (registrationInviteOnly()): ?><p>Chi lo apre può chiedere un invito: entra solo dopo l'approvazione di chi amministra <?= e(siteName()) ?>.</p><?php endif; ?>
    <div style="display:flex;gap:8px;margin-top:10px;flex-wrap:wrap;">
      <input type="text" readonly value="<?= e($inviteLink) ?>" id="invite-link-input" style="flex:1;min-width:200px;">
      <button type="button" class="btn small" onclick="navigator.clipboard.writeText(document.getElementById('invite-link-input').value); this.textContent='Copiato!'; setTimeout(() => this.textContent='Copia', 1500);">Copia</button>
    </div>
  </div>

  <div class="card">
    <strong><?= $totalJoined ?></strong> persone si sono iscritte grazie al tuo link
  </div>
<?php include __DIR__ . '/_dash_footer.php'; ?>
