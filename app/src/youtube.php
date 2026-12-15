<?php
require_once __DIR__ . '/spotify.php'; // riusa la funzione httpRequest() già scritta lì

/**
 * Client minimale per YouTube Data API v3. Nessuna dipendenza esterna, stesso approccio già
 * usato per Spotify e per l'SMTP (file_get_contents + stream context).
 *
 * Serve solo una API Key (nessun login utente, nessun OAuth): accede esclusivamente a dati
 * pubblici di un canale (video caricati, titoli, miniature).
 */

function getYoutubeApiKey(): ?string {
    $key = getSiteSetting('youtube_api_key');
    return $key !== '' ? $key : null;
}

// Riconosce e risolve un link/ID canale incollato dal band manager in tre formati comuni:
// https://www.youtube.com/channel/UCxxxx, https://www.youtube.com/@handle,
// https://www.youtube.com/user/nomeutente (formato storico). Restituisce
// ['channel_id' => ..., 'channel_name' => ..., 'uploads_playlist_id' => ...] oppure null.
function youtubeResolveChannel(string $input): ?array {
    $apiKey = getYoutubeApiKey();
    if (!$apiKey) {
        return null;
    }
    $input = trim($input);

    $params = null;
    if (preg_match('#youtube\.com/channel/([a-zA-Z0-9_-]+)#', $input, $m)) {
        $params = 'id=' . urlencode($m[1]);
    } elseif (preg_match('#youtube\.com/@([a-zA-Z0-9_.-]+)#', $input, $m)) {
        $params = 'forHandle=' . urlencode('@' . $m[1]);
    } elseif (preg_match('#youtube\.com/user/([a-zA-Z0-9_-]+)#', $input, $m)) {
        $params = 'forUsername=' . urlencode($m[1]);
    } elseif (preg_match('#^UC[a-zA-Z0-9_-]{20,}$#', $input)) {
        // L'utente ha incollato direttamente l'ID canale (inizia sempre con "UC")
        $params = 'id=' . urlencode($input);
    } elseif (preg_match('#^@?[a-zA-Z0-9_.-]+$#', $input)) {
        // Solo un handle tipo "@nomeband" senza URL completo
        $params = 'forHandle=' . urlencode('@' . ltrim($input, '@'));
    } else {
        return null;
    }

    $url = 'https://www.googleapis.com/youtube/v3/channels?part=snippet,contentDetails&' . $params . '&key=' . urlencode($apiKey);
    $response = httpRequest('GET', $url);
    if (!$response) {
        return null;
    }
    $data = json_decode($response, true);
    if (empty($data['items'][0])) {
        return null;
    }
    $channel = $data['items'][0];

    return [
        'channel_id' => $channel['id'],
        'channel_name' => $channel['snippet']['title'] ?? '',
        // La playlist "tutti i caricamenti" di un canale ha per convenzione lo stesso ID del
        // canale con "UC" sostituito da "UU" — evita una chiamata API aggiuntiva
        'uploads_playlist_id' => 'UU' . substr($channel['id'], 2),
    ];
}

// Ultimi video caricati sul canale (dalla sua playlist "uploads").
// Cache (6 ore, stesso meccanismo di spotifyCacheGet/Set): ogni visita alle pagine video non deve
// generare una chiamata a YouTube. Così il consumo di quota resta basso anche con molto traffico.
function youtubeGetChannelVideos(string $uploadsPlaylistId, int $max = 12): array {
    // Chiave corta: site_settings.setting_key è VARCHAR(60) e l'ID playlist da solo occupa 24 caratteri.
    $cacheKey = 'yt_' . substr(md5($uploadsPlaylistId . '_' . $max), 0, 16);
    $cached = spotifyCacheGet($cacheKey);
    if ($cached !== null) {
        return $cached;
    }
    $apiKey = getYoutubeApiKey();
    if (!$apiKey) {
        return [];
    }
    $url = 'https://www.googleapis.com/youtube/v3/playlistItems?part=snippet&maxResults=' . $max
         . '&playlistId=' . urlencode($uploadsPlaylistId) . '&key=' . urlencode($apiKey);
    $response = httpRequest('GET', $url);
    if (!$response) {
        return [];
    }
    $data = json_decode($response, true);
    $videos = [];
    foreach (($data['items'] ?? []) as $item) {
        $sn = $item['snippet'] ?? [];
        if (empty($sn['resourceId']['videoId'])) {
            continue;
        }
        $videos[] = [
            'video_id' => $sn['resourceId']['videoId'],
            'title' => $sn['title'] ?? '',
            'thumbnail' => $sn['thumbnails']['medium']['url'] ?? ($sn['thumbnails']['default']['url'] ?? null),
            'published_at' => $sn['publishedAt'] ?? null,
        ];
    }
    spotifyCacheSet($cacheKey, $videos, 6 * 3600);
    return $videos;
}

