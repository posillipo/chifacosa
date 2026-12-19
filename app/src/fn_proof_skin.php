<?php
// Wrapper del tema Ostro: stessi renderer Proof, con il linguaggio visivo di Ostro quando il profilo usa Ostro.
// Il renderer di base (proofCore*) resta invariato.

function proofSkin(array $artist, string $html): string {
    return (($artist['page_theme'] ?? '') === 'ostro') ? ostroInnerFromProof($html) : $html;
}

function renderProofBlogIndex(array $artist, string $slug, array $posts, array $filter = ['q' => '', 'cats' => [], 'tag' => '']): string {
    return proofSkin($artist, proofCoreBlogIndex($artist, $slug, $posts, $filter));
}

function renderProofBlogPost(array $post, array $artist, string $slug): string {
    return proofSkin($artist, proofCoreBlogPost($post, $artist, $slug));
}

function renderProofArgomentiPage(array $artist, string $slug): string {
    return proofSkin($artist, proofCoreArgomentiPage($artist, $slug));
}

function renderProofTimelinePage(array $artist, string $slug): string {
    return proofSkin($artist, proofCoreTimelinePage($artist, $slug));
}

function renderProofTimelinePostPage(array $post, array $artist, string $slug, array $photos, array $sameDayPosts, bool $isOwner = false, bool $isScheduledFuture = false, bool $isPreview = false): string {
    return proofSkin($artist, proofCoreTimelinePostPage($post, $artist, $slug, $photos, $sameDayPosts, $isOwner, $isScheduledFuture, $isPreview));
}

function renderProofContatti(array $artist, string $slug, bool $formSent, ?string $formError, ?string $conversionEventId = null): string {
    return proofSkin($artist, proofCoreContatti($artist, $slug, $formSent, $formError, $conversionEventId));
}

function renderProofItemPage(array $artist, string $slug, array $o): string {
    return proofSkin($artist, proofCoreItemPage($artist, $slug, $o));
}

function renderProofVideoDetailPage(array $artist, string $slug, array $video): string {
    return proofSkin($artist, proofCoreVideoDetailPage($artist, $slug, $video));
}

function renderProofEventDetail(array $artist, string $slug, array $event, ?string $scheduleLabel): string {
    return proofSkin($artist, proofCoreEventDetail($artist, $slug, $event, $scheduleLabel));
}

// Converte l'HTML di una pagina Proof nel linguaggio visivo di Ostro: foglio di stile e classi ostx-.
function ostroInnerFromProof(string $html): string {
    $html = str_replace('/assets/themes/proof/css/proof.css', '/assets/themes/ostro/css/ostro.css', $html);
    return preg_replace('/\bproof-/', 'ostx-', $html);
}
