<?php
// Tema "PA Italia" sulle pagine pubbliche (Blog, Timeline, Eventi): struttura e classi ricalcate dal
// progetto ufficiale design-comuni-pagine-statiche (github.com/italia/design-comuni-pagine-statiche),
// con il CSS/JS di bootstrap-italia vendorizzato in assets/themes/pa-italia/.
// La Home resta in renderPaItaliaProfileTheme() (fn_adminlte_layout.php): questo file non la tocca.

function paItaliaNavItems(array $artist, string $slug): array {
    $uid = (int) $artist['id'];
    $hiddenKeys = getHiddenNavKeys($uid);
    $isBandOrLabel = in_array($artist['account_type'] ?? 'band', ['band', 'label'], true);
    $items = ['home' => ['label' => 'Home', 'url' => '/' . $slug]];
    if (!in_array('cheamo', $hiddenKeys, true) && hasAnyVisibleCheAmo($uid, $hiddenKeys)) {
        $items['cheamo'] = ['label' => 'Che Amo', 'url' => '/' . $slug . '/che-amo'];
    }
    $items['blog'] = ['label' => 'Blog', 'url' => '/' . $slug . '/blog'];
    if ($isBandOrLabel && !in_array('eventi', $hiddenKeys, true)) {
        $items['eventi'] = ['label' => 'Eventi', 'url' => '/' . $slug . '/eventi'];
    }
    $items['contatti'] = ['label' => 'Contatti', 'url' => '/' . $slug . '/contatti'];
    return $items;
}

// Testata ufficiale: it-header-wrapper > centro (marchio) + barra di navigazione.
function paItaliaBlogHead(array $artist, string $slug, string $title, string $description, string $canonical, string $activeKey, string $ogImage = ''): string {
    $name = $artist['display_name'];
    ob_start(); ?>
<!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> — <?= e(siteName()) ?></title>
<meta name="description" content="<?= e($description) ?>">
<meta property="og:type" content="website">
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:description" content="<?= e($description) ?>">
<meta property="og:url" content="<?= e($canonical) ?>">
<meta property="og:site_name" content="<?= e(siteName()) ?>">
<?php if ($ogImage !== ''): ?><meta property="og:image" content="<?= e($ogImage) ?>"><?php endif; ?>
<link rel="canonical" href="<?= e($canonical) ?>">
<?= paItaliaAssetLinks() ?>
<?= embedPrivacyScript($artist) ?>
<?= embedTrackingHead($artist) ?>
<?= embedGoogleAnalytics($artist) ?>
<style>
  body { font-family: "Titillium Web", Geneva, Tahoma, sans-serif; }
  .pa-cover { width: 100%; height: auto; display: block; }
  .it-footer-main .footer-bottom a { text-decoration: none; }
</style>
</head>
<body>
<div class="skiplink">
  <a class="visually-hidden-focusable" href="#main-container">Vai ai contenuti</a>
</div>
<?= embedTrackingBodyStart($artist) ?>
<header class="it-header-wrapper">
  <div class="it-nav-wrapper">
    <div class="it-header-center-wrapper">
      <div class="container">
        <div class="row">
          <div class="col-12">
            <div class="it-header-center-content-wrapper">
              <div class="it-brand-wrapper">
                <a href="<?= e('/' . $slug) ?>" title="Vai alla pagina di <?= e($name) ?>">
                  <div class="it-brand-text">
                    <div class="it-brand-title"><?= e($name) ?></div>
                    <div class="it-brand-tagline d-none d-md-block"><?= e(siteName()) ?></div>
                  </div>
                </a>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
    <div class="it-header-navbar-wrapper" id="header-nav-wrapper">
      <div class="container">
        <div class="row">
          <div class="col-12">
            <div class="navbar navbar-expand-lg has-megamenu">
              <button class="custom-navbar-toggler" type="button" aria-controls="pa-nav" aria-expanded="false" aria-label="Mostra/Nascondi la navigazione" data-bs-target="#pa-nav" data-bs-toggle="navbarcollapsible">
                <svg class="icon"><use href="/assets/themes/pa-italia/svg/sprites.svg#it-burger"></use></svg>
              </button>
              <div class="navbar-collapsable" id="pa-nav">
                <div class="menu-wrapper">
                  <nav aria-label="Principale">
                    <ul class="navbar-nav" data-element="main-navigation">
                      <?php foreach (paItaliaNavItems($artist, $slug) as $key => $item): ?>
                        <li class="nav-item">
                          <a class="nav-link<?= $key === $activeKey ? ' active' : '' ?>" href="<?= e($item['url']) ?>"<?= $key === $activeKey ? ' aria-current="page"' : '' ?>>
                            <span><?= e($item['label']) ?></span>
                          </a>
                        </li>
                      <?php endforeach; ?>
                    </ul>
                  </nav>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</header>
<main id="main-container">
<?php
    return ob_get_clean();
}

