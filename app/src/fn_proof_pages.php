<?php
// Tema "Proof": pagine interne di Blog, Argomenti, Timeline e Contatti.
// Stessi dati delle altre versioni (il modulo Contatti è gestito da contatti.php); cambia solo la presentazione.
// Stile del kit PROOF di Template Foundation (MIT, vedi assets/themes/proof/LICENSE.txt).

// Testa e intestazione comuni alle pagine interne del tema Proof.
function proofPageHead(array $artist, string $slug, string $title, string $description, string $pageUrl, string $image = ''): string {
    $name = (string) $artist['display_name'];
    ob_start(); ?>
<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> — <?= e(siteName()) ?></title>
    <meta name="description" content="<?= e($description) ?>">
    <link rel="canonical" href="<?= e($pageUrl) ?>">
    <meta property="og:type" content="website">
    <meta property="og:title" content="<?= e($title) ?>">
    <meta property="og:description" content="<?= e($description) ?>">
    <meta property="og:url" content="<?= e($pageUrl) ?>">
    <?php if ($image !== ''): ?><meta property="og:image" content="<?= e($image) ?>"><?php endif; ?>
    <link rel="stylesheet" href="<?= assetUrl('/assets/themes/proof/css/proof.css') ?>">
    <?= embedPrivacyScript($artist) ?>
    <?= embedTrackingHead($artist) ?>
    <?= embedGoogleAnalytics($artist) ?>
</head>
<body class="proof-home">
<?= embedTrackingBodyStart($artist) ?>
<header class="proof-top">
    <div class="proof-wrap">
        <a class="proof-brand" href="<?= e('/' . $slug) ?>"><?= e($name) ?></a>
        <nav class="proof-nav" aria-label="Sezioni">
            <a href="<?= e('/' . $slug . '/timeline') ?>">Timeline</a>
            <a href="<?= e('/' . $slug . '/blog') ?>">Blog</a>
            <a href="<?= e('/' . $slug . '/argomenti') ?>">Argomenti</a>
            <a href="<?= e('/' . $slug . '/contatti') ?>">Contatti</a>
        </nav>
    </div>
</header>
<main>
<?php
    return ob_get_clean();
}

// Piè di pagina comune.
function proofPageFoot(array $artist, string $slug): string {
    ob_start(); ?>
</main>
<footer class="proof-footer">
    <div class="proof-wrap">
        <p>© <?= e($artist['display_name']) ?> <?= date('Y') ?></p>
        <p><a href="<?= e('/' . $slug . '/contatti') ?>">Contatti</a></p>
    </div>
</footer>
<?= embedTrackingBodyEnd() ?>
</body>
</html>
<?php
    return ob_get_clean();
}

// Griglia di card: $cards = [['url','title','img','date','description','label'], ...].
function proofCardGrid(array $cards): string {
    if (!$cards) {
        return '';
    }
    $html = '<div class="proof-grid">';
    foreach ($cards as $c) {
        $html .= '<article class="proof-card">';
        if (!empty($c['img'])) {
            $html .= '<img src="' . e(paItaliaSrc((string) $c['img'])) . '" alt="" loading="lazy">';
        }
        $html .= '<div class="proof-card-body">';
        if (!empty($c['date'])) {
            $html .= '<p class="proof-meta">' . e($c['date']) . (!empty($c['category']) ? ' · ' . e($c['category']) : '') . '</p>';
        } elseif (!empty($c['category'])) {
            $html .= '<p class="proof-meta">' . e($c['category']) . '</p>';
        }
        $html .= '<h3 class="proof-card-title"><a href="' . e($c['url']) . '">' . e($c['title']) . '</a></h3>';
        if (!empty($c['description'])) {
            $html .= '<p>' . e($c['description']) . '</p>';
        }
        $html .= '</div></article>';
    }
    return $html . '</div>';
}

