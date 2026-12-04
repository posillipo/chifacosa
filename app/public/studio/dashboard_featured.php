<?php require_once __DIR__ . '/_studio_boot.php'; /* Override di Studio: logica identica alla pagina originale, cambia solo la parte visiva */ ?>
<?php
session_start();
require_once __DIR__ . '/../../src/functions.php';
$user = requireLogin();
// Riguarda tutti i tipi di contenuto del profilo, non solo Timeline/Brani che amo: riservato al
// solo owner, come le altre pagine che toccano l'identità/vetrina del profilo nel suo insieme.
$profile = getActingProfile($user); requireFullOwnerAccess($user, $profile);
$activeTab = 'featured';
$pageTitle = 'Primo Piano';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'pin') {
        $type = (string) ($_POST['tipo'] ?? '');
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            pinContentItem((int) $profile['id'], $type, $id);
        }
    } elseif ($action === 'unpin') {
        unpinContentItem((int) $profile['id'], (int) ($_POST['pin_id'] ?? 0));
    } elseif ($action === 'reorder') {
        // Nuovo ordine dal trascinamento: elenco di pin_id separati da virgola (solo elementi di questo profilo).
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) ($_POST['ids'] ?? '')))));
        $pos = 1;
        $upd = getDB()->prepare('UPDATE pinned_items SET sort_order=? WHERE id=? AND user_id=?');
        foreach ($ids as $pid) {
            $upd->execute([$pos++, $pid, $profile['id']]);
        }
        http_response_code(204);
        exit;
    } elseif ($action === 'move') {
        movePinnedItem((int) $profile['id'], (int) ($_POST['pin_id'] ?? 0), ($_POST['direction'] ?? '') === 'up' ? 'up' : 'down');
    }
    $backQs = trim($_POST['q'] ?? '') !== '' ? '?' . http_build_query(['q' => trim($_POST['q'])]) : '';
    header('Location: /dashboard_featured.php' . $backQs);
    exit;
}

