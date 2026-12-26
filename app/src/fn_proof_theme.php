<?php
// Tema "Proof": Home con intestazione editoriale, poi sezioni Primo piano, Eventi, Link e Articoli.
// Stile derivato dal kit PROOF di Template Foundation (MIT, vedi assets/themes/proof/LICENSE.txt).
// Font locali (SIL OFL 1.1), nessuna richiesta a domini esterni. Usa gli stessi dati degli altri temi.

function renderProofHome(array $artist, string $slug): string {
    $uid = (int) $artist['id'];
    $name = (string) $artist['display_name'];
    $bio = trim((string) ($artist['bio'] ?? ''));
    $pageUrl = siteUrl('/' . $slug);
    $avatar = !empty($artist['avatar_path']) ? '/' . ltrim((string) $artist['avatar_path'], '/') : '';

    $pinned = array_slice(getPinnedItemsForUser($uid), 0, 3);

    $eq = getDB()->prepare("SELECT id, title, event_date, venue, city FROM events WHERE user_id=? AND (event_date >= NOW() OR is_perpetual = 1) AND (publish_at IS NULL OR publish_at <= NOW()) ORDER BY is_perpetual DESC, event_date ASC LIMIT 3");
    $eq->execute([$uid]);
    $events = $eq->fetchAll();

    $pq = getDB()->prepare("SELECT * FROM blog_posts WHERE user_id=? AND published_at <= NOW() ORDER BY published_at DESC LIMIT 3");
    $pq->execute([$uid]);
    $posts = $pq->fetchAll();

    $actions = paItaliaActionLinks($artist);
    $socials = paItaliaSocials($artist);

    ob_start(); ?>
<!doctype html>
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($name) ?> — <?= e(siteName()) ?></title>
    <meta name="description" content="<?= e(paItaliaExcerpt($bio, 160)) ?>">
    <link rel="canonical" href="<?= e(canonicalUrl($pageUrl)) ?>">
    <meta property="og:type" content="website">
    <meta property="og:title" content="<?= e($name) ?>">
    <meta property="og:url" content="<?= e(canonicalUrl($pageUrl)) ?>">
    <?php if ($avatar): ?><meta property="og:image" content="<?= e(siteUrl($avatar)) ?>"><?php endif; ?>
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
        <?= proofNavHtml($artist, $slug) ?>
    </div>
</header>

<main>
<section class="proof-hero">
    <div class="proof-wrap proof-hero-grid<?= $avatar ? '' : ' proof-hero-noavatar' ?>">
        <?php if ($avatar): ?><img class="proof-avatar" src="<?= e($avatar) ?>" alt="<?= e($name) ?>" width="140" height="140"><?php endif; ?>
        <div>
            <p class="proof-kicker">Profilo</p>
            <h1 class="proof-title"><?= e($name) ?></h1>
            <?php if ($bio !== ''): ?><p class="proof-bio"><?= nl2br(e($bio)) ?></p><?php endif; ?>
            <?php if ($socials): ?>
            <ul class="proof-socials">
                <?php foreach ($socials as $so): ?>
                <li><a href="<?= e($so['url']) ?>" target="_blank" rel="noopener"><?= e($so['platform']['label'] ?? $so['label']) ?></a></li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if ($pinned): ?>
<section class="proof-section" id="primo-piano">
    <div class="proof-wrap">
        <p class="proof-label">In evidenza</p>
        <h2 class="proof-h2">Primo piano</h2>
        <div class="proof-grid">
            <?php foreach ($pinned as $pi): ?>
            <article class="proof-card">
                <?php if (!empty($pi['cover'])): ?><img src="<?= e(paItaliaSrc((string) $pi['cover'])) ?>" alt="" loading="lazy"><?php endif; ?>
                <div class="proof-card-body">
                    <?php if (!empty($pi['data'])): ?><p class="proof-meta"><?= e(formatItalianDate($pi['data'], $artist)) ?></p><?php endif; ?>
                    <h3 class="proof-card-title"><a href="<?= e($pi['url']) ?>"><?= e(paItaliaExcerpt((string) $pi['titolo'], 140)) ?></a></h3>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<?php if ($events): ?>
<section class="proof-section" id="eventi">
    <div class="proof-wrap">
        <p class="proof-label">Agenda</p>
        <h2 class="proof-h2">Eventi</h2>
        <div class="proof-grid">
            <?php foreach ($events as $ev):
                $place = trim(($ev['venue'] ?: '') . ($ev['venue'] && $ev['city'] ? ', ' : '') . ($ev['city'] ?: '')); ?>
            <article class="proof-card">
                <div class="proof-card-body">
                    <p class="proof-meta"><?= e(formatItalianDate($ev['event_date'], $artist)) ?></p>
                    <h3 class="proof-card-title"><a href="<?= e('/' . $slug . '/eventi/' . (int) $ev['id']) ?>"><?= e($ev['title']) ?></a></h3>
                    <?php if ($place !== ''): ?><p><?= e($place) ?></p><?php endif; ?>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
        <a class="proof-more" href="<?= e('/' . $slug . '/eventi') ?>">Tutti gli eventi →</a>
    </div>
</section>
<?php endif; ?>

<?php if ($actions): ?>
<section class="proof-section" id="link">
    <div class="proof-wrap">
        <p class="proof-label">Collegamenti</p>
        <h2 class="proof-h2">Link</h2>
        <ul class="proof-links">
            <?php foreach ($actions as $a): ?>
            <li><a href="<?= e($a['url']) ?>" target="_blank" rel="noopener"><?= e($a['label']) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>
<?php endif; ?>

<?php if ($posts): ?>
<section class="proof-section" id="articoli">
    <div class="proof-wrap">
        <p class="proof-label">Dal blog</p>
        <h2 class="proof-h2">Ultimi articoli</h2>
        <div class="proof-grid">
            <?php foreach ($posts as $p): ?>
            <article class="proof-card">
                <?php if (!empty($p['cover_path'])): ?><img src="<?= e('/' . ltrim((string) $p['cover_path'], '/')) ?>" alt="" loading="lazy"><?php endif; ?>
                <div class="proof-card-body">
                    <p class="proof-meta"><?= e(formatItalianDate($p['published_at'], $artist)) ?></p>
                    <h3 class="proof-card-title"><a href="<?= e(blogPostUrl($slug, $p)) ?>"><?= e($p['title']) ?></a></h3>
                    <?php if (!empty($p['excerpt'])): ?><p><?= e(paItaliaExcerpt((string) $p['excerpt'], 160)) ?></p><?php endif; ?>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
        <a class="proof-more" href="<?= e('/' . $slug . '/blog') ?>">Tutti gli articoli →</a>
    </div>
</section>
<?php endif; ?>
</main>

<footer class="proof-footer">
    <div class="proof-wrap">
        <p>© <?= e($name) ?> <?= date('Y') ?></p>
        <p><a href="<?= e('/' . $slug . '/contatti') ?>">Contatti</a></p>
    </div>
</footer>
<?= embedTrackingBodyEnd() ?>
</body>
</html>
<?php
    return ob_get_clean();
}

// Menu in alto del tema Proof: le stesse voci degli altri temi (Home, sezioni attive del profilo,
// Contatti) e a destra il gruppo Spotify, Podcast e YouTube. $active evidenzia la voce della pagina.
function proofNavHtml(array $artist, string $slug, string $active = ''): string {
    $nav = paItaliaNavItems($artist, $slug);
    $link = function (string $key, array $it) use ($active): string {
        $cur = $key === $active ? ' aria-current="page"' : '';
        return '<a href="' . e($it['url']) . '"' . $cur . '>' . e($it['label']) . '</a>';
    };
    $html = '<nav class="proof-nav" aria-label="Menu principale">';
    foreach ($nav['main'] as $key => $it) {
        if ($key === 'home') {
            continue;
        }
        $html .= $link($key, $it);
        if ($key === 'blog') {
            $html .= $link('argomenti', ['label' => 'Argomenti', 'url' => '/' . $slug . '/argomenti']);
        }
    }
    if ($nav['media']) {
        $html .= '<span class="proof-nav-media">';
        foreach ($nav['media'] as $key => $it) {
            $html .= $link($key, $it);
        }
        $html .= '</span>';
    }
    return $html . '</nav>';
}
