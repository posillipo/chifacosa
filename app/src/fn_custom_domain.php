<?php
// Dominio proprio di un profilo (es. gianlucadipietro.it, collegato dal proxy alla pagina /slug).
// Lo usano il feed RSS (feed.php), la sitemap del profilo (sitemap.php?slug=) e canonical/og:url delle pagine
// pubbliche (canonicalUrl()). Email, API, coda social e pulsanti di condivisione restano sul dominio del portale.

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

// Indirizzo da dichiarare a Google (canonical, og:url) per una pagina pubblica: sul dominio proprio del profilo
// se c'è, altrimenti sul portale. Sempre senza "www", perché la versione con "www" reindirizza a quella senza.
function canonicalUrl(string $url): string {
    static $domains = [];
    $root = siteUrl('/');
    if (!str_starts_with($url, $root)) {
        return $url;
    }
    $path = substr($url, strlen($root) - 1);
    $slug = preg_match('#^/([a-zA-Z0-9_-]+)(?=[/?]|$)#', $path, $m) ? $m[1] : '';
    if ($slug !== '' && !array_key_exists($slug, $domains)) {
        $domains[$slug] = '';
        if (profilesHaveCustomDomainColumn()) {
            $st = getDB()->prepare('SELECT p.custom_domain FROM profiles p JOIN users u ON u.id = p.user_id WHERE u.slug = ?');
            $st->execute([$slug]);
            $domains[$slug] = (string) $st->fetchColumn();
        }
    }
    if ($slug !== '' && $domains[$slug] !== '') {
        return customDomainUrl($domains[$slug], $slug, $path);
    }
    return preg_replace('#^(https?://)www\.#i', '$1', $url);
}

// Codice che /slug/verifica-dominio restituisce (api_domain_check.php): serve a controllare che un dominio apra
// proprio quel profilo su questo sito, prima di dichiararlo a Google.
function customDomainCheckCode(string $slug): string {
    return 'cfc-dominio-' . hash_hmac('sha256', 'domain-check|' . strtolower($slug), previewTokenSecret());
}

function customDomainServesProfile(string $domain, string $slug): bool {
    $body = cinemaHttpGet('https://' . $domain . '/verifica-dominio', 8);
    return $body !== null && hash_equals(customDomainCheckCode($slug), trim(substr($body, 0, 200)));
}

// Errore da mostrare se il dominio appena scritto non si può usare, altrimenti null. Un dominio già salvato non si
// ricontrolla; chi amministra il sito può salvarlo comunque (il server potrebbe non raggiungere i propri domini).
function customDomainSaveError(string $domain, array $user, array $profile): ?string {
    if ($domain === '' || $domain === profileCustomDomain((int) $profile['id']) || isSiteAdmin((int) $user['id'])) {
        return null;
    }
    return customDomainServesProfile($domain, (string) $profile['slug']) ? null
        : 'Il dominio ' . $domain . ' non apre ancora questo profilo: va prima collegato al sito da chi lo amministra, poi puoi salvarlo qui.';
}
