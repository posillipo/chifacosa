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
    $q = getDB()->prepare("SELECT id, label, url, cover_path, is_website_icon FROM links WHERE user_id=? AND is_active=1 AND link_type IN ('link','map') ORDER BY sort_order ASC, id ASC");
    $q->execute([$uid]);
    [$socials] = splitSocialAndActionLinks($q->fetchAll());
    return $cache[$uid] = $socials;
}

// Link del profilo che non sono social (cache per richiesta).
function paItaliaActionLinks(array $artist): array {
    static $cache = [];
    $uid = (int) $artist['id'];
    if (isset($cache[$uid])) {
        return $cache[$uid];
    }
    $q = getDB()->prepare("SELECT id, label, url, cover_path, is_website_icon FROM links WHERE user_id=? AND is_active=1 AND link_type IN ('link','map') ORDER BY sort_order ASC, id ASC");
    $q->execute([$uid]);
    [, $actions] = splitSocialAndActionLinks($q->fetchAll());
    return $cache[$uid] = $actions;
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
    // Voci del menu: Home, poi le sezioni attive del profilo nell'ordine richiesto. Le sezioni (e il Menu
    // di Navigazione) sono le stesse degli altri temi: se un modulo non ha contenuti o è nascosto, non compare.
    // La lista sezioni legge anche gli ID Spotify/YouTube del profilo: senza questi campi Spotify, Podcast e YouTube non comparivano mai.
    $pq = getDB()->prepare('SELECT spotify_artist_id, spotify_show_id, youtube_channel_id FROM profiles WHERE user_id = ?');
    $pq->execute([(int) $artist['id']]);
    $profileIds = $pq->fetch() ?: [];
    $sections = [];
    foreach (getPopulatedProfileSectionLinks($profileIds + ['id' => (int) $artist['id'], 'slug' => $slug, 'account_type' => $artist['account_type'] ?? 'band']) as $sec) {
        $sections[$sec['ref']] = $sec;
    }
    $labels = ['timeline' => 'Timeline', 'blog' => 'Blog', 'video' => 'Video', 'foto' => 'Album', 'cheamo' => 'Che Amo', 'eventi' => 'Eventi', 'youtube' => 'YouTube', 'spotify' => 'Spotify', 'podcast' => 'Podcast', 'servizi' => 'Servizi'];
    $items = ['home' => ['label' => 'Home', 'url' => '/' . $slug]];
    $order = ['timeline', 'blog', 'video', 'foto', 'cheamo', 'eventi', 'servizi', 'youtube', 'spotify', 'podcast'];
    foreach ($order as $ref) {
        if ($ref === 'blog') {
            $items['blog'] = ['label' => 'Blog', 'url' => '/' . $slug . '/blog'];
        } elseif (isset($sections[$ref])) {
            $items[$ref] = ['label' => $labels[$ref], 'url' => $sections[$ref]['url']];
        }
    }
    $items['contatti'] = ['label' => 'Contatti', 'url' => '/' . $slug . '/contatti'];
    // Gruppo a destra del menu: pagine multimediali esterne (YouTube, Spotify, Podcast).
    $media = [];
    foreach (['spotify', 'podcast', 'youtube'] as $ref) {
        if (isset($items[$ref])) { $media[$ref] = $items[$ref]; unset($items[$ref]); }
    }
    return ['main' => $items, 'media' => $media];
}


// Colore del profilo (Studio > Profilo > Colore tema) applicato al tema AGID: testata, footer, pulsanti e link.
// Senza un colore valido resta la palette ufficiale. Lo stile del pulsante "torna su" è sempre incluso.
function paItaliaAccentCss(array $artist): string {
    // Variante MyBand: stesso tema AGID, colori del logo (nero antracite, rosso, arancio).
    if (($artist['page_theme'] ?? '') === 'pa-italia-myband') {
        return '<style>:root{--pa-accent:#e8141a;--pa-accent-text:#ffffff;--pa-accent-2:#ff9150;}'
            . '.it-header-slim-wrapper{background:#1f1f1f!important;}'
            . '.it-header-center-wrapper,.it-header-navbar-wrapper{background:#333333!important;}'
            . '.it-footer-main,.it-footer{background:#2b2b2b!important;}'
            . '.it-header-navbar-wrapper .nav-link.active{background:rgba(255,145,80,.28);}'
            . '.btn-primary,.btn.btn-primary{background-color:#e8141a!important;border-color:#e8141a!important;color:#fff!important;}'
            . '.btn-outline-primary{color:#e8141a!important;border-color:#e8141a!important;}'
            . '.read-more,.category,.text-success,.pa-slide .text-uppercase{color:#c8100f!important;}'
            . '.chip,.chip-simple{border-color:#e8141a!important;color:#c8100f!important;}'
            . '.pa-cat-hero,.pa-evidence{background:#333333!important;}'
            . '.pa-arrow{color:#e8141a!important;}'
            . '.pa-dot:hover,.pa-dot:focus-visible{background:#ff9150!important;}'
            . '.card-bg-blue{background:#333333!important;}.card-bg-warning{background:#e8141a!important;}.card-bg-dark{background:#1f1f1f!important;}'
            . '.it-header-navbar-wrapper .navbar,.it-header-navbar-wrapper .navbar-collapsable{background:transparent!important;}'
            . '.floating-btn{position:fixed;right:20px;bottom:20px;width:48px;height:48px;border-radius:50%;border:0;background:#e8141a;color:#fff;display:none;align-items:center;justify-content:center;box-shadow:0 4px 14px rgba(0,0,0,.25);cursor:pointer;z-index:1000;text-decoration:none;}'
            . '</style>';
    }
    $c = (string) ($artist['theme_color'] ?? '');
    $accent = '';
    if (preg_match('/^#[0-9a-f]{6}$/i', $c)) {
        $txt = getContrastTextColor($c);
        $accent = ':root{--pa-accent:' . $c . ';--pa-accent-text:' . $txt . ';}'
            . '.it-header-center-wrapper,.it-header-navbar-wrapper,.it-footer-main,.it-footer{background:var(--pa-accent)!important;}'
            . '.btn-primary,.btn.btn-primary{background-color:var(--pa-accent)!important;border-color:var(--pa-accent)!important;color:var(--pa-accent-text)!important;}'
            . '.btn-outline-primary{color:var(--pa-accent)!important;border-color:var(--pa-accent)!important;}'
            . '.read-more,.category,.text-success{color:var(--pa-accent)!important;}';
    }
    return '<style>' . $accent
        . '.it-header-slim-wrapper{background:#00402b!important;}'
        . '.floating-btn{position:fixed;right:20px;bottom:20px;width:48px;height:48px;border-radius:50%;border:0;background:var(--pa-accent,#0066cc);color:var(--pa-accent-text,#fff);display:none;align-items:center;justify-content:center;box-shadow:0 4px 14px rgba(0,0,0,.25);cursor:pointer;z-index:1000;text-decoration:none;}'
        . '</style>';
}

