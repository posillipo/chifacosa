<?php
// Tema "Resume": Home a scena con il layout del template Start Bootstrap - Resume (MIT, vedi
// assets/themes/resume/LICENSE.txt). Colonna fissa a sinistra con profilo e menu di sezione,
// colonna a destra con le sezioni: Chi sono, Primo piano, Eventi, Link, Ultimi articoli.
// Usa gli stessi dati del tema PA Italia, senza duplicare le query.

function renderResumeHome(array $artist, string $slug): string {
    $uid = (int) $artist['id'];
    $name = (string) $artist['display_name'];
    $bio = trim((string) ($artist['bio'] ?? ''));
    $pageUrl = siteUrl('/' . $slug);
    $avatar = !empty($artist['avatar_path']) ? '/' . ltrim((string) $artist['avatar_path'], '/') : '';

    $pinned = array_slice(getPinnedItemsForUser($uid), 0, 3);

    $eq = getDB()->prepare("SELECT id, title, event_date, venue, city FROM events WHERE user_id=? AND (event_date >= NOW() OR is_perpetual = 1) AND (publish_at IS NULL OR publish_at <= NOW()) ORDER BY is_perpetual DESC, event_date ASC LIMIT 4");
    $eq->execute([$uid]);
    $events = $eq->fetchAll();

    $pq = getDB()->prepare("SELECT * FROM blog_posts WHERE user_id=? AND published_at <= NOW() ORDER BY published_at DESC LIMIT 3");
    $pq->execute([$uid]);
    $posts = $pq->fetchAll();

    $actions = paItaliaActionLinks($artist);
    $socials = paItaliaSocials($artist);

    $nav = [['#chi-sono', 'Chi sono']];
    if ($pinned) { $nav[] = ['#primo-piano', 'Primo piano']; }
    if ($events) { $nav[] = ['#eventi', 'Eventi']; }
    if ($actions) { $nav[] = ['#link', 'Link']; }
    if ($posts) { $nav[] = ['#articoli', 'Articoli']; }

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
    <link href="https://fonts.googleapis.com/css?family=Saira+Extra+Condensed:500,700" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css?family=Muli:400,400i,800,800i" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/css/bootstrap.min.css">
    <link href="<?= assetUrl('/assets/themes/resume/css/styles.css') ?>" rel="stylesheet">
    <script src="https://use.fontawesome.com/releases/v6.3.0/js/all.js" crossorigin="anonymous"></script>
    <?= embedPrivacyScript($artist) ?>
    <?= embedTrackingHead($artist) ?>
    <?= embedGoogleAnalytics($artist) ?>
</head>
<body id="page-top">
<?= embedTrackingBodyStart($artist) ?>
<nav class="navbar navbar-expand-lg navbar-dark bg-primary fixed-top" id="sideNav">
    <a class="navbar-brand js-scroll-trigger" href="#page-top">
        <span class="d-block d-lg-none"><?= e($name) ?></span>
        <span class="d-none d-lg-block">
            <?php if ($avatar): ?><img class="img-fluid img-profile rounded-circle mx-auto mb-2" src="<?= e($avatar) ?>" alt="<?= e($name) ?>"><?php endif; ?>
        </span>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarResponsive" aria-controls="navbarResponsive" aria-expanded="false" aria-label="Apri il menu">
        <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navbarResponsive">
        <ul class="navbar-nav">
            <?php foreach ($nav as [$href, $label]): ?>
            <li class="nav-item"><a class="nav-link js-scroll-trigger" href="<?= e($href) ?>"><?= e($label) ?></a></li>
            <?php endforeach; ?>
            <li class="nav-item"><a class="nav-link" href="<?= e('/' . $slug . '/contatti') ?>">Contatti</a></li>
        </ul>
    </div>
</nav>

<div class="container-fluid p-0">
    <section class="resume-section" id="chi-sono">
        <div class="resume-section-content">
            <h1 class="mb-0"><?= e($name) ?></h1>
            <?php if ($bio !== ''): ?><div class="subheading mb-4"><?= nl2br(e($bio)) ?></div><?php endif; ?>
            <?php if ($socials): ?>
            <ul class="list-inline list-social-icons mb-0">
                <?php foreach ($socials as $so): ?>
                <li class="list-inline-item"><a href="<?= e($so['url']) ?>" target="_blank" rel="noopener" title="<?= e($so['platform']['label'] ?? $so['label']) ?>"><i class="<?= e($so['platform']['icon_class'] ?? 'fa-solid fa-link') ?>" aria-hidden="true"></i></a></li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($pinned): ?>
    <section class="resume-section" id="primo-piano">
        <div class="resume-section-content">
            <h2 class="mb-4">Primo piano</h2>
            <?php foreach ($pinned as $pi): ?>
            <div class="mb-4">
                <div class="resume-item">
                    <?php if (!empty($pi['cover'])): ?><img class="img-fluid rounded mb-2" src="<?= e(paItaliaSrc((string) $pi['cover'])) ?>" alt=""><?php endif; ?>
                    <h3 class="mb-0"><a href="<?= e($pi['url']) ?>"><?= e(paItaliaExcerpt((string) $pi['titolo'], 140)) ?></a></h3>
                    <?php if (!empty($pi['data'])): ?><div class="subheading mb-1"><?= e(formatItalianDate($pi['data'], $artist)) ?></div><?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($events): ?>
    <section class="resume-section" id="eventi">
        <div class="resume-section-content">
            <h2 class="mb-4">Eventi</h2>
            <?php foreach ($events as $ev):
                $place = trim(($ev['venue'] ?: '') . ($ev['venue'] && $ev['city'] ? ', ' : '') . ($ev['city'] ?: '')); ?>
            <div class="resume-item mb-4">
                <h3 class="mb-0"><a href="<?= e('/' . $slug . '/eventi/' . (int) $ev['id']) ?>"><?= e($ev['title']) ?></a></h3>
                <div class="subheading mb-1"><?= e(formatItalianDate($ev['event_date'], $artist)) ?></div>
                <?php if ($place !== ''): ?><div><?= e($place) ?></div><?php endif; ?>
            </div>
            <?php endforeach; ?>
            <a href="<?= e('/' . $slug . '/eventi') ?>">Tutti gli eventi →</a>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($actions): ?>
    <section class="resume-section" id="link">
        <div class="resume-section-content">
            <h2 class="mb-4">Link</h2>
            <ul class="list-unstyled mb-0">
                <?php foreach ($actions as $a): ?>
                <li class="mb-2"><a href="<?= e($a['url']) ?>" target="_blank" rel="noopener"><?= e($a['label']) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </section>
    <?php endif; ?>

    <?php if ($posts): ?>
    <section class="resume-section" id="articoli">
        <div class="resume-section-content">
            <h2 class="mb-4">Ultimi articoli</h2>
            <?php foreach ($posts as $p): ?>
            <div class="resume-item mb-4">
                <h3 class="mb-0"><a href="<?= e(blogPostUrl($slug, $p)) ?>"><?= e($p['title']) ?></a></h3>
                <div class="subheading mb-1"><?= e(formatItalianDate($p['published_at'], $artist)) ?></div>
                <?php if (!empty($p['excerpt'])): ?><p class="mb-0"><?= e(paItaliaExcerpt((string) $p['excerpt'], 200)) ?></p><?php endif; ?>
            </div>
            <?php endforeach; ?>
            <a href="<?= e('/' . $slug . '/blog') ?>">Tutti gli articoli →</a>
        </div>
    </section>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= assetUrl('/assets/themes/resume/js/scripts.js') ?>"></script>
<?= embedTrackingBodyEnd() ?>
</body>
</html>
<?php
    return ob_get_clean();
}
