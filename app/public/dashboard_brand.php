<?php
session_start();
require_once __DIR__ . '/../src/functions.php';
$user = requireAdmin(); // Identità del brand: solo amministratori (Cruscotto → Brand)
$profile = getActingProfile($user); requireFullOwnerAccess($user, $profile);
$activeTab = 'brand';
$pageTitle = 'Brand';
$error = null;
$saved = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $error = brandKitHandlePost($profile);
    if ($error === null) {
        header('Location: /dashboard_brand.php?saved=1');
        exit;
    }
}
$saved = !empty($_GET['saved']);
$kit = brandKitGet((int) $profile['id']);
include __DIR__ . '/_dash_header.php';
?>
<div class="container">
  <h2>Brand</h2>
  <?php if ($saved): ?><div class="alert success">Identità del brand salvata.</div><?php endif; ?>
  <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
  <form method="post" enctype="multipart/form-data">
    <?= csrfField() ?>
    <h3>Logo e icone</h3>
    <?php foreach (BRAND_LOGO_FIELDS as $field => $label): $p = $kit[$field . '_path'] ?? null; ?>
      <p><label><?= e($label) ?></label>
        <?php if ($p): ?><img src="/<?= e($p) ?>" alt="" style="max-height:48px;vertical-align:middle;"> <?php endif; ?>
        <input type="file" name="<?= e($field) ?>" accept="image/png,image/jpeg,image/webp,image/svg+xml"></p>
    <?php endforeach; ?>
    <h3>Colori</h3>
    <?php foreach (BRAND_COLOR_ROLES as $role => $label): ?>
      <p><label><?= e($label) ?></label> <input type="color" name="color[<?= e($role) ?>]" value="<?= e($kit['colors'][$role] ?? '#000000') ?>"></p>
    <?php endforeach; ?>
    <h3>Font</h3>
    <p><label>Titoli</label>
      <select name="font_title"><option value="">—</option><?php foreach (BRAND_FONTS as $f): ?><option <?= ($kit['font_title'] ?? '') === $f ? 'selected' : '' ?>><?= e($f) ?></option><?php endforeach; ?></select></p>
    <p><label>Testo</label>
      <select name="font_body"><option value="">—</option><?php foreach (BRAND_FONTS as $f): ?><option <?= ($kit['font_body'] ?? '') === $f ? 'selected' : '' ?>><?= e($f) ?></option><?php endforeach; ?></select></p>
    <h3>Voce e personalità</h3>
    <p><label>Tre o cinque aggettivi</label><input type="text" name="voice_words" maxlength="255" value="<?= e($kit['voice_words']) ?>"></p>
    <p><label>Cosa dire sempre</label><textarea name="voice_say" rows="3"><?= e($kit['voice_say']) ?></textarea></p>
    <p><label>Cosa evitare</label><textarea name="voice_avoid" rows="3"><?= e($kit['voice_avoid']) ?></textarea></p>
    <p><label>Esempi di post approvati (uno per riga)</label><textarea name="voice_examples" rows="6"><?= e($kit['voice_examples']) ?></textarea></p>
    <h3>Regole e temi</h3>
    <p><label>Regole per piattaforma (formati, lunghezza, hashtag)</label><textarea name="platform_rules" rows="4"><?= e($kit['platform_rules']) ?></textarea></p>
    <p><label>Temi editoriali (di cosa parlare)</label><textarea name="editorial_themes" rows="3"><?= e($kit['editorial_themes']) ?></textarea></p>
    <button type="submit" class="btn">Salva</button>
  </form>
</div>
<?php include __DIR__ . '/_dash_footer.php'; ?>