// Piè di pagina ufficiale (it-footer): marchio e link di servizio.
function paItaliaBlogFoot(array $artist, string $slug): string {
    $privacy = trim(getProfileTracking($artist)['privacy_policy_url'] ?? '') ?: (getSiteSetting('privacy_policy_url') ?: '');
    ob_start(); ?>
</main>
<footer class="it-footer" id="footer">
  <div class="it-footer-main">
    <div class="container">
      <div class="row">
        <div class="col-12 footer-items-wrapper logo-wrapper">
          <div class="it-brand-wrapper">
            <a href="<?= e('/' . $slug) ?>">
              <div class="it-brand-text">
                <h2 class="no_toc"><?= e($artist['display_name']) ?></h2>
              </div>
            </a>
          </div>
        </div>
      </div>
      <div class="row">
        <div class="col-12 footer-items-wrapper">
          <div class="footer-bottom">
            <?php if ($privacy !== ''): ?><a href="<?= e($privacy) ?>">Privacy</a><?php endif; ?>
            <a href="<?= e('/' . $slug) ?>">Pagina</a>
          </div>
        </div>
      </div>
    </div>
  </div>
</footer>
</body>
</html>
<?php
    return ob_get_clean();
}

// Breadcrumb ufficiale: Home / sezione / pagina corrente.
function paItaliaBreadcrumb(string $slug, array $trail, string $active): string {
    ob_start(); ?>
  <div class="cmp-breadcrumbs" role="navigation">
    <nav class="breadcrumb-container" aria-label="breadcrumb">
      <ol class="breadcrumb p-0">
        <li class="breadcrumb-item"><a href="<?= e('/' . $slug) ?>">Home</a><span class="separator">/</span></li>
        <?php foreach ($trail as $label => $url): ?>
          <li class="breadcrumb-item"><a href="<?= e($url) ?>"><?= e($label) ?></a><span class="separator">/</span></li>
        <?php endforeach; ?>
        <li class="breadcrumb-item active" aria-current="page"><?= e($active) ?></li>
      </ol>
    </nav>
  </div>
<?php
    return ob_get_clean();
}

// Card di elenco ufficiale (cmp-list-card-img): immagine panoramica, categoria, titolo, testo, link.
function paItaliaListCard(array $c): string {
    ob_start(); ?>
  <div class="col-lg-6 col-xl-4">
    <div class="card-wrapper border border-light rounded shadow-sm">
      <div class="card no-after rounded">
        <?php if (!empty($c['img'])): ?>
        <div class="img-responsive-wrapper">
          <div class="img-responsive img-responsive-panoramic">
            <figure class="img-wrapper">
              <img src="<?= e('/' . ltrim($c['img'], '/')) ?>" alt="" loading="lazy">
            </figure>
          </div>
        </div>
        <?php endif; ?>
        <div class="card-body">
          <div class="category-top">
            <?php if (!empty($c['category'])): ?><span class="category"><?= e($c['category']) ?></span><?php endif; ?>
            <?php if (!empty($c['date'])): ?><span class="data"><?= e($c['date']) ?></span><?php endif; ?>
          </div>
          <h3 class="card-title"><a href="<?= e($c['url']) ?>" class="text-decoration-none"><?= e($c['title']) ?></a></h3>
          <?php if (!empty($c['description'])): ?><p class="card-text text-secondary pb-3"><?= e($c['description']) ?></p><?php endif; ?>
          <a class="read-more t-primary text-uppercase" href="<?= e($c['url']) ?>" aria-label="Leggi di più su <?= e($c['title']) ?>">
            <span class="text"><?= e($c['link'] ?? 'Leggi di più') ?></span>
          </a>
        </div>
      </div>
    </div>
  </div>
<?php
    return ob_get_clean();
}

