<?php
// Tema "Proof": sottopagine della Timeline e del resto del sito collegate dagli aggiornamenti
// (evento, video, album, viaggio, brano e moduli Che Amo). Stessi dati delle versioni PA Italia;
// cambia solo la presentazione. Usa la testa e il piè di pagina di fn_proof_pages.php.

// Scheda generica: stessa lista di opzioni di renderPaItaliaItemPage().
function renderProofItemPage(array $artist, string $slug, array $o): string {
    $title = (string) ($o['title'] ?? '');
    $pageUrl = siteUrl($o['canonical'] ?? ('/' . $slug));
    $desc = (string) ($o['description'] ?? ($o['note'] ?? $title));
    $photos = array_values(array_filter((array) ($o['photos'] ?? [])));
    $image = !empty($o['image']) ? paItaliaSrc((string) $o['image'], true) : '';
    $html = proofPageHead($artist, $slug, $title . ' — ' . ($o['back_label'] ?? ''), paItaliaExcerpt($desc, 160), $pageUrl, $image);
    $backUrl = (string) ($o['back_url'] ?? '/' . $slug);
    $backLabel = (string) ($o['back_label'] ?? 'Home');
    ob_start(); ?>
<section class="proof-section">
    <div class="proof-wrap">
        <p class="proof-label"><a href="<?= e($backUrl) ?>"><?= e($backLabel) ?></a></p>
        <div class="proof-item">
            <div class="proof-item-media">
                <?php if (count($photos) > 1): ?>
                    <?= renderPhotoCarousel($photos, (int) ($o['id'] ?? 0)) ?>
                <?php elseif (!empty($o['youtube_video_id'])): ?>
                    <?= renderTimelineYoutubeEmbed(['youtube_video_id' => $o['youtube_video_id'], 'youtube_title' => $title]) ?>
                <?php elseif ($photos || !empty($o['image'])): ?>
                    <img src="<?= e(paItaliaSrc((string) ($photos[0] ?? $o['image']))) ?>" alt="<?= e($title) ?>">
                <?php endif; ?>
            </div>
            <div class="proof-item-text">
                <h1 class="proof-h2"><?= e($title) ?></h1>
                <?php if (!empty($o['subtitle'])): ?><p class="proof-meta"><?= e($o['subtitle']) ?></p><?php endif; ?>
                <?php if (!empty($o['date'])): ?><p class="proof-meta"><?= e($o['date']) ?></p><?php endif; ?>
                <?php if (!empty($o['note'])): ?><div class="proof-article-body"><?= nl2br(e($o['note'])) ?></div><?php endif; ?>
                <?php if (!empty($o['lyrics'])): ?><h2 class="proof-label">Testo</h2><div class="proof-article-body"><?= nl2br(e($o['lyrics'])) ?></div><?php endif; ?>
                <?php if (!empty($o['links'])): ?>
                    <ul class="proof-links">
                        <?php foreach ((array) $o['links'] as [$lbl, $url]): ?>
                            <li><a href="<?= e($url) ?>" target="_blank" rel="noopener"><?= e($lbl) ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <a class="proof-more" href="<?= e($backUrl) ?>">← Torna a <?= e($backLabel) ?></a>
            </div>
        </div>
        <?php if (!empty($o['map'])): ?><div class="proof-item-map"><?= $o['map'] ?></div><?php endif; ?>
    </div>
</section>
<?php
    $assets = count($photos) > 1 ? '<link rel="stylesheet" href="' . e(assetUrl('/assets/css/ig-carousel.css')) . '"><script src="' . e(assetUrl('/assets/js/ig-carousel.js')) . '" defer></script>' : '';
    return $html . $assets . ob_get_clean() . proofPageFoot($artist, $slug);
}

