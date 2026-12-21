<?php require_once __DIR__ . '/_studio_boot.php'; /* Override di Studio: la logica di salvataggio è quella della Timeline originale, cambia solo la parte visiva */ ?>
<?php
session_start();
require_once __DIR__ . '/../../src/functions.php';
$user = requireLogin();
$profile = getActingProfile($user); // il profilo su cui si sta agendo (proprio, o co-gestito)
$activeTab = 'post';
$pageTitle = 'Timeline';

$feedError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        // Link personalizzato per il feed (ex dashboard_feed.php, ora vive qui): impostazione
        // del profilo, non del singolo post — si aggiorna comunque ogni volta che si pubblica,
        // indipendentemente dal fatto che il post stesso vada a buon fine, così cambiare o
        // svuotare il link non richiede per forza di scrivere qualcosa di nuovo.
        $customFeedGuid = trim($_POST['custom_feed_guid'] ?? '');
        if ($customFeedGuid !== '' && !filter_var($customFeedGuid, FILTER_VALIDATE_URL)) {
            $feedError = 'Il link personalizzato per il feed non è un URL valido.';
        } else {
            $customFeedGuid = $customFeedGuid ?: null;
            $customFeedGuidSince = $profile['custom_feed_guid_since'] ?? null;
            if ($customFeedGuid !== ($profile['custom_feed_guid'] ?? null)) {
                $customFeedGuidSince = $customFeedGuid ? date('Y-m-d H:i:s') : null;
            }
            $stmt = getDB()->prepare('UPDATE profiles SET custom_feed_guid=?, custom_feed_guid_since=? WHERE user_id=?');
            $stmt->execute([$customFeedGuid, $customFeedGuidSince, $profile['id']]);
            $user = currentUser();
            $profile = getActingProfile($user);
        }

        $testo = trim($_POST['testo'] ?? '');
        // Fino a 10 foto: la prima resta su image_path (quella sola che compare nel Feed, come
        // sempre), le eventuali altre (fino a 9) alimentano il carosello nella pagina di dettaglio.
        $uploadedPhotos = handleMultiCoverUpload($profile['slug'], 'images', 10);
        $imagePath = $uploadedPhotos[0] ?? null;
        $extraPhotos = array_slice($uploadedPhotos, 1);

        // Miniatura leggera per la lista/feed, generata nel browser (canvas) al momento della
        // selezione del file — vedi commento analogo per il ritaglio avatar in
        // dashboard_profile.php: niente elaborazione lato server, non serve GD/Imagick. La foto
        // originale caricata sopra resta intatta ed è quella mostrata aprendo il post.
        $imageThumbPath = null;
        if ($imagePath) {
            $thumbData = $_POST['image_thumb_data'] ?? '';
            if ($thumbData !== '' && preg_match('#^data:image/jpeg;base64,#', $thumbData)) {
                $raw = base64_decode(substr($thumbData, strpos($thumbData, ',') + 1), true);
                if ($raw !== false && strlen($raw) > 0 && strlen($raw) < 2 * 1024 * 1024) {
                    $fname = 'thumb_' . bin2hex(random_bytes(6)) . '.jpg';
                    $dir = __DIR__ . '/../uploads/images/' . $profile['slug'];
                    if (!is_dir($dir)) {
                        mkdir($dir, 0775, true);
                    }
                    if (file_put_contents($dir . '/' . $fname, $raw) !== false) {
                        $imageThumbPath = 'uploads/images/' . $profile['slug'] . '/' . $fname;
                    }
                }
            }
        }

        $visibility = in_array($_POST['visibility'] ?? 'public', ['public', 'private', 'draft'], true) ? ($_POST['visibility'] ?? 'public') : 'public';
        $inFeed = !empty($_POST['in_feed']) ? 1 : 0;
        // Interpretato nel fuso orario scelto dal profilo (Dashboard -> Profilo e anagrafica),
        // non in quello del server — vedi parseLocalDateTime() in functions.php.
        $publishAt = parseLocalDateTime($_POST['publish_at'] ?? '', $profile, browserTzOffsetFromRequest());
        if ($publishAt && strtotime($publishAt) <= time()) {
            $publishAt = null;
        }

        // Video YouTube condiviso (scelto dalla ricerca del composer): id, titolo e miniatura, nessun file.
        $ytId = preg_match('/^[A-Za-z0-9_-]{6,20}$/', (string) ($_POST['yt_video_id'] ?? '')) ? (string) $_POST['yt_video_id'] : null;
        $ytTitle = $ytId ? mb_substr(trim((string) ($_POST['yt_title'] ?? '')), 0, 200) : null;
        $ytThumb = $ytId && preg_match('#^https://i\.ytimg\.com/#', (string) ($_POST['yt_thumb'] ?? '')) ? (string) $_POST['yt_thumb'] : null;
        if ($testo === '' && !$imagePath && !$ytId) {
            $error = 'Scrivi qualcosa o allega una foto.';
        } else {
            $stmt = getDB()->prepare('INSERT INTO timeline_posts (user_id, testo, image_path, image_thumb_path, visibility, in_feed, publish_at, youtube_video_id, youtube_title, youtube_thumb) VALUES (?,?,?,?,?,?,?,?,?,?)');
            $stmt->execute([$profile['id'], $testo ?: null, $imagePath, $imageThumbPath, $visibility, $inFeed, $publishAt, $ytId, $ytTitle, $ytThumb]);
            $newPostId = (int) getDB()->lastInsertId();
            setContentAuthor('timeline_posts', $newPostId, dashboardAuthorSignature($user));

            if ($extraPhotos) {
                $insPhoto = getDB()->prepare('INSERT INTO timeline_post_photos (post_id, image_path, sort_order) VALUES (?,?,?)');
                foreach ($extraPhotos as $photoIndex => $photoPath) {
                    $insPhoto->execute([$newPostId, $photoPath, $photoIndex]);
                }
            }

            logAdminAction((int) $profile['id'], (int) $user['id'], 'Nuovo aggiornamento in Timeline', $testo !== '' ? textExcerpt($testo, 60) : 'Foto pubblicata');

            if ($visibility === 'public' && !$publishAt) {
                $anteprima = $testo !== '' ? textExcerpt($testo, 80) : 'Nuova foto pubblicata';
                $timelineUrl = siteUrl('/' . $profile['slug'] . '/timeline');
                notifyFollowersNewContent((int) $profile['id'], $profile['display_name'], $profile['slug'], 'timeline', $anteprima, $timelineUrl);

                require_once __DIR__ . '/../../src/telegram.php';
                telegramAutoPublishIfEnabled((int) $profile['id'], 'post', [
                    'body' => $testo,
                    'image_url' => $imagePath,
                    'public_url' => $timelineUrl,
                ]);

                require_once __DIR__ . '/../../src/metricool_queue.php';
                socialQueueEnqueueIfEnabled((int) $profile['id'], 'timeline', [
                    'content_id' => $newPostId,
                    'body'       => $testo,
                    'image_url'  => $imagePath ? siteUrl($imagePath) : ($ytThumb ?: null),
                    'public_url' => $timelineUrl,
                ]);
            }
            // Pubblicazione programmata: l'uscita social si accoda subito con la data prevista (prima
            // restava fuori dalla coda e non veniva mai pubblicata sui social).
            if ($visibility === 'public' && $publishAt) {
                require_once __DIR__ . '/../../src/metricool_queue.php';
                socialQueueEnqueueIfEnabled((int) $profile['id'], 'timeline', [
                    'content_id' => $newPostId,
                    'body'       => $testo,
                    'image_url'  => $imagePath ? siteUrl($imagePath) : ($ytThumb ?: null),
                    'public_url' => siteUrl('/' . $profile['slug'] . '/timeline'),
                ], $publishAt);
            }
        }
    }
    // Modifica, eliminazione e gestione foto di un post già esistente vivono ora in una pagina
    // dedicata (dashboard_timeline_edit.php) — vedi il link "✏️ Modifica" nell'elenco qui sotto.
}

