<?php
// Identità del brand (solo amministratori, Cruscotto → Brand): logo, colori, font, voce e regole.
// È la fonte unica che l'AI (strumenti MCP e routine) leggerà prima di scrivere post o creare grafiche.
// Ogni profilo ha al massimo un kit (tabella brand_kits, migrazione 2026_11_55).

const BRAND_COLOR_ROLES = [
    'primary' => 'Primario',
    'accent' => 'Accento',
    'background' => 'Sfondo',
    'text' => 'Testo',
];
const BRAND_FONTS = ['Poppins', 'Montserrat', 'Inter', 'Roboto', 'Lato', 'Nunito', 'Raleway', 'Oswald', 'Playfair Display', 'Merriweather'];
const BRAND_LOGO_FIELDS = [
    'logo' => 'Logo principale',
    'logo_light' => 'Logo per sfondi chiari',
    'logo_dark' => 'Logo per sfondi scuri',
    'icon' => 'Icona quadrata (social)',
];

/** Kit del profilo (campi vuoti se non ancora compilato). */
function brandKitGet(int $userId): array {
    $empty = [
        'logo_path' => null, 'logo_light_path' => null, 'logo_dark_path' => null, 'icon_path' => null,
        'colors' => [], 'font_title' => null, 'font_body' => null,
        'voice_words' => '', 'voice_say' => '', 'voice_avoid' => '', 'voice_examples' => '',
        'platform_rules' => '', 'editorial_themes' => '', 'exists' => false,
    ];
    try {
        $st = getDB()->prepare('SELECT * FROM brand_kits WHERE user_id = ?');
        $st->execute([$userId]);
        $row = $st->fetch();
    } catch (Throwable $e) {
        return $empty;
    }
    if (!$row) {
        return $empty;
    }
    $colors = json_decode((string) ($row['colors'] ?? ''), true);
    $out = array_merge($empty, $row);
    $out['colors'] = is_array($colors) ? $colors : [];
    $out['exists'] = true;
    return $out;
}

/** Salva (crea o aggiorna) il kit. $f contiene solo i campi da scrivere. */
function brandKitSave(int $userId, array $f): void {
    $cur = brandKitGet($userId);
    $v = fn (string $k) => array_key_exists($k, $f) ? $f[$k] : $cur[$k];
    getDB()->prepare('INSERT INTO brand_kits (user_id, logo_path, logo_light_path, logo_dark_path, icon_path, colors, font_title, font_body,
            voice_words, voice_say, voice_avoid, voice_examples, platform_rules, editorial_themes)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE logo_path=VALUES(logo_path), logo_light_path=VALUES(logo_light_path), logo_dark_path=VALUES(logo_dark_path),
            icon_path=VALUES(icon_path), colors=VALUES(colors), font_title=VALUES(font_title), font_body=VALUES(font_body),
            voice_words=VALUES(voice_words), voice_say=VALUES(voice_say), voice_avoid=VALUES(voice_avoid), voice_examples=VALUES(voice_examples),
            platform_rules=VALUES(platform_rules), editorial_themes=VALUES(editorial_themes)')
        ->execute([
            $userId, $v('logo_path'), $v('logo_light_path'), $v('logo_dark_path'), $v('icon_path'),
            json_encode($v('colors'), JSON_UNESCAPED_SLASHES), $v('font_title'), $v('font_body'),
            $v('voice_words'), $v('voice_say'), $v('voice_avoid'), $v('voice_examples'),
            $v('platform_rules'), $v('editorial_themes'),
        ]);
}

/**
 * Carica un logo/icona. Accetta PNG, JPG, WEBP e SVG (max 3 MB). Mantiene il file originale (niente ricompressione:
 * il logo deve restare nitido e con lo sfondo trasparente). Ritorna il percorso relativo o null.
 */