// Blocco elenco: titolo di pagina, breadcrumb e griglia di card. Vuoto -> messaggio.
function paItaliaListPage(string $slug, string $pageTitle, string $activeLabel, array $cards, string $emptyText): string {
    ob_start(); ?>
  <div class="container p-3 p-md-4">
    <?= paItaliaBreadcrumb($slug, [], $activeLabel) ?>
    <h1 class="h2 mb-4"><?= e($pageTitle) ?></h1>
    <?php if (!$cards): ?>
      <div class="alert alert-info" role="status"><?= e($emptyText) ?></div>
    <?php endif; ?>
    <div class="row g-4">
      <?php foreach ($cards as $c): echo paItaliaListCard($c); endforeach; ?>
    </div>
  </div>
<?php
    return ob_get_clean();
}

// Elenco articoli del Blog.
function renderPaItaliaBlogIndex(array $artist, string $slug, array $posts): string {
    $pageUrl = siteUrl('/' . $slug . '/blog');
    $title = 'Blog di ' . $artist['display_name'];
    $description = $posts
        ? 'Blog di ' . $artist['display_name'] . ': ' . textExcerpt(implode(', ', array_column(array_slice($posts, 0, 5), 'title')), 155)
        : 'Il blog di ' . $artist['display_name'] . ' su ' . siteName() . '.';
    $cards = [];
    foreach ($posts as $p) {
        $cards[] = [
            'url' => blogPostUrl($slug, $p),
            'title' => $p['title'],
            'description' => $p['excerpt'] ?: textExcerpt($p['content'], 160),
            'img' => $p['cover_path'] ?: null,
            'date' => formatItalianDate($p['published_at'], $artist),
            'link' => 'Leggi l\'articolo',
        ];
    }
    return paItaliaBlogHead($artist, $slug, $title, $description, $pageUrl, 'blog')
        . paItaliaListPage($slug, 'Blog', 'Blog', $cards, 'Nessun articolo pubblicato per ora.')
        . paItaliaBlogFoot($artist, $slug);
}

// Singolo articolo.
function renderPaItaliaBlogPost(array $post, array $artist, string $slug): string {
    $permalink = siteUrl(blogPostUrl($slug, $post));
    $ogImage = $post['cover_path'] ? siteUrl('/' . ltrim($post['cover_path'], '/')) : '';
    $description = $post['excerpt'] ?: textExcerpt($post['content'], 160);
    ob_start(); ?>
  <div class="container p-3 p-md-4">
    <?= paItaliaBreadcrumb($slug, ['Blog' => '/' . $slug . '/blog'], $post['title']) ?>
    <div class="row justify-content-center">
      <div class="col-12 col-lg-10">
        <p class="small text-muted mb-1"><?= e(formatItalianDate($post['published_at'], $artist)) ?></p>
        <h1 class="h2 mb-3"><?= e($post['title']) ?></h1>
        <?php if (!empty($post['cover_path'])): ?>
          <img class="pa-cover rounded mb-4" src="<?= e('/' . ltrim($post['cover_path'], '/')) ?>" alt="<?= e($post['title']) ?>">
        <?php endif; ?>
        <div class="fs-6 lh-lg"><?= nl2br(e($post['content'])) ?></div>
      </div>
    </div>
  </div>
<?php
    return paItaliaBlogHead($artist, $slug, $post['title'], $description, $permalink, 'blog', $ogImage)
        . ob_get_clean()
        . paItaliaBlogFoot($artist, $slug);
}

// Timeline: stessi dati della Timeline classica, presentati come card.
function renderPaItaliaTimelinePage(array $artist, string $slug): string {
    $pageUrl = siteUrl('/' . $slug . '/timeline');
    $title = 'Timeline di ' . $artist['display_name'];
    $items = getTimelineFeedForUsers([(int) $artist['id']], 20, 0);
    $cards = [];
    foreach ($items as $it) {
        $meta = ADMINLTE_TIMELINE_TYPE_META[$it['tipo']] ?? ['label' => 'Aggiornamento'];
        $cards[] = [
            'url' => $it['url'],
            'title' => textExcerpt((string) $it['titolo'], 140),
            'description' => '',
            'img' => $it['cover'] ?: null,
            'category' => $meta['label'],
            'date' => formatItalianDate($it['data'], $artist),
            'link' => 'Apri',
        ];
    }
    $description = 'Gli ultimi aggiornamenti di ' . $artist['display_name'] . ' su ' . siteName() . '.';
    return paItaliaBlogHead($artist, $slug, $title, $description, $pageUrl, 'home')
        . paItaliaListPage($slug, $title, 'Timeline', $cards, 'Nessun aggiornamento ancora.')
        . paItaliaBlogFoot($artist, $slug);
}