// Cerca video su YouTube per testo (Data API search.list, 100 unità per chiamata): risultati in cache
// per un'ora, così la stessa ricerca non consuma quota due volte. Restituisce elenco di
// ['video_id' => ..., 'title' => ..., 'channel' => ..., 'thumbnail' => ...].
// Estrae l'ID di un video da un testo: accetta l'ID nudo oppure un link YouTube (watch?v=, youtu.be/,
// /shorts/, /embed/, /live/). Restituisce null se non è un video YouTube riconoscibile.
function youtubeVideoIdFromInput(string $input): ?string {
    $input = trim($input);
    if (preg_match('/^[A-Za-z0-9_-]{11}$/', $input)) {
        return $input;
    }
    $parts = parse_url(preg_match('#^https?://#i', $input) ? $input : 'https://' . $input);
    $host = strtolower((string) ($parts['host'] ?? ''));
    if (!$host || !preg_match('/(^|\.)(youtube\.com|youtu\.be|youtube-nocookie\.com)$/', $host)) {
        return null;
    }
    $id = null;
    if ($host === 'youtu.be' || str_ends_with($host, '.youtu.be')) {
        $id = trim((string) ($parts['path'] ?? ''), '/');
    } else {
        parse_str((string) ($parts['query'] ?? ''), $q);
        if (!empty($q['v'])) {
            $id = (string) $q['v'];
        } elseif (preg_match('#^/(shorts|embed|live)/([A-Za-z0-9_-]{11})#', (string) ($parts['path'] ?? ''), $m)) {
            $id = $m[2];
        }
    }
    return ($id && preg_match('/^[A-Za-z0-9_-]{11}$/', $id)) ? $id : null;
}

// Un solo video dato il suo ID (videos.list, 1 unità), con la stessa forma dei risultati di ricerca.
function youtubeVideoById(string $videoId): array {
    $apiKey = getYoutubeApiKey();
    if (!$apiKey) {
        return [];
    }
    $cacheKey = 'yt_v_' . substr(md5($videoId), 0, 16);
    $cached = spotifyCacheGet($cacheKey);
    if ($cached !== null) {
        return $cached;
    }
    $url = 'https://www.googleapis.com/youtube/v3/videos?part=snippet&id=' . urlencode($videoId) . '&key=' . urlencode($apiKey);
    $response = httpRequest('GET', $url);
    if (!$response) {
        return [];
    }
    $data = json_decode($response, true);
    $out = [];
    foreach (($data['items'] ?? []) as $item) {
        $sn = $item['snippet'] ?? [];
        $out[] = [
            'video_id' => (string) ($item['id'] ?? $videoId),
            'title' => (string) ($sn['title'] ?? ''),
            'channel' => (string) ($sn['channelTitle'] ?? ''),
            'thumbnail' => $sn['thumbnails']['medium']['url'] ?? ($sn['thumbnails']['default']['url'] ?? ''),
        ];
    }
    spotifyCacheSet($cacheKey, $out, 6 * 3600);
    return $out;
}

function youtubeSearchVideos(string $query, int $max = 8): array {
    $query = trim($query);
    $apiKey = getYoutubeApiKey();
    if ($query === '' || !$apiKey) {
        return [];
    }
    // Se il testo è un link (o un ID) di YouTube, si cerca quel video preciso invece della ricerca per testo.
    if ($videoId = youtubeVideoIdFromInput($query)) {
        return youtubeVideoById($videoId);
    }
    $cacheKey = 'yt_s_' . substr(md5(mb_strtolower($query) . '_' . $max), 0, 16);
    $cached = spotifyCacheGet($cacheKey);
    if ($cached !== null) {
        return $cached;
    }
    $url = 'https://www.googleapis.com/youtube/v3/search?part=snippet&type=video&maxResults=' . (int) $max
         . '&q=' . urlencode($query) . '&key=' . urlencode($apiKey);
    $response = httpRequest('GET', $url);
    if (!$response) {
        return [];
    }
    $data = json_decode($response, true);
    $out = [];
    foreach (($data['items'] ?? []) as $item) {
        $vid = $item['id']['videoId'] ?? '';
        if ($vid === '') {
            continue;
        }
        $sn = $item['snippet'] ?? [];
        $out[] = [
            'video_id' => $vid,
            'title' => (string) ($sn['title'] ?? ''),
            'channel' => (string) ($sn['channelTitle'] ?? ''),
            'thumbnail' => $sn['thumbnails']['medium']['url'] ?? ($sn['thumbnails']['default']['url'] ?? ''),
        ];
    }
    spotifyCacheSet($cacheKey, $out, 3600);
    return $out;
}

