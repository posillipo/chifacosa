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
  .pa-blog-card{border-top:4px solid #0066cc;}
  .pa-blog-cover{width:100%;height:auto;display:block;margin-bottom:1rem;}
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
<footer class="it-footer-small mt-5" style="background:#0059b3;color:#fff;">
  <div class="container py-3">
    <p class="mb-0"><?= e($artist['display_name']) ?> · <a href="<?= e('/' . $slug) ?>" style="color:#fff;">Pagina</a><?php if ($privacy !== ''): ?> · <a href="<?= e($privacy) ?>" style="color:#fff;">Privacy</a><?php endif; ?></p>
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
    <?php foreach ($posts as $p): $url = blogPostUrl($slug, $p); ?>
      <div class="col-12 col-md-6 col-lg-4 mb-4">
        <div class="card card-bg pa-blog-card h-100">
          <div class="card-body">
            <?php if (!empty($p['cover_path'])): ?>
              <a href="<?= e($url) ?>"><img class="pa-blog-cover" src="<?= e('/' . ltrim($p['cover_path'], '/')) ?>" alt="" loading="lazy"></a>
            <?php endif; ?>
            <p class="mb-1 small text-muted"><?= e(formatItalianDate($p['published_at'], $artist)) ?></p>
            <h2 class="h5 card-title"><a href="<?= e($url) ?>"><?= e($p['title']) ?></a></h2>
            <p class="card-text"><?= e($p['excerpt'] ?: textExcerpt($p['content'], 160)) ?></p>
            <a class="btn btn-outline-primary btn-sm" href="<?= e($url) ?>">Leggi l'articolo</a>
          </div>
        </div>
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