// Elenco eventi (prossimi).
function renderPaItaliaEventsPage(array $artist, string $slug, array $events): string {
    $pageUrl = siteUrl('/' . $slug . '/eventi');
    $title = 'Eventi di ' . $artist['display_name'];
    $description = 'I prossimi eventi di ' . $artist['display_name'] . ' su ' . siteName() . '.';
    $cards = [];
    foreach ($events as $ev) {
        $place = trim(($ev['venue'] ?: '') . ($ev['venue'] && $ev['city'] ? ', ' : '') . ($ev['city'] ?: ''));
        $schedule = eventScheduleLabel($ev['recurrence'] ?? 'none', (bool) ($ev['is_perpetual'] ?? false));
        $cards[] = [
            'url' => '/' . $slug . '/eventi/' . (int) $ev['id'],
            'title' => $ev['title'],
            'description' => trim($place . ($place !== '' && $schedule ? ' · ' : '') . ($schedule ?: '')),
            'img' => $ev['cover_path'] ?: null,
            'category' => $place !== '' ? $place : null,
            'date' => formatItalianDate($ev['event_date'], $artist),
            'link' => 'Dettagli evento',
        ];
    }
    return paItaliaBlogHead($artist, $slug, $title, $description, $pageUrl, 'eventi')
        . paItaliaListPage($slug, $title, 'Eventi', $cards, 'Nessun evento in programma.')
        . paItaliaBlogFoot($artist, $slug);
}

// Dettaglio evento. Il modulo di prenotazione non è ancora in questa veste: se l'evento accetta
// prenotazioni la pagina rimanda alla versione standard.
function renderPaItaliaEventDetail(array $artist, string $slug, array $event, ?string $scheduleLabel): string {
    $pageUrl = siteUrl('/' . $slug . '/eventi/' . (int) $event['id']);
    $ogImage = $event['cover_path'] ? siteUrl('/' . ltrim($event['cover_path'], '/')) : '';
    $place = trim(($event['venue'] ?: '') . ($event['venue'] && $event['city'] ? ', ' : '') . ($event['city'] ?: ''));
    $description = $event['description'] ? textExcerpt((string) $event['description'], 160) : $event['title'] . ' · ' . $artist['display_name'];
    ob_start(); ?>
  <div class="container p-3 p-md-4">
    <?= paItaliaBreadcrumb($slug, ['Eventi' => '/' . $slug . '/eventi'], $event['title']) ?>
    <div class="row justify-content-center">
      <div class="col-12 col-lg-10">
        <p class="small text-muted mb-1"><?= e(formatItalianDate($event['event_date'], $artist)) ?><?php if ($scheduleLabel): ?> · <?= e($scheduleLabel) ?><?php endif; ?></p>
        <h1 class="h2 mb-3"><?= e($event['title']) ?></h1>
        <?php if ($place !== ''): ?><p class="mb-3"><strong><?= e($place) ?></strong></p><?php endif; ?>
        <?php if (!empty($event['cover_path'])): ?>
          <img class="pa-cover rounded mb-4" src="<?= e('/' . ltrim($event['cover_path'], '/')) ?>" alt="<?= e($event['title']) ?>">
        <?php endif; ?>
        <?php if (!empty($event['description'])): ?><div class="fs-6 lh-lg mb-4"><?= nl2br(e($event['description'])) ?></div><?php endif; ?>
        <?php if (!empty($event['ticket_url'])): ?>
          <p><a class="btn btn-primary" href="<?= e($event['ticket_url']) ?>" target="_blank" rel="noopener">Biglietti</a></p>
        <?php endif; ?>
        <?php if (!empty($event['accepts_reservations'])): ?>
          <div class="alert alert-warning" role="status">Questo evento accetta prenotazioni: il modulo è disponibile nella <a href="<?= e('/' . $slug . '/eventi/' . (int) $event['id'] . '?classic=1') ?>">versione standard della pagina</a>.</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
<?php
    return paItaliaBlogHead($artist, $slug, $event['title'], $description, $pageUrl, 'eventi', $ogImage)
        . ob_get_clean()
        . paItaliaBlogFoot($artist, $slug);
}