// Testata ufficiale: it-header-wrapper > centro (marchio) + barra di navigazione.
function paItaliaBlogHead(array $artist, string $slug, string $title, string $description, string $canonical, string $activeKey, string $ogImage = '', bool $plainTitle = false): string {
    $name = $artist['display_name'];
    $bioRaw = array_key_exists('bio', $artist) ? (string) $artist['bio'] : '';
    if (!array_key_exists('bio', $artist)) { $st = getDB()->prepare('SELECT bio FROM profiles WHERE user_id = ?'); $st->execute([(int) $artist['id']]); $bioRaw = (string) ($st->fetchColumn() ?: ''); }
    $headerBio = trim(preg_replace('/\s+/', ' ', strip_tags($bioRaw))) ?: siteName();
    ob_start(); ?>
<!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta http-equiv="X-UA-Compatible" content="IE=edge">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?><?= $plainTitle ? '' : ' — ' . e(siteName()) ?></title>
<meta name="description" content="<?= e($description) ?>">
<meta property="og:type" content="website">
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:description" content="<?= e($description) ?>">
<meta property="og:url" content="<?= e(canonicalUrl($canonical)) ?>">
<meta property="og:site_name" content="<?= e(siteName()) ?>">
<?php if ($ogImage !== ''): ?><meta property="og:image" content="<?= e($ogImage) ?>"><?php endif; ?>
<link rel="canonical" href="<?= e(canonicalUrl($canonical)) ?>">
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
  .pa-cover-head { width: 100%; height: auto; aspect-ratio: 4 / 3; object-fit: cover; display: block; }
  @media (min-width: 992px) { .pa-cover-head { max-height: 420px; } }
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
  /* Icone social in testata senza sottolineatura (il link e l'icona non devono avere linee). */
  .it-socials a, .it-socials a *, .it-socials a:hover, .it-socials a:focus, .it-socials a:focus-visible { text-decoration: none !important; border-bottom: 0 !important; }
  @media (min-width: 992px) { .it-socials { display: flex; } }
  .navbar-collapsable .it-socials { display: flex; color: #17324d; margin-top: 1.5rem; }
  @media (min-width: 992px) { .navbar-collapsable .it-socials { display: none; } }
  .navbar-collapsable .it-socials a { color: #0066cc; }
  /* Immagini delle card a tutta larghezza e alte, ritagliate al centro (niente miniature) */
  .card-image-wrapper, .card-image, .img-responsive, .img-wrapper { width: 100% !important; max-width: none !important; }
  .card-image img, .card-image-wrapper img, .img-responsive img, .img-wrapper img, .stc-thumb img { width: 100% !important; height: 240px !important; max-width: none !important; object-fit: cover; display: block; }
  /* Angoli delle card: il contenuto (immagine compresa) viene ritagliato sul bordo arrotondato */
  .card, .card-wrapper .card { overflow: hidden; }
  /* Testata come il template AGID: logo 82px (come l'SVG ufficiale), testo a fianco con spazio, social a destra */
  .it-header-center-content-wrapper { padding: 1.5rem 0; gap: 2rem; }
  .it-brand-wrapper a { display: flex; align-items: center; gap: 1rem; color: #fff; text-decoration: none; }
  .it-brand-wrapper .it-brand-title { font-size: 1.5rem; font-weight: 700; line-height: 1.15; }
  .it-brand-wrapper .it-brand-tagline { font-size: .9rem; opacity: .9; line-height: 1.3; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
  @media (max-width: 991.98px) { .it-brand-wrapper .it-brand-tagline { -webkit-line-clamp: 1; font-size: .8rem; } }
  .it-right-zone { gap: 1.75rem; }
  .pa-logo { width: 82px; height: 82px; border-radius: 50%; object-fit: cover; flex-shrink: 0; border: 2px solid rgba(255,255,255,.35); }
  /* Menu bloccato in alto (come il tema ufficiale): quando si scende la testata diventa fissa e compatta. */
  .bs-is-fixed { position: fixed !important; z-index: 1030 !important; }
  .bs-is-sticky { position: sticky !important; z-index: 1020 !important; }
  .it-header-wrapper.it-header-sticky.is-sticky { width: 100%; }
  .it-header-wrapper.it-header-sticky.is-sticky .it-nav-wrapper { top: 0; width: 100%; z-index: 10; }
  .it-header-wrapper.it-header-sticky.is-sticky .it-header-slim-wrapper { display: none; }
  .it-header-wrapper.it-header-sticky.is-sticky .it-header-navbar-wrapper { width: 100%; top: 0; }
  /* Telefono: la barra del menu resta sotto il blocco logo, non sopra (la posizione assoluta del tema la copriva). */
  @media (max-width: 991.98px) {
    /* Telefono: il pulsante menu resta sulla riga del logo, come nella pagina non bloccata (non sotto). */
    .it-header-wrapper.it-header-sticky.is-sticky .it-header-navbar-wrapper { position: absolute; top: 50%; margin-top: -22px; width: auto; background: transparent !important; }
  }
  @media (min-width: 992px) {
    .it-header-wrapper.it-header-sticky.is-sticky .it-header-center-wrapper { display: none; }
    .it-header-wrapper.it-header-sticky.is-sticky .it-header-navbar-wrapper .menu-wrapper { display: flex; flex-direction: row; justify-content: flex-start; align-items: center; }
    .it-header-navbar-wrapper .menu-wrapper nav[aria-label="Principale"] > ul.navbar-nav:not(.pa-nav-media) { flex-wrap: nowrap; }
    .it-header-navbar-wrapper .navbar-nav .nav-link { padding: .5rem .45rem; font-size: .9rem; }
  }
  /* Mobile: i social stanno nella barra in alto al posto del nome (non nel menu hamburger). Desktop invariato. */
  .pa-slim-mobile-socials { display: none; }
  @media (max-width: 991.98px) {
    .it-header-slim-wrapper .navbar-brand { display: none !important; }
    .pa-slim-mobile-socials { display: block; }
    .pa-slim-mobile-socials .it-socials { display: flex; color: #fff; margin: 0; }
    .pa-slim-mobile-socials .it-socials ul { gap: .25rem; }
    .pa-slim-mobile-socials .it-socials a { width: 30px; height: 30px; color: #fff; }
    .navbar-collapsable .it-socials { display: none !important; }
  }
  /* Mobile: frecce nascoste (si scorre con il dito e con i punti); schede eventi più leggibili. */
  @media (max-width: 991.98px) {
    .pa-carousel .pa-arrow { display: none !important; }
    .pa-slide-event { flex: 0 0 86%; min-height: 170px; padding: 1.25rem 1.25rem 1.1rem; border-top: 4px solid var(--pa-accent, #00402b); justify-content: space-between; }
    .pa-slide-event .pa-ev-date { display: inline-block; align-self: flex-start; background: var(--pa-accent, #00402b); color: #fff !important; border-radius: 999px; padding: .3rem .8rem; margin-bottom: .9rem; letter-spacing: .03em; }
    .pa-slide-event h3 { font-size: 1.2rem; line-height: 1.3; }
    .pa-slide-event h3 a { color: #1a1a1a; }
    .pa-slide-event .pa-ev-place { font-weight: 600; color: #4a5568; margin-top: 1rem; }
  }
  /* Desktop: la testata non lascia spazio vuoto sotto la notizia prima degli Eventi. */
  @media (min-width: 992px) {
    #head-section { padding-top: 2rem !important; padding-bottom: 2rem !important; }
    #head-section > .container > .row { align-items: center; }
    #head-section .col-lg-6.order-lg-1 { align-self: center; }
    #head-section .card { margin-bottom: 0 !important; padding-bottom: 0 !important; display: block; height: auto; }
    #head-section .col-lg-6.order-lg-1 > .card { margin-bottom: -3rem !important; }
    #head-section .card-body { padding-bottom: 1.25rem !important; }
    #head-section .pa-cover-head { max-height: 340px; }
    #calendario { padding-top: 2.5rem !important; }
  }
  @media (max-width: 991.98px) {
    #head-section { padding-top: 0 !important; }
    #head-section .pa-cover-head { margin-top: 0; }
    main section.py-5, main section.pb-5, main section.pt-4 { padding-top: 1.75rem !important; padding-bottom: 1.75rem !important; }
    .evidence-section .card-body { padding-bottom: 1rem !important; }
    #head-section .card { margin-bottom: 0 !important; }
    #head-section .card-body { padding-bottom: 1rem !important; }
    .evidence-section .read-more { padding-top: .5rem !important; }
  }
  .it-header-wrapper a:focus-visible, .it-header-wrapper button:focus-visible, .pa-search-mobile:focus-visible { outline: 3px solid #fff !important; outline-offset: 3px; box-shadow: none !important; }
  .it-brand-wrapper .it-brand-text { min-width: 0; flex: 1 1 auto; }
  .it-brand-wrapper .it-brand-title { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .it-header-slim-wrapper-content { display: flex; align-items: center; justify-content: space-between; gap: 1rem; min-height: 40px; }
  .pa-slim-auth { display: flex; align-items: center; gap: .5rem; margin-left: auto; }
  .pa-slim-link { color: #fff; font-size: .875rem; text-decoration: none; padding: .25rem .5rem; white-space: nowrap; }
  .pa-slim-link:hover { text-decoration: underline; }
  .pa-slim-btn { border: 1px solid rgba(255,255,255,.6); border-radius: 999px; padding: .25rem .9rem; }
  .pa-slim-btn:hover { background: rgba(255,255,255,.12); text-decoration: none; }
  /* Contrasto: testo bianco sui riquadri colorati e sulle voci attive della testata */
  .card[class*="card-bg-"], .card[class*="card-bg-"] *, .card[class*="card-bg-"] a { color: #fff !important; }
  /* Voce attiva: testo bianco solo sulla barra desktop; nel menu mobile (fondo bianco) resta leggibile in colore accento. */
  @media (min-width: 992px) {
    .it-header-navbar-wrapper .nav-link.active, .it-header-navbar-wrapper .nav-link.active span { color: #fff !important; }
  }
  @media (max-width: 991.98px) {
    .it-header-navbar-wrapper .navbar-collapsable .nav-link, .it-header-navbar-wrapper .navbar-collapsable .nav-link span { color: var(--pa-accent, #00402b) !important; }
    .it-header-navbar-wrapper .navbar-collapsable .nav-link.active { border-left: 3px solid var(--pa-accent, #00402b); }
  }
  .it-header-navbar-wrapper .navbar-nav { flex-wrap: wrap; justify-content: flex-start; }
  .it-header-navbar-wrapper .navbar-nav.pa-nav-media { margin-left: auto; flex-wrap: nowrap; flex-shrink: 0; }
  .it-header-navbar-wrapper .navbar-nav.pa-nav-media .nav-link, .it-header-navbar-wrapper .navbar-nav.pa-nav-media .nav-link span { font-weight: 700 !important; }
  @media (max-width: 991.98px) { .it-header-navbar-wrapper .menu-wrapper nav[aria-label="Principale"] { display: block; } }
  @media (min-width: 992px) { .it-header-navbar-wrapper .menu-wrapper nav[aria-label="Principale"] { display: flex; flex-wrap: nowrap; align-items: center; justify-content: space-between; width: 100%; } }
  .it-header-navbar-wrapper .navbar-nav .nav-link { padding: .5rem .55rem; font-size: .95rem; white-space: nowrap; }
  .it-header-navbar-wrapper .nav-link { white-space: nowrap; }
  .it-footer-main, .it-footer-main a { color: #fff; }
  .pa-cat-hero { background: var(--pa-accent, #007a52); padding: 2.5rem 0 5rem; }
  .pa-cat-card { background: #fff; border-radius: 8px; box-shadow: 0 4px 18px rgba(0,0,0,.12); padding: 2rem; margin-bottom: -4.5rem; position: relative; z-index: 1; }
  .pa-cat-card .breadcrumb { font-size: .875rem; }
  .pa-cover-side { width: 100%; height: auto; max-width: 100%; display: block; }
  .pa-evidence { background: var(--pa-accent, #00402b); color: #fff; }
  .pa-evidence h2 { color: #fff; }
  .pa-carousel { position: relative; }
  .pa-track { scrollbar-width: none; -ms-overflow-style: none; }
  .pa-track::-webkit-scrollbar { display: none; }
  .pa-track { cursor: grab; }
  .pa-track.is-dragging { cursor: grabbing; user-select: none; }
  .pa-arrow { position: absolute; top: 50%; transform: translateY(-50%); z-index: 2; width: 44px; height: 44px; border-radius: 50%; border: 0; background: #fff; color: #00402b; font-size: 28px; line-height: 1; box-shadow: 0 2px 10px rgba(0,0,0,.25); cursor: pointer; }
  .pa-arrow:hover, .pa-arrow:focus-visible { background: #e6f2ec; }
  .pa-prev { left: -8px; }
  .pa-next { right: -8px; }
  @media (max-width: 575.98px) { .pa-prev { left: 0; } .pa-next { right: 0; } }
  .pa-track { display: flex; gap: 1.25rem; overflow-x: auto; scroll-snap-type: x mandatory; scroll-behavior: smooth; padding-bottom: .5rem; }
  .pa-slide { flex: 0 0 min(360px, 85%); scroll-snap-align: start; background: #fff; color: #1a1a1a; border-radius: 12px; padding: 1.5rem; box-shadow: 0 6px 18px rgba(0,0,0,.2); display: flex; flex-direction: column; }
  .pa-slide .text-uppercase { color: var(--pa-accent, #00402b); }
  .pa-slide .read-more { margin-top: auto; }
  .pa-dots { display: flex; justify-content: center; gap: .5rem; }
  .pa-dot { width: 10px; height: 10px; border-radius: 50%; background: rgba(255,255,255,.45); display: inline-block; }
  .pa-dot:hover, .pa-dot:focus-visible { background: #fff; }
  .pa-dot-dark { background: rgba(0,0,0,.3); }
  .pa-carousel-blog .pa-controls { display: flex; align-items: center; justify-content: center; gap: 1.25rem; margin-top: 1.25rem; }
  .pa-carousel-blog .pa-arrow { position: static; transform: none; background: #fff; color: #00402b; border: 1px solid rgba(0,0,0,.15); box-shadow: none; }
  .pa-carousel-blog .pa-dots { margin: 0; }
  .pa-slide-blog { flex: 0 0 min(720px, 92%); padding: 0; overflow: hidden; }
  .pa-split { display: flex; height: 100%; min-height: 280px; }
  .pa-split-img { flex: 0 0 42%; display: block; }
  .pa-split-img img { width: 100%; height: 100%; object-fit: cover; display: block; }
  .pa-split-body { flex: 1; padding: 1.5rem; display: flex; flex-direction: column; }
  @media (max-width: 575.98px) { .pa-split-img { flex-basis: 38%; } .pa-split-body { padding: 1rem; } }
  .pa-dot-dark:hover, .pa-dot-dark:focus-visible { background: #00402b; }
  .pa-search-mobile { display: inline-flex; align-items: center; color: #fff; margin-left: auto; padding: .25rem; }
  .pa-search-mobile .icon { width: 24px; height: 24px; fill: #fff; }
  @media (min-width: 992px) { .pa-search-mobile { display: none; } }
  @media (max-width: 991.98px) {
    .it-header-center-content-wrapper { padding: .75rem 0; gap: 1rem; }
    .it-header-center-content-wrapper .it-brand-wrapper a { gap: .75rem; }
    .pa-logo { width: 48px; height: 48px; border-width: 1px; }
    .it-brand-wrapper .it-brand-title { font-size: 1.05rem; }
    .it-header-center-content-wrapper { flex-wrap: nowrap; }
    .custom-navbar-toggler { background: transparent !important; border: 0 !important; box-shadow: none !important; color: #fff !important; padding: .25rem; }
    .custom-navbar-toggler .icon { fill: #fff; width: 28px; height: 28px; }
  }
  .it-footer-main .pa-logo { width: 82px; height: 82px; }
</style>
<?= paItaliaAccentCss($artist) ?>
</head>
<body>
<div class="skiplink">
  <a class="visually-hidden-focusable" href="#main-container">Vai ai contenuti</a>
</div>
<?= embedTrackingBodyStart($artist) ?>
<header class="it-header-wrapper it-header-sticky" data-bs-target="#header-nav-wrapper" data-bs-toggle="sticky" data-bs-position-type="fixed" data-bs-sticky-class-name="is-sticky">
  <div class="it-header-slim-wrapper">
    <div class="container">
      <div class="row">
        <div class="col-12">
          <div class="it-header-slim-wrapper-content">
            <a class="d-lg-block navbar-brand" href="/" title="Vai alla homepage di Chi Fa Cosa"><?= e(siteName()) ?></a>
            <div class="pa-slim-mobile-socials"><?= paItaliaSocialList(paItaliaSocials($artist), false) ?></div>
            <div class="pa-slim-auth">
              <?php if (!empty($_SESSION['user_id'])): ?>
                <a href="/dashboard.php" class="pa-slim-link">Area personale</a>
                <a href="/logout.php" class="pa-slim-link pa-slim-btn">Esci</a>
              <?php else: ?>
                <a href="/login.php" class="pa-slim-link pa-slim-btn"><i class="fa-solid fa-user" aria-hidden="true"></i> Accedi</a>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
  <div class="it-nav-wrapper">
    <div class="it-header-center-wrapper">
      <div class="container">
        <div class="row">
          <div class="col-12">
            <div class="it-header-center-content-wrapper">
              <div class="it-brand-wrapper">
                <a href="<?= e('/' . $slug) ?>" title="Vai alla pagina di <?= e($name) ?>">
                  <?php if (!empty($artist['avatar_path'])): ?><img class="pa-logo" src="<?= e('/' . ltrim($artist['avatar_path'], '/')) ?>" alt="Logo di <?= e($name) ?>"><?php endif; ?>
                  <div class="it-brand-text">
                    <div class="it-brand-title"><?= e($name) ?></div>
                    <div class="it-brand-tagline"><?= e($headerBio) ?></div>
                  </div>
                </a>
              </div>
              <a class="pa-search-mobile" href="<?= e('/' . $slug . '/blog#cerca') ?>" aria-label="Cerca nel blog"><svg class="icon" aria-hidden="true"><use xlink:href="/assets/themes/comuni/svg/sprites.svg#it-search"></use></svg></a>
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
                <svg class="icon"><use href="/assets/themes/comuni/svg/sprites.svg#it-burger"></use></svg>
              </button>
              <div class="navbar-collapsable" id="pa-nav">
                <div class="overlay" style="display: none;"></div>
                <div class="close-div">
                  <button class="btn close-menu" type="button" data-bs-target="#pa-nav" data-bs-toggle="navbarcollapsible">
                    <span class="visually-hidden">Nascondi la navigazione</span>
                    <svg class="icon"><use href="/assets/themes/comuni/svg/sprites.svg#it-close-big"></use></svg>
                  </button>
                </div>
                <div class="menu-wrapper">
                  <a href="<?= e('/' . $slug) ?>" class="logo-hamburger">
                    <div class="it-brand-text"><div class="it-brand-title"><?= e($name) ?></div></div>
                  </a>
                  <?= paItaliaSocialList(paItaliaSocials($artist)) ?>
                  <nav aria-label="Principale">
                    <?php $paNav = paItaliaNavItems($artist, $slug); ?>
                    <ul class="navbar-nav" data-element="main-navigation">
                      <?php foreach ($paNav['main'] as $key => $item): ?>
                        <li class="nav-item">
                          <a class="nav-link<?= $key === $activeKey ? ' active' : '' ?>" href="<?= e($item['url']) ?>"<?= $key === $activeKey ? ' aria-current="page"' : '' ?>>
                            <span><?= e($item['label']) ?></span>
                          </a>
                        </li>
                      <?php endforeach; ?>
                    </ul>
                    <?php if ($paNav['media']): ?>
                    <ul class="navbar-nav pa-nav-media" data-element="media-navigation">
                      <?php foreach ($paNav['media'] as $key => $item): ?>
                        <li class="nav-item">
                          <a class="nav-link<?= $key === $activeKey ? ' active' : '' ?>" href="<?= e($item['url']) ?>"<?= $key === $activeKey ? ' aria-current="page"' : '' ?>>
                            <span><?= e($item['label']) ?></span>
                          </a>
                        </li>
                      <?php endforeach; ?>
                    </ul>
                    <?php endif; ?>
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
    $tags = array_slice(array_keys(getBlogTagCounts($uid, true)), 0, 12);
    $q = getDB()->prepare('SELECT title, slug, published_at FROM blog_posts WHERE user_id=? AND published_at <= NOW() ORDER BY published_at DESC LIMIT 5');
    $q->execute([$uid]);
    $posts = $q->fetchAll();
    $timeline = array_slice(array_values(array_filter(getTimelineFeedForUsers([$uid], 10, 0), fn($it) => $it['tipo'] !== 'blog')), 0, 5);
    $q = getDB()->prepare("SELECT label, url FROM links WHERE user_id=? AND is_active=1 AND link_type IN ('link','map') ORDER BY sort_order ASC, id ASC LIMIT 10");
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
<?= renderFloatingButtons() ?>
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
              <img src="<?= e(preg_match('#^https?://#', $c['img']) ? $c['img'] : '/' . ltrim($c['img'], '/')) ?>" alt="" loading="lazy">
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
    $qVal = e((string) ($filter['q'] ?? ''));
    $searchForm = '<form id="cerca" method="get" action="' . e('/' . $slug . '/blog') . '" role="search" class="mb-4">'
        . '<label for="pa-q" class="form-label fw-semibold">Cerca nel blog</label>'
        . '<div class="d-flex gap-2"><input id="pa-q" name="q" type="search" class="form-control" value="' . $qVal . '" placeholder="Titolo, testo o parola chiave">'
        . '<button type="submit" class="btn btn-primary">Cerca</button></div></form>';
    // Un solo argomento selezionato: fascia verde con nome e percorso, come la pagina argomento di riferimento.
    $catHero = '';
    $cats = array_map('intval', (array) ($filter['cats'] ?? []));
    if (count($cats) === 1 && ($filter['q'] ?? '') === '' && ($filter['tag'] ?? '') === '') {
        $cs = getDB()->prepare('SELECT name FROM blog_categories WHERE id = ?');
        $cs->execute([$cats[0]]);
        $catName = (string) ($cs->fetchColumn() ?: '');
        if ($catName !== '') {
            $catHero = '<section class="pa-cat-hero"><div class="container"><div class="pa-cat-card">'
                . '<nav aria-label="Percorso"><ol class="breadcrumb mb-2">'
                . '<li class="breadcrumb-item"><a href="' . e('/' . $slug) . '">Home</a></li>'
                . '<li class="breadcrumb-item"><a href="' . e('/' . $slug . '/blog') . '">Argomenti</a></li>'
                . '<li class="breadcrumb-item active" aria-current="page">' . e($catName) . '</li></ol></nav>'
                . '<h1 class="h2 mb-2">' . e($catName) . '</h1>'
                . '<p class="text-secondary mb-0">Servizi comunali, articoli e aggiornamenti relativi a ' . e($catName) . ' di ' . e($artist['display_name']) . '.</p>'
                . '</div></div></section>';
            $filtered = false;
        }
    }
    $alert = $filtered
        ? '<div class="alert alert-info" role="status">Stai vedendo gli articoli filtrati: <a href="' . e('/' . $slug . '/blog') . '">mostra tutti</a></div>'
        : '';
    $blogHead = '<div class="container p-3 p-md-4">' . paItaliaBreadcrumb($slug, [], 'Blog') . '<h1 class="h2 mb-2">Blog</h1><p class="mb-4"><a href="' . e('/' . $slug . '/argomenti') . '">Tutti gli argomenti</a></p>' . $searchForm . $alert . '</div>';
    $intro = $catHero !== '' ? $catHero : $blogHead;
    $more = count($cards) >= 12 ? paItaliaBlogMoreBlock($slug, $filter) : '';
    return paItaliaBlogHead($artist, $slug, $title, $description, $pageUrl, 'blog')
        . $intro
        . ($catHero !== ''
            ? '<section class="bg-grey-card py-5"><div class="container">' . $searchForm . '<h2 class="h3 border-bottom pb-2 mb-4">Novità</h2><div class="row g-4" id="pa-list">' . implode('', array_map('paItaliaListCard', $cards)) . '</div>' . ($cards ? '' : '<p class="text-secondary">Nessun articolo in questo argomento.</p>') . '</div></section>'
            : '<section class="pb-5"><div class="container"><div class="row g-4" id="pa-list">' . implode('', array_map('paItaliaListCard', $cards)) . '</div>' . ($cards ? '' : '<p class="text-secondary">' . e($filtered ? 'Nessun articolo con questo filtro.' : 'Nessun articolo pubblicato per ora.') . '</p>') . '</div></section>')
        . $more
        . paItaliaBlogFoot($artist, $slug);
}

// Singolo articolo.
function renderPaItaliaBlogPost(array $post, array $artist, string $slug): string {
    $permalink = siteUrl(blogPostUrl($slug, $post));
    $ogImage = $post['cover_path'] ? siteUrl('/' . ltrim($post['cover_path'], '/')) : '';
    $description = $post['excerpt'] ?: paItaliaExcerpt($post['content'], 160);
    $authorUrl = '/' . $slug;
    $authorName = $artist['display_name'];
    $updated = $post['updated_at'] ?? $post['published_at'];
    ob_start(); ?>
  <div class="container p-3 p-md-4">
    <?= paItaliaBreadcrumb($slug, ['Blog' => '/' . $slug . '/blog'], $post['title']) ?>
    <p class="small text-muted mb-1 mt-3"><?= e(formatItalianDate($post['published_at'], $artist)) ?></p>
    <h1 class="h2 mb-4"><?= e($post['title']) ?></h1>
    <div class="row g-4">
      <aside class="col-lg-4">
        <div class="pa-article-aside sticky-top">
          <?php if (!empty($post['cover_path'])): ?>
            <img class="pa-cover-side rounded mb-4" src="<?= e('/' . ltrim($post['cover_path'], '/')) ?>" alt="<?= e($post['title']) ?>">
          <?php endif; ?>
          <nav aria-label="Indice della pagina" class="border rounded p-3">
            <p class="fw-semibold text-uppercase small mb-2">Indice della pagina</p>
            <ul class="link-list mb-0">
              <li><a class="nav-link ps-0" href="#descrizione">Descrizione</a></li>
              <li><a class="nav-link ps-0" href="#a-cura-di">A cura di</a></li>
            </ul>
          </nav>
        </div>
      </aside>
      <section class="col-lg-8">
        <article class="mb-5">
          <h2 class="h4 mb-3" id="descrizione">Descrizione</h2>
          <div class="fs-6 lh-lg"><?= nl2br(e($post['content'])) ?></div>
        </article>
        <article class="mb-5">
          <h2 class="h4 mb-3" id="a-cura-di">A cura di</h2>
          <h3 class="h6 text-secondary mb-2">Questa pagina è gestita da</h3>
          <div class="card border rounded shadow-sm p-4 flex-row align-items-center gap-3">
            <?php if (!empty($artist['avatar_path'])): ?>
              <img src="<?= e('/' . ltrim($artist['avatar_path'], '/')) ?>" alt="" class="rounded-circle" style="width:56px;height:56px;object-fit:cover;">
            <?php endif; ?>
            <div>
              <h4 class="h5 mb-1"><a class="text-decoration-none" href="<?= e($authorUrl) ?>"><?= e($authorName) ?></a></h4>
              <p class="small text-secondary mb-0"><?= e($description) ?></p>
            </div>
          </div>
        </article>
        <article>
          <h2 class="h6">Ultimo aggiornamento: <span class="fw-normal"><?= e(formatItalianDate($updated, $artist)) ?></span></h2>
        </article>
      </section>
    </div>
  </div>
<?php
    return paItaliaBlogHead($artist, $slug, $post['title'], $description, $permalink, 'blog', $ogImage)
        . ob_get_clean()
        . paItaliaBlogFoot($artist, $slug);
}

// Timeline: stessi dati della Timeline classica, presentati come card.
// Il tema PA Italia ha due varianti di colore (verde ufficiale e MyBand): stessa struttura, stessi controlli.
function isPaItalia(?string $theme): bool {
    return in_array($theme, ['pa-italia', 'pa-italia-myband'], true);
}

// Gruppi della Timeline nel tema AGID: come le tre voci "Avvisi / Comunicati / Notizie" del riferimento.
const PA_TIMELINE_GROUPS = [
    'notizie' => ['label' => 'Notizie', 'desc' => 'Pensieri, immagini e video pubblicati sul profilo.'],
    'comunicati' => ['label' => 'Comunicati', 'desc' => 'Eventi e comunicazioni ufficiali.'],
    'avvisi' => ['label' => 'Avvisi', 'desc' => 'Offerte, servizi e avvisi utili.'],
];

function paItaliaTimelineGroup(string $tipo): string {
    return match ($tipo) {
        'evento' => 'comunicati',
        'offerta', 'servizio' => 'avvisi',
        default => 'notizie',
    };
}

function paItaliaTimelineCard(array $it, array $artist): array {
    $meta = ADMINLTE_TIMELINE_TYPE_META[$it['tipo']] ?? ['label' => 'Aggiornamento'];
    return [
        'url' => $it['url'],
        'title' => paItaliaExcerpt((string) $it['titolo'], 140),
        'description' => '',
        'img' => $it['cover'] ?: null,
        'category' => paItaliaTimelineGroup($it['tipo']) === 'notizie' ? 'Notizie' : PA_TIMELINE_GROUPS[paItaliaTimelineGroup($it['tipo'])]['label'],
        'date' => formatItalianDate($it['data'], $artist),
        'link' => 'Leggi',
    ];
}

// Timeline con le stesse funzioni della pagina Novità del riferimento: in evidenza, ricerca per parola
// chiave con contatore, elenco con "Carica altri risultati" e i tre argomenti in fondo.
function renderPaItaliaTimelinePage(array $artist, string $slug): string {
    $pageUrl = siteUrl('/' . $slug . '/timeline');
    $title = 'Timeline di ' . $artist['display_name'];
    $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
    $tipo = (string) ($_GET['tipo'] ?? '');
    $tipo = array_key_exists($tipo, PA_TIMELINE_GROUPS) ? $tipo : '';
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $perPage = 12;

    $all = array_values(array_filter(getTimelineFeedForUsers([(int) $artist['id']], 300, 0), fn($it) => $it['tipo'] !== 'blog'));
    $evidence = array_slice($all, 0, 3);
    $matches = array_values(array_filter($all, function ($it) use ($q, $tipo) {
        if ($tipo !== '' && paItaliaTimelineGroup($it['tipo']) !== $tipo) {
            return false;
        }
        return $q === '' || mb_stripos((string) $it['titolo'], $q) !== false;
    }));
    $total = count($matches);
    $shown = array_slice($matches, 0, $page * $perPage);
    $hasMore = $total > count($shown);

    $url = function (array $extra = []) use ($slug, $q, $tipo): string {
        $params = array_filter(['q' => $q, 'tipo' => $tipo], fn($v) => $v !== '');
        $params = array_merge($params, $extra);
        return '/' . $slug . '/timeline' . ($params ? '?' . http_build_query($params) : '');
    };
    $isFiltered = $q !== '' || $tipo !== '';

    $description = 'Gli ultimi aggiornamenti di ' . $artist['display_name'] . ' su ' . siteName() . '.';
    $html = paItaliaBlogHead($artist, $slug, $title, $description, $pageUrl, 'timeline');
    ob_start(); ?>
  <div class="container p-3 p-md-4">
    <?= paItaliaBreadcrumb($slug, [], 'Timeline') ?>
    <h1 class="h2 mb-2">Timeline</h1>
    <p class="text-secondary mb-5">Tutti gli aggiornamenti di <?= e($artist['display_name']) ?>, dal più recente.</p>

    <?php if (!$isFiltered && $evidence): ?>
      <h2 class="h3 mb-4">In evidenza</h2>
      <div class="row g-4 mb-5"><?php foreach ($evidence as $it) { echo paItaliaListCard(paItaliaTimelineCard($it, $artist)); } ?></div>
    <?php endif; ?>

    <section class="mb-5" aria-labelledby="pa-esplora">
      <h2 class="h3 mb-3" id="pa-esplora">Esplora tutte le novità</h2>
      <form method="get" action="<?= e('/' . $slug . '/timeline') ?>" role="search" class="mb-2">
        <?php if ($tipo !== ''): ?><input type="hidden" name="tipo" value="<?= e($tipo) ?>"><?php endif; ?>
        <label for="pa-q" class="visually-hidden">Cerca per parola chiave</label>
        <div class="d-flex gap-2">
          <input id="pa-q" type="search" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Cerca per parola chiave">
          <button type="submit" class="btn btn-primary">Invia</button>
        </div>
      </form>
      <p class="small text-secondary mb-4"><?= $total ?> <?= $total === 1 ? 'novità trovata' : 'novità trovate' ?> in ordine cronologico<?= $tipo !== '' ? ' · ' . e(PA_TIMELINE_GROUPS[$tipo]['label']) : '' ?></p>

      <?php if ($shown): ?>
        <div class="row g-4"><?php foreach ($shown as $it) { echo paItaliaListCard(paItaliaTimelineCard($it, $artist)); } ?></div>
      <?php else: ?>
        <p class="text-secondary">Nessuna novità trovata<?= $q !== '' ? ' per «' . e($q) . '»' : '' ?>.</p>
      <?php endif; ?>

      <?php if ($hasMore): ?>
        <div class="text-center mt-4"><a class="btn btn-outline-primary" href="<?= e($url(['page' => $page + 1])) ?>">Carica altri risultati</a></div>
      <?php endif; ?>
    </section>

    <section aria-labelledby="pa-categorie">
      <h2 class="h3 mb-4" id="pa-categorie">Esplora per categoria</h2>
      <div class="row g-4">
        <?php foreach (PA_TIMELINE_GROUPS as $key => $g): ?>
          <div class="col-md-4">
            <a href="<?= e($url(['tipo' => $key, 'page' => null])) ?>" class="card h-100 text-decoration-none p-4 <?= $tipo === $key ? 'border-primary' : '' ?>" <?= $tipo === $key ? 'aria-current="true"' : '' ?>>
              <h3 class="h5 text-primary mb-2"><?= e($g['label']) ?></h3>
              <p class="text-secondary small mb-0"><?= e($g['desc']) ?></p>
            </a>
          </div>
        <?php endforeach; ?>
      </div>
    </section>
  </div>
<?php
    return $html . ob_get_clean() . paItaliaBlogFoot($artist, $slug);
}

// Elenco eventi (prossimi).
// Card minimale di un evento: la locandina (intera, senza ritaglio) è il link principale; sotto solo data e titolo.
function paItaliaEventPoster(array $ev, string $slug, array $artist): string {
    $url = '/' . $slug . '/eventi/' . (int) $ev['id'];
    $img = !empty($ev['cover_path']) ? '<img src="' . e(paItaliaSrc((string) $ev['cover_path'])) . '" alt="' . e((string) $ev['title']) . '" loading="lazy" class="w-100 h-auto d-block rounded">' : '<div class="rounded bg-light p-4 text-center small text-secondary">' . e((string) $ev['title']) . '</div>';
    return '<article class="col-12 col-sm-6 col-lg-4"><a href="' . e($url) . '" class="d-block mb-2">' . $img . '</a>'
        . '<p class="small text-secondary mb-1">' . e(formatItalianDate($ev['event_date'], $artist)) . '</p>'
        . '<h3 class="h6 mb-0"><a class="text-decoration-none" href="' . e($url) . '">' . e((string) $ev['title']) . '</a></h3></article>';
}

function renderPaItaliaEventsPage(array $artist, string $slug, array $events, ?string $provinciaFilter = null, string $cittaFilter = '', array $expiredEvents = [], array $mapPoints = [], array $filterOptions = []): string {
    $pageUrl = siteUrl('/' . $slug . '/eventi');
    $title = 'Eventi di ' . $artist['display_name'];
    $description = 'I prossimi eventi di ' . $artist['display_name'] . ' su ' . siteName() . '.';
    $prov = (string) $provinciaFilter;
    $filtered = $prov !== '' || $cittaFilter !== '';
    $label = trim(($cittaFilter !== '' ? $cittaFilter : '') . ($cittaFilter !== '' && $prov !== '' ? ' · ' : '') . ($prov !== '' ? 'provincia di ' . $prov : ''));
    $toCard = function (array $ev) use ($slug, $artist): array {
        $place = trim(($ev['venue'] ?: '') . ($ev['venue'] && $ev['city'] ? ', ' : '') . ($ev['city'] ?: ''));
        $schedule = eventScheduleLabel($ev['recurrence'] ?? 'none', (bool) ($ev['is_perpetual'] ?? false));
        return [
            'url' => '/' . $slug . '/eventi/' . (int) $ev['id'],
            'title' => $ev['title'],
            'description' => trim($place . ($place !== '' && $schedule ? ' · ' : '') . ($schedule ?: '')),
            'img' => $ev['cover_path'] ?: null,
            'category' => $place !== '' ? $place : null,
            'date' => formatItalianDate($ev['event_date'], $artist),
            'link' => 'Dettagli evento',
        ];
    };
    $html = paItaliaBlogHead($artist, $slug, $title, $description, $pageUrl, 'eventi');
    ob_start(); ?>
  <div class="container p-3 p-md-4">
    <?= paItaliaBreadcrumb($slug, [], 'Eventi') ?>
    <h1 class="h2 mb-4">Eventi<?php if ($label !== ''): ?> <span class="fw-normal text-secondary fs-5">— <?= e($label) ?></span><?php endif; ?></h1>
    <div class="row g-4">
      <div class="col-lg-7">
        <?= renderAdminLteEventiFilterCard($slug, $prov, $cittaFilter, $filterOptions) ?>
        <?php if (!$events): ?>
          <p class="text-secondary"><?= $filtered ? 'Nessun evento con questi filtri.' : 'Nessun evento in programma al momento.' ?></p>
        <?php else: ?>
          <div class="row g-4"><?php foreach ($events as $ev) { echo paItaliaEventPoster($ev, $slug, $artist); } ?></div>
        <?php endif; ?>
        <?php if ($filtered && $expiredEvents): ?>
          <hr class="my-4">
          <h2 class="h5 text-secondary mb-3">Eventi scaduti</h2>
          <div class="row g-4" style="opacity:.65;"><?php foreach ($expiredEvents as $ev) { echo paItaliaEventPoster($ev, $slug, $artist); } ?></div>
        <?php endif; ?>
      </div>
      <div class="col-lg-5">
        <?= renderAdminLteEventiMapCard($mapPoints, $slug, count($events)) ?>
      </div>
    </div>
  </div>
<?php
    return $html . ob_get_clean() . paItaliaBlogFoot($artist, $slug);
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
        <?= renderAddToCalendarLinks($event, $slug, $artist, 'btn btn-outline-primary me-2 mb-2') ?>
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

// Home PA Italia: sezioni della homepage ufficiale (italia.github.io/design-comuni-pagine-statiche,
// sito/homepage.html) riempite con i dati del profilo:
// 1) notizia in evidenza (ultimo articolo) + 2) tre teaser dal blog + 3) eventi + 4) argomenti in evidenza
// (categorie del blog) + 5) siti tematici (link del profilo) + 6) aggiornamenti.
// Link utili e contatti sono nel piè di pagina. Le sezioni senza contenuti non compaiono.
function renderPaItaliaHome(array $artist, string $slug): string {
    $uid = (int) $artist['id'];
    $pageUrl = siteUrl('/' . $slug);
    $name = $artist['display_name'];
    $bio = trim((string) ($artist['bio'] ?? ''));
    $description = $bio !== '' ? paItaliaExcerpt($bio, 160) : ($name . ' su ' . siteName());
    $ogImage = !empty($artist['avatar_path']) ? siteUrl('/' . ltrim($artist['avatar_path'], '/')) : '';
    $head = paItaliaBlogHead($artist, $slug, paItaliaHomeTitle($name, $bio), $description, $pageUrl, 'home', $ogImage, true);

    $q = getDB()->prepare("SELECT * FROM blog_posts WHERE user_id=? AND published_at <= NOW() ORDER BY published_at DESC LIMIT 4");
    $q->execute([$uid]);
    $posts = $q->fetchAll();
    $lead = $posts[0] ?? null;
    $teasers = array_slice($posts, 1, 3);

    $q = getDB()->prepare("SELECT * FROM events WHERE user_id=? AND (event_date >= NOW() OR is_perpetual = 1) AND (publish_at IS NULL OR publish_at <= NOW()) ORDER BY is_perpetual DESC, event_date ASC LIMIT 4");
    $q->execute([$uid]);
    $events = $q->fetchAll();

    $q = getDB()->prepare('SELECT c.id, c.name, COUNT(pc.post_id) AS n FROM blog_categories c JOIN blog_post_categories pc ON pc.category_id = c.id JOIN blog_posts b ON b.id = pc.post_id WHERE c.user_id=? AND b.published_at <= NOW() GROUP BY c.id, c.name ORDER BY n DESC, c.name ASC LIMIT 6');
    $q->execute([$uid]);
    $topCats = $q->fetchAll();
    $pinned = getPinnedItemsForUser($uid);
    // Testo del primo elemento di Primo Piano: se è un articolo, la prima frase intera (senza troncature).
    $pinnedSentence = '';
    if (!empty($pinned) && $pinned[0]['tipo'] === 'blog') {
        $pq = getDB()->prepare('SELECT excerpt, content FROM blog_posts WHERE id = ? AND user_id = ?');
        $pq->execute([(int) $pinned[0]['id'], $uid]);
        if ($pr = $pq->fetch()) {
            $src = trim((string) ($pr['excerpt'] ?? '')) !== '' ? (string) $pr['excerpt'] : (string) ($pr['content'] ?? '');
            $plain = paItaliaExcerpt($src, 5000);
            $pinnedSentence = (string) (preg_split('/(?<=[.!?])\s/u', $plain)[0] ?? $plain);
        }
    }

    $actions = paItaliaActionLinks($artist);
    $timeline = array_values(array_filter(getTimelineFeedForUsers([$uid], 10, 0), fn($it) => $it['tipo'] !== 'blog'));

    ob_start(); ?>
  <section id="head-section" class="pt-4 pb-5">
    <h2 class="visually-hidden">Contenuti in evidenza</h2>
    <div class="container">
      <div class="row">
        <div class="col-lg-6 order-2 order-lg-1">
          <?php if ($pinned): $hp = $pinned[0]; ?>
          <div class="card mb-5">
            <div class="card-body pb-5 px-0">
              <div class="category-top">
                <span class="title-xsmall-semi-bold fw-semibold">Primo piano · <?= e(PINNABLE_CONTENT_TYPES[$hp['tipo']]['label'] ?? 'Contenuto') ?></span>
                <?php if (!empty($hp['data'])): ?><span class="data fw-normal"><?= e(formatItalianDate($hp['data'], $artist)) ?></span><?php endif; ?>
              </div>
              <a href="<?= e($hp['url']) ?>" class="text-decoration-none">
                <h3 class="card-title"><?= e(paItaliaExcerpt((string) $hp['titolo'], 140)) ?></h3>
              </a>
              <?php if ($pinnedSentence !== ''): ?><p class="mt-3 mb-0 lora"><?= e($pinnedSentence) ?></p><?php endif; ?>
              <a class="read-more pb-3 d-block mt-3" href="<?= e($hp['url']) ?>"><span class="text">Apri</span></a>
            </div>
          </div>
          <?php elseif ($lead): $leadCats = getBlogPostCategories((int) $lead['id']); ?>
          <div class="card mb-5">
            <div class="card-body pb-5 px-0">
              <div class="category-top">
                <svg class="icon icon-sm" aria-hidden="true"><use xlink:href="/assets/themes/comuni/svg/sprites.svg#it-calendar"></use></svg>
                <span class="title-xsmall-semi-bold fw-semibold">Blog</span>
                <span class="data fw-normal"><?= e(formatItalianDate($lead['published_at'], $artist)) ?></span>
              </div>
              <a href="<?= e(blogPostUrl($slug, $lead)) ?>" class="text-decoration-none">
                <h3 class="card-title"><?= e(paItaliaExcerpt($lead['title'], 140)) ?></h3>
              </a>
              <p class="mb-4 pt-3 lora"><?= e(paItaliaExcerpt($lead['excerpt'] ?: $lead['content'], 220)) ?></p>
              <?php foreach (array_slice($leadCats, 0, 3) as $c): ?>
                <a class="chip chip-simple" href="<?= e('/' . $slug . '/blog?cat[]=' . (int) $c['id']) ?>"><span class="chip-label"><?= e($c['name']) ?></span></a>
              <?php endforeach; ?>
              <a class="read-more pb-3 d-block mt-3" href="<?= e('/' . $slug . '/blog') ?>"><span class="text">Tutte le novità</span><svg class="icon"><use xlink:href="/assets/themes/comuni/svg/sprites.svg#it-arrow-right"></use></svg></a>
            </div>
          </div>
          <?php else: ?>
          <div class="card mb-5"><div class="card-body px-0">
            <h3 class="card-title"><?= e($name) ?></h3>
            <?php if ($bio !== ''): ?><p class="mb-4 lora"><?= nl2br(e($bio)) ?></p><?php endif; ?>
          </div></div>
          <?php endif; ?>
        </div>
        <div class="col-lg-6 order-1 order-lg-2 px-0 px-lg-3">
          <?php $img = $pinned ? ($pinned[0]['cover'] ?? null) : ($lead['cover_path'] ?? ($artist['avatar_path'] ?? null)); if (!$img) { $img = $artist['avatar_path'] ?? null; } if ($img): ?>
            <img src="<?= e('/' . ltrim($img, '/')) ?>" alt="" class="img-fluid pa-cover-head">
          <?php endif; ?>
        </div>
      </div>
    </div>
  </section>



<?php if ($events): ?>
  <section id="calendario" class="pb-5">
    <div class="container">
      <div class="row-title pb-3 d-flex justify-content-between align-items-end">
        <h2 class="mb-0">Eventi</h2>
        <a class="read-more" href="<?= e('/' . $slug . '/eventi') ?>"><span class="text">Tutti gli eventi</span></a>
      </div>
      <div class="pa-carousel pa-carousel-events">
        <button type="button" class="pa-arrow pa-prev" aria-label="Eventi precedenti"><span aria-hidden="true">&#8249;</span></button>
        <button type="button" class="pa-arrow pa-next" aria-label="Eventi successivi"><span aria-hidden="true">&#8250;</span></button>
        <div class="pa-track" role="list">
          <?php foreach ($events as $i => $ev):
            $place = trim(($ev['venue'] ?: '') . ($ev['venue'] && $ev['city'] ? ', ' : '') . ($ev['city'] ?: '')); ?>
            <article class="pa-slide pa-slide-event" id="pa-ev-<?= $i + 1 ?>" role="listitem">
              <p class="pa-ev-date small text-uppercase fw-semibold mb-1"><?= e(formatItalianDate($ev['event_date'], $artist)) ?></p>
              <h3 class="h5 mb-2"><a class="text-decoration-none" href="<?= e('/' . $slug . '/eventi/' . (int) $ev['id']) ?>"><?= e($ev['title']) ?></a></h3>
              <?php if ($place !== ''): ?><p class="pa-ev-place small mb-0"><?= e($place) ?></p><?php endif; ?>
            </article>
          <?php endforeach; ?>
        </div>
      </div>
      <?php if (count($events) > 1): ?>
        <nav class="pa-dots mt-3" aria-label="Scorri gli eventi">
          <?php foreach ($events as $i => $ev): ?>
            <a class="pa-dot pa-dot-dark" href="#pa-ev-<?= $i + 1 ?>" aria-label="Evento <?= $i + 1 ?>"></a>
          <?php endforeach; ?>
        </nav>
      <?php endif; ?>
    </div>
  </section>
<?php endif; ?>

<?php $evidenceCount = count($pinned); ?>
<?php if ($evidenceCount): ?>
  <section class="pa-evidence py-5" aria-labelledby="pa-evid-title">
    <div class="container">
      <h2 class="mb-4" id="pa-evid-title">Primo piano</h2>
      <div class="pa-carousel">
        <button type="button" class="pa-arrow pa-prev" aria-label="Scorri indietro"><span aria-hidden="true">&#8249;</span></button>
        <button type="button" class="pa-arrow pa-next" aria-label="Scorri avanti"><span aria-hidden="true">&#8250;</span></button>
      <div class="pa-track" role="list">
        <?php foreach ($pinned as $j => $pin): ?>
          <article class="pa-slide pa-slide-pin" id="pa-slide-p<?= $j + 1 ?>" role="listitem">
            <p class="small text-uppercase fw-semibold mb-1">Primo piano · <?= e(PINNABLE_CONTENT_TYPES[$pin['tipo']]['label'] ?? 'Contenuto') ?></p>
            <?php if (!empty($pin['cover'])): ?>
              <a href="<?= e($pin['url']) ?>" class="d-block mb-3"><img src="<?= e(paItaliaSrc((string) $pin['cover'])) ?>" alt="" loading="lazy" class="w-100 rounded" style="aspect-ratio:16/10;object-fit:cover;"></a>
            <?php endif; ?>
            <h3 class="h5 mb-2"><a class="text-decoration-none" href="<?= e($pin['url']) ?>"><?= e(paItaliaExcerpt((string) $pin['titolo'], 110)) ?></a></h3>
            <?php if (!empty($pin['data'])): ?><p class="small text-secondary mb-2"><?= e(formatItalianDate($pin['data'], $artist)) ?></p><?php endif; ?>
            <a class="read-more" href="<?= e($pin['url']) ?>">Apri</a>
          </article>
        <?php endforeach; ?>
      </div>
      </div>
      <?php if ($evidenceCount > 1): ?>
        <nav class="pa-dots mt-3" aria-label="Scorri i primi piani">
          <?php foreach ($pinned as $j => $pin): ?>
            <a class="pa-dot" href="#pa-slide-p<?= $j + 1 ?>" aria-label="Primo piano: <?= e($pin['titolo']) ?>"></a>
          <?php endforeach; ?>
        </nav>
      <?php endif; ?>
    </div>
  </section>
<?php endif; ?>

<?php
  $qo = getDB()->prepare('SELECT c.name, c.slug, c.id FROM blog_categories c JOIN blog_post_categories pc ON pc.category_id = c.id JOIN blog_posts b ON b.id = pc.post_id WHERE b.user_id = ? AND b.published_at <= NOW() GROUP BY c.id, c.name, c.slug ORDER BY c.name LIMIT 30');
  $qo->execute([$uid]);
  $topIds = array_map(fn($c) => (int) $c['id'], $topCats);
  $others = array_values(array_filter($qo->fetchAll(), fn($c) => !in_array((int) $c['id'], $topIds, true)));
?>
<?php if ($others): ?>
  <section class="py-4">
    <div class="container">
      <p class="fw-semibold text-uppercase small mb-3">Altri argomenti</p>
      <div class="d-flex flex-wrap gap-2">
        <?php foreach ($others as $oc): ?>
          <a class="chip chip-simple" href="<?= e('/' . $slug . '/blog?cat[]=' . (int) $oc['id']) ?>"><span class="chip-label"><?= e($oc['name']) ?></span></a>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>

<?php if ($actions): ?>
  <section class="py-5">
    <div class="container">
      <h2 class="mb-4">Link utili</h2>
      <div class="card-wrapper card-teaser-wrapper card-teaser-wrapper-equal card-teaser-block-3 pb-0">
        <?php $bgs = ['card-bg-blue', 'card-bg-warning', 'card-bg-dark'];
        foreach ($actions as $i => $lk):
          $host = (string) (parse_url((string) $lk['url'], PHP_URL_HOST) ?: '');
          $img = !empty($lk['cover_path']) ? (preg_match('#^https?://#', $lk['cover_path']) ? $lk['cover_path'] : '/' . ltrim($lk['cover_path'], '/')) : '';
        ?>
          <a href="<?= e($lk['url']) ?>" target="_blank" rel="noopener" class="card card-teaser <?= $bgs[$i % 3] ?> rounded mt-0 p-3">
            <div class="card-body d-flex align-items-center gap-3">
              <?php if ($img !== ''): ?>
                <img src="<?= e($img) ?>" alt="" class="rounded-circle flex-shrink-0" style="width:56px;height:56px;object-fit:cover;">
              <?php endif; ?>
              <div>
                <h3 class="card-title text-white mb-1"><?= e($lk['label']) ?></h3>
                <p class="card-text text-sans-serif text-white m-0"><?= e($host !== '' ? $host : 'Apri il collegamento') ?></p>
              </div>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </section>
<?php endif; ?>


<?php
  $lq = getDB()->prepare('SELECT title, slug, excerpt, content, cover_path, published_at, user_id FROM blog_posts WHERE user_id = ? AND published_at <= NOW() ORDER BY published_at DESC LIMIT 6');
  $lq->execute([$uid]);
  $latestPosts = $lq->fetchAll();
?>
<?php if ($latestPosts): ?>
  <section class="py-5" id="ultimi-articoli" aria-labelledby="pa-latest-title">
    <div class="container">
      <div class="row-title pb-3 d-flex justify-content-between align-items-end">
        <h2 class="mb-0" id="pa-latest-title">Ultimi articoli</h2>
        <a class="read-more" href="<?= e('/' . $slug . '/blog') ?>"><span class="text">Tutto il blog</span></a>
      </div>
      <div class="pa-carousel pa-carousel-blog">
        <div class="pa-track" role="list">
          <?php foreach ($latestPosts as $i => $lp): ?>
            <article class="pa-slide pa-slide-blog" id="pa-blog-<?= $i + 1 ?>" role="listitem">
              <div class="pa-split">
                <?php if (!empty($lp['cover_path'])): ?>
                  <a class="pa-split-img" href="<?= e(blogPostUrl($slug, $lp)) ?>"><img src="<?= e(paItaliaSrc((string) $lp['cover_path'])) ?>" alt="" loading="lazy"></a>
                <?php endif; ?>
                <div class="pa-split-body">
                  <p class="small text-uppercase fw-semibold mb-1"><?= e(formatItalianDate($lp['published_at'], $artist)) ?></p>
                  <h3 class="h5 mb-2"><a class="text-decoration-none" href="<?= e(blogPostUrl($slug, $lp)) ?>"><?= e(paItaliaExcerpt((string) $lp['title'], 110)) ?></a></h3>
                  <p class="small text-secondary mb-3"><?= e(paItaliaExcerpt((string) ($lp['excerpt'] ?: $lp['content']), 120)) ?></p>
                  <a class="read-more mt-auto" href="<?= e(blogPostUrl($slug, $lp)) ?>">Leggi l'articolo</a>
                </div>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
        <div class="pa-controls">
          <button type="button" class="pa-arrow pa-prev" aria-label="Articoli precedenti"><span aria-hidden="true">&#8249;</span></button>
          <nav class="pa-dots" aria-label="Scorri gli ultimi articoli">
            <?php foreach ($latestPosts as $i => $lp): ?>
              <a class="pa-dot pa-dot-dark" href="#pa-blog-<?= $i + 1 ?>" aria-label="Articolo <?= $i + 1 ?>"></a>
            <?php endforeach; ?>
          </nav>
          <button type="button" class="pa-arrow pa-next" aria-label="Articoli successivi"><span aria-hidden="true">&#8250;</span></button>
        </div>
      </div>
  </section>
<?php endif; ?>

      <script>
      document.querySelectorAll('.pa-carousel').forEach(function (root) {
        var track = root.querySelector('.pa-track');
        function step(dir) {
          var slide = track.querySelector('.pa-slide');
          var w = slide ? slide.getBoundingClientRect().width + 20 : track.clientWidth;
          track.scrollBy({ left: dir * w, behavior: 'smooth' });
        }
        root.querySelector('.pa-prev').addEventListener('click', function () { step(-1); });
        root.querySelector('.pa-next').addEventListener('click', function () { step(1); });
        // Trascinamento col mouse (tasto sinistro): si tiene premuto e si scorre a sinistra o a destra.
        var drag = null, moved = false;
        track.addEventListener('mousedown', function (e) {
          if (e.button !== 0) return;
          drag = { x: e.clientX, left: track.scrollLeft };
          moved = false;
          track.style.scrollBehavior = 'auto';
          track.style.scrollSnapType = 'none';
          track.classList.add('is-dragging');
        });
        window.addEventListener('mousemove', function (e) {
          if (!drag) return;
          var dx = e.clientX - drag.x;
          if (Math.abs(dx) > 4) moved = true;
          track.scrollLeft = drag.left - dx;
        });
        function endDrag() {
          if (!drag) return;
          drag = null;
          track.classList.remove('is-dragging');
          track.style.scrollBehavior = '';
          track.style.scrollSnapType = '';
        }
        window.addEventListener('mouseup', endDrag);
        track.addEventListener('mouseleave', endDrag);
        // Dopo un trascinamento il rilascio non deve aprire il link della card.
        track.addEventListener('click', function (e) {
          if (moved) { e.preventDefault(); e.stopPropagation(); moved = false; }
        }, true);
        track.addEventListener('dragstart', function (e) { e.preventDefault(); });
      });
      </script>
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
      </div>
    </div>
  </div>
<?php
    return $html . ob_get_clean() . paItaliaBlogFoot($artist, $slug);
}

// Vetrina Che Amo con il tema PA Italia: una card per ogni modulo attivo, nello stesso stile delle altre liste.
function renderPaItaliaCheAmoPage(array $artist, string $slug, array $visibleModules): string {
    $pageUrl = siteUrl('/' . $slug . '/che-amo');
    $title = 'Che Amo di ' . $artist['display_name'];
    $cards = [];
    foreach ($visibleModules as $m) {
        $cards[] = [
            'url' => '/' . $slug . '/' . $m['segment'],
            'title' => $m['label'],
            'description' => '',
            'img' => null,
            'category' => 'Che Amo',
            'date' => '',
            'link' => 'Apri',
        ];
    }
    $description = 'I preferiti e le scoperte di ' . $artist['display_name'] . ' su ' . siteName() . '.';
    return paItaliaBlogHead($artist, $slug, $title, $description, $pageUrl, 'cheamo')
        . paItaliaListPage($slug, $title, 'Che Amo', $cards, 'Nessun contenuto ancora.')
        . paItaliaBlogFoot($artist, $slug);
}

// Dettaglio di un aggiornamento della Timeline (pensiero, immagine, video) con il tema PA Italia.
// Stessi dati e stesso carosello della versione classica; cambia solo la presentazione.
function renderPaItaliaTimelinePostPage(array $post, array $artist, string $slug, array $photos, array $sameDayPosts, bool $isOwner = false, bool $isScheduledFuture = false, bool $isPreview = false): string {
    $pageUrl = siteUrl('/' . $slug . '/timeline/' . (int) $post['id']);
    if ($post['visibility'] !== 'public' || $isScheduledFuture) {
        $pageUrl = withPreviewToken($pageUrl, 'pensiero', (int) $post['id']);
    }
    $anteprima = $post['testo'] ? paItaliaExcerpt($post['testo'], 150) : ('Nuovo aggiornamento su ' . siteName());
    $ogImagePath = (count($photos) > 1 && $post['image_path']) ? getFeedShareImage($post['image_path']) : $post['image_path'];
    $ogImage = $ogImagePath ? siteUrl($ogImagePath) : ($post['avatar_path'] ? siteUrl($post['avatar_path']) : '');
    $html = paItaliaBlogHead($artist, $slug, $artist['display_name'] . ' — Aggiornamento', $anteprima, $pageUrl, 'timeline', $ogImage);
    ob_start(); ?>
  <div class="container p-3 p-md-4">
    <?= paItaliaBreadcrumb($slug, ['Timeline' => '/' . $slug . '/timeline'], 'Aggiornamento') ?>
    <div class="row justify-content-center">
      <div class="col-12 col-lg-8">
        <?php if (($isOwner || $isPreview) && ($post['visibility'] !== 'public' || $isScheduledFuture)): ?>
          <div class="alert alert-warning" role="status">Questo aggiornamento non è visibile al pubblico al momento (Solo io, o programmato per il futuro) — <?= e(previewNoticeSuffix($isOwner)) ?></div>
        <?php endif; ?>
        <p class="small text-muted mb-1"><?= e($artist['display_name']) ?> · <?= e(formatLocalDateTime($post['created_at'], $artist)) ?></p>
        <?php if (!empty($post['title'])): ?><h1 class="h3 mb-3"><?= e($post['title']) ?></h1><?php endif; ?>
        <?= renderTimelineYoutubeEmbed($post) ?>
        <?= renderPhotoCarousel($photos, (int) $post['id']) ?>
        <?php if ($post['testo']): ?><div class="fs-6 lh-lg mt-3"><?= nl2br(e($post['testo'])) ?></div><?php endif; ?>

        <?php if ($sameDayPosts): ?>
          <h2 class="h5 mt-5 mb-3">Altri di questa giornata (<?= count($sameDayPosts) ?>)</h2>
          <ul class="list-unstyled mb-0">
            <?php foreach (array_slice($sameDayPosts, 0, 6) as $sp):
              $spThumb = $sp['image_path'] ?: null;
            ?>
              <li class="d-flex gap-3 align-items-start border-bottom py-3">
                <?php if ($spThumb): ?>
                  <a href="<?= e('/' . $slug . '/timeline/' . (int) $sp['id']) ?>" class="flex-shrink-0"><img src="<?= e('/' . ltrim($spThumb, '/')) ?>" alt="" loading="lazy" style="width:96px;height:96px;object-fit:cover;border-radius:12px;"></a>
                <?php endif; ?>
                <div class="min-w-0">
                  <small class="text-secondary"><?= e(formatLocalDateTime($sp['created_at'], $artist)) ?></small>
                  <?php if ($sp['testo']): ?><p class="mb-1 mt-1"><a href="<?= e('/' . $slug . '/timeline/' . (int) $sp['id']) ?>" class="text-decoration-none"><?= e(paItaliaExcerpt($sp['testo'], 140)) ?></a></p><?php endif; ?>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>

        <a href="<?= e('/' . $slug . '/timeline') ?>" class="btn btn-outline-primary mt-4">Torna alla Timeline</a>
      </div>
    </div>
  </div>
<?php
    $body = ob_get_clean();
    $assets = $photos ? '<link rel="stylesheet" href="' . e(assetUrl('/assets/css/ig-carousel.css')) . '"><script src="' . e(assetUrl('/assets/js/ig-carousel.js')) . '" defer></script>' : '';
    return $html . $assets . $body . paItaliaBlogFoot($artist, $slug);
}

// Pagine Spotify, Podcast e YouTube con il tema PA Italia: stessi dati delle versioni classiche,
// presentati come card nello stile delle altre liste del tema.
// $sections = [['title' => '...', 'cards' => [paItaliaListCard-array, ...]], ...]
function renderPaItaliaMediaPage(array $artist, string $slug, string $pageTitle, string $pageUrlPath, string $description, array $sections, string $emptyText, string $activeKey = 'home'): string {
    $pageUrl = siteUrl($pageUrlPath);
    $html = paItaliaBlogHead($artist, $slug, $pageTitle, $description, $pageUrl, $activeKey);
    ob_start(); ?>
  <div class="container p-3 p-md-4">
    <?= paItaliaBreadcrumb($slug, [], $pageTitle) ?>
    <h1 class="h2 mb-4"><?= e($pageTitle) ?></h1>
    <?php
    $any = false;
    foreach ($sections as $sec):
        if (!$sec['cards']) { continue; }
        $any = true; ?>
      <h2 class="h4 mt-4 mb-3"><?= e($sec['title']) ?></h2>
      <div class="row g-4"><?php foreach ($sec['cards'] as $c) { echo paItaliaListCard($c); } ?></div>
    <?php endforeach;
    if (!$any): ?>
      <p class="text-secondary"><?= e($emptyText) ?></p>
    <?php endif; ?>
  </div>
<?php
    return $html . ob_get_clean() . paItaliaBlogFoot($artist, $slug);
}

// Spotify: brani più ascoltati e album/singoli, con i link ai brani su Spotify.
function renderPaItaliaSpotifyPage(array $artist, string $slug, array $albums, array $topTracks, ?array $artistDetails): string {
    $genres = !empty($artistDetails['genres']) ? implode(', ', array_slice($artistDetails['genres'], 0, 3)) : '';
    $desc = 'Ascolta ' . $artist['display_name'] . ' su Spotify' . ($genres ? ' — ' . $genres : '') . '.';
    $tracks = [];
    foreach ($topTracks as $t) {
        $tracks[] = ['url' => $t['spotify_url'], 'title' => $t['name'], 'description' => (string) ($t['album_name'] ?? ''), 'img' => $t['image'] ?: null, 'category' => 'Brano', 'date' => '', 'link' => 'Ascolta su Spotify'];
    }
    $rel = [];
    foreach ($albums as $a) {
        $year = $a['release_date'] ? substr($a['release_date'], 0, 4) : '';
        $rel[] = ['url' => $a['spotify_url'], 'title' => $a['name'], 'description' => '', 'img' => $a['image'] ?: null, 'category' => ($a['type'] === 'single' ? 'Singolo' : 'Album'), 'date' => $year, 'link' => 'Ascolta su Spotify'];
    }
    return renderPaItaliaMediaPage($artist, $slug, 'Spotify', '/' . $slug . '/spotify', $desc,
        [['title' => 'Brani più ascoltati', 'cards' => $tracks], ['title' => 'Album e singoli', 'cards' => $rel]],
        'Nessun contenuto Spotify ancora.', 'spotify');
}

// Podcast: episodi dello show su Spotify.
function renderPaItaliaPodcastPage(array $artist, string $slug, array $episodes, ?array $showDetails): string {
    $title = $artist['spotify_show_name'] ?: 'Podcast';
    $cards = [];
    foreach ($episodes as $ep) {
        $cards[] = ['url' => $ep['spotify_url'], 'title' => $ep['name'], 'description' => (string) ($ep['description'] ?? ''), 'img' => $ep['image'] ?: null, 'category' => 'Episodio', 'date' => $ep['release_date'] ? date('d/m/Y', strtotime($ep['release_date'])) : '', 'link' => 'Ascolta'];
    }
    return renderPaItaliaMediaPage($artist, $slug, $title, '/' . $slug . '/podcast', 'Gli episodi di ' . $title . ' di ' . $artist['display_name'] . '.',
        [['title' => 'Episodi', 'cards' => $cards]], 'Nessun episodio ancora.', 'podcast');
}

// YouTube: ultimi video del canale, con la miniatura e il link al video.
function renderPaItaliaYoutubePage(array $artist, string $slug, array $videos): string {
    $cards = [];
    foreach ($videos as $v) {
        $cards[] = ['url' => 'https://www.youtube.com/watch?v=' . rawurlencode($v['video_id']), 'title' => $v['title'], 'description' => '', 'img' => 'https://i.ytimg.com/vi/' . rawurlencode($v['video_id']) . '/hqdefault.jpg', 'category' => 'Video', 'date' => '', 'link' => 'Guarda su YouTube'];
    }
    return renderPaItaliaMediaPage($artist, $slug, 'YouTube', '/' . $slug . '/youtube', 'I video di ' . $artist['display_name'] . ' su YouTube.',
        [['title' => 'Ultimi video', 'cards' => $cards]], 'Nessun video ancora.', 'youtube');
}

// Pagina di un modulo "Che Amo" (band, film, libri, album...) con il tema PA Italia: stessa configurazione
// e stessi dati della versione AdminLTE (ADMINLTE_FAN_FAVORITE_KINDS), presentati come card.
function renderPaItaliaFanFavoritePage(array $artist, string $slug, array $favorites, string $kind): string {
    $cfg = ADMINLTE_FAN_FAVORITE_KINDS[$kind];
    $pageUrl = siteUrl('/' . $slug . '/' . $cfg['list_url_segment']);
    $title = $cfg['label'];
    $cards = [];
    foreach ($favorites as $f) {
        $cards[] = [
            'url' => '/' . $slug . '/' . $cfg['list_url_segment'] . '/' . (int) $f['id'],
            'title' => (string) ($f[$cfg['name_col']] ?? ''),
            'description' => '',
            'img' => $f[$cfg['image_col']] ?? null,
            'category' => '',
            'date' => publishedAtLabel($f['publish_at'] ?? null, (string) ($f['created_at'] ?? ''), $artist),
            'link' => 'Apri',
        ];
    }
    $description = $title . ' di ' . $artist['display_name'] . ' su ' . siteName() . '.';
    $html = paItaliaBlogHead($artist, $slug, $title . ' di ' . $artist['display_name'], $description, $pageUrl, 'cheamo');
    ob_start(); ?>
  <div class="container p-3 p-md-4">
    <?= paItaliaBreadcrumb($slug, ['Che Amo' => '/' . $slug . '/che-amo'], $title) ?>
    <h1 class="h2 mb-4"><?= e($title) ?></h1>
    <?php if ($cards): ?>
      <div class="row g-4"><?php foreach ($cards as $c) { echo paItaliaListCard($c); } ?></div>
    <?php else: ?>
      <p class="text-secondary">Nessun elemento aggiunto ancora.</p>
    <?php endif; ?>
    <?= spotifyAttributionHtml(in_array($kind, ['band', 'album', 'playlist'], true)) ?>
  </div>
<?php
    return $html . ob_get_clean() . paItaliaBlogFoot($artist, $slug);
}

// Pagina di dettaglio generica per il tema PA Italia: titolo, percorso, immagine o carosello, testo,
// link esterni e mappa. Usata da band, attori, film, libri, album, viaggi, brani e album foto.
// $o: title, back_label, back_url, photos (array), image, subtitle, date, note, lyrics, links [[label,url]], map (html), description
function renderPaItaliaItemPage(array $artist, string $slug, array $o): string {
    $title = (string) ($o['title'] ?? '');
    $pageUrl = siteUrl($o['canonical'] ?? ('/' . $slug));
    $desc = (string) ($o['description'] ?? ($o['note'] ?? $title));
    $photos = array_values(array_filter((array) ($o['photos'] ?? [])));
    $html = paItaliaBlogHead($artist, $slug, $title . ' — ' . ($o['back_label'] ?? ''), paItaliaExcerpt($desc, 160), $pageUrl, 'cheamo', !empty($o['image']) ? paItaliaSrc((string) $o['image'], true) : '');
    ob_start(); ?>
  <div class="container p-3 p-md-4">
    <?= paItaliaBreadcrumb($slug, ['Che Amo' => '/' . $slug . '/che-amo', (string) ($o['back_label'] ?? '') => (string) ($o['back_url'] ?? '/' . $slug . '/che-amo')], $title) ?>
    <div class="row g-4 mt-1 align-items-start">
      <div class="col-lg-7">
        <?php if (count($photos) > 1): ?>
          <?= renderPhotoCarousel($photos, (int) ($o['id'] ?? 0)) ?>
        <?php elseif (!empty($o['youtube_video_id'])): ?>
          <?= renderTimelineYoutubeEmbed(['youtube_video_id' => $o['youtube_video_id'], 'youtube_title' => $title]) ?>
        <?php elseif ($photos || !empty($o['image'])): ?>
          <img class="w-100 h-auto rounded" src="<?= e(paItaliaSrc((string) ($photos[0] ?? $o['image']))) ?>" alt="<?= e($title) ?>">
        <?php endif; ?>
      </div>
      <div class="col-lg-5">
        <h1 class="h2 mb-2"><?= e($title) ?></h1>
        <?php if (!empty($o['subtitle'])): ?><p class="text-secondary mb-1"><?= e($o['subtitle']) ?></p><?php endif; ?>
        <?php if (!empty($o['date'])): ?><p class="small text-secondary mb-3"><?= e($o['date']) ?></p><?php endif; ?>
        <?php if (!empty($o['note'])): ?><div class="fs-6 lh-lg mb-3"><?= nl2br(e($o['note'])) ?></div><?php endif; ?>
        <?php if (!empty($o['lyrics'])): ?><h2 class="h6 mt-4">Testo</h2><div class="small lh-lg"><?= nl2br(e($o['lyrics'])) ?></div><?php endif; ?>
        <?php foreach ((array) ($o['links'] ?? []) as [$lbl, $url]): ?>
          <a class="btn btn-outline-primary mb-2 me-2" href="<?= e($url) ?>" target="_blank" rel="noopener"><?= e($lbl) ?></a>
        <?php endforeach; ?>
        <a class="btn btn-outline-primary mt-2" href="<?= e((string) ($o['back_url'] ?? '/' . $slug . '/che-amo')) ?>">Torna a <?= e((string) ($o['back_label'] ?? 'Che Amo')) ?></a>
      </div>
    </div>
    <?php if (!empty($o['map'])): ?><div class="mt-4"><?= $o['map'] ?></div><?php endif; ?>
  </div>
<?php
    $assets = count($photos) > 1 ? '<link rel="stylesheet" href="' . e(assetUrl('/assets/css/ig-carousel.css')) . '"><script src="' . e(assetUrl('/assets/js/ig-carousel.js')) . '" defer></script>' : '';
    return $html . $assets . ob_get_clean() . paItaliaBlogFoot($artist, $slug);
}

// Elenco Viaggi raggruppato per mese, con card: luogo, data, immagine (o mappa).
function renderPaItaliaViaggiList(array $artist, string $slug, array $monthGroups): string {
    $pageTitle = 'Viaggi di ' . $artist['display_name'];
    $html = paItaliaBlogHead($artist, $slug, $pageTitle, 'I luoghi visitati da ' . $artist['display_name'] . ' su ' . siteName() . '.', siteUrl('/' . $slug . '/viaggi'), 'cheamo');
    ob_start(); ?>
  <div class="container p-3 p-md-4">
    <?= paItaliaBreadcrumb($slug, ['Che Amo' => '/' . $slug . '/che-amo'], 'Viaggi') ?>
    <h1 class="h2 mb-4">Viaggi</h1>
    <?php if (!$monthGroups): ?><p class="text-secondary">Nessun viaggio ancora.</p><?php endif; ?>
    <?php foreach ($monthGroups as $g): ?>
      <h2 class="h5 mt-4 mb-3 text-capitalize"><?= e($g['label']) ?></h2>
      <div class="row g-4">
        <?php foreach ($g['items'] as $t) {
            echo paItaliaListCard([
                'url' => '/' . $slug . '/viaggi/' . (int) $t['id'],
                'title' => (string) $t['place_name'],
                'description' => (string) ($t['note'] ?? ''),
                'img' => $t['image_path'] ?: ($t['map_image_path'] ?: null),
                'category' => 'Viaggio',
                'date' => formatItalianDate($t['publish_at'] ?: $t['created_at'], $artist),
                'link' => 'Apri',
            ]);
        } ?>
      </div>
    <?php endforeach; ?>
  </div>
<?php
    return $html . ob_get_clean() . paItaliaBlogFoot($artist, $slug);
}

// Elenco Brani che amo, con card: titolo, artista, immagine.
function renderPaItaliaBraniList(array $artist, string $slug, array $tracks): string {
    $pageTitle = 'Brani che amo di ' . $artist['display_name'];
    $cards = [];
    foreach ($tracks as $t) {
        $cards[] = ['url' => '/' . $slug . '/brani/' . (int) $t['id'], 'title' => (string) $t['track_name'], 'description' => (string) ($t['artist_name'] ?? ''), 'img' => $t['track_image'] ?: ($t['image_path'] ?: null), 'category' => 'Brano', 'date' => '', 'link' => 'Apri'];
    }
    $html = paItaliaBlogHead($artist, $slug, $pageTitle, 'I brani preferiti di ' . $artist['display_name'] . ' su ' . siteName() . '.', siteUrl('/' . $slug . '/brani'), 'cheamo');
    ob_start(); ?>
  <div class="container p-3 p-md-4">
    <?= paItaliaBreadcrumb($slug, ['Che Amo' => '/' . $slug . '/che-amo'], 'Brani') ?>
    <h1 class="h2 mb-4">Brani che amo</h1>
    <?php if ($cards): ?>
      <div class="row g-4"><?php foreach ($cards as $c) { echo paItaliaListCard($c); } ?></div>
    <?php else: ?>
      <p class="text-secondary">Nessun brano ancora.</p>
    <?php endif; ?>
    <?= spotifyAttributionHtml(true) ?>
  </div>
<?php
    return $html . ob_get_clean() . paItaliaBlogFoot($artist, $slug);
}

// Indirizzo di un'immagine: i percorsi locali diventano assoluti dalla radice, gli URL esterni restano uguali.
function paItaliaSrc(string $src, bool $absolute = false): string {
    if (preg_match('#^https?://#', $src)) {
        return $src;
    }
    return $absolute ? siteUrl('/' . ltrim($src, '/')) : '/' . ltrim($src, '/');
}

// Pagina Foto con il tema PA Italia: album fotografici in card, poi la griglia delle foto dei post Timeline.
function renderPaItaliaFotoPage(array $artist, string $slug, array $albums, array $timelinePhotos): string {
    $pageUrl = siteUrl('/' . $slug . '/foto');
    $title = 'Foto di ' . $artist['display_name'];
    $albumCards = [];
    foreach ($albums as $al) {
        $albumCards[] = ['url' => '/' . $slug . '/album/' . (int) $al['id'], 'title' => (string) $al['title'], 'description' => '', 'img' => $al['cover_path'] ?: null, 'category' => 'Album', 'date' => '', 'link' => 'Apri'];
    }
    $html = paItaliaBlogHead($artist, $slug, $title, 'Le foto e gli album di ' . $artist['display_name'] . ' su ' . siteName() . '.', $pageUrl, 'foto');
    ob_start(); ?>
  <div class="container p-3 p-md-4">
    <?= paItaliaBreadcrumb($slug, [], 'Foto') ?>
    <h1 class="h2 mb-4">Foto</h1>
    <?php if ($albumCards): ?>
      <h2 class="h4 mb-3">Album</h2>
      <div class="row g-4 mb-5"><?php foreach ($albumCards as $c) { echo paItaliaListCard($c); } ?></div>
    <?php endif; ?>
    <?php if ($timelinePhotos): ?>
      <h2 class="h4 mb-3">Dalla Timeline</h2>
      <div class="row row-cols-2 row-cols-md-4 g-3">
        <?php foreach ($timelinePhotos as $ph): ?>
          <div class="col">
            <a href="<?= e('/' . $slug . '/timeline/' . (int) $ph['post_id']) ?>" class="d-block">
              <img src="<?= e(paItaliaSrc((string) $ph['photo'])) ?>" alt="" loading="lazy" class="w-100 rounded" style="aspect-ratio:1;object-fit:cover;">
            </a>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php if (!$albumCards && !$timelinePhotos): ?>
      <p class="text-secondary">Nessuna foto ancora.</p>
    <?php endif; ?>
  </div>
<?php
    return $html . ob_get_clean() . paItaliaBlogFoot($artist, $slug);
}


// Pagina Argomenti (tema PA Italia): fascia con titolo, "In evidenza" con i tre argomenti più ricchi,
// poi tutti gli argomenti in ordine alfabetico. Ogni argomento porta all'elenco filtrato del blog.
function renderPaItaliaArgomentiPage(array $artist, string $slug): string {
    $uid = (int) $artist['id'];
    $q = getDB()->prepare("SELECT c.id, c.name, COUNT(DISTINCT b.id) AS n,
        (SELECT b2.cover_path FROM blog_posts b2 JOIN blog_post_categories pc2 ON pc2.post_id = b2.id
         WHERE pc2.category_id = c.id AND b2.user_id = b.user_id AND b2.published_at <= NOW()
           AND b2.cover_path IS NOT NULL AND b2.cover_path <> '' ORDER BY b2.published_at DESC LIMIT 1) AS cover
        FROM blog_categories c
        JOIN blog_post_categories pc ON pc.category_id = c.id
        JOIN blog_posts b ON b.id = pc.post_id
        WHERE b.user_id = ? AND b.published_at <= NOW()
        GROUP BY c.id, c.name, b.user_id
        ORDER BY n DESC, c.name ASC");
    $q->execute([$uid]);
    $cats = $q->fetchAll();

    $cardFor = function (array $c) use ($slug): array {
        $n = (int) $c['n'];
        return [
            'url' => '/' . $slug . '/blog?cat[]=' . (int) $c['id'],
            'title' => (string) $c['name'],
            'description' => $n . ($n === 1 ? ' articolo' : ' articoli'),
            'img' => $c['cover'] ?: null,
            'category' => '',
            'date' => '',
            'link' => 'Esplora argomento',
        ];
    };
    $evidence = array_slice($cats, 0, 3);
    $byName = $cats;
    usort($byName, fn($a, $b) => strcasecmp($a['name'], $b['name']));

    $pageUrl = siteUrl('/' . $slug . '/argomenti');
    $title = 'Argomenti di ' . $artist['display_name'];
    $html = paItaliaBlogHead($artist, $slug, $title, 'Tutti gli argomenti trattati da ' . $artist['display_name'] . ' su ' . siteName() . '.', $pageUrl, 'blog');
    ob_start(); ?>
  <section class="pa-cat-hero"><div class="container"><div class="pa-cat-card">
    <?= paItaliaBreadcrumb($slug, ['Blog' => '/' . $slug . '/blog'], 'Argomenti') ?>
    <h1 class="h2 mb-2">Argomenti</h1>
    <p class="text-secondary mb-0">Gli argomenti dei contenuti di <?= e($artist['display_name']) ?>: scegline uno per vedere gli articoli.</p>
  </div></div></section>
  <?php if (!$cats): ?>
    <div class="container py-5"><p class="text-secondary">Nessun argomento ancora.</p></div>
  <?php else: ?>
    <?php if ($evidence): ?>
    <section class="container pt-5 pb-4">
      <h2 class="h3 mb-4">In evidenza</h2>
      <div class="row g-4"><?php foreach ($evidence as $c) { echo paItaliaListCard($cardFor($c)); } ?></div>
    </section>
    <?php endif; ?>
    <section class="bg-grey-card py-5">
      <div class="container">
        <h2 class="h3 border-bottom pb-2 mb-4">Esplora per argomento</h2>
        <div class="row g-4"><?php foreach ($byName as $c) { echo paItaliaListCard($cardFor($c)); } ?></div>
      </div>
    </section>
  <?php endif; ?>
<?php
    return $html . ob_get_clean() . paItaliaBlogFoot($artist, $slug);
}

// Titolo della home: "Nome — prima frase della bio", al massimo circa 60 caratteri, senza spezzare le parole.
function paItaliaHomeTitle(string $name, string $bio): string {
    $max = 60;
    $room = $max - mb_strlen($name) - 3;
    $plainBio = trim(preg_replace('/\s+/', ' ', strip_tags($bio)));
    if ($room < 15 || $plainBio === '') {
        return $name;
    }
    $first = preg_split('/(?<=[.!?])\s/u', $plainBio)[0] ?? $plainBio;
    if (mb_strlen($first) <= $room) {
        return $name . ' — ' . $first;
    }
    $cut = mb_substr($first, 0, $room - 1);
    $sp = mb_strrpos($cut, ' ');
    $cut = ($sp !== false && $sp > 10) ? mb_substr($cut, 0, $sp) : $cut;
    return $name . ' — ' . rtrim($cut, ' ,;:-') . '…';
}

// Elenco dei video con il tema PA Italia: card con miniatura, titolo e durata.
function renderPaItaliaVideosPage(array $artist, string $slug, array $videos): string {
    $title = 'Video di ' . $artist['display_name'];
    $cards = [];
    foreach ($videos as $v) {
        $dur = (int) ($v['duration_seconds'] ?? 0);
        $cards[] = [
            'url' => '/' . $slug . '/video/' . (int) $v['id'],
            'title' => (string) $v['title'],
            'description' => '',
            'img' => $v['thumb_path'] ?: null,
            'category' => $dur > 0 ? gmdate($dur >= 3600 ? 'H:i:s' : 'i:s', $dur) : 'Video',
            'date' => '',
            'link' => 'Guarda',
        ];
    }
    $html = paItaliaBlogHead($artist, $slug, $title, 'I video di ' . $artist['display_name'] . ' su ' . siteName() . '.', siteUrl('/' . $slug . '/video'), 'video');
    ob_start(); ?>
  <div class="container p-3 p-md-4">
    <?= paItaliaBreadcrumb($slug, [], 'Video') ?>
    <h1 class="h2 mb-4">Video</h1>
    <?php if ($cards): ?>
      <div class="row g-4"><?php foreach ($cards as $c) { echo paItaliaListCard($c); } ?></div>
    <?php else: ?>
      <p class="text-secondary">Nessun video ancora.</p>
    <?php endif; ?>
  </div>
<?php
    return $html . ob_get_clean() . paItaliaBlogFoot($artist, $slug);
}

// Pagina di un singolo video con il tema PA Italia: player, titolo e descrizione.
function renderPaItaliaVideoDetailPage(array $artist, string $slug, array $video): string {
    $title = (string) $video['title'];
    $pageUrl = siteUrl('/' . $slug . '/video/' . (int) $video['id']);
    $html = paItaliaBlogHead($artist, $slug, $title, paItaliaExcerpt((string) ($video['description'] ?? $title), 160), $pageUrl, 'video', !empty($video['thumb_path']) ? paItaliaSrc((string) $video['thumb_path'], true) : '');
    ob_start(); ?>
  <div class="container p-3 p-md-4">
    <?= paItaliaBreadcrumb($slug, ['Video' => '/' . $slug . '/video'], $title) ?>
    <div class="row g-4 mt-1">
      <div class="col-lg-8">
        <?php if (!empty($video['video_path'])): ?>
          <video class="w-100 rounded" controls preload="metadata" <?= !empty($video['thumb_path']) ? 'poster="' . e(paItaliaSrc((string) $video['thumb_path'])) . '"' : '' ?>>
            <source src="<?= e(paItaliaSrc((string) $video['video_path'])) ?>" type="<?= e((string) ($video['mime_type'] ?: 'video/mp4')) ?>">
          </video>
        <?php endif; ?>
      </div>
      <div class="col-lg-4">
        <h1 class="h3 mb-3"><?= e($title) ?></h1>
        <?php if (!empty($video['description'])): ?><div class="fs-6 lh-lg"><?= nl2br(e((string) $video['description'])) ?></div><?php endif; ?>
        <a class="btn btn-outline-primary mt-4" href="<?= e('/' . $slug . '/video') ?>">Tutti i video</a>
      </div>
    </div>
  </div>
<?php
    return $html . ob_get_clean() . paItaliaBlogFoot($artist, $slug);
}
