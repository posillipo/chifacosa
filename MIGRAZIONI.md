# Registro migrazioni database

Elenco cronologico di tutte le modifiche allo schema applicate finora in produzione (già
eseguite). Utile come riferimento per sapere cosa contiene il database attuale, e come modello
per le prossime migrazioni.

Procedura standard per ogni voce: Portainer → Containers → `myband_db` → Console →
`mysql -u chifacosa_user -p chifacosa` (password: vedi `ADMIN_SETUP.md`), poi incolla il comando.

## 1. Ruolo admin (`is_admin` su `users`)
```sql
ALTER TABLE users ADD COLUMN is_admin TINYINT(1) NOT NULL DEFAULT 0;
```

## 2. Permalink SEO per il blog (`slug` su `blog_posts`)
```sql
ALTER TABLE blog_posts ADD COLUMN slug VARCHAR(180) NOT NULL DEFAULT '';
ALTER TABLE blog_posts ADD COLUMN excerpt VARCHAR(300);
ALTER TABLE blog_posts ADD UNIQUE KEY uniq_user_slug (user_id, slug);
```

## 3. Verifica email + tracking GTM/Pixel
```sql
ALTER TABLE users
  ADD COLUMN email_verified TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN verification_token VARCHAR(64) DEFAULT NULL,
  ADD COLUMN verification_expires DATETIME DEFAULT NULL;

INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES
  ('gtm_head_script', ''), ('gtm_body_script', ''), ('fb_pixel_script', '');
```

## 4. Configurazione SMTP da admin
```sql
INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES
  ('smtp_host', ''), ('smtp_port', '587'), ('smtp_user', ''), ('smtp_pass', ''),
  ('smtp_secure', 'tls'), ('smtp_from', ''), ('smtp_from_name', 'CHI FA COSA');
```

## 5. Opzione verifica certificato SSL
```sql
INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES ('smtp_verify_cert', '1');
```

## 6. Google Analytics
```sql
INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES ('ga_measurement_id', '');
```

## 7. Icona "sito web personale" sui link
```sql
ALTER TABLE links ADD COLUMN is_website_icon TINYINT(1) NOT NULL DEFAULT 0;
```

## 8. Tema dashboard band manager (scuro/chiaro)
```sql
ALTER TABLE profiles ADD COLUMN dashboard_theme VARCHAR(10) NOT NULL DEFAULT 'dark';
```

## 9. Login persistente "ricordami"
```sql
CREATE TABLE IF NOT EXISTS remember_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    selector VARCHAR(24) NOT NULL UNIQUE,
    validator_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

## 10. URL Privacy Policy per il footer pubblico
```sql
INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES ('privacy_policy_url', '');
```

## 11. Integrazione Spotify (collegamento artista + credenziali API)
```sql
ALTER TABLE profiles
  ADD COLUMN spotify_artist_id VARCHAR(50) DEFAULT NULL,
  ADD COLUMN spotify_artist_name VARCHAR(200) DEFAULT NULL;

INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES
  ('spotify_client_id', ''), ('spotify_client_secret', ''),
  ('spotify_app_token', ''), ('spotify_app_token_expires', '');
```

## 12. Segui via email
```sql
CREATE TABLE IF NOT EXISTS followers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    email VARCHAR(190) NOT NULL,
    verified TINYINT(1) NOT NULL DEFAULT 0,
    token VARCHAR(64) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_user_email (user_id, email),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

## 13. Import dati legacy (vecchio myband.it)
```sql
ALTER TABLE users
  ADD COLUMN legacy_gestore_id INT DEFAULT NULL,
  ADD COLUMN legacy_band_id INT DEFAULT NULL,
  ADD COLUMN legacy_stato VARCHAR(20) DEFAULT NULL;

ALTER TABLE profiles
  ADD COLUMN genere VARCHAR(100) DEFAULT NULL,
  ADD COLUMN citta VARCHAR(100) DEFAULT NULL,
  ADD COLUMN provincia VARCHAR(50) DEFAULT NULL,
  ADD COLUMN telefono VARCHAR(50) DEFAULT NULL;
```
Dopo questo comando, l'importazione vera e propria (1.835 record) si esegue da
**Area Admin → Import legacy**, non via SQL diretto — legge il CSV incluso nel codice e crea gli
account con `is_active = 0` (bloccati, non pubblici, finché non deciso come attivarli).

## 14. Copertina brani audio
```sql
ALTER TABLE audio_tracks ADD COLUMN cover_path VARCHAR(255) DEFAULT NULL;
```

## 15. Copertina per Link, Blog ed Eventi
```sql
ALTER TABLE links ADD COLUMN cover_path VARCHAR(255) DEFAULT NULL;
ALTER TABLE blog_posts ADD COLUMN cover_path VARCHAR(255) DEFAULT NULL;
ALTER TABLE events ADD COLUMN cover_path VARCHAR(255) DEFAULT NULL;
```

## 16. Integrazione YouTube
```sql
ALTER TABLE profiles
  ADD COLUMN youtube_channel_id VARCHAR(50) DEFAULT NULL,
  ADD COLUMN youtube_channel_name VARCHAR(200) DEFAULT NULL;

INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES ('youtube_api_key', '');
```

## 17. Recupero password
```sql
ALTER TABLE users
  ADD COLUMN reset_token VARCHAR(64) DEFAULT NULL,
  ADD COLUMN reset_token_expires DATETIME DEFAULT NULL;
```

## 18. Podcast collegato a Spotify
```sql
ALTER TABLE profiles
  ADD COLUMN spotify_show_id VARCHAR(50) DEFAULT NULL,
  ADD COLUMN spotify_show_name VARCHAR(200) DEFAULT NULL;
```
Nessuna nuova credenziale da configurare: riusa la stessa API Key Spotify già impostata in
Area Admin → Spotify.

## 19. Campi profilo mancanti in dashboard (genere, città, provincia, telefono)
Le colonne esistono già dalla migrazione 13 (import legacy) — questa sezione non richiede
nuovi comandi SQL, solo il nuovo codice che finalmente le espone in Dashboard → Profilo.

