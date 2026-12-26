<?php
// Dominio proprio di un profilo (es. gianlucadipietro.it, collegato dal proxy alla pagina /slug).
// Lo usano il feed RSS (feed.php) e la sitemap del profilo (sitemap.php?slug=): canonical e link condivisi restano sul dominio del portale.

function profilesHaveCustomDomainColumn(): bool {
    static $has = null;
    if ($has === null) {
        try {
            $has = (bool) getDB()->query("SHOW COLUMNS FROM profiles LIKE 'custom_domain'")->fetch();
        } catch (Throwable $e) {
            $has = false;
        }
    }
    return $has;
}

// Da quanto scritto dall'utente ("https://www.Esempio.it/") al solo host ("esempio.it"). '' = campo vuoto, null = non valido.
// Il "www." si toglie: il sito porta sempre alla versione senza.
function customDomainNormalize(string $raw): ?string {
    $d = strtolower(trim($raw));
    if ($d === '') {
        return '';
    }
    $d = preg_replace('#^https?://#', '', $d);
    $d = preg_replace('#^www\.#', '', rtrim($d, '/'));
    if (strlen($d) > 190 || !preg_match('/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/', $d)) {
        return null;
    }
    $own = preg_replace('#^www\.#', '', strtolower((string) parse_url(siteUrl('/'), PHP_URL_HOST)));
    return $d === $own ? null : $d;
}

function profileCustomDomain(int $userId): string {
    if (!profilesHaveCustomDomainColumn()) {
        return '';
    }
    $st = getDB()->prepare('SELECT custom_domain FROM profiles WHERE user_id = ?');
    $st->execute([$userId]);
    return (string) $st->fetchColumn();
}

function profileSaveCustomDomain(int $userId, string $domain): void {
    if (profilesHaveCustomDomainColumn()) {
        getDB()->prepare('UPDATE profiles SET custom_domain = ? WHERE user_id = ?')->execute([$domain !== '' ? $domain : null, $userId]);
    }
}

// Indirizzo assoluto per feed e sitemap: sul dominio proprio la parte /slug sparisce (la aggiunge il proxy).
function customDomainUrl(string $domain, string $slug, string $path): string {
    if ($domain === '') {
        return siteUrl($path);
    }
    $path = '/' . ltrim($path, '/');
    if ($path === "/$slug" || str_starts_with($path, "/$slug/")) {
        $path = substr($path, strlen($slug) + 1);
    }
    return 'https://' . $domain . ($path === '' ? '/' : $path);
}

// Indirizzo pubblico della sitemap del profilo, da inviare a Search Console.
function profileSitemapUrl(int $userId, string $slug): string {
    $url = customDomainUrl(profileCustomDomain($userId), $slug, '/' . $slug . '/sitemap.xml');
    return preg_replace('#^(https?://)www\.#i', '$1', $url);
}
