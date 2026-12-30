<?php
// Iscrizioni aperte o solo su invito (Admin → Impostazioni generali). L'invito è una riga di access_requests
// approvata da un amministratore: vale per quella email, una volta sola, per INVITE_DAYS giorni.

const INVITE_DAYS = 30;

function registrationInviteOnly(): bool {
    return getSiteSetting('registration_mode') === 'invite';
}

function inviteIsValid(array $r): bool {
    return $r['status'] === 'approved' && !(int) $r['invite_used'] && !empty($r['decided_at'])
        && strtotime($r['decided_at']) > time() - INVITE_DAYS * 86400;
}

function inviteFind(string $column, string $value): ?array {
    if ($value === '') {
        return null;
    }
    $column = $column === 'invite_token' ? 'invite_token' : 'email';
    $st = getDB()->prepare("SELECT * FROM access_requests WHERE {$column} = ? AND status = 'approved' AND invite_used = 0 ORDER BY id DESC");
    $st->execute([$value]);
    foreach ($st->fetchAll() as $r) {
        if (inviteIsValid($r)) {
            return $r;
        }
    }
    return null;
}

function inviteForEmail(string $email): ?array {
    return inviteFind('email', trim($email));
}

function inviteForToken(string $token): ?array {
    return inviteFind('invite_token', trim($token));
}

// Segna l'invito come usato; false se nel frattempo è già stato usato o annullato.
function inviteClaim(int $id): bool {
    $st = getDB()->prepare("UPDATE access_requests SET invite_used = 1 WHERE id = ? AND invite_used = 0 AND status = 'approved'");
    $st->execute([$id]);
    return $st->rowCount() === 1;
}

function inviteLink(array $r): string {
    return siteUrl('/register.php?invite=' . $r['invite_token']);
}

// Approva (o rinnova) una richiesta: nuovo codice, nuova scadenza ed email con il link. Ritorna true se l'email è partita.
function inviteApproveAndSend(int $id): bool {
    getDB()->prepare("UPDATE access_requests SET status = 'approved', invite_token = ?, decided_at = NOW() WHERE id = ? AND invite_used = 0")
        ->execute([bin2hex(random_bytes(24)), $id]);
    $st = getDB()->prepare('SELECT * FROM access_requests WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r || !inviteIsValid($r)) {
        return false;
    }
    return inviteSendMail([[$r['email'], $r['name']]], 'Il tuo invito per ' . siteName(),
        "Ciao {$r['name']},\n\nsei stato invitato su " . siteName() . ".\n\nCrea la tua pagina da qui: " . inviteLink($r)
        . "\n\nL'invito è personale: vale per l'indirizzo {$r['email']} e scade tra " . INVITE_DAYS . " giorni.\n\nA presto,\n" . siteName());
}

function inviteNotifyAdmins(string $name, string $email, string $message): void {
    $admins = getDB()->query('SELECT email FROM users WHERE is_admin = 1 AND is_active = 1')->fetchAll(PDO::FETCH_COLUMN);
    inviteSendMail(array_map(fn($a) => [$a, $a], $admins), 'Richiesta di invito su ' . siteName() . ': ' . $name,
        "Nome: {$name}\nEmail: {$email}\n" . ($message !== '' ? "\n{$message}\n" : '') . "\nApprova o rifiuta: " . siteUrl('/admin_access_requests.php'));
}

function inviteSendMail(array $to, string $subject, string $body): bool {
    $cfg = getSmtpConfig();
    if (!$cfg['host']) {
        return false;
    }
    require_once __DIR__ . '/mailer.php';
    $subject = trim(preg_replace('/\s+/', ' ', $subject));
    $ok = false;
    foreach ($to as [$email, $name]) {
        $mailer = new SimpleSmtpMailer($cfg['host'], $cfg['port'], $cfg['user'], $cfg['pass'], $cfg['secure'], $cfg['verifyCert']);
        $ok = $mailer->send($cfg['from'], $cfg['fromName'], $email, trim(preg_replace('/\s+/', ' ', $name)), $subject, $body) || $ok;
    }
    return $ok;
}