function brandFileUpload(string $field, string $slug): ?string {
    if (empty($_FILES[$field]['name']) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    $tmp = $_FILES[$field]['tmp_name'];
    if (filesize($tmp) > 3 * 1024 * 1024) {
        return null;
    }
    $raw = (string) file_get_contents($tmp);
    $ext = null;
    if (str_contains(substr($raw, 0, 512), '<svg')) {
        $ext = 'svg';
    } else {
        $info = @getimagesizefromstring($raw);
        $ext = match ($info['mime'] ?? '') {
            'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', default => null,
        };
    }
    if ($ext === null) {
        return null;
    }
    $dir = '/var/www/html/uploads/brand/' . $slug;
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $fname = $field . '-' . bin2hex(random_bytes(5)) . '.' . $ext;
    if (file_put_contents($dir . '/' . $fname, $raw) === false) {
        return null;
    }
    return 'uploads/brand/' . $slug . '/' . $fname;
}

/**
 * Gestisce il POST della pagina Brand (condiviso dalla versione classica e da Studio).
 * Ritorna un messaggio di errore, oppure null se salvato.
 */
function brandKitHandlePost(array $profile): ?string {
    $uid = (int) $profile['id'];
    $slug = (string) $profile['slug'];
    $f = [];
    foreach (array_keys(BRAND_LOGO_FIELDS) as $field) {
        $new = brandFileUpload($field, $slug);
        if ($new !== null) {
            $f[$field . '_path'] = $new;
        }
    }
    $colors = [];
    foreach (array_keys(BRAND_COLOR_ROLES) as $role) {
        $c = trim((string) ($_POST['color'][$role] ?? ''));
        if ($c !== '' && preg_match('/^#[0-9a-fA-F]{6}$/', $c)) {
            $colors[$role] = strtoupper($c);
        }
    }
    $f['colors'] = $colors;
    $titleFont = (string) ($_POST['font_title'] ?? '');
    $bodyFont = (string) ($_POST['font_body'] ?? '');
    $f['font_title'] = in_array($titleFont, BRAND_FONTS, true) ? $titleFont : null;
    $f['font_body'] = in_array($bodyFont, BRAND_FONTS, true) ? $bodyFont : null;
    foreach (['voice_words' => 255, 'voice_say' => 2000, 'voice_avoid' => 2000, 'voice_examples' => 6000, 'platform_rules' => 4000, 'editorial_themes' => 2000] as $k => $max) {
        $val = trim((string) ($_POST[$k] ?? ''));
        if (mb_strlen($val) > $max) {
            return 'Il campo «' . $k . '» è troppo lungo (massimo ' . $max . ' caratteri).';
        }
        $f[$k] = $val;
    }
    brandKitSave($uid, $f);
    return null;
}

// ---------------------------------------------------------------------------------------------
// API e MCP: lettura e scrittura del kit da parte delle AI (solo token di un amministratore).
// Ogni modifica viene registrata in brand_kit_log con l'etichetta del token (chi ha scritto).

/** Scarica un'immagine da un URL pubblico (stessa protezione SSRF del sync cinema) e la salva come logo. */
function brandFetchImageUrl(string $url, string $slug, string $field): ?string {
    if (!preg_match('#^https?://#i', $url) || !isSafePublicUrl($url)) {
        return null;
    }
    $ctx = stream_context_create(['http' => ['timeout' => 15, 'follow_location' => 0, 'ignore_errors' => true]]);
    $raw = @file_get_contents($url, false, $ctx, 0, 3 * 1024 * 1024 + 1);
    if ($raw === false || $raw === '' || strlen($raw) > 3 * 1024 * 1024) {
        return null;
    }
    $ext = null;
    if (str_contains(substr($raw, 0, 512), '<svg')) {
        $ext = 'svg';
    } else {
        $info = @getimagesizefromstring($raw);
        $ext = match ($info['mime'] ?? '') { 'image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', default => null };
    }
    if ($ext === null) {
        return null;
    }
    $dir = '/var/www/html/uploads/brand/' . $slug;
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $fname = $field . '-' . bin2hex(random_bytes(5)) . '.' . $ext;
    return file_put_contents($dir . '/' . $fname, $raw) === false ? null : 'uploads/brand/' . $slug . '/' . $fname;
}

/** Forma pubblica del kit per le AI: percorsi assoluti, colori come mappa ruolo => #RRGGBB. */
function brandKitForApi(int $userId, string $slug): array {
    $k = brandKitGet($userId);
    $url = fn ($p) => $p ? siteUrl('/' . ltrim((string) $p, '/')) : null;
    return [
        'exists' => $k['exists'],
        'logos' => [
            'logo' => $url($k['logo_path']), 'logo_light' => $url($k['logo_light_path']),
            'logo_dark' => $url($k['logo_dark_path']), 'icon' => $url($k['icon_path']),
        ],
        'colors' => $k['colors'],
        'fonts' => ['title' => $k['font_title'], 'body' => $k['font_body']],
        'voice' => [
            'words' => $k['voice_words'], 'say' => $k['voice_say'], 'avoid' => $k['voice_avoid'],
            'examples' => $k['voice_examples'],
        ],
        'platform_rules' => $k['platform_rules'],
        'editorial_themes' => $k['editorial_themes'],
        'updated_at' => $k['updated_at'] ?? null,
    ];
}

/**
 * Applica una modifica parziale (campi assenti = invariati). Ritorna la lista dei campi cambiati, oppure
 * ['error' => messaggio]. Il log registra chi ha scritto e cosa.
 */
function brandKitApplyPatch(int $userId, string $slug, string $actor, array $body): array {
    $f = [];
    $changed = [];
    foreach (['logo' => 'logo_path', 'logo_light' => 'logo_light_path', 'logo_dark' => 'logo_dark_path', 'icon' => 'icon_path'] as $key => $col) {
        $u = trim((string) ($body['logos'][$key] ?? $body[$key . '_url'] ?? ''));
        if ($u !== '') {
            $path = brandFetchImageUrl($u, $slug, $key);
            if ($path === null) {
                return ['error' => "Impossibile scaricare il logo «$key» dall'URL indicato (serve un'immagine PNG, JPG, WEBP o SVG pubblica, max 3 MB)."];
            }
            $f[$col] = $path;
            $changed[] = 'logos.' . $key;
        }
    }
    if (isset($body['colors']) && is_array($body['colors'])) {
        $colors = brandKitGet($userId)['colors'];
        foreach (array_keys(BRAND_COLOR_ROLES) as $role) {
            if (isset($body['colors'][$role])) {
                $c = trim((string) $body['colors'][$role]);
                if (!preg_match('/^#[0-9a-fA-F]{6}$/', $c)) {
                    return ['error' => "Colore «$role» non valido: usa il formato #RRGGBB."];
                }
                $colors[$role] = strtoupper($c);
            }
        }
        $f['colors'] = $colors;
        $changed[] = 'colors';
    }
    foreach (['title' => 'font_title', 'body' => 'font_body'] as $key => $col) {
        if (isset($body['fonts'][$key])) {
            $v = (string) $body['fonts'][$key];
            if ($v !== '' && !in_array($v, BRAND_FONTS, true)) {
                return ['error' => "Font «$v» non ammesso. Scegli tra: " . implode(', ', BRAND_FONTS) . '.'];
            }
            $f[$col] = $v !== '' ? $v : null;
            $changed[] = 'fonts.' . $key;
        }
    }
    $textLimits = ['voice.words' => [255, 'voice_words'], 'voice.say' => [2000, 'voice_say'], 'voice.avoid' => [2000, 'voice_avoid'],
        'voice.examples' => [6000, 'voice_examples'], 'platform_rules' => [4000, 'platform_rules'], 'editorial_themes' => [2000, 'editorial_themes']];
    foreach ($textLimits as $path => [$max, $col]) {
        $val = $body;
        foreach (explode('.', $path) as $part) {
            $val = is_array($val) && array_key_exists($part, $val) ? $val[$part] : null;
        }
        if ($val === null) {
            continue;
        }
        $val = trim((string) $val);
        if (mb_strlen($val) > $max) {
            return ['error' => "«$path» è troppo lungo (massimo $max caratteri)."];
        }
        $f[$col] = $val;
        $changed[] = $path;
    }
    if (!$changed) {
        return ['changed' => []];
    }
    brandKitSave($userId, $f);
    try {
        getDB()->prepare('INSERT INTO brand_kit_log (user_id, actor, fields, created_at) VALUES (?,?,?,NOW())')
            ->execute([$userId, mb_substr($actor, 0, 120), implode(', ', $changed)]);
    } catch (Throwable $e) {
    }
    return ['changed' => $changed];
}

/** Ultime modifiche al kit (chi e quando), per la pagina Brand. */
function brandKitLog(int $userId, int $limit = 10): array {
    try {
        $st = getDB()->prepare('SELECT actor, fields, created_at FROM brand_kit_log WHERE user_id = ? ORDER BY id DESC LIMIT ' . (int) $limit);
        $st->execute([$userId]);
        return $st->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}
