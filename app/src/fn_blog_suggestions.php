<?php
// Suggerimenti alla redazione per gli articoli del blog: il titolare suggerisce un proprio articolo
// dallo Studio, un admin lo approva (entra in coda social con il profilo come autore) o lo rifiuta
// (con una nota facoltativa). In entrambi i casi chi ha suggerito riceve un'email.

// Ultimo suggerimento dell'articolo (qualsiasi stato), null se non ce ne sono.
function blogSuggestionLatest(int $postId): ?array {
    $stmt = getDB()->prepare('SELECT * FROM blog_suggestions WHERE post_id = ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$postId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

// Registra un suggerimento per un proprio articolo. Non duplica: se ce n'è già uno in attesa, non fa nulla.
function blogSuggestionSubmit(int $userId, array $post): bool {
    $postId = (int) $post['id'];
    $pending = getDB()->prepare("SELECT id FROM blog_suggestions WHERE post_id = ? AND status = 'pending' LIMIT 1");
    $pending->execute([$postId]);
    if ($pending->fetch()) {
        return false;
    }
    getDB()->prepare('INSERT INTO blog_suggestions (post_id, user_id) VALUES (?, ?)')->execute([$postId, $userId]);
    return true;
}

// Elenco per la revisione admin: prima quelli in attesa, poi gli ultimi decisi.
function blogSuggestionList(int $limit = 100): array {
    $sql = "SELECT s.*, b.title AS post_title, b.slug AS post_slug, b.published_at, b.cover_path,
                   u.slug AS user_slug, u.email AS user_email, p.display_name
            FROM blog_suggestions s
            JOIN blog_posts b ON b.id = s.post_id
            JOIN users u ON u.id = s.user_id
            LEFT JOIN profiles p ON p.user_id = s.user_id
            ORDER BY (s.status = 'pending') DESC, s.created_at DESC
            LIMIT " . (int) $limit;
    return getDB()->query($sql)->fetchAll();
}

// Approva o rifiuta. Approvando, l'articolo entra in coda social con il profilo che l'ha proposto come autore.
function blogSuggestionDecide(int $suggestionId, bool $approve, string $note, int $adminId): bool {
    $stmt = getDB()->prepare("SELECT s.*, b.title, b.slug AS post_slug, b.content, b.excerpt, b.cover_path, b.published_at,
                                     u.slug AS user_slug, u.email AS user_email, p.display_name
                              FROM blog_suggestions s
                              JOIN blog_posts b ON b.id = s.post_id
                              JOIN users u ON u.id = s.user_id
                              LEFT JOIN profiles p ON p.user_id = s.user_id
                              WHERE s.id = ? AND s.status = 'pending'");
    $stmt->execute([$suggestionId]);
    $s = $stmt->fetch();
    if (!$s) {
        return false;
    }
    $note = trim($note);
    getDB()->prepare('UPDATE blog_suggestions SET status = ?, admin_note = ?, reviewed_at = NOW(), reviewed_by = ? WHERE id = ?')
        ->execute([$approve ? 'approved' : 'rejected', $note !== '' ? $note : null, $adminId, $suggestionId]);

    $postUrl = siteUrl(blogPostUrl($s['user_slug'], ['published_at' => $s['published_at'] ?: date('Y-m-d H:i:s'), 'slug' => $s['post_slug']]));
    if ($approve) {
        $body = trim((string) ($s['excerpt'] ?? '')) !== '' ? (string) $s['excerpt'] : mb_substr(trim(strip_tags((string) $s['content'])), 0, 500);
        try {
            $queueId = socialQueueEnqueue((int) $s['user_id'], 'blog', [
                'content_id' => (int) $s['post_id'],
                'title'      => $s['title'],
                'body'       => $body,
                'image_url'  => !empty($s['cover_path']) ? siteUrl('/' . ltrim($s['cover_path'], '/')) : null,
                'public_url' => $postUrl,
            ]);
            if (!empty($s['display_name'])) {
                getDB()->prepare('UPDATE social_queue SET created_by = ? WHERE id = ?')->execute([$s['display_name'], $queueId]);
            }
        } catch (PDOException $e) {
            // 23000: l'articolo è già in coda per questo profilo. Non è un errore: l'approvazione resta valida.
            if ($e->getCode() !== '23000') {
                throw $e;
            }
        }
    }
    notifyBlogSuggestionDecision((string) $s['user_email'], (string) ($s['display_name'] ?: $s['user_slug']), (string) $s['title'], $postUrl, $approve, $note);
    return true;
}
