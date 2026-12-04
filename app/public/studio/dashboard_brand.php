<?php require_once __DIR__ . '/_studio_boot.php'; /* Override di Studio: stessa logica di dashboard_brand.php, parte visiva a schede */ ?>
<?php
session_start();
require_once __DIR__ . '/../../src/functions.php';
$user = requireAdmin(); // Identità del brand: solo amministratori (Cruscotto → Brand)
$profile = getActingProfile($user); requireFullOwnerAccess($user, $profile);
$activeTab = 'brand';
$pageTitle = 'Brand';
$error = null;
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
include __DIR__ . '/../_dash_header.php';
?>
  <div class="tlx brx">
    <div class="tlx-kpis">
      <div class="tlx-kpi"><b><?= $kit['exists'] ? 'Sì' : 'No' ?></b><span>Brand compilato</span></div>
      <div class="tlx-kpi"><b><?= count($kit['colors']) ?></b><span>Colori definiti</span></div>
      <div class="tlx-kpi"><b><?= count(array_filter([$kit['logo_path'], $kit['logo_light_path'], $kit['logo_dark_path'], $kit['icon_path']])) ?></b><span>Loghi e icone</span></div>
      <div class="tlx-kpi"><b><?= $kit['voice_words'] !== '' ? count(array_filter(array_map('trim', explode(',', $kit['voice_words'])))) : 0 ?></b><span>Aggettivi di personalità</span></div>
    </div>
    <?php if ($saved): ?><div class="alert success">Identità del brand salvata. Le AI la useranno per i post e le grafiche.</div><?php endif; ?>
    <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" enctype="multipart/form-data" class="brx-form">
      <?= csrfField() ?>
      <section class="blx-box">
        <h3>Logo e icone</h3>
        <p class="tlx-hint">Usa sempre questi file: l'AI non ne crea di nuovi. PNG con sfondo trasparente o SVG (max 3 MB).</p>
        <?php foreach (BRAND_LOGO_FIELDS as $field => $label): $p = $kit[$field . '_path'] ?? null; ?>
          <label class="tlx-lbl" for="b-<?= e($field) ?>"><?= e($label) ?></label>
          <div class="brx-logo">
            <?php if ($p): ?><img src="/<?= e($p) ?>" alt=""><?php else: ?><span class="brx-empty">non caricato</span><?php endif; ?>
            <input type="file" id="b-<?= e($field) ?>" name="<?= e($field) ?>" accept="image/png,image/jpeg,image/webp,image/svg+xml">
          </div>
        <?php endforeach; ?>
      </section>
      <section class="blx-box">
        <h3>Colori</h3>
        <div class="brx-colors">
          <?php foreach (BRAND_COLOR_ROLES as $role => $label): ?>
            <label class="brx-color"><input type="color" name="color[<?= e($role) ?>]" value="<?= e($kit['colors'][$role] ?? '#6C5CE7') ?>"><span><?= e($label) ?></span></label>
          <?php endforeach; ?>
        </div>
      </section>
      <section class="blx-box">
        <h3>Font</h3>
        <label class="tlx-lbl" for="b-ft">Titoli</label>
        <select class="kit-inp" id="b-ft" name="font_title"><option value="">—</option><?php foreach (BRAND_FONTS as $f): ?><option <?= ($kit['font_title'] ?? '') === $f ? 'selected' : '' ?>><?= e($f) ?></option><?php endforeach; ?></select>
        <label class="tlx-lbl" for="b-fb">Testo</label>
        <select class="kit-inp" id="b-fb" name="font_body"><option value="">—</option><?php foreach (BRAND_FONTS as $f): ?><option <?= ($kit['font_body'] ?? '') === $f ? 'selected' : '' ?>><?= e($f) ?></option><?php endforeach; ?></select>
      </section>
      <section class="blx-box">
        <h3>Voce e personalità</h3>
        <label class="tlx-lbl" for="b-vw">Tre o cinque aggettivi</label>
        <input class="kit-inp" type="text" id="b-vw" name="voice_words" maxlength="255" value="<?= e($kit['voice_words']) ?>" placeholder="es. ironica, diretta, napoletana">
        <label class="tlx-lbl" for="b-vs">Cosa dire sempre</label>
        <textarea class="kit-inp" id="b-vs" name="voice_say" rows="3"><?= e($kit['voice_say']) ?></textarea>
        <label class="tlx-lbl" for="b-va">Cosa evitare</label>
        <textarea class="kit-inp" id="b-va" name="voice_avoid" rows="3"><?= e($kit['voice_avoid']) ?></textarea>
        <label class="tlx-lbl" for="b-ve">Esempi di post approvati (uno per riga)</label>
        <textarea class="kit-inp" id="b-ve" name="voice_examples" rows="6"><?= e($kit['voice_examples']) ?></textarea>
      </section>
      <section class="blx-box">
        <h3>Regole e temi</h3>
        <label class="tlx-lbl" for="b-pr">Regole per piattaforma (formati, lunghezza, hashtag)</label>
        <textarea class="kit-inp" id="b-pr" name="platform_rules" rows="4"><?= e($kit['platform_rules']) ?></textarea>
        <label class="tlx-lbl" for="b-et">Temi editoriali (di cosa parlare)</label>
        <textarea class="kit-inp" id="b-et" name="editorial_themes" rows="3"><?= e($kit['editorial_themes']) ?></textarea>
      </section>
      <button type="submit" class="tlx-submit"><i class="fa-solid fa-check"></i> <span>Salva l'identità</span></button>
    </form>
    <section class="blx-box">
      <h3>Ultime modifiche</h3>
      <?php $log = brandKitLog((int) $profile['id']); ?>
      <?php if (!$log): ?><p class="tlx-hint">Nessuna modifica registrata dalle AI.</p><?php endif; ?>
      <?php foreach ($log as $l): ?>
        <p class="tlx-hint"><b><?= e($l['actor']) ?></b> · <?= e(formatLocalDateTime($l['created_at'], $profile, 'd/m H:i')) ?> · <?= e($l['fields']) ?></p>
      <?php endforeach; ?>
    </section>
  </div>
<?php include __DIR__ . '/../_dash_footer.php'; ?>