// Tendina «ultimi caricamenti» (scorrimento infinito): risposta JSON, una pagina alla volta.
if (($_GET['feed'] ?? '') === 'recent') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    $offset = max(0, (int) ($_GET['offset'] ?? 0));
    $limit = 20;
    $rows = listRecentPinnableContent((int) $profile['id'], $offset, $limit + 1);
    $more = count($rows) > $limit;
    $items = [];
    foreach (array_slice($rows, 0, $limit) as $r) {
        $cu = $r['cover'] ? (str_starts_with($r['cover'], 'http') ? $r['cover'] : '/' . ltrim($r['cover'], '/')) : '';
        $items[] = ['tipo' => $r['tipo'], 'id' => $r['id'], 'titolo' => textExcerpt((string) $r['titolo'], 90), 'cover' => $cu,
            'label' => $r['label'], 'url' => $r['url'], 'date' => $r['date'] ? formatLocalDateTime($r['date'], $profile, 'd/m/Y') : '', 'pinned' => $r['pinned']];
    }
    echo json_encode(['items' => $items, 'more' => $more, 'next' => $offset + $limit], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$q = trim($_GET['q'] ?? '');
$searchResults = $q !== '' ? searchPinnableContent((int) $profile['id'], $q) : [];
$pinnedItems = getPinnedItemsForUser((int) $profile['id'], false);

include __DIR__ . '/../_dash_header.php';
$pinN = count($pinnedItems);
?>
  <div class="tlx">
    <div class="tlx-kpis">
      <div class="tlx-kpi"><b><?= $pinN ?></b><span>Elementi fissati</span></div>
      <div class="tlx-kpi"><b><?= $pinN >= 2 ? 'Sì' : 'No' ?></b><span>Carosello visibile</span></div>
      <a class="tlx-kpi tlx-kpi-link" href="/<?= e($profile['slug']) ?>/timeline" target="_blank"><b><i class="fa-solid fa-arrow-up-right-from-square"></i></b><span>Vedi la Timeline</span></a>
      <div class="tlx-kpi"><b><?= $pinN >= 2 ? '✓' : max(0, 2 - $pinN) ?></b><span><?= $pinN >= 2 ? 'Tutto a posto' : 'Ne servono ancora' ?></span></div>
    </div>
    <details class="vdx-edit"><summary><i class="fa-regular fa-circle-question"></i> Cos'è «Primo Piano»</summary>
      <p class="tlx-hint">Gli elementi che fissi qui compaiono sempre in cima alla Timeline pubblica (Home e pagina Timeline), in un carosello dedicato, ma solo quando ne hai fissati almeno 2. Restano visibili anche nella loro normale posizione cronologica: fissarli non li rimuove dal flusso normale.</p>
    </details>

    <form method="get" class="blx-toolbar" autocomplete="off">
      <div class="blx-search fx-search">
        <i class="fa-solid fa-magnifying-glass"></i><input type="search" name="q" id="fx-q" value="<?= e($q) ?>" placeholder="Cerca per titolo tra tutti i tuoi contenuti..." aria-controls="fx-drop" aria-expanded="false">
        <div class="fx-drop" id="fx-drop" hidden>
          <div class="fx-head">Ultimi caricamenti</div>
          <div class="fx-list" id="fx-list"><div class="fx-more" id="fx-more">Caricamento…</div></div>
        </div>
      </div>
      <button type="submit" class="tlx-chip">Cerca</button>
      <?php if ($q !== ''): ?><a href="/dashboard_featured.php" class="tlx-chip">Azzera</a><?php endif; ?>
    </form>

    <?php if ($q !== ''): ?>
      <div class="tlx-listhead"><h2>Risultati <small>(<?= count($searchResults) ?>)</small></h2></div>
      <?php if (!$searchResults): ?><div class="tlx-empty"><i class="fa-solid fa-magnifying-glass"></i><b>Nessun contenuto trovato</b><span>Prova con altre parole.</span></div><?php endif; ?>
      <?php foreach ($searchResults as $r): $cu = $r['cover'] ? (str_starts_with($r['cover'], 'http') ? $r['cover'] : '/' . $r['cover']) : ''; ?>
        <div class="pnx">
          <?php if ($cu): ?><img class="pnx-img" src="<?= e($cu) ?>" alt="" loading="lazy"><?php else: ?><span class="pnx-img stc-ph"><i class="fa-regular fa-file"></i></span><?php endif; ?>
          <div class="pnx-b"><span class="pnx-t"><?= e($r['label']) ?></span><b><?= e(textExcerpt($r['titolo'], 90)) ?></b></div>
          <div class="pnx-act">
            <?php if ($r['pinned']): ?><span class="stc-status stc-s-grey"><i class="fa-solid fa-thumbtack"></i> Già fissato</span>
            <?php else: ?><form method="post"><?= csrfField() ?><input type="hidden" name="action" value="pin"><input type="hidden" name="tipo" value="<?= e($r['tipo']) ?>"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="q" value="<?= e($q) ?>"><button type="submit" class="stc-act primary"><i class="fa-solid fa-thumbtack"></i> <span>Fissa</span></button></form><?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>

    <div class="tlx-listhead"><h2>Elementi fissati <small>(<?= $pinN ?>)</small></h2><span class="lkx-hint"><i class="fa-solid fa-grip-vertical"></i> Trascina per riordinare</span><?php if ($pinN === 1): ?><span class="lkx-hint">ne serve almeno un altro per mostrare il carosello</span><?php endif; ?></div>
    <?php if (!$pinnedItems): ?><div class="tlx-empty"><i class="fa-solid fa-thumbtack"></i><b>Non hai ancora fissato nulla</b><span>Cerca un contenuto qui sopra e tocca «Fissa».</span></div><?php endif; ?>
    <div class="pnx-list" data-sortable="reorder" data-handle=".kit-grip">
    <?php foreach ($pinnedItems as $i => $it): $cu = $it['cover'] ? (str_starts_with($it['cover'], 'http') ? $it['cover'] : '/' . $it['cover']) : ''; ?>
      <div class="pnx" data-id="<?= (int) $it['pin_id'] ?>">
        <span class="kit-grip kit-num" title="Trascina per riordinare" aria-label="Trascina per riordinare"><i class="fa-solid fa-grip-vertical"></i><b><?= $i + 1 ?></b></span>
        <?php if ($cu): ?><img class="pnx-img" src="<?= e($cu) ?>" alt="" loading="lazy"><?php else: ?><span class="pnx-img stc-ph"><i class="fa-regular fa-file"></i></span><?php endif; ?>
        <div class="pnx-b"><span class="pnx-t"><?= e(PINNABLE_CONTENT_TYPES[$it['tipo']]['label'] ?? $it['tipo']) ?></span><b><?= e(textExcerpt($it['titolo'], 90)) ?></b><small><a href="<?= e($it['url']) ?>" target="_blank">Vedi online ↗</a></small></div>
        <div class="pnx-act">
          <form method="post" data-confirm="Togliere il pin da questo elemento?"><?= csrfField() ?><input type="hidden" name="action" value="unpin"><input type="hidden" name="pin_id" value="<?= (int) $it['pin_id'] ?>"><button type="submit" class="lkx-btn danger" title="Rimuovi" aria-label="Rimuovi"><i class="fa-solid fa-xmark"></i></button></form>
        </div>
      </div>
    <?php endforeach; ?>
    </div>
  </div>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/Sortable/1.15.2/Sortable.min.js" defer></script>
  <script src="/studio/assets/studio-kit.js?v=<?= (int) @filemtime(__DIR__ . '/assets/studio-kit.js') ?>" defer></script>
  <script src="/studio/assets/studio-featured.js?v=<?= (int) @filemtime(__DIR__ . '/../assets/studio-featured.js') ?>" defer></script>
<?php include __DIR__ . '/../_dash_footer.php'; ?>
