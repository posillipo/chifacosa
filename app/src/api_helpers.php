<?php
// Helper condivisi per l'API pubblica /api/v1/social-posts/* — pensata per script/automazioni
// esterne (non per il browser): autenticazione via header "Authorization: Bearer <token>",
// niente sessione/cookie/CSRF (un token Bearer non viene mai allegato automaticamente dal
// browser, quindi non è soggetto a CSRF come i form con sessione — vedi dashboard_ai_caption.php
// per il pattern opposto, usato invece nella pagina admin di gestione token).

const API_RATE_LIMIT_PER_HOUR = 500;

// IP del chiamante reale: dietro il reverse proxy (Nginx Proxy Manager) REMOTE_ADDR è sempre
// l'IP interno del proxy, va letto X-Forwarded-For — stesso principio già applicato a
// requestScheme() per lo schema http/https.
function apiClientIp(): string {
    $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    if ($forwarded !== '') {
        $parts = explode(',', $forwarded);
        return trim($parts[0]);
    }
    return $_SERVER['REMOTE_ADDR'] ?? '';
}

// Termina la richiesta con una risposta JSON di successo, loggando l'esito reale (status code
// incluso) per l'audit trail — vedi logApiRequest().
function apiRespond(int $httpCode, array $data, ?int $tokenId = null, ?int $userId = null): void {
    logApiRequest($tokenId, $userId, $_SERVER['REQUEST_METHOD'] ?? '', $_SERVER['REQUEST_URI'] ?? '', $httpCode);
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Termina la richiesta con un errore JSON in un formato uniforme, loggando comunque il tentativo
// (autenticato o no) per l'audit trail — vedi logApiRequest().
function apiError(int $httpCode, string $message, ?int $tokenId = null, ?int $userId = null): void {
    logApiRequest($tokenId, $userId, $_SERVER['REQUEST_METHOD'] ?? '', $_SERVER['REQUEST_URI'] ?? '', $httpCode);
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['success' => false, 'error' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function logApiRequest(?int $tokenId, ?int $userId, string $method, string $endpoint, int $statusCode): void {
    $stmt = getDB()->prepare('INSERT INTO api_request_logs (api_token_id, user_id, method, endpoint, status_code, ip_address) VALUES (?,?,?,?,?,?)');
    $stmt->execute([$tokenId, $userId, $method, mb_substr(parse_url($endpoint, PHP_URL_PATH) ?: $endpoint, 0, 200), $statusCode, apiClientIp()]);
}

// Genera un nuovo token API per un profilo: formato sk_{brand}_{32 caratteri casuali}, dove
// {brand} è lo slug del profilo ripulito. Ritorna il token IN CHIARO (mostrato una sola volta a
// chi lo genera) insieme ai dati da salvare — nel database finisce solo l'hash, mai il token.
function generateApiToken(string $slug): array {
    $brand = preg_replace('/[^a-z0-9_]/', '', strtolower(str_replace('-', '_', $slug)));
    $random = bin2hex(random_bytes(16)); // 32 caratteri esadecimali
    $token = 'sk_' . $brand . '_' . $random;
    return [
        'token' => $token,
        'hash' => hash('sha256', $token),
        'prefix' => substr($token, 0, 24) . '…',
    ];
}

// Autentica la richiesta corrente via header Authorization: Bearer — valida il token, controlla
// stato/scadenza, applica il rate limiting (100 richieste/ora per token) e logga la richiesta.
// Termina la richiesta con un errore JSON (e non ritorna) se qualunque controllo fallisce.
// In caso di successo ritorna ['user_id' => ..., 'token_id' => ..., 'slug' => ...] del profilo
// proprietario del token.
function authenticateApiRequest(): array {
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if ($header === '' && function_exists('apache_request_headers')) {
        // Alcune configurazioni PHP-Apache non popolano HTTP_AUTHORIZATION in $_SERVER di
        // default (dipende da mod_php/FastCGI): fallback esplicito.
        $headers = apache_request_headers() ?: [];
        $header = $headers['Authorization'] ?? $headers['authorization'] ?? '';
    }
    if (!preg_match('/^Bearer\s+(sk_[A-Za-z0-9_]+)$/', trim($header), $m)) {
        apiError(401, 'Header Authorization mancante o non nel formato "Bearer sk_...".');
    }
    $token = $m[1];
    $hash = hash('sha256', $token);

    $stmt = getDB()->prepare('SELECT at.id, at.user_id, at.is_active, at.expires_at, at.label, at.mcp_name, u.slug
                              FROM api_tokens at JOIN users u ON u.id = at.user_id
                              WHERE at.token_hash = ?');
    $stmt->execute([$hash]);
    $row = $stmt->fetch();

    if (!$row) {
        apiError(401, 'Token non valido.');
    }
    if (!$row['is_active']) {
        apiError(401, 'Token disattivato.', (int) $row['id'], (int) $row['user_id']);
    }
    if ($row['expires_at'] && strtotime($row['expires_at']) <= time()) {
        apiError(401, 'Token scaduto.', (int) $row['id'], (int) $row['user_id']);
    }

    $tokenId = (int) $row['id'];
    $userId = (int) $row['user_id'];

    $stmt = getDB()->prepare('SELECT COUNT(*) c FROM api_request_logs WHERE api_token_id = ? AND created_at >= NOW() - INTERVAL 1 HOUR');
    $stmt->execute([$tokenId]);
    if ((int) $stmt->fetch()['c'] >= API_RATE_LIMIT_PER_HOUR) {
        apiError(429, 'Limite di ' . API_RATE_LIMIT_PER_HOUR . ' richieste/ora superato per questo token.', $tokenId, $userId);
    }

    getDB()->prepare('UPDATE api_tokens SET last_used_at = NOW() WHERE id = ?')->execute([$tokenId]);

    // Il logging della richiesta vera e propria (con lo status code reale) spetta a chi chiama
    // apiRespond()/apiError() più avanti — qui logghiamo solo quanto serve per il rate limiting,
    // che conta le righe già presenti PRIMA di questa richiesta.
    return ['user_id' => $userId, 'token_id' => $tokenId, 'slug' => $row['slug'], 'token_label' => (string) ($row['mcp_name'] ?: $row['label'])];
}

// Legge e decodifica il body JSON della richiesta corrente. Termina con un errore 400 se il
// corpo non è JSON valido (un oggetto vuoto {} è valido: alcuni endpoint non richiedono campi).
function apiReadJsonBody(): array {
    $raw = file_get_contents('php://input');
    if (trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        apiError(400, 'Corpo della richiesta non è JSON valido.');
    }
    return $data;
}

// Scarica un'immagine da URL esterno e la salva come copertina (stesso trattamento delle foto
// caricate a mano: ricompressa/ridimensionata via compressImageToJpeg, più una miniatura fino a
// 600px come da convenzione del sito — vedi admin_regenerate_thumbs.php). Ritorna
// ['image_path' => ..., 'thumb_path' => ...] o null se il download/salvataggio fallisce. Usa
// cinemaHttpGet()/isSafePublicUrl() (già in uso per il feed Cinema) invece di un whitelist per
// dominio: un whitelist fisso su un solo CDN si aggira/rompe facilmente (basta un redirect o un
// cambio di infrastruttura lato Canva), mentre il controllo SSRF blocca la vera minaccia — che il
// server richieda un indirizzo interno/privato — qualunque sia il dominio di partenza.
// Se l'URL è un file caricato su questo stesso sito (/uploads/...), restituisce il percorso locale:
// così l'immagine si legge dal disco e non dipende dalla rete (il dominio pubblico dal server può non
// risolvere in un indirizzo ammesso, e il download fallisce). Altrimenti null.
function localUploadPathFromUrl(string $url): ?string {
    $p = parse_url($url);
    if (!$p || empty($p['host']) || empty($p['path'])) {
        return null;
    }
    $own = (string) parse_url(siteUrl('/'), PHP_URL_HOST);
    $norm = fn(string $h): string => strtolower(preg_replace('/^www\./i', '', $h));
    if ($own === '' || $norm($p['host']) !== $norm($own)) {
        return null;
    }
    $path = $p['path'];
    if (strpos($path, '/uploads/') !== 0 || strpos($path, '..') !== false) {
        return null;
    }
    $file = '/var/www/html' . $path;
    return is_file($file) ? $file : null;
}

function downloadImageFromUrlAsCover(string $url, string $slug): ?array {
    $local = localUploadPathFromUrl($url);
    $data = $local !== null ? @file_get_contents($local) : cinemaHttpGet($url, 20);
    if ($data === null || strlen($data) < 100 || strlen($data) > 15 * 1024 * 1024) {
        return null;
    }
    $jpeg = compressImageToJpeg($data);
    if ($jpeg === null) {
        return null;
    }
    $dir = '/var/www/html/uploads/images/' . $slug;
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $fname = bin2hex(random_bytes(6)) . '.jpg';
    if (file_put_contents($dir . '/' . $fname, $jpeg) === false) {
        return null;
    }
    $imagePath = 'uploads/images/' . $slug . '/' . $fname;

    $thumbPath = null;
    $img = @imagecreatefromstring($jpeg);
    if ($img !== false) {
        $width = imagesx($img);
        $height = imagesy($img);
        $maxDim = 600;
        $scale = min(1, $maxDim / max($width, $height));
        $newWidth = max(1, (int) round($width * $scale));
        $newHeight = max(1, (int) round($height * $scale));
        $resized = imagecreatetruecolor($newWidth, $newHeight);
        imagecopyresampled($resized, $img, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        imagedestroy($img);
        $thumbFname = 'thumb_' . bin2hex(random_bytes(6)) . '.jpg';
        if (imagejpeg($resized, $dir . '/' . $thumbFname, 82)) {
            $thumbPath = 'uploads/images/' . $slug . '/' . $thumbFname;
        }
        imagedestroy($resized);
    }

    return ['image_path' => $imagePath, 'thumb_path' => $thumbPath];
}

// Converte un DATETIME salvato (nel fuso del server, UTC) in ISO 8601 nel fuso Europe/Rome — le
// risposte dell'API mostrano sempre le date in questo fuso, come dalla nota "Timezone: Europe/Rome"
// della specifica, indipendentemente da come il server è configurato internamente.
// Come new DateTime(), ma rifiuta le date che non esistono (31 febbraio), che PHP sposterebbe in
// silenzio a un altro giorno. Lancia un'eccezione, come new DateTime() con un testo non valido.
function apiParseDate(string $raw): DateTime {
    $dt = new DateTime($raw);
    $err = DateTime::getLastErrors();
    if ($err !== false && ($err['warning_count'] > 0 || $err['error_count'] > 0)) {
        throw new InvalidArgumentException('Data inesistente: ' . $raw);
    }
    return $dt;
}

function apiFormatDateTimeRome(?string $datetime): ?string {
    if (!$datetime) {
        return null;
    }
    $dt = new DateTime($datetime, new DateTimeZone(date_default_timezone_get()));
    $dt->setTimezone(new DateTimeZone('Europe/Rome'));
    return $dt->format(DateTime::ATOM);
}

// Deriva lo status "logico" (draft/scheduled/published) usato dall'API dalle colonne esistenti
// di timeline_posts (visibility + publish_at) — non serve una colonna status a parte, la
// combinazione delle due è già sufficiente e coerente con come il resto del sito già interpreta
// questi due campi (vedi WHERE in getTimelineFeedForUsers() e timeline_post.php).
function apiDerivePostStatus(array $post): string {
    // Bozza e "Solo io" non sono pubblici: per chi legge via API sono entrambi "draft".
    if (($post['visibility'] ?? 'public') !== 'public') {
        return 'draft';
    }
    if (!empty($post['publish_at']) && strtotime($post['publish_at']) > time()) {
        return 'scheduled';
    }
    return 'published';
}

// Trasforma una riga di timeline_posts nella forma esposta dall'API pubblica.
function apiSerializePost(array $post, string $slug): array {
    return [
        'id' => (int) $post['id'],
        'author' => $post['created_by'] ?? null,
        'title' => $post['title'] ?? null,
        'description' => $post['testo'] ?? null,
        'image_url' => $post['image_path'] ? siteUrl('/' . $post['image_path']) : null,
        // Tutte le foto del post, copertina compresa, nell'ordine del carosello.
        'image_urls' => array_map(fn($p) => siteUrl('/' . $p), array_merge($post['image_path'] ? [$post['image_path']] : [], getTimelinePostPhotos((int) $post['id']))),
        'hashtags' => $post['hashtags'] ?? null,
        'call_to_action' => $post['call_to_action'] ?? null,
        'redirect_link' => $post['redirect_link'] ?? null,
        'status' => apiDerivePostStatus($post),
        'visibility' => $post['visibility'] ?? 'public',
        'publication_date' => apiFormatDateTimeRome($post['publish_at'] ?? null),
        'source' => $post['source'] ?? 'dashboard',
        'created_at' => apiFormatDateTimeRome($post['created_at'] ?? null),
        'url' => siteUrl('/' . $slug . '/timeline/' . (int) $post['id']),
    ];
}

// Valida e normalizza il payload JSON di create/update per un social post. $partial=true per PUT
// (tutti i campi opzionali, solo quelli presenti vengono validati/aggiornati). Ritorna
// ['error' => string|null, 'values' => [...]] — 'values' contiene solo le chiavi effettivamente
// fornite (utile per un UPDATE parziale che non deve toccare i campi non inclusi nel payload).
const TIMELINE_MAX_PHOTOS = 10; // come nel composer della dashboard

// Elenco di URL di foto per un post Timeline: ['error' => string|null, 'urls' => string[]].
function apiValidateTimelineImageUrls($raw): array {
    if (!is_array($raw)) {
        return ['error' => 'Il campo "image_urls" deve essere un elenco di URL.', 'urls' => []];
    }
    $urls = [];
    foreach ($raw as $u) {
        $u = is_string($u) ? trim($u) : '';
        if ($u === '' || !filter_var($u, FILTER_VALIDATE_URL) || !isSafePublicUrl($u)) {
            return ['error' => 'Il campo "image_urls" contiene un URL pubblico non valido: ' . mb_substr($u, 0, 200), 'urls' => []];
        }
        $urls[] = $u;
    }
    $urls = array_values(array_unique($urls));
    return count($urls) > TIMELINE_MAX_PHOTOS
        ? ['error' => 'Un post può avere al massimo ' . TIMELINE_MAX_PHOTOS . ' foto.', 'urls' => []]
        : ['error' => null, 'urls' => $urls];
}

// Scarica le foto nell'ordine dato: 'photos' (image_path, thumb_path) e 'failed' (URL non scaricati).
function apiDownloadTimelinePhotos(array $urls, string $slug): array {
    $out = ['photos' => [], 'failed' => []];
    foreach ($urls as $u) {
        $d = downloadImageFromUrlAsCover($u, $slug);
        if ($d === null) {
            $out['failed'][] = $u;
        } else {
            $out['photos'][] = $d;
        }
    }
    return $out;
}

// Accoda foto al carosello del post (la copertina resta su timeline_posts.image_path).
function apiAppendTimelinePhotos(int $postId, array $paths): void {
    $st = getDB()->prepare('SELECT COALESCE(MAX(sort_order), -1) + 1 FROM timeline_post_photos WHERE post_id = ?');
    $st->execute([$postId]);
    $order = (int) $st->fetchColumn();
    $ins = getDB()->prepare('INSERT INTO timeline_post_photos (post_id, image_path, sort_order) VALUES (?,?,?)');
    foreach ($paths as $p) {
        $ins->execute([$postId, $p, $order++]);
    }
}

function apiValidateSocialPostPayload(array $data, bool $partial): array {
    $values = [];

    if (array_key_exists('title', $data)) {
        $title = trim((string) $data['title']);
        if (mb_strlen($title) > 100) {
            return ['error' => 'Il campo "title" supera i 100 caratteri consentiti.', 'values' => []];
        }
        $values['title'] = $title !== '' ? $title : null;
    }
    if (array_key_exists('description', $data)) {
        $values['testo'] = trim((string) $data['description']) ?: null;
    }
    if (array_key_exists('hashtags', $data)) {
        $hashtags = trim((string) $data['hashtags']);
        if (mb_strlen($hashtags) > 300) {
            return ['error' => 'Il campo "hashtags" supera i 300 caratteri consentiti.', 'values' => []];
        }
        $values['hashtags'] = $hashtags !== '' ? $hashtags : null;
    }
    if (array_key_exists('call_to_action', $data)) {
        $cta = trim((string) $data['call_to_action']);
        if (mb_strlen($cta) > 200) {
            return ['error' => 'Il campo "call_to_action" supera i 200 caratteri consentiti.', 'values' => []];
        }
        $values['call_to_action'] = $cta !== '' ? $cta : null;
    }
    if (array_key_exists('redirect_link', $data)) {
        $redirectLink = trim((string) $data['redirect_link']);
        if ($redirectLink !== '' && !filter_var($redirectLink, FILTER_VALIDATE_URL)) {
            return ['error' => 'Il campo "redirect_link" non è un URL valido.', 'values' => []];
        }
        $values['redirect_link'] = $redirectLink !== '' ? $redirectLink : null;
    }

    if (array_key_exists('image_url', $data) && trim((string) $data['image_url']) !== '') {
        $imageUrl = trim((string) $data['image_url']);
        if (!filter_var($imageUrl, FILTER_VALIDATE_URL) || !isSafePublicUrl($imageUrl)) {
            return ['error' => 'Il campo "image_url" non è un URL pubblico valido.', 'values' => []];
        }
        $values['image_url'] = $imageUrl;
    }
    if (array_key_exists('image_urls', $data)) {
        $check = apiValidateTimelineImageUrls($data['image_urls']);
        if ($check['error'] !== null) {
            return ['error' => $check['error'], 'values' => []];
        }
        // image_url, se c'è, è la prima foto; niente doppioni.
        $urls = array_values(array_unique(array_merge(isset($values['image_url']) ? [$values['image_url']] : [], $check['urls'])));
        if (count($urls) > TIMELINE_MAX_PHOTOS) {
            return ['error' => 'Un post può avere al massimo ' . TIMELINE_MAX_PHOTOS . ' foto.', 'values' => []];
        }
        if ($urls) {
            $values['image_urls'] = $urls;
            unset($values['image_url']);
        }
    }

    $publishAt = null;
    $hasPublicationDate = array_key_exists('publication_date', $data) && trim((string) $data['publication_date']) !== '';
    if ($hasPublicationDate) {
        try {
            $dt = apiParseDate((string) $data['publication_date']);
            $dt->setTimezone(new DateTimeZone(date_default_timezone_get()));
            $publishAt = $dt->format('Y-m-d H:i:s');
        } catch (Exception $e) {
            return ['error' => 'Il campo "publication_date" non è una data valida (usa il formato ISO 8601, es. 2026-09-24T08:00:00+02:00).', 'values' => []];
        }
    }

    $status = array_key_exists('status', $data) ? trim((string) $data['status']) : null;
    if ($status !== null && !in_array($status, ['draft', 'scheduled', 'published'], true)) {
        return ['error' => 'Il campo "status" deve essere uno tra draft, scheduled, published.', 'values' => []];
    }
    if ($status === null && !$partial) {
        // Creazione senza "status" esplicito: dedotto dalla data di pubblicazione, come nel form
        // della dashboard (dashboard_post.php) quando si programma una pubblicazione futura.
        $status = ($hasPublicationDate && strtotime($publishAt) > time()) ? 'scheduled' : 'published';
    }
    if ($status === 'scheduled' && (!$hasPublicationDate || strtotime($publishAt) <= time())) {
        return ['error' => 'status "scheduled" richiede un "publication_date" nel futuro.', 'values' => []];
    }

    if ($status !== null) {
        $values['visibility'] = $status === 'draft' ? 'draft' : 'public';
        if ($hasPublicationDate) {
            $values['publish_at'] = $status === 'published' && strtotime($publishAt) <= time() ? null : $publishAt;
        } elseif (!$partial || $status === 'published') {
            // "published" senza data vuol dire subito visibile: si toglie anche una vecchia data futura.
            $values['publish_at'] = null;
        }
    } elseif ($hasPublicationDate) {
        $values['publish_at'] = $publishAt;
    }

    if (!$partial) {
        $hasAnyContent = !empty($values['title']) || !empty($values['testo']) || !empty($values['image_url']) || !empty($values['image_urls']);
        if (!$hasAnyContent) {
            return ['error' => 'Fornisci almeno uno tra "title", "description", "image_url" o "image_urls".', 'values' => []];
        }
    }

    return ['error' => null, 'values' => $values];
}

// Deriva lo status "logico" (scheduled/published) di un articolo blog dalla sola colonna
// published_at — a differenza di timeline_posts, blog_posts non ha una colonna visibility: non
// esiste un concetto di "draft" per il blog (stessa scelta già fatta in dashboard_blog_edit.php),
// solo "pubblicato subito" o "programmato per il futuro".
function apiDeriveBlogPostStatus(array $post): string {
    // Bozza: nessuna data di pubblicazione (published_at NULL).
    if (empty($post['published_at'])) {
        return 'draft';
    }
    if (strtotime($post['published_at']) > time()) {
        return 'scheduled';
    }
    return 'published';
}

// Trasforma una riga di blog_posts nella forma esposta dall'API pubblica.
function apiSerializeBlogPost(array $post, string $slug): array {
    return [
        'id' => (int) $post['id'],
        'author' => $post['created_by'] ?? null,
        'title' => $post['title'],
        'content' => $post['content'],
        'excerpt' => $post['excerpt'],
        'tags' => $post['tags'],
        'categories' => array_column(getBlogPostCategories((int) $post['id']), 'name'),
        'cover_image_url' => $post['cover_path'] ? siteUrl('/' . $post['cover_path']) : null,
        // Se presente, la copertina è un video e cover_image_url è il suo fotogramma di anteprima.
        'cover_video_url' => !empty($post['cover_video_path']) ? siteUrl('/' . $post['cover_video_path']) : null,
        'status' => apiDeriveBlogPostStatus($post),
        'publication_date' => apiFormatDateTimeRome($post['published_at'] ?? null),
        'creation_date' => apiFormatDateTimeRome($post['created_at'] ?? null),
        'include_in_feed' => (bool) ((int) ($post['in_feed'] ?? 1)),
        'url' => siteUrl(blogPostUrl($slug, $post)),
    ];
}

// Trova o crea (per nome, non case-sensitive sul confronto) le categorie di un profilo — un
// chiamante API non può conoscere gli ID interni delle categorie, quindi accetta nomi liberi
// esattamente come farebbe compilando le checkbox in dashboard_blog_new.php, con la differenza
// che una categoria non ancora esistente viene creata al volo invece di essere ignorata.
function apiResolveOrCreateBlogCategories(int $userId, array $names): array {
    $ids = [];
    foreach ($names as $name) {
        $name = trim((string) $name);
        if ($name === '') {
            continue;
        }
        $stmt = getDB()->prepare('SELECT id FROM blog_categories WHERE user_id = ? AND name = ?');
        $stmt->execute([$userId, $name]);
        $row = $stmt->fetch();
        if ($row) {
            $ids[] = (int) $row['id'];
            continue;
        }
        $catSlug = generateUniqueBlogCategorySlug($userId, $name);
        $ins = getDB()->prepare('INSERT INTO blog_categories (user_id, name, slug) VALUES (?,?,?)');
        $ins->execute([$userId, $name, $catSlug]);
        $ids[] = (int) getDB()->lastInsertId();
    }
    return array_values(array_unique($ids));
}

// Valida e normalizza il payload JSON di create/update per un articolo blog. $partial=true per
// PUT (tutti i campi opzionali, solo quelli presenti vengono validati/aggiornati) — stesso
// principio di apiValidateSocialPostPayload(). 'categories' resta un elenco di nomi grezzi (non
// ancora risolto in ID: lo fa apiResolveOrCreateBlogCategories(), che serve anche in update dove
// va rifatto DOPO aver caricato l'articolo esistente).
function apiValidateBlogPostPayload(array $data, bool $partial): array {
    $values = [];

    if (array_key_exists('title', $data)) {
        $title = trim((string) $data['title']);
        if (mb_strlen($title) > 200) {
            return ['error' => 'Il campo "title" supera i 200 caratteri consentiti.', 'values' => []];
        }
        if (!$partial && $title === '') {
            return ['error' => 'Il campo "title" è obbligatorio.', 'values' => []];
        }
        if ($partial && $title === '') {
            return ['error' => 'Il campo "title" non può essere svuotato.', 'values' => []];
        }
        $values['title'] = $title;
    }
    if (array_key_exists('content', $data)) {
        $content = trim((string) $data['content']);
        if (!$partial && $content === '') {
            return ['error' => 'Il campo "content" è obbligatorio.', 'values' => []];
        }
        if ($partial && $content === '') {
            return ['error' => 'Il campo "content" non può essere svuotato.', 'values' => []];
        }
        $values['content'] = $content;
    }
    if (array_key_exists('tags', $data)) {
        $tagsRaw = trim((string) $data['tags']);
        if (mb_strlen($tagsRaw) > 300) {
            return ['error' => 'Il campo "tags" supera i 300 caratteri consentiti.', 'values' => []];
        }
        $tags = $tagsRaw !== '' ? implode(', ', array_filter(array_map('trim', explode(',', $tagsRaw)), fn ($t) => $t !== '')) : null;
        $values['tags'] = $tags ?: null;
    }
    if (array_key_exists('categories', $data)) {
        if (!is_array($data['categories'])) {
            return ['error' => 'Il campo "categories" deve essere un elenco di nomi.', 'values' => []];
        }
        $values['categories'] = $data['categories'];
    }

    if (array_key_exists('image_url', $data) && trim((string) $data['image_url']) !== '') {
        $imageUrl = trim((string) $data['image_url']);
        if (!filter_var($imageUrl, FILTER_VALIDATE_URL) || !isSafePublicUrl($imageUrl)) {
            return ['error' => 'Il campo "image_url" non è un URL pubblico valido.', 'values' => []];
        }
        $values['image_url'] = $imageUrl;
    }

    // Copertina: immagine OPPURE video, non entrambi.
    if (array_key_exists('cover_video_url', $data) && trim((string) $data['cover_video_url']) !== '') {
        $videoUrl = trim((string) $data['cover_video_url']);
        if (!filter_var($videoUrl, FILTER_VALIDATE_URL) || !isSafePublicUrl($videoUrl)) {
            return ['error' => 'Il campo "cover_video_url" non è un URL pubblico valido.', 'values' => []];
        }
        if (isset($values['image_url'])) {
            return ['error' => 'Un articolo può avere un\'immagine di copertina ("image_url") oppure un video ("cover_video_url"), non entrambi.', 'values' => []];
        }
        $values['cover_video_url'] = $videoUrl;
    }

    if (array_key_exists('publication_date', $data) && trim((string) $data['publication_date']) !== '') {
        try {
            $dt = apiParseDate((string) $data['publication_date']);
            $dt->setTimezone(new DateTimeZone(date_default_timezone_get()));
            $values['published_at'] = $dt->format('Y-m-d H:i:s');
        } catch (Exception $e) {
            return ['error' => 'Il campo "publication_date" non è una data valida (usa il formato ISO 8601, es. 2026-09-24T08:00:00+02:00).', 'values' => []];
        }
    }

    // status: 'draft' salva come bozza (nessuna data, nessuna notifica né social); 'published' pubblica.
    if (array_key_exists('status', $data) && trim((string) $data['status']) !== '') {
        $st = trim((string) $data['status']);
        if (!in_array($st, ['draft', 'published'], true)) {
            return ['error' => 'Il campo "status" accetta solo "draft" (bozza) o "published".', 'values' => []];
        }
        $values['status'] = $st;
        if ($st === 'draft') {
            $values['published_at'] = null;
        }
    }

    // Stesso meccanismo già esposto per Timeline/Che Amo lato dashboard (checkbox "Includi nel
    // Feed"): un articolo può restare pubblico sul sito senza comparire anche nel feed RSS letto
    // dalle automazioni social — vedi getTimelineFeedForUsers() e blog_posts.in_feed.
    if (array_key_exists('include_in_feed', $data)) {
        $values['in_feed'] = !empty($data['include_in_feed']) ? 1 : 0;
    }

    return ['error' => null, 'values' => $values];
}

// Trasforma una riga di events nella forma esposta dall'API pubblica.
function apiSerializeEvent(array $event, string $slug): array {
    return [
        'id' => (int) $event['id'],
        'author' => $event['created_by'] ?? null,
        'title' => $event['title'],
        'venue' => $event['venue'],
        'city' => $event['city'],
        'provincia' => $event['provincia'] ?? null,
        'event_date' => apiFormatDateTimeRome($event['event_date'] ?? null),
        'ticket_url' => $event['ticket_url'],
        'description' => $event['description'],
        'is_perpetual' => (bool) $event['is_perpetual'],
        'recurrence' => $event['recurrence'],
        'accepts_reservations' => (bool) $event['accepts_reservations'],
        'publish_at' => apiFormatDateTimeRome($event['publish_at'] ?? null),
        'cover_image_url' => $event['cover_path'] ? siteUrl('/' . $event['cover_path']) : null,
        'url' => siteUrl('/' . $slug . '/eventi/' . (int) $event['id']),
    ];
}

// Valida e normalizza il payload JSON di create/update per un evento. $partial=true per PUT
// (tutti i campi opzionali, solo quelli presenti vengono validati/aggiornati) — stesso principio
// di apiValidateBlogPostPayload(). "publish_at" opzionale: se impostato, l'evento resta nascosto
// dalle pagine pubbliche fino a quella data; "event_date" è quando si terrà.
function apiValidateEventPayload(array $data, bool $partial): array {
    $values = [];

    if (array_key_exists('title', $data)) {
        $title = trim((string) $data['title']);
        if (mb_strlen($title) > 150) {
            return ['error' => 'Il campo "title" supera i 150 caratteri consentiti.', 'values' => []];
        }
        if (!$partial && $title === '') {
            return ['error' => 'Il campo "title" è obbligatorio.', 'values' => []];
        }
        if ($partial && $title === '') {
            return ['error' => 'Il campo "title" non può essere svuotato.', 'values' => []];
        }
        $values['title'] = $title;
    }
    if (array_key_exists('venue', $data)) {
        $venue = trim((string) $data['venue']);
        if (mb_strlen($venue) > 150) {
            return ['error' => 'Il campo "venue" supera i 150 caratteri consentiti.', 'values' => []];
        }
        $values['venue'] = $venue !== '' ? $venue : null;
    }
    if (array_key_exists('city', $data)) {
        $city = trim((string) $data['city']);
        if (mb_strlen($city) > 100) {
            return ['error' => 'Il campo "city" supera i 100 caratteri consentiti.', 'values' => []];
        }
        $values['city'] = $city !== '' ? $city : null;
    }
    if (array_key_exists('provincia', $data)) {
        $provincia = trim((string) $data['provincia']);
        if (mb_strlen($provincia) > 100) {
            return ['error' => 'Il campo "provincia" supera i 100 caratteri consentiti.', 'values' => []];
        }
        $values['provincia'] = $provincia !== '' ? $provincia : null;
    }
    if (array_key_exists('ticket_url', $data)) {
        $ticketUrl = trim((string) $data['ticket_url']);
        if ($ticketUrl !== '' && !filter_var($ticketUrl, FILTER_VALIDATE_URL)) {
            return ['error' => 'Il campo "ticket_url" non è un URL valido.', 'values' => []];
        }
        $values['ticket_url'] = $ticketUrl !== '' ? $ticketUrl : null;
    }
    if (array_key_exists('description', $data)) {
        $values['description'] = trim((string) $data['description']) ?: null;
    }
    if (array_key_exists('is_perpetual', $data)) {
        $values['is_perpetual'] = !empty($data['is_perpetual']) ? 1 : 0;
    }
    if (array_key_exists('recurrence', $data)) {
        $recurrence = (string) $data['recurrence'];
        if (!in_array($recurrence, ['none', 'weekdays', 'weekend'], true)) {
            return ['error' => 'Il campo "recurrence" deve essere uno tra none, weekdays, weekend.', 'values' => []];
        }
        $values['recurrence'] = $recurrence;
    }
    if (array_key_exists('accepts_reservations', $data)) {
        $values['accepts_reservations'] = !empty($data['accepts_reservations']) ? 1 : 0;
    }
    if (array_key_exists('image_url', $data) && trim((string) $data['image_url']) !== '') {
        $imageUrl = trim((string) $data['image_url']);
        if (!filter_var($imageUrl, FILTER_VALIDATE_URL) || !isSafePublicUrl($imageUrl)) {
            return ['error' => 'Il campo "image_url" non è un URL pubblico valido.', 'values' => []];
        }
        $values['image_url'] = $imageUrl;
    }

    if (array_key_exists('publish_at', $data)) {
        $raw = trim((string) $data['publish_at']);
        if ($raw === '' || $raw === 'null') {
            $values['publish_at'] = null;
        } else {
            try {
                $dt = apiParseDate($raw);
                $dt->setTimezone(new DateTimeZone(date_default_timezone_get()));
                $values['publish_at'] = $dt->format('Y-m-d H:i:s');
            } catch (Exception $e) {
                return ['error' => 'Il campo "publish_at" non è una data valida (usa il formato ISO 8601, es. 2026-10-01T09:00:00+02:00).', 'values' => []];
            }
        }
    }

    if (array_key_exists('event_date', $data) && trim((string) $data['event_date']) !== '') {
        try {
            $dt = apiParseDate((string) $data['event_date']);
            $dt->setTimezone(new DateTimeZone(date_default_timezone_get()));
            $values['event_date'] = $dt->format('Y-m-d H:i:s');
        } catch (Exception $e) {
            return ['error' => 'Il campo "event_date" non è una data valida (usa il formato ISO 8601, es. 2026-09-24T21:00:00+02:00).', 'values' => []];
        }
    } elseif ($partial && array_key_exists('event_date', $data)) {
        return ['error' => 'Il campo "event_date" non può essere svuotato.', 'values' => []];
    }

    return ['error' => null, 'values' => $values];
}

// Trasforma una riga di links (link_type='film', vedi syncCinemaFilms()) nella forma esposta
// dall'API pubblica di sola lettura /api/v1/cinema-films/list — usata per capire quali film sono
// stati aggiunti di recente (added_at) e creare un post Timeline/Blog per ciascuno.
function apiSerializeCinemaFilm(array $link): array {
    return [
        'id' => $link['external_ref'],
        'title' => $link['label'],
        'film_url' => $link['url'],
        'cover_image_url' => $link['cover_path'] ? siteUrl('/' . $link['cover_path']) : null,
        'added_at' => apiFormatDateTimeRome($link['created_at'] ?? null),
        // Data (Y-m-d, Europe/Rome) della prima proiezione; null se il feed non ne indica.
        'first_screening_date' => !empty($link['first_screening_date']) ? (string) $link['first_screening_date'] : null,
        'last_screening_date' => !empty($link['last_screening_date']) ? (string) $link['last_screening_date'] : null,
    ];
}

// ---------------------------------------------------------------------------------------------
// "Primo Piano" (/api/v1/pinned-items/*): elementi fissati in cima alla Timeline pubblica, stessa
// gestione già offerta da dashboard_featured.php — vedi PINNABLE_CONTENT_TYPES, getPinnedItemsForUser(),
// searchPinnableContent(), pinContentItem(), unpinContentItem() e movePinnedItem() in functions.php.
// ---------------------------------------------------------------------------------------------

// Una cover può già essere un URL assoluto (es. artist_image di Spotify) o un path locale — stesso
// controllo già usato in dashboard_featured.php.
function apiPinnedItemCoverUrl(?string $cover): ?string {
    if (!$cover) {
        return null;
    }
    return str_starts_with($cover, 'http') ? $cover : siteUrl('/' . $cover);
}

// $item è un elemento restituito da getPinnedItemsForUser() (ha già 'pin_id').
function apiSerializePinnedItem(array $item): array {
    return [
        'pin_id' => (int) $item['pin_id'],
        'content_type' => $item['tipo'],
        'content_id' => (int) $item['id'],
        'label' => PINNABLE_CONTENT_TYPES[$item['tipo']]['label'] ?? $item['tipo'],
        'title' => $item['titolo'],
        'cover_image_url' => apiPinnedItemCoverUrl($item['cover']),
        'url' => siteUrl($item['url']),
    ];
}

// $r è un elemento restituito da searchPinnableContent() (niente 'pin_id', ma 'pinned' booleano).
function apiSerializePinnableSearchResult(array $r): array {
    return [
        'content_type' => $r['tipo'],
        'content_id' => (int) $r['id'],
        'label' => $r['label'],
        'title' => $r['titolo'],
        'cover_image_url' => apiPinnedItemCoverUrl($r['cover']),
        'url' => siteUrl($r['url']),
        'already_pinned' => (bool) $r['pinned'],
    ];
}

// ---------------------------------------------------------------------------------------------
// Bacheca condivisa tra AI e direttore (/api/v1/board/*): messaggi, brief e consegne scambiati tra
// più assistenti (Claude, Grok, Manus, ...) e la persona che dirige il lavoro. Vive nello stesso
// profilo/token delle altre risorse. "author" e "recipient" sono etichette libere (slug), NON
// identità autenticate: un token API identifica il profilo, non quale AI lo sta usando.
// ---------------------------------------------------------------------------------------------

const BOARD_MESSAGE_TYPES = ['brief', 'delivery', 'review', 'note'];
const BOARD_STATUSES = ['open', 'in_progress', 'delivered', 'awaiting_approval', 'approved', 'rework', 'closed'];
const BOARD_REF_TYPES = ['blog_post', 'social_post', 'event'];
const BOARD_BODY_MAX_CHARS = 20000;

function apiSerializeBoardMessage(array $m): array {
    return [
        'id' => (int) $m['id'],
        'thread_id' => $m['thread_id'] !== null ? (int) $m['thread_id'] : null,
        'reply_to_id' => $m['reply_to_id'] !== null ? (int) $m['reply_to_id'] : null,
        'author' => $m['author'],
        'recipient' => $m['recipient'],
        'type' => $m['message_type'],
        'status' => $m['status'],
        'title' => $m['title'] ?? null,
        'body' => $m['body'],
        'sector_id' => isset($m['sector_id']) ? (int) $m['sector_id'] : null,
        'recurrence' => $m['recurrence'] ?? 'none',
        'ref_type' => $m['ref_type'],
        'ref_id' => $m['ref_id'] !== null ? (int) $m['ref_id'] : null,
        'created_at' => apiFormatDateTimeRome($m['created_at'] ?? null),
        'updated_at' => apiFormatDateTimeRome($m['updated_at'] ?? null),
    ];
}

// Etichetta di un autore/destinatario: slug minuscolo (es. "claude", "grok", "manus", "direttore"),
// oppure "all" come destinatario per un messaggio rivolto a tutti.
function apiNormalizeBoardActor(string $value): ?string {
    $v = strtolower(trim($value));
    return preg_match('/^[a-z0-9_-]{2,30}$/', $v) ? $v : null;
}

// Valida e normalizza il payload di create/update di un messaggio. $partial=true per PUT: solo
// status, recipient, body e il riferimento al contenuto sono modificabili — autore, tipo e
// thread restano quelli originali (la bacheca è un registro, non si riscrive la storia).
function apiValidateBoardPayload(array $data, bool $partial): array {
    $values = [];

    if (!$partial) {
        $author = apiNormalizeBoardActor((string) ($data['author'] ?? ''));
        if ($author === null) {
            return ['error' => 'Il campo "author" è obbligatorio: 2-30 caratteri tra lettere minuscole, numeri, "-" e "_" (es. claude, grok, manus, direttore).', 'values' => []];
        }
        $values['author'] = $author;

        $type = (string) ($data['type'] ?? 'note');
        if (!in_array($type, BOARD_MESSAGE_TYPES, true)) {
            return ['error' => 'Il campo "type" deve essere uno tra ' . implode(', ', BOARD_MESSAGE_TYPES) . '.', 'values' => []];
        }
        $values['message_type'] = $type;

        if (array_key_exists('reply_to_id', $data) && $data['reply_to_id'] !== null) {
            if (!is_int($data['reply_to_id']) || $data['reply_to_id'] <= 0) {
                return ['error' => 'Il campo "reply_to_id" deve essere l\'ID numerico di un messaggio esistente.', 'values' => []];
            }
            $values['reply_to_id'] = $data['reply_to_id'];
        }
    }

    if (array_key_exists('recipient', $data)) {
        $recipient = apiNormalizeBoardActor((string) $data['recipient']);
        if ($recipient === null) {
            return ['error' => 'Il campo "recipient" non è valido: usa un\'etichetta come "claude", "grok", "manus", "direttore" oppure "all".', 'values' => []];
        }
        $values['recipient'] = $recipient;
    }

    if (array_key_exists('status', $data)) {
        $status = (string) $data['status'];
        if (!in_array($status, BOARD_STATUSES, true)) {
            return ['error' => 'Il campo "status" deve essere uno tra ' . implode(', ', BOARD_STATUSES) . '.', 'values' => []];
        }
        $values['status'] = $status;
    }

    if (array_key_exists('body', $data)) {
        $body = trim((string) $data['body']);
        if ($body === '') {
            return ['error' => 'Il campo "body" non può essere vuoto.', 'values' => []];
        }
        if (mb_strlen($body) > BOARD_BODY_MAX_CHARS) {
            return ['error' => 'Il campo "body" supera i ' . BOARD_BODY_MAX_CHARS . ' caratteri consentiti.', 'values' => []];
        }
        $values['body'] = $body;
    } elseif (!$partial) {
        return ['error' => 'Il campo "body" è obbligatorio.', 'values' => []];
    }

    $hasRefType = array_key_exists('ref_type', $data) && $data['ref_type'] !== null;
    $hasRefId = array_key_exists('ref_id', $data) && $data['ref_id'] !== null;
    if ($hasRefType || $hasRefId) {
        if (!$hasRefType || !$hasRefId) {
            return ['error' => '"ref_type" e "ref_id" vanno indicati insieme.', 'values' => []];
        }
        if (!in_array($data['ref_type'], BOARD_REF_TYPES, true)) {
            return ['error' => 'Il campo "ref_type" deve essere uno tra ' . implode(', ', BOARD_REF_TYPES) . '.', 'values' => []];
        }
        if (!is_int($data['ref_id']) || $data['ref_id'] <= 0) {
            return ['error' => 'Il campo "ref_id" deve essere l\'ID numerico del contenuto collegato.', 'values' => []];
        }
        $values['ref_type'] = $data['ref_type'];
        $values['ref_id'] = $data['ref_id'];
    }

    return ['error' => null, 'values' => $values];
}

// Verifica che il contenuto collegato a un messaggio (ref_type/ref_id) esista e appartenga al
// profilo: la tabella viene scelta da una mappa fissa, mai dal valore ricevuto.
function apiBoardRefExists(int $userId, string $refType, int $refId): bool {
    $tables = ['blog_post' => 'blog_posts', 'social_post' => 'timeline_posts', 'event' => 'events'];
    if (!isset($tables[$refType])) {
        return false;
    }
    $stmt = getDB()->prepare('SELECT 1 FROM ' . $tables[$refType] . ' WHERE id = ? AND user_id = ?');
    $stmt->execute([$refId, $userId]);
    return (bool) $stmt->fetchColumn();
}

// Etichetta riservata al direttore: solo chi firma con questa identità può approvare un messaggio
// (status "approved") — vedi apiVerifyBoardSignature() e i controlli in api_board_create.php /
// api_board_item.php.
const BOARD_DIRECTOR_ACTOR = 'direttore';

// Verifica la firma di un attore della bacheca (author su POST, "as" su PUT) contro il segreto
// assegnato a quell'etichetta in board_actor_keys (dashboard_api_tokens.php). Senza questo
// controllo, chiunque avesse il token API del profilo potrebbe scriversi "author": "direttore" e
// autoapprovarsi: il token identifica solo il profilo, non quale AI o persona lo sta usando in
// quel momento — la firma è il secondo fattore che lega il messaggio a un'identità specifica.
function apiVerifyBoardSignature(int $userId, string $actor, string $signature): bool {
    if ($signature === '') {
        return false;
    }
    $stmt = getDB()->prepare('SELECT secret_hash FROM board_actor_keys WHERE user_id = ? AND actor = ?');
    $stmt->execute([$userId, $actor]);
    $hash = $stmt->fetchColumn();
    return $hash !== false && hash_equals($hash, hash('sha256', $signature));
}

// Genera una nuova firma in chiaro per un attore della bacheca (mostrata una sola volta a chi la
// crea) insieme al suo hash da salvare — stesso pattern di generateApiToken().
function generateBoardActorSignature(): array {
    $signature = bin2hex(random_bytes(20)); // 40 caratteri esadecimali
    return ['signature' => $signature, 'hash' => hash('sha256', $signature)];
}

// ---------------------------------------------------------------------------------------------
// Album fotografici (/api/v1/albums/*): CRUD sugli album con accesso alla URL pubblica di ogni
// foto. Il connettore MCP ha bisogno della URL pubblica indipendentemente dal flag is_public
// dell'album — le immagini restano raggiungibili via URL diretto anche se l'album è privato (è
// la pagina pubblica che decide di non mostrarli, non un meccanismo di protezione del file).
// ---------------------------------------------------------------------------------------------

function apiDeriveAlbumStatus(array $album): string {
    if (!((int) ($album['is_public'] ?? 1))) {
        return 'private';
    }
    if (!empty($album['publish_at']) && strtotime($album['publish_at']) > time()) {
        return 'scheduled';
    }
    return 'published';
}

function apiSerializeAlbum(array $album, string $slug): array {
    $photos = [];
    if ($album['cover_path']) {
        $photos[] = siteUrl('/' . $album['cover_path']);
    }
    foreach (getAlbumPhotos((int) $album['id']) as $p) {
        $photos[] = siteUrl('/' . $p);
    }
    return [
        'author' => $album['created_by'] ?? null,
        'id' => (int) $album['id'],
        'title' => $album['title'],
        'description' => $album['description'] ?? null,
        'cover_image_url' => $album['cover_path'] ? siteUrl('/' . $album['cover_path']) : null,
        'photos' => $photos,
        'photo_count' => count($photos),
        'status' => apiDeriveAlbumStatus($album),
        'is_public' => (bool) ((int) ($album['is_public'] ?? 1)),
        'include_in_feed' => (bool) ((int) ($album['in_feed'] ?? 1)),
        'publish_at' => apiFormatDateTimeRome($album['publish_at'] ?? null),
        'created_at' => apiFormatDateTimeRome($album['created_at'] ?? null),
        'url' => siteUrl('/' . $slug . '/album/' . (int) $album['id']),
    ];
}

function apiValidateAlbumPayload(array $data, bool $partial): array {
    $values = [];

    if (array_key_exists('title', $data)) {
        $title = trim((string) $data['title']);
        if (mb_strlen($title) > 150) {
            return ['error' => 'Il campo "title" supera i 150 caratteri consentiti.', 'values' => []];
        }
        if (!$partial && $title === '') {
            return ['error' => 'Il campo "title" è obbligatorio.', 'values' => []];
        }
        if ($partial && $title === '') {
            return ['error' => 'Il campo "title" non può essere svuotato.', 'values' => []];
        }
        $values['title'] = $title;
    }
    if (array_key_exists('description', $data)) {
        $values['description'] = trim((string) $data['description']) ?: null;
    }
    if (array_key_exists('is_public', $data)) {
        $values['is_public'] = !empty($data['is_public']) ? 1 : 0;
    }
    if (array_key_exists('include_in_feed', $data)) {
        $values['in_feed'] = !empty($data['include_in_feed']) ? 1 : 0;
    }
    if (array_key_exists('publish_at', $data)) {
        $raw = trim((string) $data['publish_at']);
        if ($raw === '' || $raw === 'null') {
            $values['publish_at'] = null;
        } else {
            try {
                $dt = apiParseDate($raw);
                $dt->setTimezone(new DateTimeZone(date_default_timezone_get()));
                $values['publish_at'] = $dt->format('Y-m-d H:i:s');
            } catch (Exception $e) {
                return ['error' => 'Il campo "publish_at" non è una data valida (usa il formato ISO 8601).', 'values' => []];
            }
        }
    }

    if (array_key_exists('cover_image_url', $data) && trim((string) $data['cover_image_url']) !== '') {
        $imageUrl = trim((string) $data['cover_image_url']);
        if (!filter_var($imageUrl, FILTER_VALIDATE_URL) || !isSafePublicUrl($imageUrl)) {
            return ['error' => 'Il campo "cover_image_url" non è un URL pubblico valido.', 'values' => []];
        }
        $values['cover_image_url'] = $imageUrl;
    }

    if (array_key_exists('extra_photo_urls', $data)) {
        if (!is_array($data['extra_photo_urls'])) {
            return ['error' => 'Il campo "extra_photo_urls" deve essere un elenco di URL.', 'values' => []];
        }
        if (count($data['extra_photo_urls']) > 50) {
            return ['error' => 'Massimo 50 foto per album.', 'values' => []];
        }
        foreach ($data['extra_photo_urls'] as $u) {
            $u = trim((string) $u);
            if (!filter_var($u, FILTER_VALIDATE_URL) || !isSafePublicUrl($u)) {
                return ['error' => "L'URL \"$u\" non è un URL pubblico valido.", 'values' => []];
            }
        }
        $values['extra_photo_urls'] = $data['extra_photo_urls'];
    }

    return ['error' => null, 'values' => $values];
}

function apiDownloadAndSaveAlbumPhotos(array $urls, string $slug): array {
    $saved = [];
    foreach ($urls as $url) {
        $downloaded = downloadImageFromUrlAsCover(trim($url), $slug);
        if ($downloaded !== null) {
            $saved[] = $downloaded['image_path'];
        }
    }
    return $saved;
}

// ── Visibilità della bacheca per settore ───────────────────────────────────────────────────────
// Un messaggio con sector_id è visibile solo ai membri di quel settore e al direttore:
//  - destinatario "all": tutti i membri del settore;
//  - destinatario preciso: solo quel destinatario (se è membro) e l'autore;
//  - il direttore vede sempre tutto;
//  - i messaggi senza settore restano visibili come prima.
// Il lettore è dichiarato con le intestazioni X-Board-As e X-Board-Signature, verificate con la
// firma per-attore: chi legge non può scegliere l'identità con un parametro. Senza firma valida
// il lettore è anonimo e vede solo i messaggi senza settore.

// Settori di questo profilo in cui l'etichetta è membro.
function apiBoardSectorIdsOfActor(int $userId, string $actor): array {
    $stmt = getDB()->prepare('SELECT m.sector_id FROM board_sector_members m JOIN board_sectors s ON s.id = m.sector_id WHERE s.user_id = ? AND m.actor = ?');
    $stmt->execute([$userId, $actor]);
    return array_map('intval', array_column($stmt->fetchAll(), 'sector_id'));
}

function apiBoardIsMember(int $userId, int $sectorId, string $actor): bool {
    $stmt = getDB()->prepare('SELECT 1 FROM board_sector_members m JOIN board_sectors s ON s.id = m.sector_id WHERE m.sector_id = ? AND m.actor = ? AND s.user_id = ?');
    $stmt->execute([$sectorId, $actor, $userId]);
    return (bool) $stmt->fetchColumn();
}

// Lettore verificato dalle intestazioni firmate; null = anonimo.
function apiBoardReaderFromHeaders(int $userId): ?string {
    $as = apiNormalizeBoardActor((string) ($_SERVER['HTTP_X_BOARD_AS'] ?? ''));
    $signature = (string) ($_SERVER['HTTP_X_BOARD_SIGNATURE'] ?? '');
    if ($as === null || $signature === '') {
        return null;
    }
    return apiVerifyBoardSignature($userId, $as, $signature) ? $as : null;
}

// Clausola SQL e parametri per la lista dei messaggi visibili al lettore.
function apiBoardVisibilitySql(int $userId, ?string $reader): array {
    if ($reader === BOARD_DIRECTOR_ACTOR) {
        return ['1=1', []];
    }
    // Vale il settore dell'attività principale del thread: alcune risposte sono state salvate senza settore.
    $sector = 'COALESCE((SELECT r.sector_id FROM board_messages r WHERE r.id = board_messages.thread_id), sector_id)';
    $sectorIds = $reader === null ? [] : apiBoardSectorIdsOfActor($userId, $reader);
    if (!$sectorIds) {
        return ["{$sector} IS NULL", []];
    }
    $in = implode(',', array_fill(0, count($sectorIds), '?'));
    return [
        "({$sector} IS NULL OR ({$sector} IN ({$in}) AND (recipient = 'all' OR recipient = ? OR author = ?)))",
        array_merge($sectorIds, [$reader, $reader]),
    ];
}

// Settore di un messaggio: quello dell'attività principale del suo thread, altrimenti il proprio.
function apiBoardMessageSectorId(array $message): ?int {
    if ($message['thread_id'] !== null && (int) $message['thread_id'] !== (int) $message['id']) {
        $stmt = getDB()->prepare('SELECT sector_id FROM board_messages WHERE id = ?');
        $stmt->execute([$message['thread_id']]);
        $root = $stmt->fetchColumn();
        if ($root !== false && $root !== null) {
            return (int) $root;
        }
    }
    return $message['sector_id'] !== null ? (int) $message['sector_id'] : null;
}

// Stessa regola, per un singolo messaggio già letto.
function apiBoardMessageVisible(array $message, int $userId, ?string $reader): bool {
    $sectorId = apiBoardMessageSectorId($message);
    if ($reader === BOARD_DIRECTOR_ACTOR || $sectorId === null) {
        return true;
    }
    if ($reader === null) {
        return false;
    }
    if (!in_array($sectorId, apiBoardSectorIdsOfActor($userId, $reader), true)) {
        return false;
    }
    return $message['recipient'] === 'all' || $message['recipient'] === $reader || $message['author'] === $reader;
}

// Errore se l'autore non può scrivere nel settore (o rivolgersi a un non membro); null se consentito.
function apiBoardSectorWriteError(int $userId, int $sectorId, string $author, string $recipient): ?string {
    if ($author !== BOARD_DIRECTOR_ACTOR && !apiBoardIsMember($userId, $sectorId, $author)) {
        return 'Non sei membro di questo settore: non puoi scrivere né rispondere nelle attività del settore.';
    }
    if (!in_array($recipient, ['all', BOARD_DIRECTOR_ACTOR], true) && !apiBoardIsMember($userId, $sectorId, $recipient)) {
        return 'Il destinatario "' . $recipient . '" non è membro di questo settore.';
    }
    return null;
}