## 20. Tipo di account (Band/Fan/Etichetta) e lista "Band che amo" dei Fan
```sql
ALTER TABLE users
  ADD COLUMN account_type ENUM('band','fan','label') NOT NULL DEFAULT 'band',
  ADD COLUMN account_type_chosen TINYINT(1) NOT NULL DEFAULT 0;

-- IMPORTANTE: segna tutti gli account già esistenti come "tipo già scelto", altrimenti al
-- prossimo login vedrebbero comparire la schermata di scelta anche se sono account reali già
-- attivi da tempo (compresi i profili importati dal vecchio sistema)
UPDATE users SET account_type_chosen = 1 WHERE account_type_chosen = 0;

CREATE TABLE IF NOT EXISTS fan_favorite_bands (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    spotify_artist_id VARCHAR(50) NOT NULL,
    spotify_artist_name VARCHAR(200) NOT NULL,
    artist_image VARCHAR(500) DEFAULT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_user_artist (user_id, spotify_artist_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

## 21. Segui tra account + Timeline aggregata (con compositore "Pubblica")
```sql
CREATE TABLE IF NOT EXISTS account_follows (
    id INT AUTO_INCREMENT PRIMARY KEY,
    follower_user_id INT NOT NULL,
    followed_user_id INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_follow (follower_user_id, followed_user_id),
    FOREIGN KEY (follower_user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (followed_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS timeline_posts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    testo TEXT DEFAULT NULL,
    image_path VARCHAR(255) DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```
Entrambe puramente additive, nessuna modifica a tabelle esistenti. Reversibili con
`DROP TABLE account_follows;` e `DROP TABLE timeline_posts;` se la funzionalità non convince.

## 22. Nuovo modulo Brani (ricerca Spotify al posto dell'upload mp3)
```sql
CREATE TABLE IF NOT EXISTS favorite_tracks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    spotify_track_id VARCHAR(50) NOT NULL,
    track_name VARCHAR(200) NOT NULL,
    artist_name VARCHAR(200) DEFAULT NULL,
    track_image VARCHAR(500) DEFAULT NULL,
    spotify_url VARCHAR(500) DEFAULT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_user_track (user_id, spotify_track_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```
Su richiesta esplicita, i vecchi brani caricati come mp3 vanno eliminati (non solo lasciati
inutilizzati):
```sql
DELETE FROM audio_tracks;
```
La tabella resta nello schema (per compatibilità), ma svuotata — nessun brano mp3 residuo.
Se vuoi anche liberare lo spazio disco dei file fisici già caricati:
```bash
rm -rf /data/compose/26/app/public/uploads/audio/*
```

## 23. Data di pubblicazione per gli eventi (per l'ordinamento corretto nella Timeline)
```sql
ALTER TABLE events ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP;
```
Distingue quando un evento è stato **pubblicato** (usato per ordinare la Timeline) da quando
**si terrà** (`event_date`, resta invariato e continua a comparire nella pagina dedicata
all'evento). Gli eventi già esistenti riceveranno automaticamente la data odierna come
`created_at` (comportamento di default per le righe già presenti quando si aggiunge una colonna
con `DEFAULT CURRENT_TIMESTAMP`).

## 24. Modulo Menù (categorie e piatti con allergeni, disponibile per qualsiasi tipo di account)
```sql
CREATE TABLE IF NOT EXISTS menu_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    name VARCHAR(120) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS menu_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    category_id INT NOT NULL,
    name VARCHAR(150) NOT NULL,
    description VARCHAR(300) DEFAULT NULL,
    price DECIMAL(6,2) DEFAULT NULL,
    allergens VARCHAR(60) DEFAULT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES menu_categories(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```
`allergens` salva una stringa tipo `"1,4,7"` con i codici numerici dei 14 allergeni UE
(Regolamento 1169/2011), elencati in `functions.php::MENU_ALLERGENS`. Pagina dashboard
`dashboard_menu.php`, pagina pubblica `/slug/menu`. Il tab "Menù" compare sulla pagina pubblica
solo se esiste almeno un piatto attivo.

## 25. Menu di Navigazione (nascondi singoli tab standard dal menu pubblico)
```sql
CREATE TABLE IF NOT EXISTS profile_navigation_menu (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    name VARCHAR(50) NOT NULL,
    icon VARCHAR(50) NULL,
    url VARCHAR(255) NOT NULL,
    is_visible TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_user_name (user_id, name),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```
Pagina dashboard `dashboard_nav_menu.php`: permette di nascondere i tab standard (Home,
Timeline, Blog, Brani, Menù, Eventi, Contatti) dal menu pubblico del proprio profilo. Le righe
per un profilo si creano automaticamente al primo accesso alla pagina (nessun bisogno di
popolarle a mano) — un profilo che non l'ha mai aperta non ha righe qui, e quindi nessun tab
nascosto, esattamente come prima di questa funzionalità. Le integrazioni (Spotify, Podcast,
Video, il pulsante "Segui") non sono coperte, restano sempre governate dalla loro logica
esistente.

## 26. Prenotazione tavoli per gli eventi
```sql
ALTER TABLE events ADD COLUMN accepts_reservations TINYINT(1) NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS table_reservations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    event_id INT NULL,
    guest_name VARCHAR(120) NOT NULL,
    guest_email VARCHAR(190) NOT NULL,
    guest_phone VARCHAR(30) DEFAULT NULL,
    party_size SMALLINT UNSIGNED NOT NULL,
    notes VARCHAR(300) DEFAULT NULL,
    status ENUM('pending','confirmed','declined','cancelled','no_show','completed') NOT NULL DEFAULT 'confirmed',
    marketing_opt_in TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    INDEX idx_owner_status (user_id, status),
    INDEX idx_guest_email (guest_email)
) ENGINE=InnoDB;
```
Il gestore attiva "Accetta prenotazioni tavolo" su un singolo evento da `dashboard_events.php`;
solo allora `evento.php` mostra il modulo pubblico di prenotazione (nome, email, telefono,
numero di persone, note, consenso facoltativo a ricevere aggiornamenti/offerte in futuro —
separato dalla prenotazione stessa per restare in regola: la prenotazione da sola autorizza a
ricontattare solo per quella prenotazione). Le prenotazioni si vedono/gestiscono da
`dashboard_reservations.php`, che offre anche una vista "clienti" raggruppata per email con lo
storico di chi ha già prenotato — pensata per superare il limite del sistema "Segui"
(`followers`), che è solo un elenco email da broadcast senza storico né dati di contatto
completi. `event_id` resta nullable apposta: una futura fase "prenotazioni libere" (non legate
a un evento) userà la stessa tabella senza nuove migrazioni.

## 27. Separatori e mappa (gratuita, OpenStreetMap) tra i Link in Bio
```sql
ALTER TABLE links
  ADD COLUMN link_type ENUM('link','divider','map') NOT NULL DEFAULT 'link',
  ADD COLUMN map_lat DECIMAL(10,7) DEFAULT NULL,
  ADD COLUMN map_lng DECIMAL(10,7) DEFAULT NULL;
```
Due nuovi tipi di voce nella stessa lista di `dashboard_links.php`, riordinabili con le stesse
frecce dei link normali: un **separatore** (solo un titolo di sezione, es. "Per prenotare", non
cliccabile) e una **mappa** (indirizzo cercato tramite Nominatim/OpenStreetMap — gratuito, nessuna
chiave API — e mostrato come mappa incorporata sulla pagina pubblica, sempre da OpenStreetMap,
anch'esso gratuito). Vedi `app/src/geocoding.php`. I link esistenti restano tutti `link_type='link'`
per via del `DEFAULT`, nessun impatto sui dati già presenti.

## 28. Link personalizzato per i post (redirect via JS sulla pagina, non nel feed)
```sql
ALTER TABLE profiles
  ADD COLUMN custom_feed_guid VARCHAR(500) DEFAULT NULL,
  ADD COLUMN custom_feed_guid_since DATETIME DEFAULT NULL;
```
Da Dashboard → Feed RSS, un utente può impostare un URL personalizzato che si applica ai post
pubblicati da quando il campo è stato impostato/modificato in poi (`custom_feed_guid_since`,
aggiornato automaticamente a ogni cambio di valore) — i post già esistenti al momento del
salvataggio non vengono toccati.

Prima versione (ora corretta): il link personalizzato sostituiva `<link>` nel feed RSS
(`feed.php`). Si è rivelato incompatibile con Metricool, che per l'immagine dei post automatici
non guarda `<enclosure>`/`<media:content>` ma legge sempre l'`og:image` della pagina puntata da
`<link>` — puntando al sito esterno, Metricool prendeva l'immagine sbagliata (o nessuna).

Comportamento attuale: `<link>` e `<guid>` nel feed RSS restano **sempre** il permalink interno
chifacosa.it (che ha gli og:image/og:title corretti). È invece la pagina di destinazione del
singolo contenuto (`timeline_post.php`, `blog_post.php`, `evento.php`) a reindirizzare i
visitatori umani all'URL esterno via JavaScript (`emitCustomFeedLinkRedirect()` in
`functions.php`, chiamata nell'`<head>`) non appena la pagina carica. I bot che leggono solo
l'HTML statico (Metricool, Facebook, ecc.) non eseguono JS e continuano a leggere gli og:image
corretti; solo chi clicca davvero dal social/feed finisce sul sito esterno.

Il valore resta invariato finché l'utente non lo modifica o lo svuota: se nel frattempo pubblica
più post, tutti reindirizzano allo stesso link finché il campo non viene aggiornato. (Le colonne
si chiamano ancora `custom_feed_guid*` per non richiedere una nuova migrazione dopo le due
correzioni successive al meccanismo — sono solo nomi interni, non visibili all'utente.)

## 29. Profili multipli per utente ("Crea nuovo profilo")
```sql
ALTER TABLE profile_admins ADD COLUMN role ENUM('coadmin','owner') NOT NULL DEFAULT 'coadmin';
```
Riusa la tabella `profile_admins` già esistente per "Team e co-admin", distinguendo due casi con
la nuova colonna `role`:

- **`coadmin`** (comportamento esistente, invariato): un altro utente promosso da Team e
  co-admin — accesso volutamente limitato a Timeline e Brani, come documentato in
  `dashboard_team.php`.
- **`owner`** (nuovo): un profilo che l'utente ha creato da sé da Dashboard → I tuoi profili
  (`dashboard_profiles.php`) — stesso account di login, nessuna registrazione separata, ma un
  secondo profilo pubblico (slug/pagina) del tutto proprio. A differenza di un co-admin, chi ha
  `role='owner'` ha accesso pieno a tutte le pagine di gestione contenuti (Link, Eventi, Blog,
  Menù, Profilo, Feed RSS, Tema, integrazioni, ecc.), non solo Timeline e Brani.

Il profilo creato è una riga `users`/`profiles` a tutti gli effetti (email sintetica univoca,
password casuale mai comunicata — non è pensato per un login diretto, solo per essere gestito
via switch dal profilo che l'ha creato), quindi nessuna nuova tabella: stessa struttura dati di
un account normale. Lo switch tra profili (menu in alto in dashboard) esisteva già da prima per
i co-admin; questa migrazione lo estende con lo stesso meccanismo (`getActingProfile()`) a tutte
le pagine di gestione contenuti, ma solo per chi ha `role='owner'` (o è il titolare) — i co-admin
restano limitati esattamente come prima, nessuna modifica al loro perimetro.

## 30. Privacy/Cookie e Tracking personalizzabili per profilo
```sql
ALTER TABLE profiles ADD COLUMN privacy_tracking_settings TEXT DEFAULT NULL;
```
Un unico campo JSON (invece di tante colonne separate, per non richiedere una nuova migrazione a
ogni parametro futuro) con le chiavi: `privacy_script`, `privacy_policy_url`,
`ga_measurement_id`, `gtm_head_script`, `gtm_body_script`, `fb_pixel_script`, `fb_pixel_id`,
`fb_capi_token`. Gestito da `dashboard_privacy_tracking.php` (Dashboard → menu hamburger →
Privacy e Tracking), decodificato da `getProfileTracking()` in `functions.php`.

Per impostazione predefinita ogni pagina pubblica usa le impostazioni generali del sito (pannello
ADMIN → Privacy/Cookie, Tracking). Se il profilo compila un campo qui, **solo quel campo**
prevale su quello generale del sito per le sue pagine pubbliche — gli altri campi lasciati vuoti
continuano a usare quelli del sito (fallback per-campo, non tutto-o-niente). Le funzioni
`embedPrivacyScript()`, `embedTrackingHead()`, `embedTrackingBodyStart()`,
`embedGoogleAnalytics()`, `renderSiteFooterBar()`, `sendMetaConversionEvent()` e
`embedClientSideConversionEvent()` accettano ora un parametro opzionale `$profile` proprio per
questo — omesso (pagine di sistema come login/registrazione, senza un profilo specifico) restano
col comportamento di sempre, solo le impostazioni dell'admin.

La Meta Conversions API del profilo (se `fb_pixel_id`+`fb_capi_token` sono compilati) invia
automaticamente un evento quando qualcuno segue quel profilo (`follow_account.php`,
`follow_confirm.php`), scrive dal form Contatti (`contatti.php`) o prenota un tavolo/posto a un
suo evento (`reserve_table.php`).

## 31. Assistente AI (Google Gemini) per generare i testi della Timeline

Nessuna migrazione SQL: riusa la tabella `site_settings` già esistente (chiave
`gemini_api_key`, impostata da `admin_gemini.php`, nessuna `ALTER TABLE` necessaria).

Aggiunge un pulsante "✨ Genera con AI" nel modulo Timeline (`dashboard_post.php`): l'utente
scrive qualche parola chiave, `dashboard_ai_caption.php` (endpoint AJAX, stesso profilo/CSRF di
sempre) chiama `geminiGenerateText()` in `app/src/gemini.php` — un client minimale per l'API REST
di Google Gemini (livello gratuito, chiave da aistudio.google.com/apikey, stesso pattern già
usato per Spotify/YouTube: solo `httpRequest()`, nessuna libreria esterna) — e restituisce un
testo pronto che l'utente può modificare liberamente prima di pubblicare. Chiave unica
condivisa da tutti i profili (come Spotify/YouTube), impostata in ADMIN → Assistente AI.

## 32. Miniatura leggera per le foto della Timeline (`timeline_posts.image_thumb_path`)

```sql
ALTER TABLE timeline_posts ADD COLUMN image_thumb_path VARCHAR(255) DEFAULT NULL;
```

Le foto caricate da telefono/fotocamera possono pesare diversi MB, ma nella lista/feed della
Timeline vengono mostrate solo come miniature 56-64px — scaricare il file intero solo per quello
è uno spreco di banda, specie scorrendo molti post. Ora, quando si allega una foto in
`dashboard_post.php`, il browser genera anche una miniatura leggera JPEG (max 320px, qualità
0.82, via `<canvas>` — stesso approccio già usato per il ritaglio avatar, nessun GD/Imagick
lato server) e la salva in `image_thumb_path`.

`getTimelineFeedForUsers()` espone `cover_thumb` (= `image_thumb_path` se presente, altrimenti
ricade su `image_path`) accanto al normale `cover`; `renderTimelineFeedItem()` e
`renderDashboardTimelineItem()` (le liste pubblica e privata) usano `cover_thumb` per la
miniatura. **La foto originale a piena qualità non viene mai toccata**: `timeline_post.php`
(la pagina del singolo post) continua a mostrare sempre `image_path`, il file esattamente come
caricato — nessuna riduzione di peso o qualità aprendo il link. I post pubblicati prima di
questa modifica (senza miniatura) continuano a funzionare col fallback su `image_path`.

## 33. Nuovo modulo "Attori che amo" (`fan_favorite_actors`)

```sql
CREATE TABLE IF NOT EXISTS fan_favorite_actors (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    tmdb_person_id VARCHAR(50) NOT NULL,
    actor_name VARCHAR(200) NOT NULL,
    actor_image VARCHAR(500) DEFAULT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_user_actor (user_id, tmdb_person_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

Stesso principio di "Band che amo" (con Spotify), ma per attori/attrici via **TMDb (The Movie
Database)**: `app/src/tmdb.php` è un client minimale (`getTmdbApiKey()`, `tmdbSearchPerson()`,
via `httpRequest()` GET — nessuna libreria esterna), chiave configurata in ADMIN → TMDb
(`site_settings.tmdb_api_key`, nessuna nuova colonna necessaria per quella). `dashboard_fan_actors.php`
è il modulo di gestione con ricerca live via `fetch()` (stesso pattern appena introdotto per
"Band che amo": parte da sola mentre si scrive, aggiungi/rimuovi aggiornano la lista senza
ricaricare la pagina). `attori_che_amo.php` è la pagina pubblica dedicata
(`/slug/attori-che-amo`), con un vero tab nel menu pubblico (`publicNav()`, chiave
`attorichamo`) mostrato solo se il profilo ha almeno un attore aggiunto — stessa logica di
attivazione/visibilità di "Band che amo", coerente anche nei temi "Giardino Anomalo"/"Scorrimento
Infinito". Aggiunta anche una nuova voce in `PUBLIC_NAV_ITEM_KEYS`/`createDefaultProfileNavMenu()`.

## 34. Nuovo modulo "Film che amo" (`fan_favorite_movies`)

```sql
CREATE TABLE IF NOT EXISTS fan_favorite_movies (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    tmdb_movie_id VARCHAR(50) NOT NULL,
    movie_title VARCHAR(200) NOT NULL,
    movie_image VARCHAR(500) DEFAULT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_user_movie (user_id, tmdb_movie_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

Terzo modulo di questa famiglia (dopo "Band che amo" con Spotify e "Attori che amo" con TMDb),
stessa identica architettura ma per film — `tmdbSearchMovie()` in `app/src/tmdb.php` (usa la
stessa chiave TMDb già configurata, endpoint `/search/movie`, immagine = locandina invece della
foto profilo). `dashboard_fan_movies.php` (ricerca live via `fetch()`), `film_che_amo.php`
(pagina pubblica `/slug/film-che-amo`), tab pubblico condizionale (`filmcheamo` in
`PUBLIC_NAV_ITEM_KEYS`/`publicNav()`, mostrato solo se il profilo ha almeno un film aggiunto).

## 35. Nota personale + pagina di dettaglio condivisibile per Band/Attori/Film che amo

```sql
ALTER TABLE fan_favorite_bands ADD COLUMN note TEXT DEFAULT NULL;
ALTER TABLE fan_favorite_actors ADD COLUMN note TEXT DEFAULT NULL;
ALTER TABLE fan_favorite_movies ADD COLUMN note TEXT DEFAULT NULL;
```

Estende i tre moduli "che amo" con 4 funzionalità richieste per tutti (presenti e futuri):

1. **Nota personale**: in ciascuna delle tre pagine dashboard, ogni elemento della lista ha ora
   un editor inline ("+ Aggiungi una nota" / "Modifica nota") per spiegare perché piace —
   salvata via `fetch()` (azione `save_note`) senza ricaricare la pagina, colonna `note` sulle
   tre tabelle.
2. **Pagina di dettaglio condivisa**: `fan_favorite_item.php` (un solo file per tutti e tre i
   tipi, invece di tre quasi identici — la configurazione per tipo, tutta lì dentro, rende
   banale aggiungere un quarto modulo in futuro) mostra immagine, nota personale, e info
   aggiuntive **recuperate in tempo reale dall'API** (non salvate nel database: sempre
   aggiornate, e la pagina funziona comunque se l'API non risponde) — `spotifyGetArtist()`
   esteso con generi/follower/popolarità, nuove `tmdbGetPersonDetails()`/`tmdbGetMovieDetails()`
   in `app/src/tmdb.php` per biografia/trama.
3. **URL dedicato e condivisibile**: `/slug/band-che-amo/ID`, `/slug/attori-che-amo/ID`,
   `/slug/film-che-amo/ID` (nuove regole in `.htaccess`, prima di quelle dell'elenco), con
   `og:title`/`og:description`/`og:image`/Twitter Card completi per l'anteprima sui social —
   cliccare un elemento nelle tre pagine-elenco ora porta qui invece che direttamente a
   Spotify/TMDb (il link esterno resta comunque disponibile nella pagina di dettaglio).
4. **Feed unificato**: `getTimelineFeedForUsers()` include ora anche band/attori/film aggiunti
   di recente (tipi `band_favorita`/`attore_favorito`/`film_favorito`), con link alla nuova
   pagina di dettaglio — compaiono quindi nella Timeline pubblica e nel Feed della dashboard
   come qualsiasi altro contenuto pubblicato.

## 36. Controllo visibilità nel Feed per Band/Attori/Film che amo

```sql
ALTER TABLE fan_favorite_bands ADD COLUMN show_in_feed TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE fan_favorite_actors ADD COLUMN show_in_feed TINYINT(1) NOT NULL DEFAULT 1;
ALTER TABLE fan_favorite_movies ADD COLUMN show_in_feed TINYINT(1) NOT NULL DEFAULT 1;
```

Nelle tre pagine dashboard, sotto "Rimuovi" compare ora un pulsante **+Feed** che attiva/disattiva
(via `fetch()`, azione `toggle_feed`) la comparsa del singolo elemento nella Timeline pubblica e
nel Feed della dashboard — colorato quando attivo, grigio ("secondary") quando disattivo. Gli
elementi restano comunque nella lista/pagina di dettaglio del profilo: la colonna controlla solo
`getTimelineFeedForUsers()`, che ora filtra `WHERE ... show_in_feed = 1`. Default `1` per non
alterare il comportamento degli elementi già aggiunti.

## 37. Logica di pubblicazione stile Timeline per Band/Attori/Film/Brani che amo

```sql
ALTER TABLE fan_favorite_bands
  ADD COLUMN image_path VARCHAR(500) DEFAULT NULL,
  ADD COLUMN image_thumb_path VARCHAR(500) DEFAULT NULL,
  ADD COLUMN publish_at DATETIME DEFAULT NULL;

ALTER TABLE fan_favorite_actors
  ADD COLUMN image_path VARCHAR(500) DEFAULT NULL,
  ADD COLUMN image_thumb_path VARCHAR(500) DEFAULT NULL,
  ADD COLUMN publish_at DATETIME DEFAULT NULL;

ALTER TABLE fan_favorite_movies
  ADD COLUMN image_path VARCHAR(500) DEFAULT NULL,
  ADD COLUMN image_thumb_path VARCHAR(500) DEFAULT NULL,
  ADD COLUMN publish_at DATETIME DEFAULT NULL;

ALTER TABLE favorite_tracks
  ADD COLUMN note TEXT DEFAULT NULL,
  ADD COLUMN show_in_feed TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN image_path VARCHAR(500) DEFAULT NULL,
  ADD COLUMN image_thumb_path VARCHAR(500) DEFAULT NULL,
  ADD COLUMN publish_at DATETIME DEFAULT NULL;

UPDATE profile_navigation_menu SET name = 'Brani che amo' WHERE name = 'Brani';
```

Estende i quattro moduli "che amo" con la stessa logica di pubblicazione già usata nella Timeline
(vedi `dashboard_post.php`), sostituendo il precedente pulsante rapido **+Feed** con un pannello
completo "✏️ Gestisci pubblicazione" per ciascun elemento:

1. **Testo con AI**: la nota personale esistente diventa anche il testo del post, con il pulsante
   **✨ Genera con AI** (stesso `/dashboard_ai_caption.php` della Timeline) per scrivere una bozza
   a partire da qualche parola chiave.
2. **Foto opzionale**: si può caricare una foto personale per l'elemento (con miniatura generata
   nel browser, come i post della Timeline) — se presente, viene usata al posto della cover
   ufficiale (Spotify/TMDb) nel Feed e nella pagina di dettaglio; la cover ufficiale resta comunque
   sempre visibile nella lista di gestione e come ripiego se non è stata caricata nessuna foto.
3. **Pubblico / Solo io**: radio button che sostituisce il tasto +Feed — stesso significato di
   prima (controlla solo `show_in_feed`, cioè la comparsa nel Feed aggregato), ma con la stessa
   interfaccia della Timeline. L'elemento resta comunque sempre visibile nella sua lista pubblica
   dedicata e nella pagina di dettaglio, "Solo io" lo nasconde solo dal Feed.
4. **Programma la pubblicazione**: nuova colonna `publish_at` — se impostata, l'elemento compare
   nel Feed solo a partire da quella data (`getTimelineFeedForUsers()` filtra
   `publish_at IS NULL OR publish_at <= NOW()`), esattamente come i post programmati della Timeline.
5. **Link personalizzato per il feed**: stessa impostazione di profilo già usata dalla Timeline
   (`profiles.custom_feed_guid`/`custom_feed_guid_since`, nessuna colonna nuova) — resa disponibile
   anche nei pannelli di Band/Attori/Film/Brani che amo, con lo stesso comportamento: chi clicca
   sulla pagina di dettaglio di un elemento pubblicato da quel momento in poi viene reindirizzato
   lì via JS (`emitCustomFeedLinkRedirect()`), mentre RSS/crawler vedono sempre il permalink interno
   con l'immagine corretta.

Inoltre, "Brani" diventa "Brani che amo" a tutti gli effetti (nav pubblica, dashboard, titoli),
raggiunge la stessa parità delle altre tre sezioni (nota/testo, foto, pagina di dettaglio
condivisibile, controllo Feed) e guadagna una pagina di dettaglio pubblica dedicata su
`/slug/brani/ID/scheda` (nuovo file `favorite_track_item.php` — non può stare su `/slug/brani/ID`
"nudo" perché quella route è già di `track.php`, funzione precedente e diversa per i brani
caricati come file audio, tabella `audio_tracks`). L'RSS (`feed.php`) ora include anche i Brani che
amo, dato che hanno finalmente una loro `og:image` propria da mostrare (prima erano esclusi perché
linkavano direttamente a Spotify). L'`UPDATE` su `profile_navigation_menu` rinomina la voce di menu
già salvata per i profili esistenti, altrimenti il controllo di visibilità di quella voce smetterebbe
di funzionare per chi l'ha già personalizzata.

## 38. Sincronizzazione Cinema: film in programmazione nel modulo Link

```sql
ALTER TABLE profiles
  ADD COLUMN cinema_films_json_url VARCHAR(500) DEFAULT NULL,
  ADD COLUMN cinema_films_synced_at DATETIME DEFAULT NULL;

ALTER TABLE links
  MODIFY COLUMN link_type ENUM('link','divider','map','film') NOT NULL DEFAULT 'link',
  ADD COLUMN external_ref VARCHAR(64) DEFAULT NULL,
  ADD UNIQUE KEY uniq_user_external_ref (user_id, external_ref);
```

Nuova funzionalità dedicata ai profili cinema (Dashboard → menu hamburger → **Cinema**):
incollando l'URL di un feed JSON film in programmazione (formato 18tickets, `{"films": [...]}`),
il sito crea automaticamente un pulsante per film nel modulo **Link** — locandina (scaricata e
salvata localmente, non hotlinkata), titolo e link alla pagina del film (`film_url`).

È una **sincronizzazione vera** (`syncCinemaFilms()` in `functions.php`), non un semplice
aggiungi: ogni volta aggiunge i film nuovi trovati nel JSON, aggiorna titolo/link di quelli già
presenti, e **rimuove** quelli non più in programmazione — il modulo Link rispecchia sempre
esattamente il JSON. I pulsanti creati così sono riconoscibili dalla colonna `link_type='film'`
e dal loro `external_ref` (l'id del film nel JSON, usato per il confronto ad ogni sync); lato
pubblico compaiono sempre **in fondo** all'elenco Link, dopo tutti gli altri pulsanti, a
prescindere dal loro `sort_order`.

Due modalità di sincronizzazione, entrambe disponibili dalla stessa pagina:
1. **Manuale**: pulsante "Sincronizza ora".
2. **Automatica periodica**: un nuovo endpoint pubblico `cron_cinema_sync.php`, protetto da un
   token segreto (generato al primo utilizzo e salvato in `site_settings`), pensato per essere
   richiamato da un cron di sistema — sincronizza tutti i profili che hanno un URL configurato,
   non solo uno. Il comando esatto (con token) è mostrato nella pagina Cinema di ogni profilo che
   ha già impostato un URL.

## 39. Nuovo modulo "Libri che amo" (Google Books API)

```sql
CREATE TABLE IF NOT EXISTS fan_favorite_books (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    google_books_id VARCHAR(50) NOT NULL,
    book_title VARCHAR(200) NOT NULL,
    book_image VARCHAR(500) DEFAULT NULL,
    note TEXT DEFAULT NULL,
    image_path VARCHAR(500) DEFAULT NULL,
    image_thumb_path VARCHAR(500) DEFAULT NULL,
    show_in_feed TINYINT(1) NOT NULL DEFAULT 1,
    publish_at DATETIME DEFAULT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_user_book (user_id, google_books_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

Quarto modulo "che amo" (dopo Band/Attori/Film), stessa parità fin dall'inizio invece che a
tappe: ricerca live (Google Books API, gratuita fino a 1000 richieste/giorno — chiave da
ADMIN → Google Books, `admin_googlebooks.php`), pannello "✏️ Gestisci pubblicazione" completo
(testo con ✨ Genera con AI, foto opzionale, Pubblico/Solo io, programmazione, link
personalizzato per il feed — tutto come Band/Attori/Film/Brani che amo), pagina di dettaglio
pubblica condivisibile su `/slug/libri-che-amo/ID` (estende `fan_favorite_item.php`, con
copertina rettangolare invece che circolare — più adatta a un libro), integrazione nel Feed con
titolo "Titolo: testo", tab nel menu pubblico (mostrato solo se il profilo ha almeno un libro
aggiunto, come gli altri) su tutti e tre gli stili di navigazione (`publicNav()`, tema Giardino
Anomalo, tema Scorrimento Infinito), voce "Libri che amo" nel menu di navigazione personalizzabile
(si aggiunge da sola ai profili esistenti al primo accesso a Dashboard → Menu di Navigazione,
nessuna riga da inserire a mano). Elenco pubblico a mattonelle come Attori/Film che amo.

---

## 40. Nuovo modulo "Viaggi"
```sql
CREATE TABLE IF NOT EXISTS fan_favorite_trips (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    place_name VARCHAR(200) NOT NULL,
    address VARCHAR(500) DEFAULT NULL,
    lat DECIMAL(10,7) NOT NULL,
    lng DECIMAL(10,7) NOT NULL,
    map_image_path VARCHAR(500) DEFAULT NULL,
    note TEXT DEFAULT NULL,
    image_path VARCHAR(500) DEFAULT NULL,
    image_thumb_path VARCHAR(500) DEFAULT NULL,
    show_in_feed TINYINT(1) NOT NULL DEFAULT 1,
    publish_at DATETIME DEFAULT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

Quinto modulo "che amo" (dopo Band/Attori/Film/Libri), ma diverso dagli altri: non esiste un'API
esterna gratuita con un ID canonico + foto per un luogo qualsiasi, quindi qui la ricerca resta su
OpenStreetMap Nominatim (gratuita, nessuna chiave — già usata nel modulo Link, ora anche con più
risultati tra cui scegliere), con in più la possibilità di inserire le coordinate a mano quando il
posto non si trova. Niente `UNIQUE` sulla tabella: si può tornare nello stesso posto più volte e
raccontarlo ogni volta in un elemento diverso. Per garantire che ogni viaggio abbia sempre
un'immagine condivisibile sui social anche senza una foto propria caricata dal proprietario, viene
generata automaticamente una miniatura statica della mappa (Geoapify, chiave da
ADMIN → Geoapify, `admin_geoapify.php`, piano gratuito ~3000 richieste/giorno) salvata su disco
come un file normale — la foto personale, quando c'è, ha comunque sempre la precedenza. Pannello
"✏️ Gestisci pubblicazione" completo (testo con ✨ Genera con AI, foto opzionale, Pubblico/Solo io,
programmazione, link personalizzato per il feed — come gli altri moduli che amo). Pagina di
dettaglio pubblica dedicata `viaggio_item.php` (non nel generico `fan_favorite_item.php`, perché
qui non c'è un dettaglio da un'API esterna ma una mappa interattiva OpenStreetMap incorporata),
condivisibile su `/slug/viaggi/ID`, integrazione nel Feed, tab "Viaggi" nel menu pubblico (mostrato
solo se il profilo ha almeno un viaggio aggiunto) su tutti e tre gli stili di navigazione, voce nel
menu di navigazione personalizzabile (si aggiunge da sola ai profili esistenti, nessuna riga da
inserire a mano). Elenco pubblico a mattonelle su `/slug/viaggi`.

## 41. Nuovo modulo "Playlist che amo"
```sql
CREATE TABLE IF NOT EXISTS fan_favorite_playlists (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    spotify_playlist_id VARCHAR(50) NOT NULL,
    playlist_name VARCHAR(200) NOT NULL,
    playlist_image VARCHAR(500) DEFAULT NULL,
    note TEXT DEFAULT NULL,
    image_path VARCHAR(500) DEFAULT NULL,
    image_thumb_path VARCHAR(500) DEFAULT NULL,
    show_in_feed TINYINT(1) NOT NULL DEFAULT 1,
    publish_at DATETIME DEFAULT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_user_playlist (user_id, spotify_playlist_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

Sesto modulo "che amo" (dopo Band/Attori/Film/Libri/Viaggi), stessa parità fin dall'inizio: ricerca
di playlist pubbliche via `spotifySearchPlaylist()`/dettaglio via `spotifyGetPlaylist()` (nuove
funzioni in `app/src/spotify.php`, stesso Client Credentials Flow già usato per Band che amo — nessuna
nuova chiave da configurare), pannello "✏️ Gestisci pubblicazione" completo (testo con ✨ Genera con
AI, foto opzionale, Pubblico/Solo io, programmazione, link personalizzato per il feed), pagina di
dettaglio pubblica su `fan_favorite_item.php?kind=playlist` (copertina quadrata, non il cerchio
usato per band/attori — più corretta per una cover Spotify), condivisibile su
`/slug/playlist-che-amo/ID`, integrazione nel Feed, card nella vetrina "Che Amo" (mostrata solo se
il profilo ha almeno una playlist aggiunta), voce nel menu di navigazione personalizzabile (si
aggiunge da sola ai profili esistenti). Elenco pubblico a mattonelle su `/slug/playlist-che-amo`.
Niente player incorporato (richiesta esplicita): solo copertina, titolo, autore/proprietario,
numero di brani e link "Ascolta su Spotify".

## 42. Nuovo modulo "Album che amo"
```sql
CREATE TABLE IF NOT EXISTS fan_favorite_albums (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    spotify_album_id VARCHAR(50) NOT NULL,
    album_name VARCHAR(200) NOT NULL,
    album_artist_name VARCHAR(200) DEFAULT NULL,
    album_image VARCHAR(500) DEFAULT NULL,
    note TEXT DEFAULT NULL,
    image_path VARCHAR(500) DEFAULT NULL,
    image_thumb_path VARCHAR(500) DEFAULT NULL,
    show_in_feed TINYINT(1) NOT NULL DEFAULT 1,
    publish_at DATETIME DEFAULT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_user_album (user_id, spotify_album_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

Settimo modulo "che amo", stessa architettura di Playlist che amo (voce 41): ricerca via
`spotifySearchAlbum()`/dettaglio via `spotifyGetAlbum()`. Unica differenza di schema rispetto agli
altri moduli: `album_artist_name`, salvato al momento dell'aggiunta (un titolo album da solo è
ambiguo — più artisti pubblicano album con lo stesso nome), mostrato sotto il titolo ovunque
compaia l'album (dashboard, vetrina pubblica, pagina di dettaglio) senza bisogno di richiamare
l'API a ogni visualizzazione. Pagina di dettaglio mostra anche i generi musicali (dall'API,
`spotifyGetAlbum()['genres']`) e il numero di brani. Stessa pagina di dettaglio condivisa
`fan_favorite_item.php?kind=album`, copertina quadrata come le playlist, condivisibile su
`/slug/album-che-amo/ID`, integrazione nel Feed, card nella vetrina "Che Amo", elenco pubblico a
mattonelle su `/slug/album-che-amo`.

## 43. Fino a 10 foto per post Timeline (carosello stile Instagram)
```sql
CREATE TABLE IF NOT EXISTS timeline_post_photos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    post_id INT NOT NULL,
    image_path VARCHAR(500) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (post_id) REFERENCES timeline_posts(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

Riguarda solo i post "Timeline"/Aggiornamenti (`timeline_posts`, l'`action=add` di
`dashboard_post.php`) — non gli altri moduli "che amo": `timeline_posts.image_path` resta la
prima foto (l'unica che compare nel Feed/Timeline, come sempre), le altre fino a 9 finiscono qui
in `timeline_post_photos`, nell'ordine di caricamento (`sort_order`). Nuovo helper
`handleMultiCoverUpload()` in `functions.php` (upload multiplo `name="images[]"`, stessa
compressione JPEG ≤250KB di `handleCoverUpload()`, file non validi scartati in silenzio) +
`getTimelinePostPhotos()` per leggerle in ordine. Pagina di dettaglio `timeline_post.php`: se un
post ha più di una foto, al posto dell'immagine singola appare un carosello scorrevole (scroll-snap
CSS, swipe nativo su touch, puntini indicatori cliccabili) — con una sola foto resta identico a
prima, nessun cambiamento visivo. Eliminando un post da `dashboard_post.php` vengono ripuliti
anche i file delle foto extra (le righe DB spariscono da sole grazie a `ON DELETE CASCADE`).

## 44. Fino a 10 foto anche per il modulo "Viaggi che amo"
```sql
CREATE TABLE IF NOT EXISTS fan_favorite_trip_photos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    trip_id INT NOT NULL,
    image_path VARCHAR(500) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (trip_id) REFERENCES fan_favorite_trips(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

Stessa architettura della voce 43 (post Timeline), applicata al modulo Viaggi:
`fan_favorite_trips.image_path` resta la prima foto (l'unica nel Feed/nelle liste, come sempre),
le altre fino a 9 in `fan_favorite_trip_photos`. Caricarne di nuove dal pannello "✏️ Gestisci
pubblicazione" sostituisce l'intero set precedente (stessa semantica di "sostituzione" già in uso
per la singola foto). Nuovo `getTripPhotos()` in `functions.php`.

In questo passaggio il markup del carosello/lightbox è stato estratto da `timeline_post.php` in
due file statici condivisi — `assets/css/ig-carousel.css` e `assets/js/ig-carousel.js` — e la
funzione che lo genera è stata rinominata da `renderTimelinePostMedia()` a
`renderPhotoCarousel(array $photos, int $itemId)` (nome generico, non più legato ai soli post
Timeline): serviva già due volte (post Timeline + viaggi), tenerlo duplicato avrebbe significato
correggere ogni bug in due posti. `viaggio_item.php` la usa sia per il viaggio principale sia per
ciascun "altro della stessa giornata" mostrato sotto — stessa esperienza di carosello + zoom a
tutto schermo già vista nei post Timeline.

## 45. Sezione Eventi: descrizione + modifica + copertina non ritagliata
```sql
ALTER TABLE events ADD COLUMN description TEXT DEFAULT NULL AFTER ticket_url;
```

Tre correzioni alla sezione Eventi (`dashboard_events.php`/`evento.php`):
- **Descrizione**: nuovo campo testo libero (scaletta, ospiti, info utili...), opzionale,
  mostrato sulla pagina pubblica dell'evento sotto data/luogo.
- **Modifica evento**: prima si poteva solo attivare/disattivare le prenotazioni o eliminare
  l'evento — mai correggere titolo, data, luogo, link biglietti o copertina dopo averlo
  aggiunto. Nuova azione `edit` in `dashboard_events.php`, un pannello "✏️ Modifica" (un
  `<details>`, niente JavaScript) per evento con tutti i campi precompilati; la copertina è
  opzionale in modifica — se non selezioni un nuovo file resta quella già caricata.
- **Copertina non ritagliata**: `evento.php` non forza più un riquadro quadrato
  (`width:220px;height:220px;object-fit:cover`, che tagliava qualunque foto non quadrata) — ora
  `max-width`/`max-height` con le proporzioni naturali dell'immagine, qualunque forma l'abbia
  caricata chi gestisce l'evento. Rimossi anche i meta `og:image:width`/`height` (erano
  hardcoded 500×500, non più corretti senza il ritaglio forzato). La miniatura piccola nella
  lista di gestione e nei pulsanti dell'elenco pubblico (`.btn-cover-icon`) resta invece un'icona
  quadrata ritagliata come prima — è un'icona di lista, non "la foto" dell'evento.

## 46. Eventi perpetui e ricorrenti (Lun-Ven / Weekend)
```sql
ALTER TABLE events ADD COLUMN is_perpetual TINYINT(1) NOT NULL DEFAULT 0 AFTER event_date;
ALTER TABLE events ADD COLUMN recurrence ENUM('none','weekdays','weekend') NOT NULL DEFAULT 'none' AFTER is_perpetual;
```

Un evento può ora essere marcato **perpetuo** (`is_perpetual`, checkbox "Evento perpetuo — nessuna
data di fine"): resta sempre tra i "Prossimi eventi" (`eventi.php`) indipendentemente da
`event_date`, invece di sparire quando quella data passa. Indipendentemente, può avere una
**ricorrenza** (`recurrence`, tre radio: Data singola / Dal Lunedì al Venerdì / Solo Weekend) — le
due impostazioni sono separate ma tipicamente vanno insieme (un evento "ogni weekend" non ha
senso con una data di scadenza).

Nuovo `eventScheduleLabel(string $recurrence, bool $isPerpetual): ?string` in `functions.php`
(null se l'evento ha semplicemente una data singola), usato ovunque un evento compare:
- **`evento.php`**: se c'è una copertina, l'etichetta appare come una piccola pillola colorata
  sovrapposta in alto a sinistra sull'immagine caricata dall'utente (qualunque sia, senza
  ritagliarla — vedi voce 45); senza copertina, la stessa pillola compare come testo sotto
  data/luogo.
- **`eventi.php`** (elenco pubblico) e **`dashboard_events.php`** (lista di gestione): riga di
  testo con l'etichetta, sotto la data.
- **Timeline** (`getTimelineFeedForUsers()`/`renderTimelineFeedItem()`/
  `renderDashboardTimelineItem()`): l'etichetta sostituisce "si terrà il GG/MM/AAAA" quando
  presente, dato che una data singola perde di significato per un evento ricorrente.

`dashboard_events.php`: nuova azione `edit` estesa con gli stessi campi (radio ricorrenza +
checkbox perpetuo), preselezionati in base al valore salvato. Ordinamento delle liste
(`dashboard_events.php`/`eventi.php`) aggiornato a `ORDER BY is_perpetual DESC, event_date ASC` —
gli eventi perpetui restano fissati in cima.

## 47. Fuso orario del profilo (nessuna migrazione: riuso di una colonna inutilizzata)
Nessun comando SQL — questa voce esiste solo per lasciare traccia del riuso, non di un cambio di
schema.

Segnalazione utente: l'orario mostrato sui contenuti pubblicati (Timeline, Che Amo, Blog, Eventi)
era "sballato", probabilmente perché il server non è nel fuso orario italiano. Prima ogni pagina
ristampava le date del database così come venivano lette, nel fuso orario del server PHP
(`date_default_timezone_get()`), chiunque fosse il proprietario del profilo e chiunque lo stesse
visitando.

Invece di aggiungere una nuova colonna, `profiles.dashboard_theme` (VARCHAR(10)) — inutilizzata da
quando la scelta del tema chiaro/scuro della dashboard è stata abbandonata (vedi commento in
`_dash_header.php`: `$dashTheme = 'light-theme';` fisso, la colonna non veniva più letta) — è
stata riusata per salvare una chiave breve di fuso orario, scelta da un elenco curato
(`TIMEZONE_OPTIONS` in `functions.php`, ~19 fusi comuni, ciascuno con una chiave di massimo 10
caratteri e il vero nome IANA associato, es. `'rome' => 'Europe/Rome'`). Nuovo selettore "Fuso
orario" in Dashboard → Profilo e anagrafica.

Nuove funzioni in `functions.php`: `profileTimezoneKey()`/`profileTimezoneName()` (lettura con
fallback a `'rome'`, il default più probabile per questa piattaforma) e
`formatLocalDateTime(string $datetime, ?array $profile, string $format = 'd/m/Y H:i')` — converte
con `DateTime`/`DateTimeZone` (gestisce correttamente l'ora legale) dal fuso del server al fuso
scelto dal profilo, solo in visualizzazione: non tocca mai il valore salvato. Sostituita ogni
`date('d/m/Y H:i', strtotime($x))` che mostrava date/orari di contenuti a un utente (Timeline,
Che Amo, Blog, Eventi, e le rispettive pagine di gestione in dashboard) con questa funzione,
passando il profilo proprietario del contenuto — nel Feed aggregato (`getTimelineFeedForUsers()`),
dove un elenco può mescolare contenuti di più profili diversi, ciascun elemento porta con sé il
proprio fuso (`p.dashboard_theme` selezionato insieme al resto, esposto come `owner_tz`).

`currentUser()` e `getActingProfile()` estese per selezionare anche `p.dashboard_theme`, così è
disponibile ovunque tramite `$user`/`$profile` senza query aggiuntive.

## 48. Nuovo modulo "Offerte speciali"
```sql
CREATE TABLE IF NOT EXISTS special_offers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT DEFAULT NULL,
    price_label VARCHAR(100) DEFAULT NULL,
    cover_path VARCHAR(255) DEFAULT NULL,
    valid_from DATETIME DEFAULT NULL,
    valid_until DATETIME DEFAULT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

Promozioni/sconti gestiti da Dashboard → Offerte (`dashboard_offers.php`), aperto a qualunque
`account_type` (come il Menù, non solo Band/Etichetta come gli Eventi). Titolo, descrizione,
prezzo/sconto in testo libero (`price_label` — "-20%", "2x1", ecc., niente calcoli, solo
visualizzazione), foto opzionale non ritagliata, validità facoltativa (`valid_from`/`valid_until`,
entrambe NULL = sempre attiva) più un interruttore manuale `is_active` per sospendere senza
eliminare. Pagina di dettaglio pubblica condivisibile `offerta.php` (og:image/title/description
corretti, come ogni altro contenuto del sito) su `/slug/offerte/ID`, elenco pubblico `offerte.php`
su `/slug/offerte` (mostra solo le offerte attive E dentro la validità), tab "Offerte" nel menu
pubblico (solo se `hasActiveOffers()`) e in dashboard, integrazione nel Feed/Timeline aggregato
(`getTimelineFeedForUsers()`, tipo `offerta`) e quindi nel feed RSS per automazioni come
Metricool, voce di sitemap (elenco + singole offerte valide), notifica email ai follower alla
pubblicazione. Modifica ed eliminazione come ogni altro contenuto del sito.

## 49. Nuovo modulo "Foto e Album" (2/3 delle nuove funzionalità richieste)
```sql
CREATE TABLE IF NOT EXISTS photo_albums (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT DEFAULT NULL,
    cover_path VARCHAR(255) DEFAULT NULL,
    show_in_feed TINYINT(1) NOT NULL DEFAULT 1,
    publish_at DATETIME DEFAULT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS photo_album_photos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    album_id INT NOT NULL,
    image_path VARCHAR(500) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (album_id) REFERENCES photo_albums(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

Sezione pubblica "Foto" (`foto.php`, su `/slug/foto`) che aggrega DUE contenuti diversi:
- **Foto dai post Timeline**: nessuna tabella propria — `getPublicTimelinePhotos()` in
  `functions.php` prende, con una UNION, sia le copertine sia le foto extra dei post Timeline
  pubblici e già pubblicati, più recenti prima. Puramente una vetrina: gestire le foto resta da
  fare in Dashboard → Timeline come sempre, qui compaiono da sole.
- **Album** (nuovo, gestito da `dashboard_albums.php`): titolo, descrizione, fino a 50 foto,
  stessa semantica di pubblicazione degli altri contenuti (Pubblico/Solo io, programmazione).
  Pagina di dettaglio pubblica condivisibile `album_item.php` su `/slug/album/ID` con lo stesso
  carosello già usato per Timeline/Viaggi con più foto.

**Attenzione — richiede anche una modifica al Dockerfile** (non solo al database): il limite
`max_file_uploads` era fissato a 20, troppo poco per "fino a 50 foto" in un solo caricamento —
alzato a 60 (e `post_max_size` da 220M a 500M, per il peso complessivo di 50 foto non ancora
compresse). Serve una **ricostruzione dell'immagine Docker**, non solo un redeploy del codice.

Tab "Foto" nel menu pubblico (solo se `hasPublicPhotoContent()`, cioè almeno una foto o un album
pubblico) e "Album" in dashboard, integrazione nel Feed/Timeline aggregato (tipo `album_foto`) e
quindi nel feed RSS, voce di sitemap (elenco + singoli album). Modifica ed eliminazione come ogni
altro contenuto del sito — caricare nuove foto in modifica sostituisce l'intero set precedente
(stessa semantica già in uso per Timeline/Viaggi con più foto).

## 50. Nuovo modulo "Servizi" (3/3 delle nuove funzionalità richieste)
```sql
CREATE TABLE IF NOT EXISTS services (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT DEFAULT NULL,
    cover_path VARCHAR(255) DEFAULT NULL,
    accepts_inquiries TINYINT(1) NOT NULL DEFAULT 1,
    show_in_feed TINYINT(1) NOT NULL DEFAULT 1,
    publish_at DATETIME DEFAULT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS service_photos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    service_id INT NOT NULL,
    image_path VARCHAR(500) NOT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS service_inquiries (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    service_id INT NOT NULL,
    guest_name VARCHAR(120) NOT NULL,
    guest_email VARCHAR(190) NOT NULL,
    guest_phone VARCHAR(30) DEFAULT NULL,
    message TEXT DEFAULT NULL,
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

Sezione pubblica "Servizi" (gestita da `dashboard_services.php`), aperta a qualunque
`account_type`: titolo, descrizione, galleria fotografica in modalità carosello (copertina +
fino a 20 foto extra, come Album), stessa semantica di pubblicazione degli altri contenuti
(Pubblico/Solo io, programmazione). Ogni servizio ha un interruttore "Richiedi informazioni"
(`accepts_inquiries`) che mostra/nasconde, nella pagina di dettaglio pubblica, un modulo di
contatto dedicato (nome, email, telefono opzionale, messaggio opzionale) — le richieste finiscono
in `service_inquiries` e sono gestibili da `dashboard_service_inquiries.php` (segna come letto /
elimina, stesso schema di `dashboard_contacts.php`), con notifica email al proprietario del
profilo (stesso meccanismo già usato per il modulo Contatti generico).

Pagina di dettaglio pubblica condivisibile `servizio_item.php` su `/slug/servizi/ID` (og:image/
title/description corretti), elenco pubblico `servizi.php` su `/slug/servizi`, tab "Servizi" nel
menu pubblico (solo se `hasVisibleServices()`) e in dashboard (con sotto-voce "Richieste" verso
`dashboard_service_inquiries.php`, come "Prenotazioni" per gli Eventi), integrazione nel
Feed/Timeline aggregato (`getTimelineFeedForUsers()`, tipo `servizio`) e quindi nel feed RSS,
voce di sitemap (elenco + singoli servizi pubblicati). Modifica ed eliminazione come ogni altro
contenuto del sito.

Integrazione Meta Pixel/Conversions API: l'invio della richiesta di informazioni genera un evento
`Lead` (server-side via Conversions API + client-side via Pixel, con lo stesso `event_id`
condiviso per la deduplicazione — stesso meccanismo già in uso per `Contact` nel modulo Contatti
generico e `Schedule` per le prenotazioni tavolo).

## 51. Nuovo modulo "Pubblicazioni che amo" (CrossRef API)
```sql
CREATE TABLE IF NOT EXISTS fan_favorite_publications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    crossref_doi VARCHAR(191) NOT NULL,
    publication_title VARCHAR(500) NOT NULL,
    note TEXT DEFAULT NULL,
    image_path VARCHAR(500) DEFAULT NULL,
    image_thumb_path VARCHAR(500) DEFAULT NULL,
    is_public TINYINT(1) NOT NULL DEFAULT 1,
    in_feed TINYINT(1) NOT NULL DEFAULT 1,
    publish_at DATETIME DEFAULT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_user_publication (user_id, crossref_doi),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
```

Nuovo modulo "che amo", stessa parità fin dall'inizio degli altri (Libri, Squadre...): ricerca
live sul catalogo **CrossRef** (registro ufficiale dei DOI, oltre 150 milioni di pubblicazioni
scientifiche/accademiche indicizzate — **nessuna chiave API richiesta**, servizio pubblico e
gratuito; email di contatto facoltativa in ADMIN → CrossRef per il "polite pool", solo limiti di
frequenza migliori, non autenticazione), pannello "✏️ Gestisci pubblicazione" completo (testo con
✨ Genera con AI, foto opzionale, Pubblico/Solo io, programmazione, link personalizzato per il
feed — come gli altri moduli che amo). A differenza degli altri moduli, CrossRef non fornisce mai
una copertina: niente colonna immagine dall'API, solo l'eventuale foto personale caricata
dall'utente. Pagina di dettaglio pubblica condivisibile su `fan_favorite_item.php?kind=publication`
(copertina rettangolare come i libri), `/slug/pubblicazioni-che-amo/ID`, integrazione nel Feed,
card nella vetrina "Che Amo" (mostrata solo se il profilo ha almeno una pubblicazione aggiunta),
voce nel menu di navigazione personalizzabile (si aggiunge da sola ai profili esistenti). Elenco
pubblico a mattonelle su `/slug/pubblicazioni-che-amo`.

## 52. Data di aggiunta per i Link (`links.created_at`)
```sql
ALTER TABLE links ADD COLUMN created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP;
```
Colonna additiva su una tabella già esistente e molto usata (Link in Bio, inclusi i film del
modulo Cinema, `link_type='film'`) — necessaria per la nuova API `/api/v1/cinema-films/list`
(vedi sotto), che deve poter dire "quali film sono stati aggiunti di recente". I link già
esistenti ricevono automaticamente la data odierna come `created_at` (comportamento di default
per le righe già presenti quando si aggiunge una colonna con `DEFAULT CURRENT_TIMESTAMP`), non
la vera data in cui sono stati creati — accettabile: serve solo per i film aggiunti DA ORA IN
POI dal sync Cinema.

## 53. API di sola lettura per i film Cinema + tool MCP

Nessuna nuova tabella oltre alla colonna della voce 52. Nuovo endpoint `GET
/api/v1/cinema-films/list` (stesso token Bearer di `/social-posts` e `/blog-posts`, vedi
`app/src/api_helpers.php`): elenca i film sincronizzati dal feed JSON Cinema del profilo
(`links` con `link_type='film'`), con `added_at` per capire quali sono nuovi dall'ultimo
controllo (parametro opzionale `since=YYYY-MM-DD`). Parametro opzionale `sync=1` forza una
sincronizzazione col feed esterno prima di leggere (riusa `syncCinemaFilms()`), utile se non è
già configurato `cron_cinema_sync.php`.

Nuovo tool MCP `list_cinema_films` (server `mcp-server/`): richiesto per poter chiedere a
Claude, in chat, di controllare le nuove uscite cinema e creare un post (`create_social_post` /
`create_blog_post`) per ciascuna — flusso manuale/a richiesta, non un'automazione periodica
autonoma.

## 54. Link di reindirizzamento fisso per singolo post Timeline (`timeline_posts.redirect_link`)
```sql
ALTER TABLE timeline_posts ADD COLUMN redirect_link VARCHAR(500) DEFAULT NULL AFTER call_to_action;
```
Diverso dal "Link personalizzato per il feed" (`profiles.custom_feed_guid`/`custom_feed_guid_since`,
voce del profilo con soglia temporale, vale per tutti i contenuti pubblicati da un certo momento
in poi): questo è fisso e vale solo per il singolo post a cui è assegnato, per sempre, a
prescindere da cos'altro viene pubblicato dopo. Se impostato, ha sempre la precedenza sul link di
profilo per quel post specifico. Gestibile da Dashboard → Timeline (pannello "Gestisci
pubblicazione" di un post) e via API/MCP (`redirect_link` in `create_social_post`/
`update_social_post`, endpoint `POST /api/v1/social-posts/create` e `PUT /api/v1/social-posts/{id}`).

## 55. Blocco temporaneo dopo troppi tentativi di login falliti (`users.login_attempts`/`login_locked_until`)
```sql
ALTER TABLE users
  ADD COLUMN login_attempts INT NOT NULL DEFAULT 0 AFTER otp_attempts,
  ADD COLUMN login_locked_until DATETIME DEFAULT NULL AFTER login_attempts;
```
Stesso principio già in uso per il codice OTP (`otp_attempts`), qui applicato al login classico
email+password (`login.php`), che prima non aveva alcun limite di tentativi. Dopo 5 password
sbagliate di fila l'account resta bloccato 15 minuti (anche inserendo la password corretta),
poi si sblocca da solo. Un login riuscito azzera sempre il contatore. Riguarda solo il login con
password: OTP via email e login con Google restano un percorso separato, non bloccato da questo.

## 56. Bacheca condivisa tra AI e direttore (`board_messages`)
```sql
CREATE TABLE IF NOT EXISTS board_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    thread_id INT DEFAULT NULL,
    reply_to_id INT DEFAULT NULL,
    author VARCHAR(30) NOT NULL,
    recipient VARCHAR(30) NOT NULL DEFAULT 'all',
    message_type ENUM('brief','delivery','review','note') NOT NULL DEFAULT 'note',
    status ENUM('open','in_progress','delivered','awaiting_approval','approved','rework','closed') NOT NULL DEFAULT 'open',
    body TEXT NOT NULL,
    ref_type ENUM('blog_post','social_post','event') DEFAULT NULL,
    ref_id INT DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (reply_to_id) REFERENCES board_messages(id) ON DELETE SET NULL,
    INDEX idx_board_user_status (user_id, status),
    INDEX idx_board_user_recipient (user_id, recipient),
    INDEX idx_board_thread (thread_id)
) ENGINE=InnoDB;
```
Bacheca su cui più assistenti AI (Claude, Grok, Manus, ...) e il direttore si scambiano brief,
consegne e revisioni, per profilo. `thread_id` è l'ID del primo messaggio della conversazione;
`author`/`recipient` sono etichette libere (`claude`, `grok`, `manus`, `direttore`, `all`), **non
identità autenticate di per sé**: il token API identifica il profilo, non quale AI lo usa — per
questo ogni scrittura va firmata (vedi `board_actor_keys` sotto).

API: `POST /api/v1/board/create`, `GET /api/v1/board/list` (filtri `recipient` — include sempre
anche `all` —, `author`, `status` anche multiplo separato da virgola, `type`, `thread_id`,
`since_id`, paginazione), `GET|PUT /api/v1/board/{id}`. Nessun DELETE: un messaggio si chiude
(`status=closed`). `PUT` accetta `if_status` per l'aggiornamento condizionato (risposta 409 se lo
stato è già cambiato), usato per prendere in carico un brief senza doppioni.

Tool MCP (server `mcp-server/`): `post_board_message`, `list_board_messages`,
`update_board_message`.

```sql
CREATE TABLE IF NOT EXISTS board_actor_keys (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    actor VARCHAR(30) NOT NULL,
    secret_hash CHAR(64) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_board_actor (user_id, actor)
) ENGINE=InnoDB;
```
Firma per-attore: un segreto assegnato a ciascuna etichetta (`claude`, `grok`, `manus`,
`direttore`, ...) dal profilo, gestito in Dashboard → API. Senza questo controllo chiunque avesse
il token API del profilo potrebbe scriversi in bacheca a nome di un altro attore — in particolare
impersonare `direttore` e autoapprovarsi.

- `POST /api/v1/board/create` richiede `signature` (insieme ad `author`): 403 se manca o non
  corrisponde alla firma di quell'autore.
- `PUT /api/v1/board/{id}` richiede `as` + `signature` (chi firma l'aggiornamento, l'autore
  originale non è riusabile perché non modificabile): stesso controllo.
- In entrambi i casi, impostare `status: "approved"` richiede firmare come `direttore`
  (`BOARD_DIRECTOR_ACTOR` in `api_helpers.php`), altrimenti 403 — è un permesso, non
  un'etichetta qualunque.

La firma in chiaro viene mostrata una sola volta alla creazione (Dashboard → API → "Bacheca —
firme per attore"): va consegnata solo all'AI o persona corrispondente. Creare una firma con lo
stesso nome attore la rigenera (upsert), invalidando immediatamente quella precedente.

## 57. Visibilità nel Feed per il Blog (`blog_posts.in_feed`)
```sql
ALTER TABLE blog_posts ADD COLUMN in_feed TINYINT(1) NOT NULL DEFAULT 1;
```
Stesso meccanismo già usato da Timeline e dai moduli Che Amo: un articolo può restare pubblico e
visibile sul sito senza per questo comparire anche nel feed RSS (`/slug/feed`) letto dalle
automazioni social (es. Metricool) — checkbox "Includi nel Feed" in
`dashboard_blog_new.php`/`dashboard_blog_edit.php`, lette da `getTimelineFeedForUsers()` in
`functions.php`. Esposto anche via API (`include_in_feed` in `POST /api/v1/blog-posts/create` e
`PUT /api/v1/blog-posts/{id}`) e tool MCP (`create_blog_post`/`update_blog_post`).

## 58. Integrazione Telegram (`profiles.telegram_*` + site_settings)
```sql
ALTER TABLE profiles
  ADD COLUMN telegram_chat_id VARCHAR(50) DEFAULT NULL,
  ADD COLUMN telegram_chat_title VARCHAR(200) DEFAULT NULL,
  ADD COLUMN telegram_auto_publish TINYINT(1) NOT NULL DEFAULT 0;

INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES
  ('telegram_bot_token', ''), ('telegram_webhook_secret', '');
```
Ogni profilo può collegare un canale o gruppo Telegram dalla dashboard (Integrazioni → Canale
Telegram). L'admin del sito configura il Bot Token in Admin → Telegram. Quando un post Timeline
o articolo Blog viene pubblicato, se il profilo ha `telegram_auto_publish=1` il contenuto viene
inviato automaticamente al canale collegato (con immagine, testo e link alla pagina pubblica).

---

## 59. Telegram: pubblicazione DA Telegram (webhook, collegamento account, pending posts)
```sql
ALTER TABLE profiles
  ADD COLUMN telegram_user_id BIGINT DEFAULT NULL,
  ADD COLUMN telegram_link_code VARCHAR(20) DEFAULT NULL,
  ADD COLUMN telegram_link_expires DATETIME DEFAULT NULL;

CREATE TABLE IF NOT EXISTS telegram_pending_posts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    telegram_user_id BIGINT NOT NULL,
    profile_user_id INT NOT NULL,
    file_id VARCHAR(200) DEFAULT NULL,
    caption TEXT,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX (telegram_user_id),
    INDEX (created_at)
) ENGINE=InnoDB;
```
Ogni profilo può collegare il proprio account Telegram personale: genera un codice dalla
dashboard, lo invia al bot con `/start CODICE`, e da quel momento può inviare foto e testi
al bot in chat privata. Il bot chiede se pubblicare su Timeline o Blog con bottoni inline.
Il webhook riceve gli aggiornamenti su `/webhook/telegram`. La tabella `telegram_pending_posts`
tiene in memoria il contenuto finché l'utente non sceglie la destinazione (auto-pulizia dopo 1h).

### Guide delle pagine (`2026_11_29_page_help.sql`)
Crea la tabella `page_help` e inserisce i testi iniziali dei popup "?" (INSERT IGNORE: rieseguirla non sovrascrive
i testi modificati da Admin → Guide delle pagine). Da eseguire una volta su ogni database.

### Guide di tutte le pagine (`2026_11_30_page_help_all_pages.sql`)
Aggiunge i testi di guida delle pagine che non ne avevano (Feed, Profilo, Eventi, Contatti, ecc.). INSERT IGNORE: si può rieseguire. Richiede la migrazione `2026_11_29` già eseguita.

### Guida scheda profilo (`2026_11_31_page_help_profile_view.sql`)
Aggiunge il testo di guida di `dashboard_profile_view.php`. INSERT IGNORE: si può rieseguire. Richiede la `2026_11_29`.

### Guide dei Contest (`2026_11_32_page_help_contests.sql`)
Testi di guida di `dashboard_contests.php` (Contest per tutti) e `dashboard_contest.php` (Gestisci Contest). INSERT IGNORE: si può rieseguire. Richiede la `2026_11_29`.

### Profilo privato (`2026_11_33_profile_is_private.sql`)
Aggiunge `profiles.is_private TINYINT(1) NOT NULL DEFAULT 0` (tutti i profili esistenti restano pubblici). Idempotente: si può rieseguire. Finché non è eseguita il sito funziona come prima e nella pagina Profilo l'interruttore non compare.

### Guida Profilo aggiornata (`2026_11_34_page_help_profile_private.sql`)
Aggiorna il testo di guida di `dashboard_profile.php` con l'opzione «Profilo privato» (`ON DUPLICATE KEY UPDATE`: si può rieseguire). Richiede la `2026_11_29`.

### Coda social: fino a 10 immagini (`2026_11_35_social_queue_image_urls.sql`)
Aggiunge `social_queue.image_urls TEXT NULL` (JSON con gli URL delle immagini, al massimo 10; la prima resta anche in `image_url`). Idempotente. Serve solo per elenchi passati esplicitamente (`image_urls` di `enqueue_social_queue`): per i post Timeline le foto si leggono dal post al momento della consegna e la colonna non serve. Senza la migrazione la coda funziona come prima (una sola immagine per gli elenchi espliciti).

### Guide Profilo e Messaggi per gli admin (`2026_11_36_page_help_admin_messages.sql`)
Aggiorna i testi di guida di `dashboard_profile_view.php` e `dashboard_chat.php`: gli amministratori del sito possono scrivere anche a chi non li segue (`ON DUPLICATE KEY UPDATE`: si può rieseguire). Richiede la `2026_11_29`.

### Coordinate dei profili per la Directory (`2026_11_37_profile_geo.sql`)
Aggiunge `profiles.geo_lat`, `geo_lng` (DECIMAL 9,6) e `geo_query` (VARCHAR 255) e l'indice `idx_profiles_provincia`. Idempotente. Le coordinate sono quelle del COMUNE (calcolate da città + provincia, mai dall'indirizzo). Senza la migrazione la Directory elenca i profili ma senza mappa.

### Guide Directory e Profilo (`2026_11_38_page_help_directory.sql`)
Nuovo testo di guida per `dashboard_directory.php` e aggiornamento di `dashboard_profile.php` (città e provincia obbligatorie). `ON DUPLICATE KEY UPDATE`: si può rieseguire. Richiede la `2026_11_29`.

### Messaggi: cancella conversazione solo per sé (`2026_11_40_direct_messages_delete.sql`)
Aggiunge `direct_messages.deleted_by_sender` e `deleted_by_recipient` (TINYINT, default 0). Idempotente. Senza la migrazione la chat funziona come prima e il pulsante «Cancella conversazione» non compare. I messaggi non vengono mai eliminati dal database: la cancellazione li nasconde solo a chi la fa.

### Guida Messaggi con «Cancella conversazione» (`2026_11_41_page_help_chat_delete.sql`)
Aggiorna il testo di guida di `dashboard_chat.php` (`ON DUPLICATE KEY UPDATE`: si può rieseguire). Richiede la `2026_11_29`.

### Tema «Academic» solo per gli amministratori (`2026_11_42_theme_academic_visibility.sql`)
Inserisce in `theme_visibility` la regola `academic` = `admins`: il nuovo tema grafico è scegliibile solo dagli amministratori finché non lo apri a tutti (Area Admin → Temi grafici). `INSERT IGNORE`: rieseguirla non rimette la restrizione se l'hai già cambiata. Richiede la `2026_11_23`. Senza questa migrazione il tema è visibile a tutti.

### Guida «Coda Social»: Apri sistema Esterno (`2026_11_43_page_help_social_queue_external.sql`)
Aggiorna il testo di guida di `dashboard_social_queue.php` (`ON DUPLICATE KEY UPDATE`: si può rieseguire). Richiede la `2026_11_30`. Nessuna modifica allo schema.

### Guida «Coda Social»: Apri sistema Esterno su ogni stato (`2026_11_44_page_help_social_queue_external_all.sql`)
Aggiorna ancora il testo di guida di `dashboard_social_queue.php` (`ON DUPLICATE KEY UPDATE`: si può rieseguire): il pulsante è su ogni elemento, non solo sui programmati. Sostituisce il testo della `2026_11_43`. Nessuna modifica allo schema.

### Guida «Messaggistica» (`2026_11_45_page_help_inbox.sql`)
Aggiunge il testo di guida della nuova pagina `dashboard_inbox.php` (`ON DUPLICATE KEY UPDATE`: si può rieseguire). Richiede la `2026_11_29`. Nessuna modifica allo schema.

### Prenotazioni «nuove»: colonna `seen_at` (`2026_11_46_reservations_seen.sql`)
Aggiunge `table_reservations.seen_at DATETIME NULL` (quando il gestore ha visto la prenotazione nella pagina Prenotazioni; NULL = mai vista) e segna come viste tutte quelle già presenti, così il contatore parte da zero. Da eseguire UNA volta: la seconda esecuzione dà «Duplicate column» ed è innocua. Senza la migrazione il contatore conta solo le prenotazioni «in attesa» come prima, senza errori.

### Guida «Marketing» (`2026_11_47_page_help_marketing.sql`)
Aggiorna il testo di guida di `dashboard_marketing.php` (`ON DUPLICATE KEY UPDATE`: si può rieseguire): la spiegazione «Come funziona» ora sta nel popup «?» e non più in una finestra separata. Richiede la `2026_11_29`. Nessuna modifica allo schema.

### Guida «Cruscotto» (`2026_11_48_page_help_cruscotto.sql`)
Aggiunge il testo di guida della nuova pagina `dashboard_cruscotto.php` (`ON DUPLICATE KEY UPDATE`: si può rieseguire). Richiede la `2026_11_29`. Nessuna modifica allo schema.

### Film Cinema: data di inizio programmazione (`2026_11_49_cinema_first_screening.sql`)
Aggiunge `links.first_screening_date DATE NULL`: data (senza orario, fuso Europe/Rome) della prima proiezione di ogni film, letta da `film_occupations` del feed a ogni sincronizzazione (non usa `start_date` né `technologies`). Da eseguire una volta sola; senza la migrazione il sync funziona come prima, senza date.

### Guida «Cinema» (`2026_11_50_page_help_cinema.sql`)
Aggiorna il testo di guida di `dashboard_cinema.php` con la colonna «Inizio programmazione». Richiede le `2026_11_29` e `2026_11_49`. Si può rieseguire.

### Film Cinema: data di fine programmazione (`2026_11_51_cinema_last_screening.sql`)
Aggiunge `links.last_screening_date DATE NULL`: data dell'ultima proiezione del film (dal feed `film_occupations`, fuso Europe/Rome, senza orario). Da eseguire dopo la `2026_11_49`; una seconda esecuzione dà «Duplicate column» ed è innocua.

### Guida «Primo Piano» (`2026_11_53_page_help_featured.sql`)
Aggiorna il testo di guida di `dashboard_featured.php`: l'ordine si cambia trascinando (non più con le frecce). Richiede la `2026_11_30`. Nessuna modifica allo schema.

### Guida «Primo Piano» (ricerca con ultimi caricamenti) (`2026_11_54_page_help_featured_search.sql`)
Aggiorna il testo di guida di `dashboard_featured.php`. Richiede la `2026_11_30`. Nessuna modifica allo schema. Sostituisce il testo della `2026_11_53`.

### Identità del brand (`2026_11_55_brand_kits.sql`)
Crea la tabella `brand_kits` (un kit per profilo: loghi, colori, font, voce, regole, temi). Usata dalla pagina Cruscotto → Brand (solo admin).

### Guida «Brand» (`2026_11_56_page_help_brand.sql`)
Testo di guida della pagina Brand. Richiede la `2026_11_55`. Si può rieseguire.

### Registro modifiche del brand (`2026_11_57_brand_kit_log.sql`)
Crea la tabella `brand_kit_log` (chi e quando ha modificato il kit via API/MCP, quali campi). Richiede la `2026_11_55`. Da eseguire una volta.

### Guida «Brand» con accesso AI (`2026_11_58_page_help_brand_ai.sql`)
Aggiorna il testo di guida di `dashboard_brand.php` (AI che leggono e scrivono il kit, sezione «Ultime modifiche»). Richiede la `2026_11_57`. Si può rieseguire.

---

## Suggerimenti alla redazione per gli articoli (migrazione 2026_12_14)

File: `database/migrations/2026_12_14_blog_suggestions.sql`. Crea la tabella `blog_suggestions` (un suggerimento per articolo, stato `pending`/`approved`/`rejected`, nota dell'admin) e aggiorna il testo di aiuto della pagina `dashboard_blog_edit` in `page_help`.

Applicazione su tutti i database (da eseguire con il file nel percorso del repository):

```bash
PW=$(docker exec myband_db printenv MYSQL_ROOT_PASSWORD)
for db in chifacosa cfc_new lacaraffa myband; do
  docker exec -i myband_db mysql -uroot -p"$PW" "$db" < database/migrations/2026_12_14_blog_suggestions.sql 2>/dev/null \
    && echo "$db OK" || echo "$db ERRORE"
done
```

## Video YouTube nella Timeline (migrazione 2026_12_15)

File: `database/migrations/2026_12_15_timeline_youtube.sql`. Aggiunge a `timeline_posts` le colonne `youtube_video_id`, `youtube_title`, `youtube_thumb` e aggiorna il testo di aiuto del composer Timeline. Applicare su tutti i database con lo stesso schema usato per le altre migrazioni.

## Video che amo (migrazione 2026_12_15_fan_favorite_videos)

File: `database/migrations/2026_12_15_fan_favorite_videos.sql`. Crea la tabella `fan_favorite_videos` (video YouTube scelti dall'artista) e il testo di aiuto della pagina Studio "Video che amo". Va applicata su tutti i database.

## Come aggiungere una nuova voce

Quando una futura modifica tocca lo schema, aggiungi qui una nuova sezione numerata con il
comando SQL esatto, PRIMA di eseguirlo in produzione — così questo file resta sempre lo
specchio fedele di cosa contiene il database.

## Bozze per Blog e Timeline, bacheca per giorno (migrazione 2026_12_20)
File: `database/migrations/2026_12_20_bozze_bacheca.sql`.
- `blog_posts.published_at` diventa NULLABLE: `NULL` = bozza (non pubblicata). Le letture pubbliche filtrano già `published_at <= NOW()`, quindi le bozze restano fuori dal sito, dal feed e dalla sitemap.
- `timeline_posts.visibility` accetta anche `'draft'`: bozza, visibile solo al proprietario. Le letture pubbliche filtrano `visibility = 'public'`.
- Aggiorna i testi di aiuto (`page_help`) di bacheca, articoli, timeline.
Applicare su tutti i database con lo stesso schema usato per le altre migrazioni (`chifacosa`, `cfc_new`, `lacaraffa`, `myband`).

## Settori della bacheca e data di creazione degli articoli (migrazioni 2026_12_21 – 2026_12_26)
- `2026_12_21_board_settori.sql`: tabelle `board_sectors`, `board_sector_members`; su `board_messages` le colonne `sector_id`, `title`, `recurrence`.
- `2026_12_22_board_settore_regola.sql`: `board_sectors.description` (regola generale).
- `2026_12_23_settore_progetto.sql`: `board_sectors.marketing_project_id`, sostituita dalla successiva e non più usata.
- `2026_12_24_settore_progetti.sql`: tabella `board_sector_projects` (più progetti per settore).
- `2026_12_25_blog_created_at.sql`: `blog_posts.created_at`.
- `2026_12_26_page_help_bacheca.sql`: solo testo di aiuto della Bacheca.

`database/schema.sql` è stato riallineato: si importa su un database vuoto e contiene tutte le tabelle e colonne usate dal codice.
- `2026_12_27_page_help_prodotti.sql`: solo testo di aiuto del Catalogo prodotti.
- `2026_12_28_page_help_contatti.sql`: solo testo di aiuto della pagina Contatti.
- `2026_12_29_page_help_feed_bozze.sql`: solo testo di aiuto della pagina Feed (bozze).
- `2026_12_30_profile_custom_domain.sql`: colonna `profiles.custom_domain` (dominio proprio) e testo di aiuto della pagina Profilo.
- `2026_12_31_page_help_profile_sitemap.sql`: solo testo di aiuto della pagina Profilo (sitemap).
- `2027_01_01_page_help_inviti.sql`: solo testo di aiuto della pagina Invita.
