<?php
// Tema "PA Italia" sulle pagine del Blog (elenco e singolo articolo): stessa veste istituzionale
// (bootstrap-italia) della Home, con la testata e il menu condivisi da paItaliaBlogHead().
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

// Apre il documento: head, testata istituzionale e menu. Chiude con paItaliaBlogFoot().
function paItaliaBlogHead(array $artist, string $slug, string $title, string $description, string $canonical, string $activeKey, string $ogImage = ''): string {
    $name = $artist['display_name'];
    ob_start(); ?>
<!doctype html>
<html lang="it" data-bs-theme="light">
<head>
<meta charset="utf-8">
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
  body{font-family:"Titillium Web",Geneva,Tahoma,sans-serif;}
  .it-header-wrapper,.it-header-center-wrapper,.it-header-navbar-wrapper{background:#0059b3!important;}
  .it-header-navbar-wrapper .nav-link{color:#fff!important;}
  .it-header-navbar-wrapper .nav-link:hover,.it-header-navbar-wrapper .nav-link.active{color:#cfe4ff!important;}
  .it-brand-title,.it-brand-tagline{color:#fff;}
  .pa-blog-cover{width:100%;height:auto;display:block;margin-bottom:1rem;}
  .it-footer-small-prints-list ul{list-style:none;margin:0;padding:0;}
</style>
</head>
<body>
<?= embedTrackingBodyStart($artist) ?>
<div class="it-header-wrapper">
  <div class="it-header-center-wrapper">
    <div class="container">
      <div class="it-header-center-content-wrapper">
        <div class="it-brand-wrapper">
          <a href="<?= e('/' . $slug) ?>">
            <div class="it-brand-text">
              <h2 class="no_toc it-brand-title"><?= e($name) ?></h2>
              <h3 class="no_toc it-brand-tagline d-none d-md-block"><?= e(siteName()) ?></h3>
            </div>
          </a>
        </div>
      </div>
    </div>
  </div>
  <div class="it-header-navbar-wrapper">
    <div class="container">
      <nav class="navbar navbar-expand-lg" aria-label="Menu principale">
        <ul class="navbar-nav">
          <?php foreach (paItaliaNavItems($artist, $slug) as $key => $item): ?>
            <li class="nav-item">
              <a class="nav-link<?= $key === $activeKey ? ' active' : '' ?>" href="<?= e($item['url']) ?>" <?= $key === $activeKey ? 'aria-current="page"' : '' ?>><span><?= e($item['label']) ?></span></a>
            </li>
          <?php endforeach; ?>
        </ul>
      </nav>
    </div>
  </div>
</div>
<main class="container my-4">
<?php
    return ob_get_clean();
}

// Chiude la pagina: piè di pagina istituzionale e chiusura documento.
function paItaliaBlogFoot(array $artist, string $slug): string {
    $privacy = trim(getProfileTracking($artist)['privacy_policy_url'] ?? '') ?: (getSiteSetting('privacy_policy_url') ?: '');
    ob_start(); ?>
</main>
<footer class="it-footer mt-5">
  <div class="container">
    <div class="it-footer-small-prints clearfix">
      <div class="it-footer-small-prints-list">
        <ul>
          <li><a href="<?= e('/' . $slug) ?>"><?= e($artist['display_name']) ?></a></li>
          <?php if ($privacy !== ''): ?><li><a href="<?= e($privacy) ?>">Privacy</a></li><?php endif; ?>
        </ul>
      </div>
    </div>
  </div>
</footer>
</body>
</html>
<?php
    return ob_get_clean();
}

// Elenco degli articoli del Blog con il tema PA Italia (card istituzionali).
function renderPaItaliaBlogIndex(array $artist, string $slug, array $posts): string {
    $pageUrl = siteUrl('/' . $slug . '/blog');
    $title = 'Blog di ' . $artist['display_name'];
    $description = $posts
        ? 'Blog di ' . $artist['display_name'] . ': ' . textExcerpt(implode(', ', array_column(array_slice($posts, 0, 5), 'title')), 155)
        : 'Il blog di ' . $artist['display_name'] . ' su ' . siteName() . '.';
    $html = paItaliaBlogHead($artist, $slug, $title, $description, $pageUrl, 'blog');
    ob_start(); ?>
  <h1 class="h2 mb-4"><?= e($title) ?></h1>
  <?php if (!$posts): ?>
    <div class="alert alert-info" role="status">Nessun articolo pubblicato per ora.</div>
  <?php endif; ?>
  <div class="row">
    <?php foreach ($posts as $p): $url = blogPostUrl($slug, $p); $hasImg = !empty($p['cover_path']); ?>
      <div class="col-12 col-md-6 col-lg-4 mb-3 mb-md-4">
        <article class="it-card rounded shadow-sm border<?= $hasImg ? ' it-card-image' : '' ?>">
          <h3 class="it-card-title"><a href="<?= e($url) ?>"><?= e($p['title']) ?></a></h3>
          <?php if ($hasImg): ?>
            <div class="it-card-image-wrapper">
              <div class="ratio ratio-16x9">
                <figure class="figure img-full"><img src="<?= e('/' . ltrim($p['cover_path'], '/')) ?>" alt="" loading="lazy"></figure>
              </div>
            </div>
          <?php endif; ?>
          <div class="it-card-body">
            <p class="it-card-text"><?= e($p['excerpt'] ?: textExcerpt($p['content'], 160)) ?></p>
          </div>
          <footer class="it-card-related it-card-footer">
            <time class="it-card-date" datetime="<?= e(substr((string) $p['published_at'], 0, 10)) ?>"><?= e(formatItalianDate($p['published_at'], $artist)) ?></time>
          </footer>
        </article>
      </div>
    <?php endforeach; ?>
  </div>
<?php
    return $html . ob_get_clean() . paItaliaBlogFoot($artist, $slug);
}

// Singolo articolo con il tema PA Italia.
function renderPaItaliaBlogPost(array $post, array $artist, string $slug): string {
    $permalink = siteUrl(blogPostUrl($slug, $post));
    $ogImage = $post['cover_path'] ? siteUrl('/' . ltrim($post['cover_path'], '/')) : '';
    $description = $post['excerpt'] ?: textExcerpt($post['content'], 160);
    $html = paItaliaBlogHead($artist, $slug, $post['title'], $description, $permalink, 'blog', $ogImage);
    ob_start(); ?>
  <p class="mb-2"><a href="<?= e('/' . $slug . '/blog') ?>">← Tutti gli articoli</a></p>
  <article class="col-lg-8 px-0">
    <p class="small text-muted mb-1"><?= e(formatItalianDate($post['published_at'], $artist)) ?></p>
    <h1 class="h2 mb-3"><?= e($post['title']) ?></h1>
    <?php if (!empty($post['cover_path'])): ?>
      <img class="pa-blog-cover" src="<?= e('/' . ltrim($post['cover_path'], '/')) ?>" alt="<?= e($post['title']) ?>">
    <?php endif; ?>
    <div class="fs-6 lh-lg"><?= nl2br(e($post['content'])) ?></div>
  </article>
<?php
    return $html . ob_get_clean() . paItaliaBlogFoot($artist, $slug);
}


// Pagina Timeline con il tema PA Italia: stessa fonte dati della Timeline classica
// (getTimelineFeedForUsers), card it-card ufficiali, testata e menu condivisi.
function renderPaItaliaTimelinePage(array $artist, string $slug): string {
    $pageUrl = siteUrl('/' . $slug . '/timeline');
    $title = 'Timeline di ' . $artist['display_name'];
    $items = getTimelineFeedForUsers([(int) $artist['id']], 20, 0);
    $description = 'Gli ultimi aggiornamenti di ' . $artist['display_name'] . ' su ' . siteName() . '.';
    $html = paItaliaBlogHead($artist, $slug, $title, $description, $pageUrl, 'home');
    ob_start(); ?>
  <h1 class="h2 mb-4"><?= e($title) ?></h1>
  <?php if (!$items): ?>
    <div class="alert alert-info" role="status">Nessun aggiornamento ancora.</div>
  <?php endif; ?>
  <div class="row">
    <?php foreach ($items as $it):
      $meta = ADMINLTE_TIMELINE_TYPE_META[$it['tipo']] ?? ['label' => 'Aggiornamento'];
      $hasImg = !empty($it['cover']); ?>
      <div class="col-12 col-md-6 col-lg-4 mb-3 mb-md-4">
        <article class="it-card rounded shadow-sm border<?= $hasImg ? ' it-card-image' : '' ?>">
          <h3 class="it-card-title"><a href="<?= e($it['url']) ?>"><?= e(textExcerpt((string) $it['titolo'], 140)) ?></a></h3>
          <?php if ($hasImg): ?>
            <div class="it-card-image-wrapper">
              <div class="ratio ratio-16x9">
                <figure class="figure img-full"><img src="<?= e('/' . ltrim($it['cover'], '/')) ?>" alt="" loading="lazy"></figure>
              </div>
            </div>
          <?php endif; ?>
          <div class="it-card-body">
            <p class="it-card-text"><?= e($meta['label']) ?></p>
          </div>
          <footer class="it-card-related it-card-footer">
            <time class="it-card-date" datetime="<?= e(substr((string) $it['data'], 0, 10)) ?>"><?= e(formatItalianDate($it['data'], $artist)) ?></time>
          </footer>
        </article>
      </div>
    <?php endforeach; ?>
  </div>
<?php
    return $html . ob_get_clean() . paItaliaBlogFoot($artist, $slug);
}


// Elenco eventi (prossimi) con il tema PA Italia.
function renderPaItaliaEventsPage(array $artist, string $slug, array $events): string {
    $pageUrl = siteUrl('/' . $slug . '/eventi');
    $title = 'Eventi di ' . $artist['display_name'];
    $description = 'I prossimi eventi di ' . $artist['display_name'] . ' su ' . siteName() . '.';
    $html = paItaliaBlogHead($artist, $slug, $title, $description, $pageUrl, 'eventi');
    ob_start(); ?>
  <h1 class="h2 mb-4"><?= e($title) ?></h1>
  <?php if (!$events): ?>
    <div class="alert alert-info" role="status">Nessun evento in programma.</div>
  <?php endif; ?>
  <div class="row">
    <?php foreach ($events as $ev):
      $url = '/' . $slug . '/eventi/' . (int) $ev['id'];
      $place = trim(($ev['venue'] ?: '') . ($ev['venue'] && $ev['city'] ? ', ' : '') . ($ev['city'] ?: ''));
      $schedule = eventScheduleLabel($ev['recurrence'] ?? 'none', (bool) ($ev['is_perpetual'] ?? false));
      $hasImg = !empty($ev['cover_path']); ?>
      <div class="col-12 col-md-6 col-lg-4 mb-3 mb-md-4">
        <article class="it-card rounded shadow-sm border<?= $hasImg ? ' it-card-image' : '' ?>">
          <h3 class="it-card-title"><a href="<?= e($url) ?>"><?= e($ev['title']) ?></a></h3>
          <?php if ($hasImg): ?>
            <div class="it-card-image-wrapper">
              <div class="ratio ratio-16x9">
                <figure class="figure img-full"><img src="<?= e('/' . ltrim($ev['cover_path'], '/')) ?>" alt="" loading="lazy"></figure>
              </div>
            </div>
          <?php endif; ?>
          <div class="it-card-body">
            <?php if ($place !== ''): ?><p class="it-card-text mb-1"><?= e($place) ?></p><?php endif; ?>
            <?php if ($schedule): ?><p class="it-card-text mb-0"><?= e($schedule) ?></p><?php endif; ?>
          </div>
          <footer class="it-card-related it-card-footer">
            <time class="it-card-date" datetime="<?= e(substr((string) $ev['event_date'], 0, 10)) ?>"><?= e(formatItalianDate($ev['event_date'], $artist)) ?></time>
          </footer>
        </article>
      </div>
    <?php endforeach; ?>
  </div>
<?php
    return $html . ob_get_clean() . paItaliaBlogFoot($artist, $slug);
}

// Dettaglio di un evento con il tema PA Italia. Il modulo di prenotazione non è ancora in questa veste:
// se l'evento accetta prenotazioni, la pagina lo segnala e rimanda alla pagina classica.
function renderPaItaliaEventDetail(array $artist, string $slug, array $event, ?string $scheduleLabel): string {
    $pageUrl = siteUrl('/' . $slug . '/eventi/' . (int) $event['id']);
    $ogImage = $event['cover_path'] ? siteUrl('/' . ltrim($event['cover_path'], '/')) : '';
    $place = trim(($event['venue'] ?: '') . ($event['venue'] && $event['city'] ? ', ' : '') . ($event['city'] ?: ''));
    $description = $event['description'] ? textExcerpt((string) $event['description'], 160) : $event['title'] . ' · ' . $artist['display_name'];
    $html = paItaliaBlogHead($artist, $slug, $event['title'], $description, $pageUrl, 'eventi', $ogImage);
    ob_start(); ?>
  <p class="mb-2"><a href="<?= e('/' . $slug . '/eventi') ?>">← Tutti gli eventi</a></p>
  <article class="col-lg-8 px-0">
    <p class="small text-muted mb-1"><?= e(formatItalianDate($event['event_date'], $artist)) ?><?php if ($scheduleLabel): ?> · <?= e($scheduleLabel) ?><?php endif; ?></p>
    <h1 class="h2 mb-3"><?= e($event['title']) ?></h1>
    <?php if ($place !== ''): ?><p class="mb-3"><strong><?= e($place) ?></strong></p><?php endif; ?>
    <?php if (!empty($event['cover_path'])): ?>
      <img class="pa-blog-cover" src="<?= e('/' . ltrim($event['cover_path'], '/')) ?>" alt="<?= e($event['title']) ?>">
    <?php endif; ?>
    <?php if (!empty($event['description'])): ?><div class="fs-6 lh-lg mb-4"><?= nl2br(e($event['description'])) ?></div><?php endif; ?>
    <?php if (!empty($event['ticket_url'])): ?>
      <p><a class="btn btn-primary" href="<?= e($event['ticket_url']) ?>" target="_blank" rel="noopener">Biglietti</a></p>
    <?php endif; ?>
    <?php if (!empty($event['accepts_reservations'])): ?>
      <div class="alert alert-warning" role="status">Questo evento accetta prenotazioni: il modulo è disponibile nella <a href="<?= e('/' . $slug . '/eventi/' . (int) $event['id'] . '?classic=1') ?>">versione standard della pagina</a>.</div>
    <?php endif; ?>
  </article>
<?php
    return $html . ob_get_clean() . paItaliaBlogFoot($artist, $slug);
}
