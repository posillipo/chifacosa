<?php
// Tema "Ostro": Home con apertura a tutta pagina, poi sezioni Primo piano, Eventi, Link e Articoli.
// Stile derivato dal template "Boutique Hotel" di 8B (MIT, vedi assets/themes/ostro/LICENSE.txt).
// Font locali (SIL OFL 1.1). Foto solo del profilo: nessuna immagine del template.

function ostroNavHtml(array $artist, string $slug): string {
    $nav = paItaliaNavItems($artist, $slug);
    $html = '<nav class="ostro-menu" aria-label="Menu principale">';
    foreach ($nav['main'] as $key => $it) {
        if ($key === 'home') {
            continue;
        }
        $html .= '<a href="' . e($it['url']) . '">' . e($it['label']) . '</a>';
        if ($key === 'blog') {
            $html .= '<a href="' . e('/' . $slug . '/argomenti') . '">Argomenti</a>';
        }
    }
    if ($nav['media']) {
        $html .= '<span class="ostro-menu-media">';
        foreach ($nav['media'] as $it) {
            $html .= '<a href="' . e($it['url']) . '">' . e($it['label']) . '</a>';
        }
        $html .= '</span>';
    }
    return $html . '</nav>';
}

function renderOstroHome(array $artist, string $slug): string {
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
    $description = paItaliaExcerpt($bio, 160);

    ob_start(); ?>
<!doctype html>
<!--
  Tema "Ostro" di Chi fa Cosa, derivato dal template Boutique Hotel di 8B.
  Copyright (c) 2026 8B (https://8b.com). MIT License: free for any use; the only condition is to keep this notice.
  Fonts: SIL Open Font License 1.1, see assets/themes/ostro/LICENSE.txt
-->
<html lang="it">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($name) ?> — <?= e(siteName()) ?></title>
    <meta name="description" content="<?= e($description) ?>">
    <link rel="canonical" href="<?= e(canonicalUrl($pageUrl)) ?>">
    <meta property="og:type" content="website">
    <meta property="og:title" content="<?= e($name) ?>">
    <meta property="og:url" content="<?= e(canonicalUrl($pageUrl)) ?>">
    <?php if ($avatar): ?><meta property="og:image" content="<?= e(siteUrl($avatar)) ?>"><?php endif; ?>
    <link rel="stylesheet" href="<?= assetUrl('/assets/themes/ostro/css/ostro.css') ?>">
    <?= embedPrivacyScript($artist) ?>
    <?= embedTrackingHead($artist) ?>
    <?= embedGoogleAnalytics($artist) ?>
</head>
<body class="ostro-home">
<?= embedTrackingBodyStart($artist) ?>
<a class="ostro-skip" href="#main">Vai ai contenuti</a>

<header class="ostro-nav">
    <div class="ostro-wrap ostro-nav-row">
        <a class="ostro-brand" href="<?= e('/' . $slug) ?>">
            <?php if ($avatar): ?><img src="<?= e($avatar) ?>" alt="" width="40" height="40"><?php endif; ?>
            <span><?= e($name) ?></span>
        </a>
        <?= ostroNavHtml($artist, $slug) ?>
    </div>
</header>

<main id="main">
<section class="ostro-opening">
    <div class="ostro-wrap">
        <div>
            <p class="ostro-kicker">Profilo</p>
            <h1 class="ostro-title"><?= e($name) ?></h1>
            <?php if ($bio !== ''): ?><p class="ostro-bio"><?= nl2br(e($bio)) ?></p><?php endif; ?>
            <div class="ostro-actions">
                <?php if ($pinned): ?><a class="ostro-btn" href="#primo-piano">Primo piano</a><?php endif; ?>
                <?php if ($events): ?><a class="ostro-btn ostro-btn-ghost" href="#eventi">Eventi</a><?php endif; ?>
            </div>
        </div>
        <?php if ($avatar): ?>
        <div class="ostro-portrait"><img src="<?= e($avatar) ?>" alt="<?= e($name) ?>" width="600" height="750"></div>
        <?php endif; ?>
    </div>
</section>

<?php if ($pinned): ?>
<section class="ostro-section" id="primo-piano">
    <div class="ostro-wrap">
        <p class="ostro-label">In evidenza</p>
        <h2 class="ostro-h2">Primo piano</h2>
        <div class="ostro-grid">
            <?php foreach ($pinned as $pi): ?>
            <article class="ostro-card">
                <?php if (!empty($pi['cover'])): ?><img src="<?= e(paItaliaSrc((string) $pi['cover'])) ?>" alt="" loading="lazy"><?php endif; ?>
                <div class="ostro-card-body">
                    <?php if (!empty($pi['data'])): ?><p class="ostro-meta"><?= e(formatItalianDate($pi['data'], $artist)) ?></p><?php endif; ?>
                    <h3 class="ostro-card-title"><a href="<?= e($pi['url']) ?>"><?= e(paItaliaExcerpt((string) $pi['titolo'], 140)) ?></a></h3>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<?php if ($events): ?>
<section class="ostro-section" id="eventi">
    <div class="ostro-wrap">
        <p class="ostro-label">Agenda</p>
        <h2 class="ostro-h2">Eventi</h2>
        <ul class="ostro-rows">
            <?php foreach ($events as $ev):
                $place = trim(($ev['venue'] ?: '') . ($ev['venue'] && $ev['city'] ? ', ' : '') . ($ev['city'] ?: '')); ?>
            <li><a href="<?= e('/' . $slug . '/eventi/' . (int) $ev['id']) ?>"><span><?= e($ev['title']) ?><?php if ($place !== ''): ?><br><small><?= e($place) ?></small><?php endif; ?></span><small class="ostro-date"><?= e(formatItalianDate($ev['event_date'], $artist)) ?></small></a></li>
            <?php endforeach; ?>
        </ul>
        <a class="ostro-more" href="<?= e('/' . $slug . '/eventi') ?>">Tutti gli eventi</a>
    </div>
</section>
<?php endif; ?>

<?php if ($actions): ?>
<section class="ostro-section" id="link">
    <div class="ostro-wrap">
        <p class="ostro-label">Collegamenti</p>
        <h2 class="ostro-h2">Link</h2>
        <ul class="ostro-rows">
            <?php foreach ($actions as $a): ?>
            <li><a href="<?= e($a['url']) ?>" target="_blank" rel="noopener"><?= e($a['label']) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>
<?php endif; ?>

<?php if ($posts): ?>
<section class="ostro-section" id="articoli">
    <div class="ostro-wrap">
        <p class="ostro-label">Dal blog</p>
        <h2 class="ostro-h2">Articoli</h2>
        <div class="ostro-grid">
            <?php foreach ($posts as $p): ?>
            <article class="ostro-card">
                <?php if (!empty($p['cover_path'])): ?><img src="<?= e('/' . ltrim((string) $p['cover_path'], '/')) ?>" alt="" loading="lazy"><?php endif; ?>
                <div class="ostro-card-body">
                    <p class="ostro-meta"><?= e(formatItalianDate($p['published_at'], $artist)) ?></p>
                    <h3 class="ostro-card-title"><a href="<?= e(blogPostUrl($slug, $p)) ?>"><?= e($p['title']) ?></a></h3>
                    <?php if (!empty($p['excerpt'])): ?><p><?= e(paItaliaExcerpt((string) $p['excerpt'], 160)) ?></p><?php endif; ?>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
        <a class="ostro-more" href="<?= e('/' . $slug . '/blog') ?>">Tutti gli articoli</a>
    </div>
</section>
<?php endif; ?>
</main>

<footer class="ostro-footer">
    <div class="ostro-wrap">
        <p>© <?= e($name) ?> <?= date('Y') ?></p>
        <?php if ($socials): ?>
        <ul class="ostro-socials">
            <?php foreach ($socials as $so): ?>
            <li><a href="<?= e($so['url']) ?>" target="_blank" rel="noopener"><?= e($so['platform']['label'] ?? $so['label']) ?></a></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <p><a href="<?= e('/' . $slug . '/contatti') ?>">Contatti</a></p>
    </div>
</footer>
<?= embedTrackingBodyEnd() ?>
</body>
</html>
<?php
    return ob_get_clean();
}