// Home PA Italia, adattata dal template ufficiale (pages/index.hbs del repo Comuni) ai dati del profilo:
// in evidenza (ultimo aggiornamento), aggiornamenti, eventi, blog, link utili, contatti.
// Le sezioni senza contenuti non compaiono.
function renderPaItaliaHome(array $artist, string $slug): string {
    $uid = (int) $artist['id'];
    $pageUrl = siteUrl('/' . $slug);
    $name = $artist['display_name'];
    $bio = trim((string) ($artist['bio'] ?? ''));
    $description = $bio !== '' ? textExcerpt($bio, 160) : ($name . ' su ' . siteName());
    $ogImage = !empty($artist['avatar_path']) ? siteUrl('/' . ltrim($artist['avatar_path'], '/')) : '';

    $feed = getTimelineFeedForUsers([$uid], 6, 0);

    $events = getDB()->prepare("SELECT * FROM events WHERE user_id=? AND (event_date >= NOW() OR is_perpetual = 1) AND (publish_at IS NULL OR publish_at <= NOW()) ORDER BY is_perpetual DESC, event_date ASC LIMIT 6");
    $events->execute([$uid]);
    $events = $events->fetchAll();

    $posts = getDB()->prepare("SELECT * FROM blog_posts WHERE user_id=? AND published_at <= NOW() ORDER BY published_at DESC LIMIT 3");
    $posts->execute([$uid]);
    $posts = $posts->fetchAll();

    $links = getDB()->prepare("SELECT id, label, url FROM links WHERE user_id=? AND is_active=1 AND link_type='link' ORDER BY sort_order ASC, id ASC LIMIT 8");
    $links->execute([$uid]);
    $links = $links->fetchAll();

    $head = paItaliaBlogHead($artist, $slug, $name, $description, $pageUrl, 'home', $ogImage);

    // In evidenza: il primo aggiornamento della timeline, con immagine a destra.
    $lead = $feed[0] ?? null;
    ob_start(); ?>
  <section id="head-section" class="mb-5">
    <h2 class="visually-hidden">In evidenza</h2>
    <div class="container">
      <div class="row">
        <div class="col-lg-6 order-2 order-lg-1">
          <?php if ($lead): $leadMeta = ADMINLTE_TIMELINE_TYPE_META[$lead['tipo']] ?? ['label' => 'Aggiornamento']; ?>
          <div class="card mb-5">
            <div class="card-body pb-5 px-0">
              <div class="category-top">
                <span class="title-xsmall-semi-bold fw-semibold"><?= e($leadMeta['label']) ?></span>
                <span class="data fw-normal"><?= e(formatItalianDate($lead['data'], $artist)) ?></span>
              </div>
              <a href="<?= e($lead['url']) ?>" class="text-decoration-none">
                <h3 class="card-title"><?= e(textExcerpt((string) $lead['titolo'], 140)) ?></h3>
              </a>
              <a class="read-more pb-3" href="<?= e('/' . $slug . '/timeline') ?>">
                <span class="text">Tutti gli aggiornamenti</span>
              </a>
            </div>
          </div>
          <?php else: ?>
          <div class="card mb-5"><div class="card-body px-0">
            <h3 class="card-title"><?= e($name) ?></h3>
            <?php if ($bio !== ''): ?><p class="mb-4"><?= nl2br(e($bio)) ?></p><?php endif; ?>
          </div></div>
          <?php endif; ?>
        </div>
        <div class="col-lg-6 order-1 order-lg-2 px-0 px-lg-3">
          <?php if ($lead && !empty($lead['cover'])): ?>
            <img src="<?= e('/' . ltrim($lead['cover'], '/')) ?>" alt="" class="img-fluid">
          <?php elseif (!empty($artist['avatar_path'])): ?>
            <img src="<?= e('/' . ltrim($artist['avatar_path'], '/')) ?>" alt="<?= e($name) ?>" class="img-fluid">
          <?php endif; ?>
        </div>
      </div>
    </div>
  </section>

<?php if ($feed): ?>
  <section class="section section-muted py-5">
    <div class="container">
      <h2 class="mb-4">Aggiornamenti</h2>
      <div class="row g-4">
        <?php foreach ($feed as $it):
          $meta = ADMINLTE_TIMELINE_TYPE_META[$it['tipo']] ?? ['label' => 'Aggiornamento']; ?>
          <?= paItaliaListCard(['url' => $it['url'], 'title' => textExcerpt((string) $it['titolo'], 140), 'description' => '', 'img' => $it['cover'] ?: null, 'category' => $meta['label'], 'date' => formatItalianDate($it['data'], $artist), 'link' => 'Apri']) ?>
        <?php endforeach; ?>
      </div>
      <div class="mt-4"><a class="btn btn-outline-primary" href="<?= e('/' . $slug . '/timeline') ?>">Tutti gli aggiornamenti</a></div>
    </div>
  </section>
<?php endif; ?>

<?php if ($events): ?>
  <section class="py-5">
    <div class="container">
      <h2 class="mb-4">Eventi</h2>
      <div class="row g-4">
        <?php foreach ($events as $ev):
          $place = trim(($ev['venue'] ?: '') . ($ev['venue'] && $ev['city'] ? ', ' : '') . ($ev['city'] ?: '')); ?>
          <?= paItaliaListCard(['url' => '/' . $slug . '/eventi/' . (int) $ev['id'], 'title' => $ev['title'], 'description' => $place, 'img' => $ev['cover_path'] ?: null, 'category' => null, 'date' => formatItalianDate($ev['event_date'], $artist), 'link' => 'Dettagli evento']) ?>
        <?php endforeach; ?>
      </div>
      <div class="mt-4"><a class="btn btn-outline-primary" href="<?= e('/' . $slug . '/eventi') ?>">Tutti gli eventi</a></div>
    </div>
  </section>
<?php endif; ?>

<?php if ($posts): ?>
  <section class="section section-muted py-5">
    <div class="container">
      <h2 class="mb-4">Dal blog</h2>
      <div class="row g-4">
        <?php foreach ($posts as $p): ?>
          <?= paItaliaListCard(['url' => blogPostUrl($slug, $p), 'title' => $p['title'], 'description' => $p['excerpt'] ?: textExcerpt($p['content'], 160), 'img' => $p['cover_path'] ?: null, 'category' => null, 'date' => formatItalianDate($p['published_at'], $artist), 'link' => "Leggi l'articolo"]) ?>
        <?php endforeach; ?>
      </div>
      <div class="mt-4"><a class="btn btn-outline-primary" href="<?= e('/' . $slug . '/blog') ?>">Tutti gli articoli</a></div>
    </div>
  </section>
<?php endif; ?>

<?php if ($links): ?>
  <section class="py-5">
    <div class="container">
      <div class="row">
        <div class="col-lg-8">
          <div class="link-list-wrapper">
            <div class="link-list-heading text-uppercase mb-3 ps-0 text-secondary">Link utili</div>
            <ul class="link-list">
              <?php foreach ($links as $lk): ?>
                <li><a class="list-item mb-3 active ps-0" href="<?= e($lk['url']) ?>" target="_blank" rel="noopener"><span class="text-button-normal"><?= e($lk['label']) ?></span></a></li>
              <?php endforeach; ?>
            </ul>
          </div>
        </div>
      </div>
    </div>
  </section>
<?php endif; ?>

  <section class="bg-grey-card shadow-contacts py-5">
    <div class="container">
      <div class="row justify-content-center">
        <div class="col-12 col-lg-6">
          <div class="card w-100">
            <div class="card-body">
              <h2 class="title-medium-2-semi-bold">Contatti</h2>
              <?php if ($bio !== ''): ?><p class="text-secondary"><?= nl2br(e(textExcerpt($bio, 300))) ?></p><?php endif; ?>
              <ul class="contact-list p-0">
                <li><a class="list-item" href="<?= e('/' . $slug . '/contatti') ?>"><span>Scrivi a <?= e($name) ?></span></a></li>
                <?php if ($events): ?><li><a class="list-item" href="<?= e('/' . $slug . '/eventi') ?>"><span>Vedi tutti gli eventi</span></a></li><?php endif; ?>
                <?php if ($posts): ?><li><a class="list-item" href="<?= e('/' . $slug . '/blog') ?>"><span>Leggi il blog</span></a></li><?php endif; ?>
              </ul>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>
<?php
    return $head . ob_get_clean() . paItaliaBlogFoot($artist, $slug);
}