// ---------------------------------------------------------------------------
// Blog: elenco con ricerca e filtro per argomento o tag
// ---------------------------------------------------------------------------
function renderProofBlogIndex(array $artist, string $slug, array $posts, array $filter = ['q' => '', 'cats' => [], 'tag' => '']): string {
    $name = (string) $artist['display_name'];
    $q = (string) ($filter['q'] ?? '');
    $tag = (string) ($filter['tag'] ?? '');
    $cats = array_map('intval', (array) ($filter['cats'] ?? []));
    $heading = 'Blog';
    $intro = 'Articoli di ' . $name . ' su ' . siteName() . '.';
    // Un solo argomento selezionato: intestazione con il nome dell'argomento.
    if (count($cats) === 1 && $q === '' && $tag === '') {
        $cs = getDB()->prepare('SELECT name FROM blog_categories WHERE id = ?');
        $cs->execute([$cats[0]]);
        $catName = (string) ($cs->fetchColumn() ?: '');
        if ($catName !== '') {
            $heading = $catName;
            $intro = 'Articoli di ' . $name . ' sull\'argomento ' . $catName . '.';
        }
    } elseif ($tag !== '') {
        $heading = 'Tag: ' . $tag;
    }
    $cards = [];
    foreach ($posts as $p) {
        $cards[] = [
            'url' => blogPostUrl($slug, $p),
            'title' => $p['title'],
            'description' => paItaliaExcerpt($p['excerpt'] ?: $p['content'], 160),
            'img' => $p['cover_path'] ?: null,
            'date' => formatItalianDate($p['published_at'], $artist),
        ];
    }
    $filtered = $q !== '' || $tag !== '' || $cats;
    $html = proofPageHead($artist, $slug, $heading, $intro, siteUrl('/' . $slug . '/blog'));
    ob_start(); ?>
<section class="proof-section">
    <div class="proof-wrap">
        <p class="proof-label">Blog</p>
        <h1 class="proof-h2"><?= e($heading) ?></h1>
        <p class="proof-bio"><?= e($intro) ?></p>
        <form class="proof-search" method="get" action="<?= e('/' . $slug . '/blog') ?>" role="search">
            <label for="proof-q" class="proof-label">Cerca nel blog</label>
            <div class="proof-search-row">
                <input id="proof-q" type="search" name="q" value="<?= e($q) ?>" placeholder="Titolo, testo o parola chiave" maxlength="100">
                <button type="submit" class="proof-btn">Cerca</button>
            </div>
        </form>
        <?php if ($filtered): ?>
            <p class="proof-notice" role="status">Stai vedendo gli articoli filtrati. <a href="<?= e('/' . $slug . '/blog') ?>">Mostra tutti</a></p>
        <?php endif; ?>
        <?= proofCardGrid($cards) ?>
        <?php if (!$cards): ?><p class="proof-notice">Nessun articolo da mostrare.</p><?php endif; ?>
        <a class="proof-more" href="<?= e('/' . $slug . '/argomenti') ?>">Tutti gli argomenti →</a>
    </div>
</section>
<?php
    return $html . ob_get_clean() . proofPageFoot($artist, $slug);
}

// ---------------------------------------------------------------------------
// Blog: singolo articolo
// ---------------------------------------------------------------------------
function renderProofBlogPost(array $post, array $artist, string $slug): string {
    $permalink = siteUrl(blogPostUrl($slug, $post));
    $ogImage = $post['cover_path'] ? siteUrl('/' . ltrim($post['cover_path'], '/')) : '';
    $description = $post['excerpt'] ?: paItaliaExcerpt($post['content'], 160);
    $html = proofPageHead($artist, $slug, $post['title'], $description, $permalink, $ogImage);
    ob_start(); ?>
<article class="proof-section">
    <div class="proof-wrap proof-article">
        <p class="proof-label"><a href="<?= e('/' . $slug . '/blog') ?>">Blog</a> · <?= e(formatItalianDate($post['published_at'], $artist)) ?></p>
        <h1 class="proof-h2"><?= e($post['title']) ?></h1>
        <?php if (!empty($post['cover_path'])): ?>
            <img class="proof-article-cover" src="<?= e('/' . ltrim($post['cover_path'], '/')) ?>" alt="<?= e($post['title']) ?>">
        <?php endif; ?>
        <div class="proof-article-body"><?= nl2br(e($post['content'])) ?></div>
        <div class="proof-author">
            <?php if (!empty($artist['avatar_path'])): ?>
                <img src="<?= e('/' . ltrim($artist['avatar_path'], '/')) ?>" alt="" width="56" height="56" class="proof-author-avatar">
            <?php endif; ?>
            <div>
                <p class="proof-label">A cura di</p>
                <p class="proof-author-name"><a href="<?= e('/' . $slug) ?>"><?= e($artist['display_name']) ?></a></p>
            </div>
        </div>
        <a class="proof-more" href="<?= e('/' . $slug . '/blog') ?>">← Tutti gli articoli</a>
    </div>
</article>
<?php
    return $html . ob_get_clean() . proofPageFoot($artist, $slug);
}