// Video: player nativo e descrizione.
function renderProofVideoDetailPage(array $artist, string $slug, array $video): string {
    $title = (string) $video['title'];
    $pageUrl = siteUrl('/' . $slug . '/video/' . (int) $video['id']);
    $image = !empty($video['thumb_path']) ? paItaliaSrc((string) $video['thumb_path'], true) : '';
    $html = proofPageHead($artist, $slug, $title, paItaliaExcerpt((string) ($video['description'] ?? $title), 160), $pageUrl, $image);
    ob_start(); ?>
<section class="proof-section">
    <div class="proof-wrap">
        <p class="proof-label"><a href="<?= e('/' . $slug . '/video') ?>">Video</a></p>
        <div class="proof-item">
            <div class="proof-item-media">
                <?php if (!empty($video['video_path'])): ?>
                    <video controls preload="metadata" <?= !empty($video['thumb_path']) ? 'poster="' . e(paItaliaSrc((string) $video['thumb_path'])) . '"' : '' ?>>
                        <source src="<?= e(paItaliaSrc((string) $video['video_path'])) ?>" type="<?= e((string) ($video['mime_type'] ?: 'video/mp4')) ?>">
                    </video>
                <?php endif; ?>
            </div>
            <div class="proof-item-text">
                <h1 class="proof-h2"><?= e($title) ?></h1>
                <?php if (!empty($video['description'])): ?><div class="proof-article-body"><?= nl2br(e((string) $video['description'])) ?></div><?php endif; ?>
                <a class="proof-more" href="<?= e('/' . $slug . '/video') ?>">← Tutti i video</a>
            </div>
        </div>
    </div>
</section>
<?php
    return $html . ob_get_clean() . proofPageFoot($artist, $slug);
}

// Evento: data, luogo, locandina, biglietti e aggiunta al calendario.
function renderProofEventDetail(array $artist, string $slug, array $event, ?string $scheduleLabel): string {
    $pageUrl = siteUrl('/' . $slug . '/eventi/' . (int) $event['id']);
    $ogImage = $event['cover_path'] ? siteUrl('/' . ltrim($event['cover_path'], '/')) : '';
    $place = trim(($event['venue'] ?: '') . ($event['venue'] && $event['city'] ? ', ' : '') . ($event['city'] ?: ''));
    $description = $event['description'] ? paItaliaExcerpt((string) $event['description'], 160) : $event['title'] . ' · ' . $artist['display_name'];
    $html = proofPageHead($artist, $slug, (string) $event['title'], $description, $pageUrl, $ogImage);
    ob_start(); ?>
<section class="proof-section">
    <div class="proof-wrap proof-article">
        <p class="proof-label"><a href="<?= e('/' . $slug . '/eventi') ?>">Eventi</a> · <?= e(formatItalianDate($event['event_date'], $artist)) ?><?php if ($scheduleLabel): ?> · <?= e($scheduleLabel) ?><?php endif; ?></p>
        <h1 class="proof-h2"><?= e($event['title']) ?></h1>
        <?php if ($place !== ''): ?><p class="proof-meta"><?= e($place) ?></p><?php endif; ?>
        <?php if (!empty($event['cover_path'])): ?>
            <img class="proof-article-cover" src="<?= e('/' . ltrim($event['cover_path'], '/')) ?>" alt="<?= e($event['title']) ?>">
        <?php endif; ?>
        <?php if (!empty($event['description'])): ?><div class="proof-article-body"><?= nl2br(e($event['description'])) ?></div><?php endif; ?>
        <div class="proof-actions">
            <?php if (!empty($event['ticket_url'])): ?>
                <a class="proof-btn" href="<?= e($event['ticket_url']) ?>" target="_blank" rel="noopener">Biglietti</a>
            <?php endif; ?>
            <?= renderAddToCalendarLinks($event, $slug, $artist, 'proof-btn-outline') ?>
        </div>
        <?php if (!empty($event['accepts_reservations'])): ?>
            <p class="proof-notice" role="status">Questo evento accetta prenotazioni: il modulo è disponibile nella <a href="<?= e('/' . $slug . '/eventi/' . (int) $event['id'] . '?classic=1') ?>">versione standard</a>.</p>
        <?php endif; ?>
        <a class="proof-more" href="<?= e('/' . $slug . '/eventi') ?>">← Tutti gli eventi</a>
    </div>
</section>
<?php
    return $html . ob_get_clean() . proofPageFoot($artist, $slug);
}
