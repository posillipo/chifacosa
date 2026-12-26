<?php
require_once __DIR__ . '/../src/functions.php';

// Con ?slug= (rotta /slug/sitemap.xml) l'elenco riguarda un solo profilo; se il profilo ha un dominio
// proprio (es. dominio.it/sitemap.xml, servito dal proxy) gli indirizzi usano quel dominio.
$onlySlug = is_string($_GET['slug'] ?? null) ? trim($_GET['slug']) : '';
$onlyProfile = null;
if ($onlySlug !== '') {
    $st = getDB()->prepare('SELECT u.id, u.slug FROM users u JOIN profiles p ON p.user_id = u.id
        WHERE u.slug = ? AND u.is_active = 1' . privateUserExcludeSql('u'));
    $st->execute([$onlySlug]);
    $onlyProfile = $st->fetch();
    if (!$onlyProfile) {
        http_response_code(404);
        exit;
    }
    $onlyProfile['domain'] = profileCustomDomain((int) $onlyProfile['id']);
}

header('Content-Type: application/xml; charset=UTF-8');

// Sitemap XML dinamica per Google Search Console — copre tutte le sezioni pubbliche e indicizzabili
// del sito: pagine statiche, ogni profilo attivo con le sue sotto-pagine (solo quelle
// effettivamente raggiungibili: Eventi/Spotify/Podcast/Video solo se applicabili, Menù solo se
// ha piatti attivi, ecc. — stessa logica usata da publicNav() per decidere cosa mostrare), e
// ogni singolo contenuto pubblicato (post blog, aggiornamenti timeline pubblici, eventi, brani).
// Raggiungibile su /sitemap.xml (regola dedicata in .htaccess).

function sitemapUrl(string $loc, ?string $lastmod = null, string $changefreq = 'weekly', string $priority = '0.5'): void {
    global $onlyProfile;
    if ($onlyProfile && $onlyProfile['domain'] !== '') {
        $loc = customDomainUrl($onlyProfile['domain'], $onlyProfile['slug'], substr($loc, strlen(siteUrl('/'))));
    } else {
        // In sitemap vanno gli indirizzi definitivi (senza "www"). Le pagine dei profili con dominio proprio hanno
        // il canonical su quel dominio: stanno nella loro sitemap, non in quella generale.
        $own = preg_replace('#^(https?://)www\.#i', '$1', siteUrl('/'));
        $loc = canonicalUrl($loc);
        if (!str_starts_with($loc, $own)) {
            return;
        }
    }
    echo "<url>\n<loc>" . e($loc) . "</loc>\n";
    if ($lastmod) {
        echo '<lastmod>' . e(date('Y-m-d', strtotime($lastmod))) . "</lastmod>\n";
    }
    echo "<changefreq>{$changefreq}</changefreq>\n<priority>{$priority}</priority>\n</url>\n";
}

$db = getDB();
$privU = privateUserExcludeSql('u') . ($onlyProfile ? ' AND u.id = ' . (int) $onlyProfile['id'] : '');

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
<?php
// Pagine statiche di primo livello — quando il dominio principale reindirizza a un singolo
// profilo (Area Admin → Impostazioni generali), "/" non è più una pagina indicizzabile a sé (è un
// redirect 301) e non va elencata qui: il profilo di destinazione è già incluso, con la sua
// priorità, nel ciclo sui profili qui sotto.
$isSingleProfileMode = (getSiteSetting('home_mode') ?: 'landing') === 'single_profile' && trim(getSiteSetting('single_profile_slug') ?: '') !== '';
if (!$onlyProfile && !$isSingleProfileMode) {
    sitemapUrl(siteUrl('/'), null, 'daily', '1.0');
    sitemapUrl(siteUrl('/register.php'), null, 'monthly', '0.3');
}
if (!$onlyProfile) {
    sitemapUrl(siteUrl('/credits.php'), null, 'yearly', '0.1');
}

// Profili con almeno un piatto attivo nel menù — unico modo per sapere se /slug/menu è
// davvero raggiungibile (stessa condizione di menuHasItems(), qui in blocco per tutti i profili
// invece di una query per profilo).
$menuOwners = [];
foreach ($db->query('SELECT DISTINCT user_id FROM menu_items WHERE is_active = 1')->fetchAll() as $r) {
    $menuOwners[(int) $r['user_id']] = true;
}

$stmt = $db->query("SELECT u.id, u.slug, u.account_type, p.spotify_artist_id, p.spotify_show_id, p.youtube_channel_id, p.updated_at
    FROM users u JOIN profiles p ON p.user_id = u.id
    WHERE u.is_active = 1{$privU}");
foreach ($stmt->fetchAll() as $p) {
    $slug = $p['slug'];
    $isBandOrLabel = in_array($p['account_type'], ['band', 'label'], true);

    sitemapUrl(siteUrl('/' . $slug), $p['updated_at'], 'weekly', '0.8');
    sitemapUrl(siteUrl('/' . $slug . '/timeline'), null, 'daily', '0.7');
    sitemapUrl(siteUrl('/' . $slug . '/blog'), null, 'weekly', '0.6');
    sitemapUrl(siteUrl('/' . $slug . '/brani'), null, 'weekly', '0.5');
    sitemapUrl(siteUrl('/' . $slug . '/contatti'), null, 'yearly', '0.3');

    if ($isBandOrLabel) {
        sitemapUrl(siteUrl('/' . $slug . '/eventi'), null, 'weekly', '0.6');
    }
    if (!empty($menuOwners[(int) $p['id']])) {
        sitemapUrl(siteUrl('/' . $slug . '/menu'), null, 'weekly', '0.6');
    }
    if (hasActiveOffers((int) $p['id'])) {
        sitemapUrl(siteUrl('/' . $slug . '/offerte'), null, 'weekly', '0.6');
    }
    if (hasPublicPhotoContent((int) $p['id'])) {
        sitemapUrl(siteUrl('/' . $slug . '/foto'), null, 'weekly', '0.5');
    }
    if (hasPublicVideos((int) $p['id'])) {
        sitemapUrl(siteUrl('/' . $slug . '/video'), null, 'weekly', '0.5');
    }
    if (hasVisibleServices((int) $p['id'])) {
        sitemapUrl(siteUrl('/' . $slug . '/servizi'), null, 'weekly', '0.5');
    }
    if ($isBandOrLabel && !empty($p['spotify_artist_id'])) {
        sitemapUrl(siteUrl('/' . $slug . '/spotify'), null, 'weekly', '0.5');
    }
    if ($isBandOrLabel && !empty($p['spotify_show_id'])) {
        sitemapUrl(siteUrl('/' . $slug . '/podcast'), null, 'weekly', '0.5');
    }
    if ($isBandOrLabel && !empty($p['youtube_channel_id'])) {
        sitemapUrl(siteUrl('/' . $slug . '/youtube'), null, 'weekly', '0.5');
    }
    if (hasAnyVisibleCheAmo((int) $p['id'], getHiddenNavKeys((int) $p['id']))) {
        sitemapUrl(siteUrl('/' . $slug . '/che-amo'), null, 'monthly', '0.4');
    }
}

// Singoli post del blog (permalink SEO con data)
$stmt = $db->query("SELECT b.slug, b.published_at, u.slug AS user_slug
    FROM blog_posts b JOIN users u ON u.id = b.user_id
    WHERE u.is_active = 1{$privU} AND b.published_at <= NOW()");
foreach ($stmt->fetchAll() as $b) {
    sitemapUrl(siteUrl(blogPostUrl($b['user_slug'], $b)), $b['published_at'], 'monthly', '0.6');
}

// Pagine categoria del blog — solo quelle con almeno un articolo pubblicato, altrimenti Google
// indicizzerebbe pagine vuote senza reale valore per la ricerca organica.
$stmt = $db->query("SELECT DISTINCT c.slug, c.name, u.slug AS user_slug
    FROM blog_categories c
    JOIN users u ON u.id = c.user_id
    JOIN blog_post_categories pc ON pc.category_id = c.id
    JOIN blog_posts b ON b.id = pc.post_id AND b.published_at <= NOW()
    WHERE u.is_active = 1{$privU}");
foreach ($stmt->fetchAll() as $c) {
    sitemapUrl(siteUrl(blogCategoryUrl($c['user_slug'], $c)), null, 'weekly', '0.5');
}

// Singoli eventi
$stmt = $db->query("SELECT e.id, e.created_at, u.slug AS user_slug
    FROM events e JOIN users u ON u.id = e.user_id
    WHERE u.is_active = 1{$privU} AND (e.publish_at IS NULL OR e.publish_at <= NOW())");
foreach ($stmt->fetchAll() as $ev) {
    sitemapUrl(siteUrl('/' . $ev['user_slug'] . '/eventi/' . $ev['id']), $ev['created_at'], 'monthly', '0.5');
}

// Singole offerte speciali — solo quelle davvero attive e valide (stessa condizione usata da
// hasActiveOffers()/offerte.php per decidere la visibilità).
$stmt = $db->query("SELECT so.id, so.created_at, u.slug AS user_slug
    FROM special_offers so JOIN users u ON u.id = so.user_id
    WHERE u.is_active = 1{$privU} AND so.is_active = 1
      AND (so.valid_from IS NULL OR so.valid_from <= NOW()) AND (so.valid_until IS NULL OR so.valid_until >= NOW())");
foreach ($stmt->fetchAll() as $so) {
    sitemapUrl(siteUrl('/' . $so['user_slug'] . '/offerte/' . $so['id']), $so['created_at'], 'weekly', '0.5');
}

// Singoli album fotografici — solo quelli davvero pubblici e già pubblicati.
$stmt = $db->query("SELECT pa.id, pa.created_at, u.slug AS user_slug
    FROM photo_albums pa JOIN users u ON u.id = pa.user_id
    WHERE u.is_active = 1{$privU} AND pa.is_public = 1 AND (pa.publish_at IS NULL OR pa.publish_at <= NOW())");
foreach ($stmt->fetchAll() as $al) {
    sitemapUrl(siteUrl('/' . $al['user_slug'] . '/album/' . $al['id']), $al['created_at'], 'monthly', '0.4');
}

// Singoli servizi — solo quelli davvero pubblici e già pubblicati.
$stmt = $db->query("SELECT sv.id, sv.created_at, u.slug AS user_slug
    FROM services sv JOIN users u ON u.id = sv.user_id
    WHERE u.is_active = 1{$privU} AND sv.is_public = 1 AND (sv.publish_at IS NULL OR sv.publish_at <= NOW())");
foreach ($stmt->fetchAll() as $sv) {
    sitemapUrl(siteUrl('/' . $sv['user_slug'] . '/servizi/' . $sv['id']), $sv['created_at'], 'monthly', '0.4');
}

// Singoli aggiornamenti in timeline — solo quelli davvero pubblici e già pubblicati (stessa
// condizione usata da getTimelineFeedForUsers()/timeline_post.php per decidere la visibilità).
$stmt = $db->query("SELECT tp.id, tp.created_at, u.slug AS user_slug
    FROM timeline_posts tp JOIN users u ON u.id = tp.user_id
    WHERE u.is_active = 1{$privU} AND tp.visibility = 'public' AND (tp.publish_at IS NULL OR tp.publish_at <= NOW())");
foreach ($stmt->fetchAll() as $tp) {
    sitemapUrl(siteUrl('/' . $tp['user_slug'] . '/timeline/' . $tp['id']), $tp['created_at'], 'monthly', '0.5');
}

// Singoli brani (pagina dedicata, condivisibile) — solo quelli davvero pubblici e già pubblicati.
$stmt = $db->query("SELECT f.id, f.created_at, u.slug AS user_slug
    FROM favorite_tracks f JOIN users u ON u.id = f.user_id
    WHERE u.is_active = 1{$privU} AND f.is_public = 1 AND (f.publish_at IS NULL OR f.publish_at <= NOW())");
foreach ($stmt->fetchAll() as $t) {
    sitemapUrl(siteUrl('/' . $t['user_slug'] . '/brani/' . $t['id'] . '/scheda'), $t['created_at'], 'monthly', '0.4');
}

// Singoli video e viaggi — solo quelli pubblici e già pubblicati. Le tabelle possono mancare (migrazione non eseguita).
foreach (['videos' => 'video', 'fan_favorite_trips' => 'viaggi'] as $table => $segment) {
    try {
        $rows = $db->query("SELECT x.id, x.created_at, u.slug AS user_slug
            FROM `{$table}` x JOIN users u ON u.id = x.user_id
            WHERE u.is_active = 1{$privU} AND x.is_public = 1 AND (x.publish_at IS NULL OR x.publish_at <= NOW())")->fetchAll();
    } catch (Throwable $e) {
        continue;
    }
    foreach ($rows as $x) {
        sitemapUrl(siteUrl('/' . $x['user_slug'] . '/' . $segment . '/' . $x['id']), $x['created_at'], 'monthly', '0.4');
    }
}
?>
</urlset>
