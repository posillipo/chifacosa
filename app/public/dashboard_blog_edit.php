<?php
session_start();
require_once __DIR__ . '/../src/functions.php';
$user = requireLogin();
$profile = getActingProfile($user); requireFullOwnerAccess($user, $profile);
$activeTab = 'blog';
$pageTitle = 'Modifica articolo';
$error = null;

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$stmt = getDB()->prepare('SELECT * FROM blog_posts WHERE id=? AND user_id=?');
$stmt->execute([$id, $profile['id']]);
$post = $stmt->fetch();
if (!$post) {
    http_response_code(404);
    exit('Articolo non trovato.');
}

$stmt = getDB()->prepare('SELECT * FROM blog_categories WHERE user_id=? ORDER BY name ASC');
$stmt->execute([$profile['id']]);
$categories = $stmt->fetchAll();

$stmt = getDB()->prepare('SELECT id, title FROM photo_albums WHERE user_id=? ORDER BY sort_order DESC');
$stmt->execute([$profile['id']]);
$albums = $stmt->fetchAll();

// Categorie assegnate all'articolo: dalla richiesta appena inviata se stiamo ridisegnando il
// form dopo un errore di validazione (altrimenti si perderebbero le checkbox appena spuntate),
// altrimenti quelle già salvate nel database.
$selectedCategoryIds = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? array_filter(array_map('intval', $_POST['category_ids'] ?? []))
    : array_column(getBlogPostCategories($id), 'id');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    if (($_POST['action'] ?? '') === 'suggest_redazione') {
        blogSuggestionSubmit((int) $profile['id'], $post);
        header('Location: /dashboard_blog_edit.php?id=' . $id . '&suggested=1');
        exit;
    }
    if (($_POST['action'] ?? '') === 'delete') {
        require_once __DIR__ . '/../src/videos.php';
        blogCoverDeleteAll($post);
        if (empty($post['cover_video_path'])) {
            deleteCoverFile($post['cover_path']);
        }
        getDB()->prepare('DELETE FROM blog_posts WHERE id=? AND user_id=?')->execute([$id, $profile['id']]);
        // Toglie dalla coda social le uscite non ancora elaborate di questo articolo (quelle già
        // programmate su Metricool restano, vanno tolte da lì).
        try {
            getDB()->prepare("DELETE FROM social_queue WHERE user_id=? AND content_type='blog' AND content_id=? AND status IN ('pending','processing')")->execute([$profile['id'], $id]);
        } catch (Throwable $e) {
        }
        header('Location: /dashboard_blog_posts.php');
        exit;
    }
    if (($_POST['action'] ?? '') === 'send_telegram') {
        require_once __DIR__ . '/../src/telegram.php';
        if (empty($profile['telegram_chat_id'])) {
            $error = 'Nessun canale Telegram collegato. Vai in Integrazioni → Canale Telegram.';
        } elseif (!getTelegramBotToken()) {
            $error = 'Telegram non è ancora configurato dall\'amministratore del sito.';
        } else {
            $postUrl = siteUrl(blogPostUrl($profile['slug'], $post));
            $result = telegramPublishContent($profile, [
                'type' => 'blog',
                'title' => $post['title'],
                'body' => $post['content'],
                'image_url' => $post['cover_path'],
                'public_url' => $postUrl,
            ]);
            if ($result) {
                header('Location: /dashboard_blog_edit.php?id=' . $id . '&tg=ok');
                exit;
            }
            $error = 'Invio su Telegram fallito. Verifica che il bot sia amministratore del canale.';
        }
    }
    $title = trim($_POST['title'] ?? '');
    $content = trim($_POST['content'] ?? '');
    $albumId = (int) ($_POST['album_id'] ?? 0) ?: null;
    $tagsRaw = trim($_POST['tags'] ?? '');
    $tags = $tagsRaw !== '' ? implode(', ', array_filter(array_map('trim', explode(',', $tagsRaw)), fn ($t) => $t !== '')) : null;
    $tags = $tags !== '' ? $tags : null;
    $categoryIds = $selectedCategoryIds;
    $inFeed = !empty($_POST['in_feed']) ? 1 : 0;
    // Bozza: nessuna data di pubblicazione. Da bozza a pubblicato: data indicata, altrimenti adesso.
    $isDraft = ($_POST['status'] ?? '') === 'draft' || ($_POST['when'] ?? '') === 'draft';
    $wasDraft = empty($post['published_at']);
    $publishedAt = $isDraft ? null : (parseLocalDateTime($_POST['published_at'] ?? '', $profile, browserTzOffsetFromRequest()) ?: ($post['published_at'] ?: date('Y-m-d H:i:s')));

    if ($title === '' || $content === '') {
        $error = 'Titolo e contenuto sono obbligatori.';
        // Ridisegna il form con quanto appena scritto invece dei vecchi valori del database.
        $post = array_merge($post, ['title' => $title, 'content' => $content, 'album_id' => $albumId, 'tags' => $tags, 'published_at' => $publishedAt, 'in_feed' => $inFeed]);
    } else {
        // Verifica che album e categorie appartengano davvero a questo utente, per evitare che un
        // ID arbitrario nel form li associ a roba di qualcun altro (stesso controllo di dashboard_blog.php).
        if ($albumId) {
            $albStmt = getDB()->prepare('SELECT id FROM photo_albums WHERE id=? AND user_id=?');
            $albStmt->execute([$albumId, $profile['id']]);
            if (!$albStmt->fetch()) {
                $albumId = null;
            }
        }
        if ($categoryIds) {
            $placeholders = implode(',', array_fill(0, count($categoryIds), '?'));
            $catStmt = getDB()->prepare("SELECT id FROM blog_categories WHERE user_id=? AND id IN ($placeholders)");
            $catStmt->execute(array_merge([$profile['id']], $categoryIds));
            $categoryIds = array_column($catStmt->fetchAll(), 'id');
        }

        $excerpt = textExcerpt($content, 200);
        require_once __DIR__ . '/../src/videos.php';
        // Copertina: immagine OPPURE video. Un nuovo file sostituisce quello attuale, di qualunque tipo.
        $coverPath = $post['cover_path'];
        $coverVideoPath = $post['cover_video_path'] ?? null;
        $vid = blogCoverVideoFromUpload($profile['slug']);
        if ($vid !== null && isset($vid['error'])) {
            $error = $vid['error'];
        } elseif ($vid !== null) {
            blogCoverDeleteAll($post);
            if (empty($post['cover_video_path'])) {
                deleteCoverFile($post['cover_path']);
            }
            $coverVideoPath = $vid['video_path'];
            $coverPath = $vid['poster_path'];
        } elseif ($newImage = handleCoverUpload($profile['slug'])) {
            blogCoverDeleteAll($post);
            if (empty($post['cover_video_path'])) {
                deleteCoverFile($post['cover_path']);
            }
            $coverPath = $newImage;
            $coverVideoPath = null;
        } elseif (isset($_POST['remove_cover'])) {
            blogCoverDeleteAll($post);
            if (empty($post['cover_video_path'])) {
                deleteCoverFile($post['cover_path']);
            }
            $coverPath = null;
            $coverVideoPath = null;
        }
    }
    if (!$error) {

        // Lo slug (e quindi la parte finale del permalink) non cambia mai in modifica, anche se
        // il titolo cambia: un link già condiviso deve continuare a funzionare.
        $stmt = getDB()->prepare('UPDATE blog_posts SET title=?, excerpt=?, content=?, cover_path=?, cover_video_path=?, album_id=?, tags=?, published_at=?, in_feed=? WHERE id=? AND user_id=?');
        $stmt->execute([$title, $excerpt, $content, $coverPath, $coverVideoPath, $albumId, $tags, $publishedAt, $inFeed, $id, $profile['id']]);
        getDB()->prepare('DELETE FROM blog_post_categories WHERE post_id=?')->execute([$id]);
        if ($categoryIds) {
            $insCat = getDB()->prepare('INSERT INTO blog_post_categories (post_id, category_id) VALUES (?,?)');
            foreach ($categoryIds as $cid) {
                $insCat->execute([$id, $cid]);
            }
        }
        if ($wasDraft && !$isDraft) {
            blogPublishSideEffects($profile, $id, $title, $content, $coverPath, $post['slug'], $publishedAt);
        }
        header('Location: /dashboard_blog_posts.php');
        exit;
    }
}

