<?php
// Tema "PA Italia" sulle pagine pubbliche (Blog, Timeline, Eventi): struttura e classi ricalcate dal
// progetto ufficiale design-comuni-pagine-statiche (github.com/italia/design-comuni-pagine-statiche),
// con il CSS/JS di bootstrap-italia vendorizzato in assets/themes/pa-italia/.
// La Home resta in renderPaItaliaProfileTheme() (fn_adminlte_layout.php): questo file non la tocca.


// Social del profilo (dai link del modulo Link in Bio, riconosciuti dal dominio), per testata e footer.
function paItaliaSocials(array $artist): array {
    static $cache = [];
    $uid = (int) $artist['id'];
    if (isset($cache[$uid])) {
        return $cache[$uid];
    }
    $q = getDB()->prepare("SELECT id, label, url, cover_path, is_website_icon FROM links WHERE user_id=? AND is_active=1 AND link_type='link' ORDER BY sort_order ASC, id ASC");
    $q->execute([$uid]);
    [$socials] = splitSocialAndActionLinks($q->fetchAll());
    return $cache[$uid] = $socials;
}

// Elenco icone social nel formato del template ufficiale (it-socials): etichetta "Seguici su" + icone.
function paItaliaSocialList(array $socials, bool $withLabel = true): string {
    if (!$socials) {
        return '';
    }
    ob_start(); ?>
    <div class="it-socials">
      <?php if ($withLabel): ?><span>Seguici su</span><?php endif; ?>
      <ul>
        <?php foreach ($socials as $so):
          $name = $so['platform']['label'] ?? $so['label']; ?>
          <li><a href="<?= e($so['url']) ?>" target="_blank" rel="noopener" title="<?= e($name) ?>"><i class="<?= e($so['platform']['icon_class'] ?? 'fa-solid fa-link') ?>" aria-hidden="true"></i><span class="visually-hidden"><?= e($name) ?></span></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
<?php
    return ob_get_clean();
}

// Testo breve pulito: via markdown (#, **, _, `, link) e tag HTML, poi troncato.
function paItaliaExcerpt(?string $text, int $length = 160): string {
    $t = (string) $text;
    $t = preg_replace('~!\[[^\]]*\]\([^)]*\)~', '', $t);
    $t = preg_replace('~\[([^\]]+)\]\([^)]*\)~', '$1', $t);
    $t = preg_replace('~^\s{0,3}#{1,6}\s*~m', '', $t);
    $t = preg_replace('~^\s*>\s?~m', '', $t);
    $t = str_replace(['**', '__', '`'], '', $t);
    $t = preg_replace('~(?<!\w)[*_](\S.*?\S|\S)[*_](?!\w)~', '$1', $t);
    $t = strip_tags($t);
    $t = preg_replace('~\s+~u', ' ', $t);
    return textExcerpt(trim($t), $length);
}

