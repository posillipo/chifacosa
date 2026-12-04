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