// ---------------------------------------------------------------------------
// Argomenti del blog (categorie con numero di articoli)
// ---------------------------------------------------------------------------
function renderProofArgomentiPage(array $artist, string $slug): string {
    $uid = (int) $artist['id'];
    $q = getDB()->prepare("SELECT c.id, c.name, COUNT(DISTINCT b.id) AS n
        FROM blog_categories c
        JOIN blog_post_categories pc ON pc.category_id = c.id
        JOIN blog_posts b ON b.id = pc.post_id
        WHERE b.user_id = ? AND b.published_at <= NOW()
        GROUP BY c.id, c.name
        ORDER BY c.name ASC");
    $q->execute([$uid]);
    $cats = $q->fetchAll();
    $cards = [];
    foreach ($cats as $c) {
        $n = (int) $c['n'];
        $cards[] = [
            'url' => '/' . $slug . '/blog?cat[]=' . (int) $c['id'],
            'title' => (string) $c['name'],
            'description' => $n . ($n === 1 ? ' articolo' : ' articoli'),
        ];
    }
    $title = 'Argomenti';
    $desc = 'Gli argomenti del blog di ' . $artist['display_name'] . ' su ' . siteName() . '.';
    $html = proofPageHead($artist, $slug, $title, $desc, siteUrl('/' . $slug . '/argomenti'));
    ob_start(); ?>
<section class="proof-section">
    <div class="proof-wrap">
        <p class="proof-label">Blog</p>
        <h1 class="proof-h2">Argomenti</h1>
        <p class="proof-bio">Sfoglia gli articoli per argomento.</p>
        <?= proofCardGrid($cards) ?>
        <?php if (!$cards): ?><p class="proof-notice">Nessun argomento ancora.</p><?php endif; ?>
    </div>
</section>
<?php
    return $html . ob_get_clean() . proofPageFoot($artist, $slug);
}

// ---------------------------------------------------------------------------
// Timeline: elenco con ricerca, filtro per tipo e "carica altri"
// ---------------------------------------------------------------------------
function renderProofTimelinePage(array $artist, string $slug): string {
    $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
    $tipo = (string) ($_GET['tipo'] ?? '');
    $tipo = array_key_exists($tipo, PA_TIMELINE_GROUPS) ? $tipo : '';
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = 12;

    $all = array_values(array_filter(getTimelineFeedForUsers([(int) $artist['id']], 300, 0), fn($it) => $it['tipo'] !== 'blog'));
    $matches = array_values(array_filter($all, function ($it) use ($q, $tipo) {
        if ($tipo !== '' && paItaliaTimelineGroup($it['tipo']) !== $tipo) {
            return false;
        }
        return $q === '' || mb_stripos((string) $it['titolo'], $q) !== false;
    }));
    $total = count($matches);
    $shown = array_slice($matches, 0, $page * $perPage);
    $hasMore = $total > count($shown);

    $cards = [];
    foreach ($shown as $it) {
        $group = paItaliaTimelineGroup($it['tipo']);
        $cards[] = [
            'url' => $it['url'],
            'title' => paItaliaExcerpt((string) $it['titolo'], 140),
            'img' => $it['cover'] ?: null,
            'category' => PA_TIMELINE_GROUPS[$group]['label'],
            'date' => formatItalianDate($it['data'], $artist),
        ];
    }

    $base = array_filter(['q' => $q, 'tipo' => $tipo], fn($v) => $v !== '');
    $more = $base;
    $more['page'] = $page + 1;
    $title = 'Timeline';
    $html = proofPageHead($artist, $slug, 'Timeline di ' . $artist['display_name'], 'Gli ultimi aggiornamenti di ' . $artist['display_name'] . ' su ' . siteName() . '.', siteUrl('/' . $slug . '/timeline'));
    ob_start(); ?>
<section class="proof-section">
    <div class="proof-wrap">
        <p class="proof-label">Aggiornamenti</p>
        <h1 class="proof-h2"><?= e($title) ?></h1>
        <p class="proof-bio">Tutti gli aggiornamenti di <?= e($artist['display_name']) ?>, dal più recente.</p>

        <form class="proof-search" method="get" action="<?= e('/' . $slug . '/timeline') ?>" role="search">
            <?php if ($tipo !== ''): ?><input type="hidden" name="tipo" value="<?= e($tipo) ?>"><?php endif; ?>
            <label for="proof-tq" class="proof-label">Cerca per parola chiave</label>
            <div class="proof-search-row">
                <input id="proof-tq" type="search" name="q" value="<?= e($q) ?>" placeholder="Cerca nella timeline" maxlength="80">
                <button type="submit" class="proof-btn">Cerca</button>
            </div>
        </form>

        <nav class="proof-chips" aria-label="Filtra per tipo">
            <a href="<?= e('/' . $slug . '/timeline' . ($q !== '' ? '?q=' . rawurlencode($q) : '')) ?>" <?= $tipo === '' ? 'aria-current="page"' : '' ?>>Tutti</a>
            <?php foreach (PA_TIMELINE_GROUPS as $key => $g):
                $chip = array_filter(['q' => $q, 'tipo' => $key], fn($v) => $v !== ''); ?>
                <a href="<?= e('/' . $slug . '/timeline?' . http_build_query($chip)) ?>" <?= $tipo === $key ? 'aria-current="page"' : '' ?>><?= e($g['label']) ?></a>
            <?php endforeach; ?>
        </nav>

        <?php if ($q !== '' || $tipo !== ''): ?>
            <p class="proof-notice" role="status"><?= (int) $total ?> risultati. <a href="<?= e('/' . $slug . '/timeline') ?>">Mostra tutto</a></p>
        <?php endif; ?>

        <?= proofCardGrid($cards) ?>
        <?php if (!$cards): ?><p class="proof-notice">Nessun aggiornamento da mostrare.</p><?php endif; ?>

        <?php if ($hasMore): ?>
            <p><a class="proof-more" href="<?= e('/' . $slug . '/timeline?' . http_build_query($more)) ?>">Carica altri risultati →</a></p>
        <?php endif; ?>
    </div>
</section>
<?php
    return $html . ob_get_clean() . proofPageFoot($artist, $slug);
}

// ---------------------------------------------------------------------------
// Timeline: singolo aggiornamento (pensiero, immagine, video)
// ---------------------------------------------------------------------------
function renderProofTimelinePostPage(array $post, array $artist, string $slug, array $photos, array $sameDayPosts, bool $isOwner = false, bool $isScheduledFuture = false, bool $isPreview = false): string {
    $pageUrl = siteUrl('/' . $slug . '/timeline/' . (int) $post['id']);
    if ($post['visibility'] === 'private' || $isScheduledFuture) {
        $pageUrl = withPreviewToken($pageUrl, 'pensiero', (int) $post['id']);
    }
    $anteprima = $post['testo'] ? paItaliaExcerpt($post['testo'], 150) : ('Nuovo aggiornamento su ' . siteName());
    $ogImagePath = (count($photos) > 1 && $post['image_path']) ? getFeedShareImage($post['image_path']) : $post['image_path'];
    $ogImage = $ogImagePath ? siteUrl($ogImagePath) : ($post['avatar_path'] ? siteUrl($post['avatar_path']) : '');
    $html = proofPageHead($artist, $slug, $artist['display_name'] . ' — Aggiornamento', $anteprima, $pageUrl, $ogImage);
    ob_start(); ?>
<section class="proof-section">
    <div class="proof-wrap proof-article">
        <?php if (($isOwner || $isPreview) && ($post['visibility'] === 'private' || $isScheduledFuture)): ?>
            <p class="proof-notice" role="status">Questo aggiornamento non è visibile al pubblico al momento (Solo io, o programmato per il futuro) — <?= e(previewNoticeSuffix($isOwner)) ?></p>
        <?php endif; ?>
        <p class="proof-label"><a href="<?= e('/' . $slug . '/timeline') ?>">Timeline</a> · <?= e(formatLocalDateTime($post['created_at'], $artist)) ?></p>
        <?php if (!empty($post['title'])): ?><h1 class="proof-h2"><?= e($post['title']) ?></h1><?php endif; ?>
        <?= renderTimelineYoutubeEmbed($post) ?>
        <?= renderPhotoCarousel($photos, (int) $post['id']) ?>
        <?php if ($post['testo']): ?><div class="proof-article-body"><?= nl2br(e($post['testo'])) ?></div><?php endif; ?>

        <?php if ($sameDayPosts): ?>
            <h2 class="proof-label">Altri di questa giornata (<?= count($sameDayPosts) ?>)</h2>
            <ul class="proof-links">
                <?php foreach (array_slice($sameDayPosts, 0, 6) as $sp): ?>
                    <li><a href="<?= e('/' . $slug . '/timeline/' . (int) $sp['id']) ?>"><?= e(paItaliaExcerpt((string) ($sp['testo'] ?: 'Aggiornamento'), 140)) ?></a></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <a class="proof-more" href="<?= e('/' . $slug . '/timeline') ?>">← Torna alla Timeline</a>
    </div>
</section>
<?php
    $body = ob_get_clean();
    $assets = $photos ? '<link rel="stylesheet" href="' . e(assetUrl('/assets/css/ig-carousel.css')) . '"><script src="' . e(assetUrl('/assets/js/ig-carousel.js')) . '" defer></script>' : '';
    return $html . $assets . $body . proofPageFoot($artist, $slug);
}

// ---------------------------------------------------------------------------
// Contatti: modulo di contatto (l'invio è gestito da contatti.php)
// ---------------------------------------------------------------------------
function renderProofContatti(array $artist, string $slug, bool $formSent, ?string $formError, ?string $conversionEventId = null): string {
    $name = (string) $artist['display_name'];
    $html = proofPageHead($artist, $slug, 'Contatti di ' . $name, 'Scrivi a ' . $name . ' su ' . siteName() . '.', siteUrl('/' . $slug . '/contatti'));
    ob_start(); ?>
<section class="proof-section">
    <div class="proof-wrap proof-article">
        <p class="proof-label">Contatti</p>
        <h1 class="proof-h2">Contatta <?= e($name) ?></h1>
        <p class="proof-bio">Compila il modulo: il messaggio arriva direttamente a chi gestisce la pagina, che ti risponderà al più presto.</p>

        <?php if ($formSent): ?>
            <p class="proof-notice" role="status">Messaggio inviato! Grazie, verrai ricontattato al più presto.</p>
            <?= embedClientSideConversionEvent('Contact', $conversionEventId, $artist) ?>
        <?php else: ?>
            <?php if ($formError): ?><p class="proof-notice proof-notice-error" role="alert"><?= e($formError) ?></p><?php endif; ?>
            <form method="post" class="proof-form">
                <?= csrfField() ?>
                <label for="sender_name" class="proof-label">Nome</label>
                <input type="text" id="sender_name" name="sender_name" required autocomplete="name" maxlength="120">
                <label for="sender_email" class="proof-label">Email</label>
                <input type="email" id="sender_email" name="sender_email" required autocomplete="email" maxlength="190">
                <label for="message" class="proof-label">Messaggio</label>
                <textarea id="message" name="message" rows="6" required maxlength="5000"></textarea>
                <?= renderTurnstileWidget() ?>
                <div class="proof-form-foot">
                    <button type="submit" class="proof-btn">Invia messaggio</button>
                    <small>Il tuo indirizzo email è usato solo per rispondere.</small>
                </div>
            </form>
        <?php endif; ?>
    </div>
</section>
<?php
    return $html . ob_get_clean() . proofPageFoot($artist, $slug);
}
