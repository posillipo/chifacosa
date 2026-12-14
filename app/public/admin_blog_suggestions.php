<?php
session_start();
require_once __DIR__ . '/../src/functions.php';
$admin = requireAdmin();
$activeAdminTab = 'blog_suggestions';
$pageTitle = 'Suggerimenti blog';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
    $action = $_POST['action'] ?? '';
    if (in_array($action, ['approve', 'reject'], true)) {
        $note = substr(trim((string) ($_POST['note'] ?? '')), 0, 500);
        blogSuggestionDecide((int) ($_POST['id'] ?? 0), $action === 'approve', $note, (int) $admin['id']);
    }
    header('Location: /admin_blog_suggestions.php');
    exit;
}

$rows = blogSuggestionList(100);

include __DIR__ . '/_admin_header.php';
?>
<div class="container-fluid py-3">
  <h1 class="h4 mb-3">Suggerimenti alla redazione</h1>
  <p class="text-secondary small">Gli articoli in attesa vengono approvati o rifiutati qui. L'approvazione li mette in coda social con il profilo che li ha proposti come autore; la decisione viene comunicata via email.</p>
  <?php if (!$rows): ?>
    <p class="text-secondary">Nessun suggerimento ancora.</p>
  <?php endif; ?>
  <?php foreach ($rows as $r):
    $postUrl = siteUrl(blogPostUrl($r['user_slug'], ['published_at' => $r['published_at'] ?: date('Y-m-d H:i:s'), 'slug' => $r['post_slug']]));
    $statusLabel = ['pending' => 'In attesa', 'approved' => 'Approvato', 'rejected' => 'Rifiutato'][$r['status']] ?? $r['status']; ?>
    <div class="card mb-3 p-3">
      <div class="d-flex justify-content-between flex-wrap gap-2">
        <div>
          <strong><?= e($r['post_title']) ?></strong>
          <div class="small text-secondary">Proposto da <?= e($r['display_name'] ?: $r['user_slug']) ?> · <?= e(date('d/m/Y H:i', strtotime($r['created_at']))) ?> · <a href="<?= e($postUrl) ?>" target="_blank" rel="noopener">Apri articolo</a></div>
        </div>
        <span class="badge <?= $r['status'] === 'pending' ? 'bg-warning text-dark' : ($r['status'] === 'approved' ? 'bg-success' : 'bg-secondary') ?> align-self-start"><?= e($statusLabel) ?></span>
      </div>
      <?php if (!empty($r['admin_note'])): ?><p class="small mt-2 mb-0"><em>Nota: <?= e($r['admin_note']) ?></em></p><?php endif; ?>
      <?php if ($r['status'] === 'pending'): ?>
      <form method="post" class="mt-3 d-flex flex-wrap gap-2 align-items-center">
        <?= csrfField() ?>
        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
        <input type="text" name="note" maxlength="500" class="form-control form-control-sm" style="max-width:420px" placeholder="Nota facoltativa (inviata via email in caso di rifiuto)">
        <button class="btn btn-sm btn-success" name="action" value="approve" type="submit">Approva</button>
        <button class="btn btn-sm btn-outline-danger" name="action" value="reject" type="submit">Rifiuta</button>
      </form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
</div>
<?php include __DIR__ . '/_admin_footer.php'; ?>