require_once __DIR__ . '/../../src/metricool_queue.php';
$metricoolActiveList = !empty($user['is_admin']) && metricoolIsEnabled((int) $profile['id']);
$stmt = getDB()->prepare('SELECT * FROM timeline_posts WHERE user_id=? ORDER BY created_at DESC LIMIT 50');
$stmt->execute([$profile['id']]);
$posts = $stmt->fetchAll();

include __DIR__ . '/../_dash_header.php';

// ---- Dati per la vista (solo lettura) ----
$tlTotal = count($posts); $tlSched = 0; $tlPriv = 0;
$tlExtra = [];
$tlIds = array_map(function ($p) { return (int) $p['id']; }, $posts);
if ($tlIds) {
    $ph = implode(',', array_fill(0, count($tlIds), '?'));
    $q = getDB()->prepare("SELECT post_id, COUNT(*) c FROM timeline_post_photos WHERE post_id IN ($ph) GROUP BY post_id");
    $q->execute($tlIds);
    foreach ($q->fetchAll() as $r) { $tlExtra[(int) $r['post_id']] = (int) $r['c']; }
}
$tlGroups = [];
$today = formatLocalDateTime(date('Y-m-d H:i:s'), $profile, 'd/m/Y');
$yest = formatLocalDateTime(date('Y-m-d H:i:s', time() - 86400), $profile, 'd/m/Y');
foreach ($posts as $p) {
    $sched = $p['publish_at'] && strtotime($p['publish_at']) > time();
    $priv = $p['visibility'] === 'private';
    if ($sched) { $tlSched++; }
    if ($priv) { $tlPriv++; }
    $d = formatLocalDateTime($p['created_at'], $profile, 'd/m/Y');
    $label = $d === $today ? 'Oggi' : ($d === $yest ? 'Ieri' : $d);
    $tlGroups[$label][] = $p;
}
$tlName = trim((string) ($profile['display_name'] ?? ''));
$tlFirst = $tlName !== '' ? strtok($tlName, ' ') : '';
$tlAvatar = !empty($profile['avatar_path']) ? '/' . ltrim($profile['avatar_path'], '/') : '';
$tlUrl = siteUrl('/' . $profile['slug'] . '/timeline');
?>

  <?php if (!empty($error)): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
  <?php if (!empty($feedError)): ?><div class="alert error"><?= e($feedError) ?></div><?php endif; ?>

  <div class="tlx" data-name="<?= e($tlName) ?>" data-avatar="<?= e($tlAvatar) ?>">
    <div class="tlx-top">
      <div class="tlx-kpis">
        <div class="tlx-kpi"><b><?= $tlTotal ?></b><span>Aggiornamenti</span></div>
        <div class="tlx-kpi"><b><?= $tlSched ?></b><span>Programmati</span></div>
        <div class="tlx-kpi"><b><?= $tlPriv ?></b><span>Solo io</span></div>
        <a class="tlx-kpi tlx-kpi-link" href="/<?= e($profile['slug']) ?>/timeline" target="_blank"><b><i class="fa-solid fa-arrow-up-right-from-square"></i></b><span>La tua Timeline</span></a>
      </div>
    </div>

    <?php studioComposer($profile, ['open' => !empty($error) || !empty($feedError), 'testo' => $_POST['testo'] ?? '']); ?>

    <section class="tlx-list" aria-label="I tuoi aggiornamenti">
      <div class="tlx-listhead">
        <h2>I tuoi aggiornamenti</h2>
        <div class="tlx-filters" id="tlx-filters" role="tablist">
          <button type="button" class="on" data-f="all">Tutti</button>
          <button type="button" data-f="public">Pubblicati</button>
          <button type="button" data-f="scheduled">Programmati</button>
          <button type="button" data-f="private">Solo io</button>
        </div>
      </div>

      <?php if (!$posts): ?>
        <div class="tlx-empty"><i class="fa-regular fa-comment-dots"></i><b>Ancora nulla qui</b><span>Scrivi il tuo primo aggiornamento: comparirà in questa linea del tempo.</span></div>
      <?php endif; ?>

      <div class="tlx-line" id="tl-posts-list">
      <?php foreach ($tlGroups as $label => $items): ?>
        <div class="tlx-day"><span><?= e($label) ?></span></div>
        <?php foreach ($items as $p):
          $isScheduled = $p['publish_at'] && strtotime($p['publish_at']) > time();
          $isPrivate = $p['visibility'] !== 'public';
          $state = $isScheduled ? 'scheduled' : ($isPrivate ? 'private' : 'public');
          $extra = $tlExtra[(int) $p['id']] ?? 0;
          $img = $p['image_thumb_path'] ?: $p['image_path'];
          $pub = $tlUrl . '/' . (int) $p['id'];
          $share = json_encode(['t' => $p['title'] ?: textExcerpt((string) $p['testo'], 60), 'u' => $pub], JSON_UNESCAPED_SLASHES | JSON_HEX_APOS | JSON_HEX_QUOT);
        ?>
        <article class="tlx-item tlx-s-<?= $state ?>" data-tl-post="<?= (int) $p['id'] ?>" data-state="<?= $state ?>">
          <span class="tlx-dot"></span>
          <?php if ($img): ?><a class="tlx-pic" href="/dashboard_timeline_edit.php?id=<?= (int) $p['id'] ?>"><img src="/<?= e($img) ?>" alt="" loading="lazy"><?php if ($extra): ?><em>+<?= $extra ?></em><?php endif; ?></a><?php endif; ?>
          <div class="tlx-body">
            <div class="tlx-badges">
              <?php if ($isScheduled): ?><span class="stc-status stc-s-warn"><i class="fa-regular fa-clock"></i> Programmato · <?= e(formatLocalDateTime($p['publish_at'], $profile)) ?></span>
              <?php elseif (($p['visibility'] ?? '') === 'draft'): ?><span class="stc-status stc-s-grey"><i class="fa-regular fa-note-sticky"></i> Bozza</span><?php elseif ($isPrivate): ?><span class="stc-status stc-s-grey"><i class="fa-solid fa-lock"></i> Solo io</span>
              <?php else: ?><span class="stc-status stc-s-ok"><i class="fa-solid fa-circle-check"></i> Pubblicato</span><?php endif; ?>
              <?php if (!$isPrivate && !(int) ($p['in_feed'] ?? 1)): ?><span class="tlx-tag">Fuori dal Feed</span><?php endif; ?>
              <?php if (($p['source'] ?? 'dashboard') === 'api'): ?><span class="tlx-tag">API</span><?php endif; ?>
              <?= authorBadgeHtml($p['created_by'] ?? null) ?>
              <time><?= e(formatLocalDateTime($p['created_at'], $profile, 'H:i')) ?></time>
            </div>
            <?php if (!empty($p['title'])): ?><p class="tlx-title"><?= e($p['title']) ?></p><?php endif; ?>
            <?php if ($p['testo']): ?><p class="tlx-text"><?= nl2br(e($p['testo'])) ?></p><?php endif; ?>
            <?php if (!empty($p['hashtags'])): ?><p class="tlx-tags"><?= e($p['hashtags']) ?></p><?php endif; ?>
            <?php if (!empty($p['call_to_action'])): ?><p class="tlx-cta"><?= e($p['call_to_action']) ?></p><?php endif; ?>
            <?php if (!empty($p['redirect_link'])): ?><p class="tlx-hint"><i class="fa-solid fa-link"></i> Reindirizza a: <?= e($p['redirect_link']) ?></p><?php endif; ?>
            <div class="stc-actions">
              <a class="stc-act primary" href="/dashboard_timeline_edit.php?id=<?= (int) $p['id'] ?>"><i class="fa-solid fa-pen"></i> <span>Modifica</span></a>
              <?php if (!$isPrivate): ?>
                <a class="stc-act" href="/<?= e($profile['slug']) ?>/timeline/<?= (int) $p['id'] ?>" target="_blank" title="Pagina pubblica"><i class="fa-solid fa-arrow-up-right-from-square"></i> <span>Pagina pubblica</span></a>
                <button type="button" class="stc-act" data-share='<?= e($share) ?>' title="Condividi"><i class="fa-solid fa-share-nodes"></i> <span>Condividi</span></button>
                <?php if (!empty($metricoolActiveList)): ?>
                  <?php $sqPost = json_encode(['suggest' => true, 'type' => 'timeline', 'id' => (int) $p['id'], 'title' => $p['title'] ?: textExcerpt((string) $p['testo'], 60), 'img' => !empty($p['image_path']) ? siteUrl('/' . ltrim($p['image_path'], '/')) : null, 'url' => $pub]); ?>
                  <button type="button" class="stc-act" title="Coda social: ripubblica sui social (con data a scelta)" onclick='window.sqSuggest(<?= htmlspecialchars($sqPost, ENT_QUOTES) ?>)'><i class="fa-solid fa-paper-plane"></i> <span>Coda social</span></button>
                <?php endif; ?>
              <?php endif; ?>
            </div>
          </div>
        </article>
        <?php endforeach; ?>
      <?php endforeach; ?>
      </div>
    </section>
  </div>

  <script src="/studio/assets/studio-timeline.js?v=<?= (int) @filemtime(__DIR__ . '/assets/studio-timeline.js') ?>" defer></script>
<?php include __DIR__ . '/../_dash_footer.php'; ?>
