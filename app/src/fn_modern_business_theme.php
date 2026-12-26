<?php
// Tema "Modern Business": Home con barra in alto scura, testata con nome e bio, poi sezioni a card.
// Layout dal template Start Bootstrap - Modern Business (MIT, vedi assets/themes/modern-business/LICENSE.txt).
// Usa gli stessi dati del profilo degli altri temi, senza query duplicate.

function renderModernBusinessHome(array $artist, string $slug): string {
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
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.5.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="<?= assetUrl('/assets/themes/modern-business/css/styles.css') ?>" rel="stylesheet">
    <script src="https://use.fontawesome.com/releases/v6.3.0/js/all.js" crossorigin="anonymous"></script>
    <?= embedPrivacyScript($artist) ?>
    <?= embedTrackingHead($artist) ?>
    <?= embedGoogleAnalytics($artist) ?>
</head>
<body>
<?= embedTrackingBodyStart($artist) ?>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
    <div class="container px-4 px-lg-5">
        <a class="navbar-brand" href="<?= e('/' . $slug) ?>"><?= e($name) ?></a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarMenu" aria-controls="navbarMenu" aria-expanded="false" aria-label="Apri il menu"><span class="navbar-toggler-icon"></span></button>
        <div class="collapse navbar-collapse" id="navbarMenu">
            <ul class="navbar-nav ms-auto mb-2 mb-lg-0">
                <?php if ($pinned): ?><li class="nav-item"><a class="nav-link" href="#primo-piano">Primo piano</a></li><?php endif; ?>
                <?php if ($events): ?><li class="nav-item"><a class="nav-link" href="#eventi">Eventi</a></li><?php endif; ?>
                <?php if ($actions): ?><li class="nav-item"><a class="nav-link" href="#link">Link</a></li><?php endif; ?>
                <?php if ($posts): ?><li class="nav-item"><a class="nav-link" href="#articoli">Articoli</a></li><?php endif; ?>
                <li class="nav-item"><a class="nav-link" href="<?= e('/' . $slug . '/contatti') ?>">Contatti</a></li>
            </ul>
        </div>
    </div>
</nav>

<header class="bg-dark py-5">
    <div class="container px-4 px-lg-5 my-5">
        <div class="text-center text-white">
            <?php if ($avatar): ?><img class="rounded-circle mb-4" src="<?= e($avatar) ?>" alt="<?= e($name) ?>" width="120" height="120" style="object-fit:cover;"><?php endif; ?>
            <h1 class="display-5 fw-bolder"><?= e($name) ?></h1>
            <?php if ($bio !== ''): ?><p class="lead fw-normal text-white-50 mb-4"><?= nl2br(e($bio)) ?></p><?php endif; ?>
            <?php if ($socials): ?>
            <ul class="list-inline mb-0">
                <?php foreach ($socials as $so): ?>
                <li class="list-inline-item"><a class="text-white" href="<?= e($so['url']) ?>" target="_blank" rel="noopener" title="<?= e($so['platform']['label'] ?? $so['label']) ?>"><i class="<?= e($so['platform']['icon_class'] ?? 'fa-solid fa-link') ?>" aria-hidden="true"></i></a></li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </div>
    </div>
</header>

<section class="py-5" id="primo-piano">
    <div class="container px-4 px-lg-5 mt-5">
        <?php if ($pinned): ?>
        <h2 class="fw-bolder mb-4">Primo piano</h2>
        <div class="row gx-4 gx-lg-5">
            <?php foreach ($pinned as $pi): ?>
            <div class="col-md-4 mb-5">
                <div class="card h-100 shadow border-0">
                    <?php if (!empty($pi['cover'])): ?><img class="card-img-top" src="<?= e(paItaliaSrc((string) $pi['cover'])) ?>" alt=""><?php endif; ?>
                    <div class="card-body p-4">
                        <?php if (!empty($pi['data'])): ?><div class="small text-muted mb-2"><?= e(formatItalianDate($pi['data'], $artist)) ?></div><?php endif; ?>
                        <a class="text-decoration-none link-dark stretched-link" href="<?= e($pi['url']) ?>"><h5 class="card-title mb-3"><?= e(paItaliaExcerpt((string) $pi['titolo'], 140)) ?></h5></a>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</section>

<?php if ($events): ?>
<section class="py-5 bg-light" id="eventi">
    <div class="container px-4 px-lg-5">
        <h2 class="fw-bolder mb-4">Eventi</h2>
        <div class="row gx-4 gx-lg-5">
            <?php foreach ($events as $ev):
                $place = trim(($ev['venue'] ?: '') . ($ev['venue'] && $ev['city'] ? ', ' : '') . ($ev['city'] ?: '')); ?>
            <div class="col-md-4 mb-5">
                <div class="card h-100 shadow border-0">
                    <div class="card-body p-4">
                        <div class="small text-muted mb-2"><?= e(formatItalianDate($ev['event_date'], $artist)) ?></div>
                        <a class="text-decoration-none link-dark stretched-link" href="<?= e('/' . $slug . '/eventi/' . (int) $ev['id']) ?>"><h5 class="card-title mb-3"><?= e($ev['title']) ?></h5></a>
                        <?php if ($place !== ''): ?><p class="card-text mb-0"><?= e($place) ?></p><?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <a href="<?= e('/' . $slug . '/eventi') ?>">Tutti gli eventi →</a>
    </div>
</section>
<?php endif; ?>

<?php if ($actions): ?>
<section class="py-5" id="link">
    <div class="container px-4 px-lg-5">
        <h2 class="fw-bolder mb-4">Link</h2>
        <div class="row gx-4 gx-lg-5">
            <?php foreach ($actions as $a): ?>
            <div class="col-md-4 mb-3">
                <a class="btn btn-outline-dark w-100 py-3" href="<?= e($a['url']) ?>" target="_blank" rel="noopener"><?= e($a['label']) ?></a>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<?php if ($posts): ?>
<section class="py-5 bg-light" id="articoli">
    <div class="container px-4 px-lg-5">
        <h2 class="fw-bolder mb-4">Ultimi articoli</h2>
        <div class="row gx-4 gx-lg-5">
            <?php foreach ($posts as $p): ?>
            <div class="col-md-4 mb-5">
                <div class="card h-100 shadow border-0">
                    <?php if (!empty($p['cover_path'])): ?><img class="card-img-top" src="<?= e('/' . ltrim((string) $p['cover_path'], '/')) ?>" alt=""><?php endif; ?>
                    <div class="card-body p-4">
                        <div class="small text-muted mb-2"><?= e(formatItalianDate($p['published_at'], $artist)) ?></div>
                        <a class="text-decoration-none link-dark stretched-link" href="<?= e(blogPostUrl($slug, $p)) ?>"><h5 class="card-title mb-3"><?= e($p['title']) ?></h5></a>
                        <?php if (!empty($p['excerpt'])): ?><p class="card-text mb-0"><?= e(paItaliaExcerpt((string) $p['excerpt'], 160)) ?></p><?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <a href="<?= e('/' . $slug . '/blog') ?>">Tutti gli articoli →</a>
    </div>
</section>
<?php endif; ?>

<footer class="py-5 bg-dark">
    <div class="container px-4 px-lg-5"><p class="m-0 text-center text-white">Copyright © <?= e($name) ?> <?= date('Y') ?></p></div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= assetUrl('/assets/themes/modern-business/js/scripts.js') ?>"></script>
<?= embedTrackingBodyEnd() ?>
</body>
</html>
<?php
    return ob_get_clean();
}