include __DIR__ . '/_dash_header.php';
?>
  <p><a href="/dashboard_blog_posts.php"><i class="fa-solid fa-arrow-left"></i> Torna agli articoli</a></p>

  <?php if (isset($_GET['tg']) && $_GET['tg'] === 'ok'): ?><div class="alert success">Inviato su Telegram!</div><?php endif; ?>
  <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>

  <?php if (!empty($post['created_by'])): ?><p class="au-line">Autore: <?= authorBadgeHtml($post['created_by']) ?></p><?php endif; ?>
  <form method="post" enctype="multipart/form-data" class="card">
    <?= csrfField() ?>
    <input type="hidden" name="id" value="<?= (int) $post['id'] ?>">
    <input type="hidden" name="tz_offset_minutes" value="">
    <label>Titolo post</label>
    <input type="text" name="title" value="<?= e($post['title']) ?>" required>
    <label>Contenuto</label>
    <textarea name="content" rows="16" required><?= e($post['content']) ?></textarea>

    <?php if (!empty($post['cover_video_path'])): ?>
      <label>Video di copertina attuale</label>
      <video src="/<?= e($post['cover_video_path']) ?>" <?= $post['cover_path'] ? 'poster="/' . e($post['cover_path']) . '"' : '' ?> controls preload="none" style="width:220px;max-width:100%;border-radius:8px;display:block;margin-bottom:10px;"></video>
      <label style="display:flex;align-items:center;gap:6px;font-weight:normal;margin-bottom:14px;">
        <input type="checkbox" name="remove_cover" value="1" style="width:auto;">
        Rimuovi il video di copertina (senza sostituirlo)
      </label>
    <?php elseif ($post['cover_path']): ?>
      <label>Copertina attuale</label>
      <img src="/<?= e($post['cover_path']) ?>" style="width:120px;height:120px;border-radius:8px;object-fit:cover;display:block;margin-bottom:10px;">
      <label style="display:flex;align-items:center;gap:6px;font-weight:normal;margin-bottom:14px;">
        <input type="checkbox" name="remove_cover" value="1" style="width:auto;">
        Rimuovi la copertina attuale (senza sostituirla)
      </label>
    <?php endif; ?>
    <label>Nuova copertina (opzionale — lascia vuoto per non cambiarla)</label>
    <input type="file" name="cover" accept="image/*">
    <label>Oppure nuovo video di copertina (MP4/MOV/WebM, max 200 MB — sostituisce l'immagine o il video attuale)</label>
    <input type="file" name="cover_video" accept="video/mp4,video/quicktime,video/webm,.m4v">

    <label>Album collegato (opzionale)</label>
    <select name="album_id">
      <option value="">— Nessun album —</option>
      <?php foreach ($albums as $al): ?>
        <option value="<?= (int) $al['id'] ?>" <?= (int) ($post['album_id'] ?? 0) === (int) $al['id'] ? 'selected' : '' ?>><?= e($al['title']) ?></option>
      <?php endforeach; ?>
    </select>

    <label>Tag (opzionale, separati da virgola)</label>
    <input type="text" name="tags" value="<?= e($post['tags'] ?? '') ?>" placeholder="es. concerti, novità, napoli">

    <?php if ($categories): ?>
      <label>Categorie (opzionale, puoi sceglierne più di una)</label>
      <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:6px;margin-bottom:14px;">
        <?php foreach ($categories as $cat): ?>
          <label style="display:flex;align-items:center;gap:6px;font-weight:normal;margin-bottom:0;">
            <input type="checkbox" name="category_ids[]" value="<?= (int) $cat['id'] ?>" style="width:auto;" <?= in_array((int) $cat['id'], $selectedCategoryIds, true) ? 'checked' : '' ?>>
            <?= e($cat['name']) ?>
          </label>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p style="color:var(--text-muted);font-size:12.5px;">Non hai ancora nessuna categoria — creane una dalla pagina Blog per poterla assegnare qui.</p>
    <?php endif; ?>

    <label style="display:flex;align-items:center;gap:6px;font-weight:normal;">
      <input type="checkbox" name="in_feed" value="1" <?= (int) ($post['in_feed'] ?? 1) ? 'checked' : '' ?> style="width:auto;"> Includi nel Feed
    </label>

    <label>Stato</label>
    <select name="status">
      <option value="publish" <?= empty($post['published_at']) ? '' : 'selected' ?>>Pubblicato / programmato</option>
      <option value="draft" <?= empty($post['published_at']) ? 'selected' : '' ?>>Bozza (non pubblicata)</option>
    </select>
    <label>Data di pubblicazione</label>
    <input type="datetime-local" name="published_at" value="<?= e(($post['published_at'] ? localDateTimeInputValue($post['published_at'], $profile) : '')) ?>">
    <p style="color:var(--text-muted);font-size:12.5px;margin-top:-8px;">Impostala nel futuro per (ri)programmare l'articolo.</p>

    <button type="submit" class="btn">Salva modifiche</button>
    <a href="/dashboard_blog_posts.php" class="btn secondary" style="margin-left:8px;">Annulla</a>
  </form>

  <?php $sugg = blogSuggestionLatest((int) $post['id']); ?>
  <div class="card" style="margin-top:14px;">
    <div class="section-title" style="margin-top:0;">Suggerisci alla redazione</div>
    <?php if (!empty($_GET['suggested'])): ?><p style="color:#1a7f37;font-size:13px;">Suggerimento inviato. Ti arriverà un'email quando la redazione avrà deciso.</p><?php endif; ?>
    <?php if ($sugg && $sugg['status'] === 'pending'): ?>
      <p style="color:var(--text-muted);font-size:13px;">Questo articolo è in attesa di revisione dalla redazione.</p>
    <?php elseif ($sugg && $sugg['status'] === 'approved'): ?>
      <p style="color:var(--text-muted);font-size:13px;">Approvato dalla redazione: l'articolo è in coda social con il tuo profilo come autore.</p>
    <?php else: ?>
      <?php if ($sugg && $sugg['status'] === 'rejected'): ?>
        <p style="color:var(--text-muted);font-size:13px;">La redazione non ha approvato questo articolo<?= !empty($sugg['admin_note']) ? ': ' . e($sugg['admin_note']) : '.' ?> Puoi suggerirlo di nuovo dopo averlo modificato.</p>
      <?php else: ?>
        <p style="color:var(--text-muted);font-size:13px;">Se l'articolo ti sembra adatto, la redazione lo valuta: se approvato entra in coda social con il tuo profilo come autore.</p>
      <?php endif; ?>
      <form method="post">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="suggest_redazione">
        <input type="hidden" name="id" value="<?= (int) $post['id'] ?>">
        <button class="btn secondary" type="submit"><i class="fa-solid fa-paper-plane"></i> Suggerisci alla redazione</button>
      </form>
    <?php endif; ?>
  </div>

  <div class="card" style="margin-top:14px;border:1px solid #e74c3c33;">
    <div class="section-title" style="margin-top:0;color:#e74c3c;">Elimina articolo</div>
    <p style="color:var(--text-muted);font-size:13px;">Elimina definitivamente questo articolo e la sua copertina. Se è in coda social e non è ancora stato elaborato, viene tolto anche dalla coda; se è già programmato su Metricool va tolto da lì.</p>
    <form method="post" onsubmit="return confirm('Eliminare definitivamente questo articolo?');">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="id" value="<?= (int) $post['id'] ?>">
      <button class="btn danger" type="submit"><i class="fa-solid fa-trash"></i> Elimina articolo</button>
    </form>
  </div>

  <?php if (!empty($profile['telegram_chat_id'])): ?>
  <div class="card" style="margin-top:14px;">
    <div class="section-title" style="margin-top:0;">Telegram</div>
    <p style="color:var(--text-muted);font-size:13px;">Invia questo articolo manualmente al canale Telegram <strong><?= e($profile['telegram_chat_title'] ?: $profile['telegram_chat_id']) ?></strong>.</p>
    <form method="post" onsubmit="return confirm('Inviare questo articolo su Telegram?');">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="send_telegram">
      <input type="hidden" name="id" value="<?= (int) $post['id'] ?>">
      <button class="btn secondary" type="submit"><i class="fa-brands fa-telegram"></i> Invia su Telegram</button>
    </form>
  </div>
  <?php endif; ?>
<?php include __DIR__ . '/_dash_footer.php'; ?>