function paItaliaNavItems(array $artist, string $slug): array {
    $uid = (int) $artist['id'];
    $hiddenKeys = getHiddenNavKeys($uid);
    $isBandOrLabel = in_array($artist['account_type'] ?? 'band', ['band', 'label'], true);
    $items = ['home' => ['label' => 'Home', 'url' => '/' . $slug]];
    // Che Amo non è ancora nel menu del tema PA Italia.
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
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.5.1/css/all.min.css">
<?= embedPrivacyScript($artist) ?>
<?= embedTrackingHead($artist) ?>
<?= embedGoogleAnalytics($artist) ?>
<style>
  body { font-family: "Titillium Web", Geneva, Tahoma, sans-serif; }
  .pa-cover { width: 100%; height: auto; display: block; }
  .it-footer-main .footer-bottom a { text-decoration: none; }
  .card-wrapper .card-body { padding-bottom: 3.25rem; }
  .card-wrapper .read-more { margin-top: .5rem; }
  .it-footer-main .footer-bottom a { display: inline-block; margin-right: 1.25rem; }
  /* Menu aperto: il body è bloccato in posizione fissa, la pagina non scorre sotto il menu */
  body.pa-menu-open { position: fixed; left: 0; right: 0; width: 100%; overflow: hidden; }
  .navbar-collapsable.expanded { overscroll-behavior: contain; -webkit-overflow-scrolling: touch; }
  /* Pixel di tracciamento inseriti in cima al body: invisibili, non devono occupare spazio */
  body > img { display: none !important; }
  .pa-cover, .pa-hero-img img { width: 100%; max-height: 420px; object-fit: cover; display: block; }
  .pa-hero-img { aspect-ratio: 4 / 3; max-height: 420px; overflow: hidden; }
  .pa-hero-img img { height: 100%; }
  .it-header-center-content-wrapper { display: flex; align-items: center; justify-content: space-between; gap: 1rem; }
  .it-right-zone { display: flex; align-items: center; gap: 1rem; }
  .it-socials { display: none; align-items: center; gap: .75rem; color: #fff; line-height: 1; font-size: .875rem; }
  .it-socials > span { white-space: nowrap; }
  .it-socials ul { align-items: center; }
  .it-socials ul { display: flex; list-style: none; margin: 0; padding: 0; gap: .5rem; }
  .it-socials a { color: #fff; display: inline-flex; width: 32px; height: 32px; align-items: center; justify-content: center; border-radius: 50%; }
  .it-socials a:hover { background: rgba(255,255,255,.2); }
  @media (min-width: 992px) { .it-socials { display: flex; } }
  .navbar-collapsable .it-socials { display: flex; color: #17324d; margin-top: 1.5rem; }
  @media (min-width: 992px) { .navbar-collapsable .it-socials { display: none; } }
  .navbar-collapsable .it-socials a { color: #0066cc; }
  .pa-logo { width: 56px; height: 56px; border-radius: 50%; object-fit: cover; flex-shrink: 0; }
  .it-footer-main .pa-logo { width: 64px; height: 64px; }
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
                <a href="<?= e('/' . $slug) ?>" title="Vai alla pagina di <?= e($name) ?>" class="d-flex align-items-center gap-3">
                  <?php if (!empty($artist['avatar_path'])): ?><img class="pa-logo" src="<?= e('/' . ltrim($artist['avatar_path'], '/')) ?>" alt="Logo di <?= e($name) ?>"><?php endif; ?>
                  <div class="it-brand-text">
                    <div class="it-brand-title"><?= e($name) ?></div>
                    <div class="it-brand-tagline d-none d-md-block"><?= e(siteName()) ?></div>
                  </div>
                </a>
              </div>
              <div class="it-right-zone">
                <?= paItaliaSocialList(paItaliaSocials($artist)) ?>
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
                <div class="overlay" style="display: none;"></div>
                <div class="close-div">
                  <button class="btn close-menu" type="button" data-bs-target="#pa-nav" data-bs-toggle="navbarcollapsible">
                    <span class="visually-hidden">Nascondi la navigazione</span>
                    <svg class="icon"><use href="/assets/themes/pa-italia/svg/sprites.svg#it-close-big"></use></svg>
                  </button>
                </div>
                <div class="menu-wrapper">
                  <?= paItaliaSocialList(paItaliaSocials($artist)) ?>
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

// Dati per il piè di pagina: categorie, tag, ultimi articoli e ultimi aggiornamenti (solo testo).
function paItaliaFooterData(array $artist, string $slug): array {
    $uid = (int) $artist['id'];
    $q = getDB()->prepare('SELECT id, name FROM blog_categories WHERE user_id=? ORDER BY name ASC LIMIT 12');
    $q->execute([$uid]);
    $cats = $q->fetchAll();
    $tags = array_slice(array_keys(getBlogTagCounts($uid)), 0, 12);
    $q = getDB()->prepare('SELECT title, slug, published_at FROM blog_posts WHERE user_id=? AND published_at <= NOW() ORDER BY published_at DESC LIMIT 5');
    $q->execute([$uid]);
    $posts = $q->fetchAll();
    $timeline = array_slice(array_values(array_filter(getTimelineFeedForUsers([$uid], 10, 0), fn($it) => $it['tipo'] !== 'blog')), 0, 5);
    $q = getDB()->prepare("SELECT label, url FROM links WHERE user_id=? AND is_active=1 AND link_type='link' ORDER BY sort_order ASC, id ASC LIMIT 10");
    $q->execute([$uid]);
    [, $actions] = splitSocialAndActionLinks($q->fetchAll());
    return ['cats' => $cats, 'tags' => $tags, 'posts' => $posts, 'timeline' => $timeline, 'links' => $actions, 'social' => paItaliaSocials($artist)];
}

// Piè di pagina ufficiale (it-footer): colonne di navigazione del profilo e riferimenti.
function paItaliaBlogFoot(array $artist, string $slug): string {
    $privacy = trim(getProfileTracking($artist)['privacy_policy_url'] ?? '') ?: (getSiteSetting('privacy_policy_url') ?: '');
    $d = paItaliaFooterData($artist, $slug);
    $name = $artist['display_name'];
    ob_start(); ?>
</main>
<footer class="it-footer" id="footer">
  <div class="it-footer-main">
    <div class="container">
      <div class="row">
        <div class="col-12 footer-items-wrapper logo-wrapper">
          <div class="it-brand-wrapper">
            <a href="<?= e('/' . $slug) ?>" class="d-flex align-items-center gap-3">
              <?php if (!empty($artist['avatar_path'])): ?><img class="pa-logo" src="<?= e('/' . ltrim($artist['avatar_path'], '/')) ?>" alt="Logo di <?= e($name) ?>"><?php endif; ?>
              <div class="it-brand-text"><h2 class="no_toc"><?= e($name) ?></h2></div>
            </a>
          </div>
        </div>
      </div>
      <div class="row">
        <div class="col-md-3 footer-items-wrapper">
          <h4 class="footer-heading-title">Pagine</h4>
          <ul class="footer-list">
            <li><a href="<?= e('/' . $slug) ?>">Home</a></li>
            <li><a href="<?= e('/' . $slug . '/timeline') ?>">Timeline</a></li>
            <li><a href="<?= e('/' . $slug . '/blog') ?>">Blog</a></li>
            <li><a href="<?= e('/' . $slug . '/eventi') ?>">Eventi</a></li>
            <li><a href="<?= e('/' . $slug . '/contatti') ?>">Contatti</a></li>
          </ul>
        </div>
        <div class="col-md-3 footer-items-wrapper">
          <h4 class="footer-heading-title">Blog</h4>
          <?php if ($d['posts']): ?>
          <ul class="footer-list">
            <?php foreach ($d['posts'] as $p): ?><li><a href="<?= e(blogPostUrl($slug, $p)) ?>"><?= e(paItaliaExcerpt((string) $p['title'], 70)) ?></a></li><?php endforeach; ?>
          </ul>
          <?php endif; ?>
          <?php if ($d['cats']): ?>
          <h4 class="footer-heading-title">Categorie</h4>
          <ul class="footer-list">
            <?php foreach ($d['cats'] as $c): ?><li><a href="<?= e('/' . $slug . '/blog?cat[]=' . (int) $c['id']) ?>"><?= e($c['name']) ?></a></li><?php endforeach; ?>
          </ul>
          <?php endif; ?>
        </div>
        <div class="col-md-3 footer-items-wrapper">
          <?php if ($d['tags']): ?>
          <h4 class="footer-heading-title">Tag</h4>
          <ul class="footer-list">
            <?php foreach ($d['tags'] as $t): ?><li><a href="<?= e('/' . $slug . '/blog?tag=' . rawurlencode($t)) ?>"><?= e($t) ?></a></li><?php endforeach; ?>
          </ul>
          <?php endif; ?>
        </div>
        <div class="col-md-3 footer-items-wrapper">
          <?php if ($d['social']): ?>
          <h4 class="footer-heading-title">Seguici su</h4>
          <ul class="list-inline text-start social">
            <?php foreach ($d['social'] as $so): $sn = $so['platform']['label'] ?? $so['label']; ?>
              <li class="list-inline-item"><a class="p-1" href="<?= e($so['url']) ?>" target="_blank" rel="noopener" title="<?= e($sn) ?>"><i class="<?= e($so['platform']['icon_class'] ?? 'fa-solid fa-link') ?>" aria-hidden="true"></i><span class="visually-hidden"><?= e($sn) ?></span></a></li>
            <?php endforeach; ?>
          </ul>
          <?php endif; ?>
          <?php if ($d['timeline']): ?>
          <h4 class="footer-heading-title">Ultimi aggiornamenti</h4>
          <ul class="footer-list">
            <?php foreach ($d['timeline'] as $it): ?><li><a href="<?= e($it['url']) ?>"><?= e(paItaliaExcerpt((string) $it['titolo'], 70)) ?></a></li><?php endforeach; ?>
          </ul>
          <?php endif; ?>
        </div>
      </div>
      <div class="row">
        <div class="col-md-6 footer-items-wrapper">
          <?php if ($d['links']): ?>
          <h4 class="footer-heading-title">Link utili</h4>
          <ul class="footer-list">
            <?php foreach ($d['links'] as $lk): ?><li><a href="<?= e($lk['url']) ?>" target="_blank" rel="noopener"><?= e($lk['label']) ?></a></li><?php endforeach; ?>
          </ul>
          <?php endif; ?>
        </div>
        <div class="col-md-6 footer-items-wrapper">
          <h4 class="footer-heading-title">Contatti</h4>
          <ul class="footer-list">
            <li><a href="<?= e('/' . $slug . '/contatti') ?>">Scrivi a <?= e($name) ?></a></li>
            <li><a href="<?= e('/' . $slug . '/eventi') ?>">Eventi in programma</a></li>
            <li><a href="<?= e('/' . $slug . '/blog') ?>">Leggi il blog</a></li>
          </ul>
        </div>
      </div>
      <div class="row">
        <div class="col-12 footer-items-wrapper">
          <div class="footer-bottom">
            <?php if ($privacy !== ''): ?><a href="<?= e($privacy) ?>">Privacy</a><?php endif; ?>
            <a href="<?= e('/' . $slug . '/contatti') ?>">Contatti</a>
            <a href="<?= e('/' . $slug . '/blog') ?>">Tutti gli articoli</a>
          </div>
        </div>
      </div>
    </div>
  </div>
</footer>
<script>
(function () {
  var nav = document.querySelector('.navbar-collapsable');
  if (!nav || !window.MutationObserver) return;
  var lockedY = 0;
  // La posizione si legge nel momento del clic sul pulsante del menu, prima che il componente cambi la pagina.
  document.addEventListener('click', function (ev) {
    if (ev.target.closest && ev.target.closest('.custom-navbar-toggler') && !nav.classList.contains('expanded')) {
      lockedY = window.pageYOffset || 0;
    }
  }, true);
  new MutationObserver(function () {
    var open = nav.classList.contains('expanded');
    if (open && !document.body.classList.contains('pa-menu-open')) {
      document.body.style.top = (-lockedY) + 'px';
      document.body.classList.add('pa-menu-open');
    } else if (!open && document.body.classList.contains('pa-menu-open')) {
      document.body.classList.remove('pa-menu-open');
      document.body.style.top = '';
      window.scrollTo(0, lockedY);
    }
  }).observe(nav, { attributes: true, attributeFilter: ['class'] });
})();
</script>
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
function paItaliaListPage(string $slug, string $pageTitle, string $activeLabel, array $cards, string $emptyText, string $listId = ''): string {
    ob_start(); ?>
  <div class="container p-3 p-md-4">
    <?= paItaliaBreadcrumb($slug, [], $activeLabel) ?>
    <h1 class="h2 mb-4"><?= e($pageTitle) ?></h1>
    <?php if (!$cards): ?>
      <div class="alert alert-info" role="status"><?= e($emptyText) ?></div>
    <?php endif; ?>
    <div class="row g-4"<?= $listId !== '' ? ' id="' . e($listId) . '"' : '' ?>>
      <?php foreach ($cards as $c): echo paItaliaListCard($c); endforeach; ?>
    </div>
  </div>
<?php
    return ob_get_clean();
}

// Sentinella e script dello scroll infinito del Blog: carica le card successive quando la sentinella entra in vista.
function paItaliaBlogMoreBlock(string $slug, array $filter): string {
    $qs = [];
    if (($filter['q'] ?? '') !== '') { $qs['q'] = $filter['q']; }
    if (($filter['tag'] ?? '') !== '') { $qs['tag'] = $filter['tag']; }
    if (!empty($filter['cats'])) { $qs['cat'] = array_values($filter['cats']); }
    $query = http_build_query($qs);
    ob_start(); ?>
  <div class="container text-center pb-4">
    <div id="pa-more" data-slug="<?= e($slug) ?>" data-qs="<?= e($query) ?>" data-offset="12" aria-hidden="true" class="py-3 small text-secondary">Caricamento…</div>
  </div>
  <script>
  (function () {
    var list = document.getElementById('pa-list');
    var sentinel = document.getElementById('pa-more');
    if (!list || !sentinel || !window.IntersectionObserver) return;
    var offset = parseInt(sentinel.getAttribute('data-offset'), 10) || 0;
    var busy = false, done = false;
    var io = new IntersectionObserver(function (entries) {
      if (!entries[0].isIntersecting || busy || done) return;
      busy = true;
      var url = '/pa_blog_more.php?slug=' + encodeURIComponent(sentinel.getAttribute('data-slug')) + '&offset=' + offset + '&' + sentinel.getAttribute('data-qs');
      fetch(url, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (d) {
        if (d.html) { list.insertAdjacentHTML('beforeend', d.html); offset += d.count; }
        if (!d.count || d.count < 12) { done = true; sentinel.textContent = ''; io.disconnect(); }
      }).catch(function () { done = true; sentinel.textContent = ''; io.disconnect(); }).finally(function () { busy = false; });
    }, { rootMargin: '400px 0px' });
    io.observe(sentinel);
  })();
  </script>
<?php
    return ob_get_clean();
}

// Elenco articoli del Blog.
function renderPaItaliaBlogIndex(array $artist, string $slug, array $posts, array $filter = ['q' => '', 'cats' => [], 'tag' => '']): string {
    $pageUrl = siteUrl('/' . $slug . '/blog');
    $title = 'Blog di ' . $artist['display_name'];
    $description = $posts
        ? 'Blog di ' . $artist['display_name'] . ': ' . paItaliaExcerpt(implode(', ', array_column(array_slice($posts, 0, 5), 'title')), 155)
        : 'Il blog di ' . $artist['display_name'] . ' su ' . siteName() . '.';
    $filtered = ($filter['tag'] ?? '') !== '' || !empty($filter['cats']) || ($filter['q'] ?? '') !== '';
    $cards = [];
    foreach ($posts as $p) {
        $cards[] = [
            'url' => blogPostUrl($slug, $p),
            'title' => $p['title'],
            'description' => paItaliaExcerpt($p['excerpt'] ?: $p['content'], 160),
            'img' => $p['cover_path'] ?: null,
            'date' => formatItalianDate($p['published_at'], $artist),
            'link' => 'Leggi l\'articolo',
        ];
    }
    $intro = $filtered
        ? '<div class="alert alert-info" role="status">Stai vedendo gli articoli filtrati: <a href="' . e('/' . $slug . '/blog') . '">mostra tutti</a></div>'
        : '';
    $more = count($cards) >= 12 ? paItaliaBlogMoreBlock($slug, $filter) : '';
    return paItaliaBlogHead($artist, $slug, $title, $description, $pageUrl, 'blog')
        . $intro
        . paItaliaListPage($slug, 'Blog', 'Blog', $cards, $filtered ? 'Nessun articolo con questo filtro.' : 'Nessun articolo pubblicato per ora.', 'pa-list')
        . $more
        . paItaliaBlogFoot($artist, $slug);
}

// Singolo articolo.
function renderPaItaliaBlogPost(array $post, array $artist, string $slug): string {
    $permalink = siteUrl(blogPostUrl($slug, $post));
    $ogImage = $post['cover_path'] ? siteUrl('/' . ltrim($post['cover_path'], '/')) : '';
    $description = $post['excerpt'] ?: paItaliaExcerpt($post['content'], 160);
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
            'title' => paItaliaExcerpt((string) $it['titolo'], 140),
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
    $description = $event['description'] ? paItaliaExcerpt((string) $event['description'], 160) : $event['title'] . ' · ' . $artist['display_name'];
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

// Home PA Italia, adattata dal template ufficiale AGID (pages/index.hbs del repo Comuni) ai moduli
// di chifacosa: hero con l'ultimo aggiornamento, tre teaser dal blog, eventi, argomenti (link del
// profilo), link utili, contatti e piè di pagina. Le sezioni senza contenuti non compaiono.
function renderPaItaliaHome(array $artist, string $slug): string {
    $uid = (int) $artist['id'];
    $pageUrl = siteUrl('/' . $slug);
    $name = $artist['display_name'];
    $bio = trim((string) ($artist['bio'] ?? ''));
    $description = $bio !== '' ? paItaliaExcerpt($bio, 160) : ($name . ' su ' . siteName());
    $ogImage = !empty($artist['avatar_path']) ? siteUrl('/' . ltrim($artist['avatar_path'], '/')) : '';

    $feed = getTimelineFeedForUsers([$uid], 6, 0);

    $q = getDB()->prepare("SELECT * FROM events WHERE user_id=? AND (event_date >= NOW() OR is_perpetual = 1) AND (publish_at IS NULL OR publish_at <= NOW()) ORDER BY is_perpetual DESC, event_date ASC LIMIT 6");
    $q->execute([$uid]);
    $events = $q->fetchAll();

    $q = getDB()->prepare("SELECT * FROM blog_posts WHERE user_id=? AND published_at <= NOW() ORDER BY published_at DESC LIMIT 3");
    $q->execute([$uid]);
    $posts = $q->fetchAll();

    $q = getDB()->prepare("SELECT id, label, url, cover_path FROM links WHERE user_id=? AND is_active=1 AND link_type='link' ORDER BY sort_order ASC, id ASC LIMIT 9");
    $q->execute([$uid]);
    $links = $q->fetchAll();

    $head = paItaliaBlogHead($artist, $slug, $name, $description, $pageUrl, 'home', $ogImage);

    $lead = $feed[0] ?? null;
    $leadMeta = $lead ? (ADMINLTE_TIMELINE_TYPE_META[$lead['tipo']] ?? ['label' => 'Aggiornamento']) : null;
    $leadImg = $lead && !empty($lead['cover']) ? $lead['cover'] : ($artist['avatar_path'] ?? null);
    [$socials, $actionLinks] = splitSocialAndActionLinks($links);
    $argomenti = array_slice($actionLinks, 0, 3);
    $qc = getDB()->prepare('SELECT id, name FROM blog_categories WHERE user_id=? ORDER BY name ASC LIMIT 12');
    $qc->execute([$uid]);
    $homeCats = $qc->fetchAll();
    $homeTags = array_slice(array_keys(getBlogTagCounts($uid)), 0, 12);
    $utili = array_slice($actionLinks, 3);

    ob_start(); ?>
  <section id="head-section" class="pb-5">
    <div class="container">
      <div class="row align-items-center">
        <div class="col-lg-6 order-2 order-lg-1 py-4">
          <?php if ($lead): ?>
            <div class="category-top">
              <span class="title-xsmall-semi-bold fw-semibold"><?= e($leadMeta['label']) ?></span>
              <span class="data fw-normal"><?= e(formatItalianDate($lead['data'], $artist)) ?></span>
            </div>
            <a href="<?= e($lead['url']) ?>" class="text-decoration-none"><h1 class="h2 mt-2"><?= e(paItaliaExcerpt((string) $lead['titolo'], 140)) ?></h1></a>
            <?php if ($bio !== ''): ?><p class="mt-3 mb-4"><?= e(paItaliaExcerpt($bio, 220)) ?></p><?php endif; ?>
            <a class="read-more" href="<?= e('/' . $slug . '/timeline') ?>"><span class="text">Tutte le novità</span></a>
          <?php else: ?>
            <h1 class="h2"><?= e($name) ?></h1>
            <?php if ($bio !== ''): ?><p class="mt-3 mb-4"><?= nl2br(e($bio)) ?></p><?php endif; ?>
          <?php endif; ?>
        </div>
        <div class="col-lg-6 order-1 order-lg-2 px-0">
          <?php if ($leadImg): ?>
            <div class="pa-hero-img"><img src="<?= e('/' . ltrim($leadImg, '/')) ?>" alt=""></div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </section>

<?php if ($posts): ?>
  <section class="pb-5">
    <div class="container">
      <div class="row g-4">
        <?php foreach ($posts as $p): ?>
          <div class="col-12 col-md-4">
            <div class="card card-teaser no-after rounded shadow-sm border border-light h-100">
              <div class="card-body pb-5">
                <div class="category-top"><span class="title-xsmall-semi-bold fw-semibold">Blog</span></div>
                <h3 class="card-title"><a href="<?= e(blogPostUrl($slug, $p)) ?>" class="text-decoration-none"><?= e($p['title']) ?></a></h3>
                <p class="card-text"><?= e(paItaliaExcerpt($p['excerpt'] ?: $p['content'], 140)) ?></p>
              </div>
              <a class="read-more" href="<?= e(blogPostUrl($slug, $p)) ?>"><span class="text">Leggi l'articolo</span></a>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>

<?php if ($events): ?>
  <section class="section section-muted py-5">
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

<?php if ($argomenti): ?>
  <section class="py-5">
    <div class="container">
      <h2 class="mb-4">Argomenti in evidenza</h2>
      <div class="row g-4">
        <?php foreach ($argomenti as $lk): ?>
          <div class="col-12 col-md-4">
            <a href="<?= e($lk['url']) ?>" target="_blank" rel="noopener" class="card card-bg no-after rounded shadow-sm border border-light text-decoration-none h-100">
              <div class="card-body">
                <h3 class="card-title h5 mb-0"><?= e($lk['label']) ?></h3>
              </div>
            </a>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>

<?php if ($homeCats || $homeTags): ?>
  <section class="py-4">
    <div class="container">
      <h3 class="h5 text-uppercase text-secondary mb-3">Altri argomenti</h3>
      <ul class="d-flex flex-wrap gap-2 p-0 list-unstyled">
        <?php foreach ($homeCats as $c): ?><li><a class="chip chip-simple" href="<?= e('/' . $slug . '/blog?cat[]=' . (int) $c['id']) ?>"><span class="chip-label"><?= e($c['name']) ?></span></a></li><?php endforeach; ?>
        <?php foreach ($homeTags as $t): ?><li><a class="chip chip-simple" href="<?= e('/' . $slug . '/blog?tag=' . rawurlencode($t)) ?>"><span class="chip-label"><?= e($t) ?></span></a></li><?php endforeach; ?>
      </ul>
    </div>
  </section>
<?php endif; ?>

<?php $updates = array_values(array_filter($feed, fn($it) => $it['tipo'] !== 'blog')); ?>
<?php if ($updates): ?>
  <section class="section section-muted py-5">
    <div class="container">
      <h2 class="mb-4">Aggiornamenti</h2>
      <div class="row g-4">
        <?php foreach ($updates as $it):
          $meta = ADMINLTE_TIMELINE_TYPE_META[$it['tipo']] ?? ['label' => 'Aggiornamento']; ?>
          <?= paItaliaListCard(['url' => $it['url'], 'title' => paItaliaExcerpt((string) $it['titolo'], 140), 'description' => '', 'img' => $it['cover'] ?: null, 'category' => $meta['label'], 'date' => formatItalianDate($it['data'], $artist), 'link' => 'Apri']) ?>
        <?php endforeach; ?>
      </div>
      <div class="mt-4"><a class="btn btn-outline-primary" href="<?= e('/' . $slug . '/timeline') ?>">Tutti gli aggiornamenti</a></div>
    </div>
  </section>
<?php endif; ?>


<?php
    return $head . ob_get_clean() . paItaliaBlogFoot($artist, $slug);
}


// Pagina Contatti con il tema PA Italia: stesso modulo di messaggio della versione standard
// (gestito da contatti.php prima di questa chiamata), in stile Bootstrap Italia.
function renderPaItaliaContatti(array $artist, string $slug, bool $formSent, ?string $formError, ?string $conversionEventId = null): string {
    $pageUrl = siteUrl('/' . $slug . '/contatti');
    $name = $artist['display_name'];
    $html = paItaliaBlogHead($artist, $slug, 'Contatti di ' . $name, 'Scrivi a ' . $name . ' su ' . siteName() . '.', $pageUrl, 'contatti');
    ob_start(); ?>
  <div class="container p-3 p-md-4">
    <?= paItaliaBreadcrumb($slug, [], 'Contatti') ?>
    <div class="row justify-content-center">
      <div class="col-12 col-lg-8">
        <h1 class="h2 mb-3">Contatta <?= e($name) ?></h1>
        <p class="text-secondary mb-4">Compila il modulo: il messaggio arriva direttamente a chi gestisce la pagina, che ti risponderà al più presto.</p>

        <?php if ($formSent): ?>
          <div class="alert alert-success" role="status">Messaggio inviato! Grazie, verrai ricontattato al più presto.</div>
          <?= embedClientSideConversionEvent('Contact', $conversionEventId, $artist) ?>
        <?php else: ?>
          <?php if ($formError): ?><div class="alert alert-danger" role="alert"><?= e($formError) ?></div><?php endif; ?>
          <form method="post" class="card shadow-sm border-0 p-3 p-md-4">
            <?= csrfField() ?>
            <div class="form-group mb-3">
              <label for="sender_name" class="form-label fw-semibold">Nome</label>
              <input type="text" class="form-control" id="sender_name" name="sender_name" required autocomplete="name">
            </div>
            <div class="form-group mb-3">
              <label for="sender_email" class="form-label fw-semibold">Email</label>
              <input type="email" class="form-control" id="sender_email" name="sender_email" required autocomplete="email">
            </div>
            <div class="form-group mb-4">
              <label for="message" class="form-label fw-semibold">Messaggio</label>
              <textarea class="form-control" id="message" name="message" rows="5" required></textarea>
            </div>
            <?= renderTurnstileWidget() ?>
            <div class="d-flex flex-wrap gap-3 align-items-center">
              <button type="submit" class="btn btn-primary">Invia messaggio</button>
              <small class="text-secondary">Il tuo indirizzo email è usato solo per rispondere.</small>
            </div>
          </form>
        <?php endif; ?>

        <div class="row mt-5 g-3">
          <div class="col-12 col-md-6">
            <a class="card-wrapper d-block text-decoration-none" href="<?= e('/' . $slug . '/eventi') ?>"><div class="card shadow-sm p-3 h-100"><span class="fw-semibold">Eventi in programma</span><small class="text-secondary">Vedi date e luoghi</small></div></a>
          </div>
          <div class="col-12 col-md-6">
            <a class="card-wrapper d-block text-decoration-none" href="<?= e('/' . $slug . '/blog') ?>"><div class="card shadow-sm p-3 h-100"><span class="fw-semibold">Blog</span><small class="text-secondary">Leggi gli ultimi articoli</small></div></a>
          </div>
        </div>
      </div>
    </div>
  </div>
<?php
    return $html . ob_get_clean() . paItaliaBlogFoot($artist, $slug);
}
