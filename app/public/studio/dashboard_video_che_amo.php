<?php require_once __DIR__ . '/_studio_boot.php'; /* GENERATO da scripts/make-studio.py: non modificare a mano */ ?>
<?php
session_start();
require_once __DIR__ . '/../../src/functions.php';
require_once __DIR__ . '/../../src/youtube.php';
$user = requireLogin();
$profile = getActingProfile($user); requireFullOwnerAccess($user, $profile);
$activeTab = 'che_amo';
$pageTitle = 'Video che amo';
$uid = (int) $profile['id'];
$error = null;
$flash = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $vid = (string) ($_POST['video_id'] ?? '');
        $title = mb_substr(trim((string) ($_POST['video_title'] ?? '')), 0, 200);
        $channel = mb_substr(trim((string) ($_POST['video_channel'] ?? '')), 0, 160);
        $thumb = (string) ($_POST['video_thumb'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{6,20}$/', $vid) || $title === '') {
            $error = 'Video non valido: cerca di nuovo e scegli un risultato.';
        } else {
            if (!preg_match('#^https://i\.ytimg\.com/#', $thumb)) {
                $thumb = null;
            }
            // Un elemento appena aggiunto è pubblico: come per gli altri "che amo" si può nasconderlo dalla lista.
            getDB()->prepare('INSERT IGNORE INTO fan_favorite_videos (user_id, youtube_video_id, video_title, video_channel, video_thumb, is_public, sort_order)
                VALUES (?, ?, ?, ?, ?, 1, (SELECT n FROM (SELECT COALESCE(MAX(sort_order),0)+1 AS n FROM fan_favorite_videos WHERE user_id=?) t))')
                ->execute([$uid, $vid, $title, $channel ?: null, $thumb, $uid]);
            $flash = 'Video aggiunto a Video che amo.';
        }
    } elseif ($action === 'toggle') {
        getDB()->prepare('UPDATE fan_favorite_videos SET is_public = 1 - is_public WHERE id = ? AND user_id = ?')->execute([(int) ($_POST['id'] ?? 0), $uid]);
    } elseif ($action === 'remove') {
        getDB()->prepare('DELETE FROM fan_favorite_videos WHERE id = ? AND user_id = ?')->execute([(int) ($_POST['id'] ?? 0), $uid]);
    } elseif ($action === 'save_note') {
        $note = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 2000);
        getDB()->prepare('UPDATE fan_favorite_videos SET note = ? WHERE id = ? AND user_id = ?')->execute([$note !== '' ? $note : null, (int) ($_POST['id'] ?? 0), $uid]);
    }
    header('Location: /dashboard_video_che_amo.php' . ($flash ? '?ok=1' : ''));
    exit;
}

$q = trim((string) ($_GET['q'] ?? ''));
$results = $q !== '' ? youtubeSearchVideos(mb_substr($q, 0, 100), 8) : [];
$searchError = ($q !== '' && !getYoutubeApiKey()) ? 'La ricerca YouTube non è ancora configurata dall\'amministratore.' : null;
$stmt = getDB()->prepare('SELECT * FROM fan_favorite_videos WHERE user_id = ? ORDER BY sort_order DESC, id DESC');
$stmt->execute([$uid]);
$items = $stmt->fetchAll();

include __DIR__ . '/../_dash_header.php';
?>
<div class="section-title" style="margin-top:0;">Video che amo</div>
<p style="color:var(--text-muted);font-size:13px;">Cerca un video su YouTube e aggiungilo alla tua lista. Ogni video ha una sua pagina con il player, il titolo e il tuo commento.</p>

<?php if ($flash || (!empty($_GET['ok']))): ?><div class="alert success">Video aggiunto a Video che amo.</div><?php endif; ?>
<?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>

<div class="card">
  <form method="get" style="display:flex;gap:8px;flex-wrap:wrap;">
    <input type="search" name="q" value="<?= e($q) ?>" maxlength="100" placeholder="Titolo, artista o link YouTube" style="flex:1;min-width:220px;">
    <button class="btn" type="submit"><i class="fa-brands fa-youtube"></i> Cerca</button>
  </form>
  <?php if ($searchError): ?><p style="color:#c0392b;font-size:13px;"><?= e($searchError) ?></p><?php endif; ?>
  <?php if ($q !== '' && !$results && !$searchError): ?><p style="color:var(--text-muted);font-size:13px;">Nessun video trovato.</p><?php endif; ?>
  <?php foreach ($results as $r): ?>
    <form method="post" style="display:flex;gap:10px;align-items:center;margin-top:10px;">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="add">
      <input type="hidden" name="video_id" value="<?= e($r['video_id']) ?>">
      <input type="hidden" name="video_title" value="<?= e($r['title']) ?>">
      <input type="hidden" name="video_channel" value="<?= e($r['channel']) ?>">
      <input type="hidden" name="video_thumb" value="<?= e($r['thumbnail']) ?>">
      <?php if ($r['thumbnail']): ?><img src="<?= e($r['thumbnail']) ?>" alt="" style="width:128px;height:72px;object-fit:cover;border-radius:6px;"><?php endif; ?>
      <div style="flex:1;"><b><?= e($r['title']) ?></b><div style="font-size:12px;color:var(--text-muted);"><?= e($r['channel']) ?></div></div>
      <button class="btn small" type="submit">Aggiungi</button>
    </form>
  <?php endforeach; ?>
</div>

<div class="section-title">I tuoi video (<?= count($items) ?>)</div>
<?php if (!$items): ?><p style="color:var(--text-muted);font-size:13px;">Nessun video ancora.</p><?php endif; ?>
<?php foreach ($items as $it): ?>
  <div class="card" style="display:flex;gap:12px;align-items:flex-start;margin-bottom:10px;">
    <?php if ($it['video_thumb']): ?><img src="<?= e($it['video_thumb']) ?>" alt="" style="width:128px;height:72px;object-fit:cover;border-radius:6px;flex-shrink:0;"><?php endif; ?>
    <div style="flex:1;min-width:0;">
      <b><?= e($it['video_title']) ?></b>
      <div style="font-size:12px;color:var(--text-muted);"><?= e((string) $it['video_channel']) ?> · <?= $it['is_public'] ? 'Pubblico' : 'Nascosto' ?></div>
      <form method="post" style="margin-top:6px;">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="save_note"><input type="hidden" name="id" value="<?= (int) $it['id'] ?>">
        <textarea name="note" rows="2" maxlength="2000" placeholder="Il tuo commento (facoltativo)" style="width:100%;"><?= e((string) $it['note']) ?></textarea>
        <button class="btn small secondary" type="submit" style="margin-top:4px;">Salva commento</button>
      </form>
    </div>
    <div style="display:flex;flex-direction:column;gap:6px;">
      <form method="post"><?= csrfField() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $it['id'] ?>"><button class="btn small secondary" type="submit"><?= $it['is_public'] ? 'Nascondi' : 'Pubblica' ?></button></form>
      <form method="post" onsubmit="return confirm('Rimuovere questo video?');"><?= csrfField() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?= (int) $it['id'] ?>"><button class="btn small danger" type="submit">Rimuovi</button></form>
    </div>
  </div>
<?php endforeach; ?>
<?php include __DIR__ . '/../_dash_footer.php'; ?>
