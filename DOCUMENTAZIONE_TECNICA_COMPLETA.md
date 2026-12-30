# CHI FA COSA — Documentazione tecnica completa del progetto

Piattaforma multi-utente in stile "Link in Bio", nata per band e musicisti ma pensata per
qualsiasi tipo di attività o profilo (locali, ristoranti, professionisti, fan), con area pubblica
per ogni profilo, dashboard di gestione contenuti, area di amministrazione, e integrazioni con
servizi esterni (email transazionali, Spotify, tracking).

---

## 1. Architettura e stack tecnologico

| Componente | Tecnologia |
|---|---|
| Linguaggio backend | PHP 8.2 (procedurale, nessun framework — scelta deliberata per semplicità e trasparenza) |
| Web server | Apache 2 (immagine ufficiale `php:8.2-apache`) |
| Database | MySQL 8.0 |
| Frontend | HTML + CSS custom (nessun framework CSS nelle pagine pubbliche/dashboard) + Bootstrap 4/AdminLTE 3 solo nell'Area Admin |
| Icone | Font Awesome 6 (CDN) |
| Containerizzazione | Docker + Docker Compose (2 servizi: `app` e `db`) |
| Orchestrazione in produzione | Portainer (deploy diretto da repository Git) |
| Reverse proxy / SSL | Nginx Proxy Manager (Let's Encrypt automatico) |
| Versionamento | Git, repository GitHub `posillipo/chifacosa` |
| Server di produzione | Hetzner Cloud (Ubuntu), condiviso con altri progetti dell'utente (WordPress, ecc.) |

Nessuna dipendenza esterna via Composer/npm: sia il client SMTP (`app/src/mailer.php`) sia il
client Spotify (`app/src/spotify.php`) sono scritti da zero usando solo le funzioni native di
PHP (`stream_socket_client`, `file_get_contents` con stream context), per evitare di dover
gestire un processo di build nel Dockerfile.

---

## 2. Infrastruttura Docker

**`docker-compose.yml`** definisce due servizi su una rete Docker dedicata:

- **`app`** (container `chifacosa_app`): build da `app/Dockerfile`, espone la porta 8085 sull'host,
  monta come volume la cartella `uploads/` (foto profilo e brani audio) per la persistenza dei
  file caricati dagli utenti
- **`db`** (container `myband_db`): immagine ufficiale `mysql:8.0`, volume persistente per i
  dati, inizializza lo schema da `database/schema.sql` al primo avvio (se il volume è vuoto)

**`app/Dockerfile`** (basato su `php:8.2-apache`):
- Estensioni PHP installate: `pdo`, `pdo_mysql`, `mysqli`
- `mod_rewrite` e `mod_headers` abilitati
- `AllowOverride All` per il supporto a `.htaccess`
- Limiti di upload configurati (`upload_max_filesize=20M`, `post_max_size=25M`) per i brani audio
- **Configurazione errori di produzione**: `display_errors=Off`, `log_errors=On`,
  `error_log=/dev/stderr` — nessun warning/errore PHP viene mai mostrato ai visitatori, tutto
  finisce nei log del container (visibili da Portainer)
- **Entrypoint personalizzato** (`docker-entrypoint-wrapper.sh`): ad ogni avvio del container,
  ricrea le cartelle `uploads/images` e `uploads/audio` e ne corregge i permessi per `www-data`,
  risolvendo alla radice un problema riscontrato in produzione dove il bind mount Docker non
  garantiva permessi coerenti

Variabili d'ambiente iniettate da Portainer (Stack "chifacosa"): `DB_PASSWORD`, `DB_ROOT_PASSWORD`,
`SITE_URL`. Le credenziali di servizi esterni (SMTP, Spotify) **non** passano più da variabili
d'ambiente: sono gestite interamente dall'interfaccia di amministrazione e salvate cifrate nel
database (vedi sezione Area Admin).

---

## 3. Schema del database (10 tabelle)

| Tabella | Scopo | Colonne chiave |
|---|---|---|
| `users` | Account (profili + admin) | `slug` (univoco, pagina pubblica), `email`, `password_hash` (bcrypt), `is_active`, `is_admin`, `email_verified`, `verification_token`/`verification_expires` |
| `profiles` | Dati profilo pubblico, 1:1 con `users` | `display_name`, `bio`, `avatar_path`, `theme_color`, `dashboard_theme` (non più usato in UI), `spotify_artist_id`/`spotify_artist_name` |
| `links` | Link della pagina Link in Bio | `label`, `url`, `sort_order` (riordinabile), `click_count`, `is_active`, `is_website_icon` (flag manuale per l'icona "sito web personale") |
| `audio_tracks` | Brani audio caricati | `title`, `file_path`, `sort_order` |
| `events` | Concerti/date in calendario | `title`, `venue`, `city`, `event_date`, `ticket_url` |
| `blog_posts` | Articoli del blog | `title`, `slug` (univoco per utente, permalink SEO), `excerpt`, `content`, `published_at` |
| `contact_requests` | Messaggi dal form contatti/booking | `sender_name`, `sender_email`, `message`, `is_read` |
| `site_settings` | Impostazioni globali chiave/valore | script privacy, GTM/Pixel, credenziali SMTP, credenziali Spotify, URL privacy policy |
| `remember_tokens` | Login persistente "ricordami" | `selector` (in chiaro), `validator_hash` (mai in chiaro), `expires_at` — pattern standard selector/validator |
| `followers` | Sistema "Segui via email" | `email`, `verified`, `token` (doppio uso: conferma iscrizione + disiscrizione) |

Tutte le tabelle collegate a `users` hanno `ON DELETE CASCADE`: eliminare un account elimina
automaticamente profilo, link, brani, eventi, articoli, contatti e follower collegati.

---

## 4. Sito pubblico di ogni profilo

Ogni utente ha una pagina pubblica raggiungibile su `tuodominio.it/nomeslug`, con routing gestito
via `.htaccess` (mod_rewrite) verso i seguenti script:

| URL | Script | Contenuto |
|---|---|---|
| `/slug` | `u.php` | Home artista: avatar, bio (a comparsa al passaggio del mouse), icone social ufficiali, pulsanti link colorati, form "Segui via email" |
| `/slug/blog` | `blog_index.php` | Elenco articoli |
| `/slug/blog/anno.mese.giorno.slug-articolo` | `blog_post.php` | Singolo articolo, permalink SEO-friendly |
| `/slug/brani` | `brani.php` | Brani audio caricati (player HTML5) |
| `/slug/eventi` | `eventi.php` | Prossimi concerti |
| `/slug/contatti` | `contatti.php` | Form di contatto/booking |
| `/slug/link` | `u.php?view=link` | Link in Bio con il tema Colorful di base, qualunque sia il tema della Home (AdminLTE, PA Italia, ...); voce "Link" nel menu AdminLTE se il profilo ha link attivi |
| `/slug/spotify` | `artist_spotify.php` | Discografia Spotify (solo se collegata) |

**Header condiviso** (`publicProfileHeader()` in `functions.php`): avatar, nome, menu di
navigazione identico su tutte le pagine, con la voce attiva evidenziata in bianco. Il tab
"Spotify" compare solo se l'artista ha collegato un profilo.

**Icone social**: rilevamento automatico della piattaforma da dominio URL (Spotify, Apple Music,
Instagram, Facebook, TikTok, YouTube, LinkedIn, SoundCloud, WhatsApp) tramite
`detectPlatform()`/`splitSocialAndActionLinks()`. Solo la prima occorrenza di ciascuna
piattaforma diventa icona (nell'ordine in cui il band manager dispone i link); i duplicati
restano pulsanti normali. Un flag manuale (`is_website_icon`) permette di forzare un link
qualsiasi come icona "sito web personale" (dominio non riconoscibile automaticamente).

**Tema visivo "colorful"**: sfondo sfumato pastello, pulsanti arrotondati con palette di 8 colori
a rotazione, ispirato al layout del tema WordPress "Meeek".

**Bio come vignetta**: passando il mouse sull'avatar compare un fumetto con la biografia (CSS
puro, nessun JavaScript).

**Barra fissa "Unisciti a CHI FA COSA"**: sempre visibile in fondo a ogni pagina pubblica, con
`position: fixed`, invita alla registrazione di nuovi band manager.

**Footer**: link orizzontali "Preferenze Cookie" (riapre il pannello CookieYes tramite la classe
`cky-banner-element`) · "Privacy" (URL configurabile da admin) · "CHI FA COSA" (torna alla home).

**Open Graph / Twitter Card** su tutte le pagine per una condivisione social corretta.

**Cache-busting automatico**: il CSS viene caricato con un parametro di versione basato sulla
data di modifica del file (`assetUrl()`), così un aggiornamento del CSS si riflette subito senza
richiedere lo svuotamento manuale della cache del browser.

---

## 5. Dashboard band manager (utente registrato)

Layout: navbar + tab orizzontali (stile originale, non AdminLTE — l'unificazione grafica con
l'Area Admin era stata valutata e poi annullata su richiesta esplicita). Tema forzato "chiaro"
(la scelta scuro/chiaro è stata rimossa dall'interfaccia).

| Pagina | Funzione |
|---|---|
| `dashboard_profile.php` | Nome, bio, foto profilo, colore tema pagina pubblica |
| `dashboard_links.php` | Gestione link: aggiungi, **modifica** (nuovo), riordina (frecce ▲▼ con pulsanti a sola icona), mostra/nascondi, elimina, flag "sito web personale" |
| `dashboard_audio.php` | Upload/gestione brani audio |
| `dashboard_events.php` | Gestione concerti |
| `dashboard_blog.php` | Editor articoli (genera slug SEO automaticamente, notifica i follower alla pubblicazione) |
| `dashboard_contacts.php` | Richieste di contatto ricevute |
| `dashboard_spotify.php` | Ricerca e collegamento manuale del proprio profilo Spotify |
| `dashboard_followers.php` | Conteggio e elenco follower, crescita 7/30 giorni |
| `dashboard_timeline.php` (Feed) | Elenco dei contenuti dei profili seguiti e propri. I propri si aprono nella pagina di modifica; quelli degli **altri profili** aprono un **popup di anteprima** (titolo, copertina, autore, data, testo breve per articoli e aggiornamenti via `dashboard_feed_preview.php`) con il pulsante «Vai alla pagina pubblica» (`dashboardFeedPreviewAttr()` in `fn_feed.php`) |
| `dashboard_contests.php` | Contest per **tutti** gli utenti, in sola lettura: elenco dei contest non in bozza di profili con il modulo abilitato dall'admin (`contestListAllPublic()`), dettaglio con «Come si partecipa» (date, regole, regolamento) e **propria partecipazione**: candidatura con ricerca Spotify (`contestAddEntry()`), modifica di nome ed email, ritiro (`contestWithdrawEntry()`, non possibile a votazioni in corso per i brani approvati o a contest concluso). Voce di menu «Contest» (gruppo Eventi e prenotazioni), visibile se esiste almeno un contest; la voce di gestione per i profili abilitati si chiama «Gestisci Contest» (`dashboard_contest.php`) |
| `dashboard_videos.php` | Caricamento video (MP4/MOV/WebM, uno alla volta con avanzamento). Il modulo mostra sempre: titolo, descrizione con «Genera con AI», file, privacy (Pubblico / Solo io), «Includi nel Feed», «Pubblica sui social» (data programmata). Con più file titolo e descrizione si scrivono per ciascuno. Salvataggio lato server invariato (`action=upload`): `title`, `description`, `visibility`, `in_feed`, `publish_at`; stessi campi di API/MCP (`add_video_from_url`, `update_video`) |
| `dashboard_profile_view.php` | Scheda di un profilo (dalla ricerca profili nella barra in alto): info essenziali, Segui / Non seguire più, «Scrivi un messaggio» se reciproci, link alla pagina pubblica. La ricerca usa `api_profile_search.php` |

Menu laterale (`_dash_header.php`), gruppi nell'ordine: **Pubblica Contenuti** (con l'ingranaggio che porta a Menu di Navigazione, `dashboard_nav_menu.php`), Eventi e prenotazioni, **Integrazioni** (Spotify, Podcast e YouTube per band/etichette; Telegram, Social Automatico e Marketing solo admin; pallino verde = collegata), **Business** (prima «Business e vendite»; «Contatti» ora «Contatti Web»); Community non è più nel menu di sinistra. Sotto Business: **Prossimi eventi** (`renderDashSideEvents()`, solo profili con la sezione Eventi). Contatori rossi accanto a «Richieste» e «Prenotazioni». **Colonna destra** (`renderDashRight()`): per tutti il blocco **Community** (`renderDashCommunity()`: tessere Follower / Seguiti / Invita con i conteggi, schede «Ultimi follower» e «Ultimi seguiti» con gli ultimi 10, pulsante «Segui anche tu» sui follower non ricambiati; la scheda scelta e l'altezza dell'elenco (maniglia trascinabile in basso, frecce da tastiera, doppio clic = altezza iniziale) si ricordano nel browser (`localStorage`: `dashCommTab`, `dashCommH`), link alla scheda `dashboard_profile_view.php`; i follower sono profili + iscritti via email); terza scheda **Scopri** (`dashNewProfiles()`: gli ultimi 10 profili iscritti e attivi, in ordine di arrivo, con «Segui anche tu»); solo per gli amministratori anche Da gestire, Coda Social e Automazioni e MCP. Strumenti disattivabili per tutto il sito da Admin → Funzioni del sito → «Strumenti della dashboard» (chiavi in `disabled_nav_keys`, helper `siteToolEnabled()`): `bacheca`, `cinema`, `prodotti`, `programmati` (Programmati + Calendario).

I pulsanti azione (sposta su/giù, modifica, mostra/nascondi, elimina) usano icone Font Awesome
(`.icon-btn`), non testo — corretto un bug per cui il tab attivo nel menu diventava illeggibile
(bianco su bianco) nel tema chiaro.

---

### Guide delle pagine (popup "?")

Ogni pagina della dashboard che ha una guida mostra, accanto al titolo, un **?** che apre un popup con
un testo breve e, se c'è un approfondimento (o un link esterno), il collegamento "Approfondisci".

- **Testi nel database**, tabella `page_help` (`page_key` = nome del file senza `.php`, `title`, `body`, `more`,
  `doc_url`): non nel codice delle pagine. Migrazione `2026_11_29_page_help.sql` (crea la tabella e inserisce i testi
  iniziali senza sovrascrivere quelli modificati).
### Profilo privato
- **Impostazione**: Dashboard → Profilo → «Profilo privato» (`profiles.is_private`). Codice in `app/src/fn_privacy.php`.
- **Pagina pubblica chiusa**: `enforcePrivateProfileGate()` (chiamata alla fine di `functions.php`) controlla `?slug=` su tutte le pagine pubbliche del profilo (Home, Timeline, Blog, Eventi, Contatti, feed RSS, ecc.). Se il profilo è privato e chi guarda non è autorizzato risponde 404 con `X-Robots-Tag: noindex`. Autorizzati: il proprietario, chi lo gestisce (`canManageProfile`), gli admin del sito e gli account che lo seguono (`account_follows`). Chi segue solo via email non è identificabile e non entra.
- **Nascosto da**: ricerca della dashboard (`api_profile_search.php`), scheda «Scopri» (`dashNewProfiles()`), sitemap, scheda profilo in dashboard (`dashboard_profile_view.php`).
- **Non toccati**: API e server MCP (passano dal token del profilo; le pagine `api_*`, dashboard, admin, accesso e «Segui» sono escluse dal blocco). Se la colonna non esiste ancora (migrazione non eseguita) nessuna lista cambia e nessuna pagina si chiude.

- **Codice**: `app/src/fn_help.php` (`renderPageHelpHead()`, chiamata da `_dash_header.php`; segnaposto `{site_name}`,
  `{slug}`, `{album_max_photos}`, `{service_max_photos}`, `{max_video_mb}`; formato: riga vuota = paragrafo,
  `**grassetto**`, `` `codice` ``).
- **Il "?" compare sempre** su ogni pagina della dashboard: se manca il testo (o la tabella) il popup mostra un messaggio generico. Le pagine con un titolo proprio (Feed, Coda Social, Calendario Programmazioni, Marketing) dichiarano `$pageHelpInline = true` e usano `renderPageHelpButton()` accanto al loro titolo. Migrazioni: `2026_11_29_page_help.sql` e `2026_11_30_page_help_all_pages.sql` (testi delle restanti pagine).
- **Approfondisci** apre `guida.php?p=<chiave>` (elenco di tutte le guide in `guida.php`) oppure il link esterno `doc_url`.
- **Modifica testi**: Admin → "Guide delle pagine" (`admin_page_help.php`).
- **Regola**: quando cambia il comportamento di una pagina si aggiorna anche la sua guida (e questa documentazione).
  Le pagine non usano più riquadri "Come funziona" in cima.

---

### Studio — copia della dashboard per la nuova grafica (in prova)

Copia **funzionante** della dashboard in `app/public/studio/` (indirizzo `/studio/`): stesse funzioni, stesso login e stessi dati dell'originale, che resta intatta. Non è collegata dal sito, è `noindex`, il nome è riservato come slug; serve il login ma non è limitata agli admin.

- **Pagine generate:** `scripts/make-studio.py` copia ogni `app/public/dashboard*.php` in `studio/` correggendo solo i percorsi (`../../src`, testata e piè originali, `../uploads`). **Non modificare a mano** le pagine generate: dopo ogni modifica alla dashboard originale si rilancia `python3 scripts/make-studio.py` (le modifiche specifiche di Studio vanno in `studio/_overrides/NOME.php`, che lo script copia al posto della pagina generata).
- **Strato Studio:** `studio/_studio_boot.php`, incluso all'inizio di ogni pagina copiata, tiene la navigazione dentro `/studio/` (riscrive i collegamenti `/dashboard*.php` nell'HTML, nel JSON e nei reindirizzamenti), aggiunge `assets/studio.css` e la classe `studio-mode` al `body`, ed esclude dai motori di ricerca.
- **Grafica:** si costruisce in `studio/assets/studio.css` (token di colore, schede, pulsanti, menu…). A regime la copia sostituirà l'originale.


---

## 6. Area di amministrazione (`is_admin = 1`)

Layout **AdminLTE 3** (Bootstrap 4) via CDN, sidebar laterale con 7 sezioni:

| Pagina | Funzione |
|---|---|
| `admin_dashboard.php` | Statistiche generali: utenti totali/attivi/disattivati/da verificare, nuove iscrizioni 7/30gg, contenuti totali, contatti ricevuti |
| `admin_users.php` | Elenco utenti con filtri (nome/email/slug, stato), attiva/disattiva, **rendi/rimuovi admin**, verifica email manuale, elimina account |
| `admin_user_edit.php` | Modifica dati utente (nome, email, slug) |
| `admin_user_detail.php` | Dettaglio utente + moderazione contenuti (elimina singolarmente link/brani/eventi/articoli senza disattivare l'account) |
| `admin_contacts.php` | Casella globale di tutte le richieste di contatto di tutti gli utenti |
| `admin_privacy.php` | Script privacy/cookie (iniettato in automatico su tutte le pagine pubbliche) + URL Privacy Policy + **Google Analytics** (solo Measurement ID, snippet generato automaticamente) |
| `admin_tracking.php` | Script Google Tag Manager (head + noscript body) e Facebook Pixel |
| `admin_smtp.php` | Configurazione SMTP completa (host/porta/tipo cifratura/credenziali/mittente) con pulsante "Invia prova"; opzione per disattivare la verifica del certificato SSL (utile con hosting che usano hostname personalizzati) |
| `admin_spotify.php` | Credenziali API Spotify (Client ID/Secret) con test di connessione |

Il primo account admin va promosso via comando SQL diretto (`UPDATE users SET is_admin=1 WHERE
email=...`); da lì in poi si possono promuovere altri utenti dall'interfaccia.

---

## 7. Sistema di autenticazione

- **Registrazione** (`register.php`): crea l'account con `email_verified=0`, genera un token di
  verifica (32 byte casuali, validità 24 ore), invia un'email con link di conferma
- **Verifica** (`verify.php`): valida il token, attiva l'account
- **Reinvio conferma** (`resend_verification.php`): rigenera il token se necessario (risposta
  identica indipendentemente dall'esito, per non rivelare quali email sono registrate)
- **Login** (`login.php`): bloccato per account non verificati o disattivati; checkbox
  "Ricordami" opzionale
- **Login persistente "ricordami"**: cookie con pattern selector/validator (32 byte casuali per
  il validator, solo l'hash SHA-256 salvato nel database); validità 30 giorni; il token viene
  **ruotato** (invalidato e riemesso) ad ogni utilizzo automatico, per limitare i danni in caso
  di furto del cookie
- **Logout**: invalida sia la sessione sia l'eventuale token "ricordami"

---

### Registrazione con Google e benvenuto

- **Registrazione solo con Google**: `register.php` rimanda a `auth_google_start.php` (mantiene `?ref=`). Il modulo con email e password resta
  solo come ripiego dove l'accesso con Google non è configurato. L'email deve essere verificata da Google.
- **Profilo incompleto = niente dashboard**: `requireLogin()` chiama `onboardingGate()` (`fn_auth.php`): finché `users.account_type_chosen = 0` ogni pagina che richiede il login rimanda a `onboarding_setup.php` (le API rispondono 403). Pagine escluse: il form stesso, logout, condizioni d'uso, eliminazione account.
- **Benvenuto** (`onboarding_setup.php`): form precompilato con i dati dell'account Google (email non modificabile, nome, foto — salvati in
  `$_SESSION['google_profile']` dal callback). Campi: tipo di profilo, nome del profilo, **Username**, bio, foto, moduli.
- **Tipo di profilo** in forma generica: «Profilo artista» (`band`), «Profilo aziendale» (`label`), «Profilo personale» (`fan`). I valori nel database
  restano gli stessi e servono solo come dato statistico e per attivare i moduli giusti.
- **Username** = `users.slug`, univoco in tutto il sito (`usernameNormalize()` / `usernameValidationError()` in `fn_auth.php`, esclusi gli slug riservati).
  Il controllo in tempo reale usa `api_username_check.php`; l'indirizzo tra parentesi (`dominio/username`) si aggiorna mentre si scrive.

---

## 8. Sistema "Segui via email"

Meccanismo di following leggero (nessun account fan, solo email) per dare ai visitatori un modo
di restare aggiornati sulle novità di un artista senza registrarsi:

1. Form email sulla pagina pubblica artista (`follow.php`)
2. **Doppio opt-in obbligatorio**: email di conferma con token prima che l'iscrizione sia attiva
   (`follow_confirm.php`) — protezione anti-spam essenziale, non opzionale
3. **Notifica automatica** ai follower verificati quando l'artista pubblica un nuovo articolo
   blog o un nuovo evento (`notifyFollowersNewContent()` in `functions.php`), con link di
   disiscrizione obbligatorio in ogni email (`follow_unsubscribe.php`)
4. Contatore follower pubblico sulla pagina artista
5. Sezione dedicata nella dashboard del band manager con elenco ed evoluzione nel tempo

Non ancora implementata (valutata e rimandata): una directory pubblica per scoprire altri
artisti sulla piattaforma — rafforzerebbe l'effetto rete del sistema di following.

---

## 9. Integrazione email (SMTP)

Client SMTP scritto da zero (`app/src/mailer.php`, classe `SimpleSmtpMailer`), senza dipendenze
esterne: supporta STARTTLS (porta 587), SSL implicito (porta 465), o nessuna cifratura,
autenticazione AUTH LOGIN, e un'opzione per disattivare la verifica del certificato SSL (utile
con hosting che usano un hostname personalizzato diverso dal nome nel certificato).

**Provider attivo in produzione: SendPulse** (email transazionali approvate), configurato
interamente da `admin_smtp.php` — nessuna variabile d'ambiente da gestire.

Usato per: email di verifica registrazione, notifiche messaggi di contatto, email di conferma
"Segui", notifiche nuovi contenuti ai follower. In tutti i casi l'invio è "best effort": un
fallimento non blocca mai l'azione principale dell'utente (registrazione, pubblicazione post,
ecc.), e viene solo registrato nei log per la diagnosi (`error_log`, prefisso
`[SimpleSmtpMailer]`).

---

## 10. Integrazione Spotify

Client scritto da zero (`app/src/spotify.php`), **Client Credentials Flow** (autenticazione
app-to-app, nessun login utente Spotify richiesto):

- `getSpotifyAppToken()`: ottiene e mette in cache nel database il token di accesso (validità
  ~1 ora, rinnovo automatico)
- `spotifySearchArtist()`: ricerca artisti per nome (usata nella dashboard per il collegamento
  manuale del profilo)
- `spotifyGetArtistAlbums()` / `spotifyGetArtistTopTracks()`: dati pubblici del catalogo per la
  pagina discografia pubblica

Scelta progettuale importante: **non è stato implementato il login OAuth personale con
Spotify**, dopo un'analisi che ha evidenziato due criticità — (1) non esiste alcuna API pubblica
che colleghi un account Spotify personale al relativo profilo Artista, quindi l'automatismo
richiesto in origine non è tecnicamente realizzabile; (2) le nuove app Spotify sono limitate a
25 utenti finché non approvata la "Extended Quota Mode". Il Client Credentials Flow non è
soggetto a questa restrizione, quindi la funzionalità realizzata è pienamente utilizzabile da
subito da tutti gli utenti della piattaforma.

---

## 11. Sicurezza

- Password hashate con `password_hash` (bcrypt)
- Query parametrizzate ovunque (PDO prepared statements) contro SQL injection
- Token CSRF su tutti i form POST (`csrfField()`/`checkCsrf()`)
- Validazione estensioni sui file caricati (immagini e audio)
- Slug riservati (whitelist `RESERVED_SLUGS`) per evitare collisioni tra le pagine di sistema e
  gli slug scelti dagli utenti
- Cookie di sessione e "ricordami" con `httponly`, `samesite=Lax`, `secure` quando su HTTPS
- Password/secret (SMTP, Spotify) mai esposte in chiaro nei form (campo vuoto = "non modificare
  il valore esistente")
- `display_errors` disattivato in produzione (nessuna informazione tecnica esposta a visitatori)

---

## 12. Workflow di sviluppo e deploy

- Repository GitHub pubblico `posillipo/chifacosa`
- Deploy su Portainer collegato direttamente al repository (build method "Repository"),
  aggiornamento con un clic ("Pull and redeploy")
- Regola operativa stabilita: **ogni modifica al codice passa esclusivamente da GitHub +
  redeploy**, mai interventi manuali dentro i container in produzione — l'unica eccezione sono i
  comandi SQL sui *dati* (migrazioni), mai sul codice
- Ogni modifica allo schema del database è documentata in `MIGRAZIONI.md` (12 migrazioni
  applicate finora, in ordine cronologico) prima ancora di essere eseguita in produzione
- Reverse proxy Nginx Proxy Manager con certificato SSL Let's Encrypt automatico

## 13. Documentazione del progetto

10 file `.md` nella root del repository (ridotti da un totale di 33 durante una pulizia di
consolidamento, poi arricchiti con due nuove guide specifiche): `README.md` (indice +
panoramica), `LOCAL_TESTING.md`, `GITHUB.md`, `DEPLOY.md`, `ADMIN_SETUP.md`, `SMTP.md`,
`SPOTIFY_SETUP.md`, `COOKIE_PREFERENZE_SETUP.md`, `MIGRAZIONI.md`, `SCHEMA_DATABASE.md`.

## Dashboard classica riservata al proprietario

- Le pagine `/dashboard*.php` rimandano per tutti alla versione Studio (`/studio/dashboard*.php`, 302 in GET, 307 negli altri metodi, query string conservata).
- La dashboard classica resta attiva solo per il proprietario: va aperto una volta `/classic-<TOKEN>` da loggato con il suo account; viene impostato il cookie `cdash` (HMAC, 30 giorni, httponly) e da quel momento `/dashboard*.php` funziona normalmente su quel browser.
- Variabili d'ambiente (mai nel codice): `CLASSIC_DASH_TOKEN` (almeno 16 caratteri alfanumerici) e `CLASSIC_DASH_OWNER_EMAIL`. Opzionali: se mancano, la classica è aperta solo agli amministratori del sito (`isSiteAdmin`), senza percorso segreto. Token sbagliato → 404.
- Codice: `app/src/fn_classic_gate.php` (richiamato a fine `functions.php`), `app/public/classic_entry.php`, regola in `.htaccess`.

- Senza variabili d'ambiente: gli amministratori vedono la voce di menu "Dashboard classica" (`/classic_entry.php`, 404 per i non admin) che imposta il flag di sessione `classic_ok`; al nuovo login il flag si azzera e si riparte da Studio.

## Studio: pagine riscritte (gruppo 4)

Profilo, Spotify, YouTube, Telegram, Metricool, Log, API e Coda Social hanno una vista Studio dedicata in `app/public/studio/_overrides/` (logica PHP identica all'originale; solo la parte visiva cambia). La Coda Social usa `studio/assets/studio-queue.js` (anteprima, sospendi/riattiva, rimuovi, riprogramma, stessa API `api_social_queue_action.php`). Il ritaglio dell'avatar nel profilo usa gli stessi id e lo stesso `assets/js/avatar-crop.js`.

Nelle pagine Studio Spotify, Podcast e YouTube sotto il collegamento si vedono i contenuti del profilo agganciato (dischi e brani più ascoltati; ultimi 10 episodi; ultimi 12 video), letti con le stesse funzioni e la stessa cache delle pagine pubbliche (`spotifyGetArtistAlbums`, `spotifyGetArtistTopTracks`, `spotifyGetShowEpisodes`, `youtubeGetChannelVideos`).

## Coda social: fino a 10 immagini per uscita

- `socialQueueImageUrls($riga)` (in `app/src/metricool_queue.php`) restituisce sempre una lista (max `SOCIAL_QUEUE_MAX_IMAGES` = 10): l'elenco salvato in `social_queue.image_urls` se c'è; per i post Timeline le foto lette dal post (principale + `timeline_post_photos`, quindi aggiornate se le foto cambiano dopo l'accodamento); altrimenti `image_url`.
- Le API `social-queue/pending`, `/list` e `/enqueue` espongono `image_urls`; `enqueue` accetta `image_urls` (max 10, altrimenti 422). La prima immagine resta anche in `image_url`.
- MCP: `get_social_queue` restituisce `image_urls`; `enqueue_social_queue` ha il parametro `image_urls` (modificato in entrambi i repo: `mcp-server/server.js` di chifacosa e di myband).
- Il taglio per social (X e Bluesky 4, Pinterest 1, ecc.) NON è nel codice: è una regola della routine che passa i dati a Metricool.
- Studio, Coda Social: etichetta «N foto» e anteprima con tutte le immagini. La coda della dashboard classica mostra ancora solo la prima.
- Migrazione `2026_11_35_social_queue_image_urls.sql` (opzionale: serve solo per gli elenchi passati a mano).

## Messaggi: eccezione per gli amministratori

In `dashboard_chat.php` si può scrivere solo se i due profili si seguono a vicenda (`areMutualFollowers`); gli amministratori del sito (`users.is_admin` dell'utente loggato) possono scrivere a chiunque, anche più messaggi di seguito. Il controllo è lato server (`$canWrite`). Nella scheda `dashboard_profile_view.php` il pulsante «Scrivi un messaggio» compare ai follower reciproci e sempre agli admin. Il destinatario vede la conversazione e i messaggi ma può rispondere solo se vi seguite a vicenda (regola invariata).

## Città e provincia obbligatorie, Directory

- **Obbligo:** `enforceProfileLocationGate()` (in `app/src/fn_geo_profile.php`, richiamata a fine `functions.php`) manda a `dashboard_profile.php?need_location=1` chi non ha città e provincia valide. Vale per tutte le pagine `dashboard*.php` (classiche e Studio) tranne Profilo ed Elimina account; in caso di errore tecnico si apre sempre. Il Profilo valida lato server (`locationComplete`): città di almeno 2 caratteri e provincia = sigla valida scelta dall'elenco (`provinceList()`, `provinceNormalize()` accetta anche sigle minuscole e nomi). Gli utenti esistenti senza questi dati vengono bloccati al prossimo accesso fino a quando non li compilano.
- **Posizione:** dopo il salvataggio `profileGeocodeAndSave()` calcola il centro del COMUNE con Nominatim: ricerca strutturata `city` + `county` (nome della provincia) con `countrycodes=it`, poi ricerca a testo libero; fra i candidati sceglie quello con `address.ISO3166-2-lvl6 = IT-<sigla>` (così «Castro» di Lecce e di Bergamo non si confondono). Mai l'indirizzo. Attesa massima 5 s per richiesta, una richiesta al secondo, e solo quando città/provincia cambiano. I profili già esistenti con città e provincia vengono calcolati al volo dalla Directory (al massimo 2 per visita).
- **Directory:** `dashboard_directory.php` (classica e Studio). Mostra band ed etichette attive, non private, con città e provincia: filtri per provincia e città, elenco, indice per provincia/città con conteggi, mappa Leaflet con un segnaposto per comune (`assets/js/directory.js`). Funzioni in `fn_geo_profile.php` (`directoryProfiles`, `directoryIndex`, `directoryPoints`).
- **Scopri:** la scheda «Scopri» del pannello community (colonna destra) è stata tolta, restano «Ultimi follower» e «Ultimi seguiti»; al suo posto c'è la scorciatoia «Directory». La voce è anche nel menu «Il mio profilo».

## Studio, Feed: miniature intere

Le miniature delle schede del Feed (`.stc-thumb`) non tagliano più l'immagine: `object-fit: contain` con la stessa immagine sfocata come sfondo (variabile CSS `--tb`, impostata in `_studio_feed.php`). Nella lista le miniature sono larghe 150 px (104 px su telefono) e le azioni sono icone sempre visibili in alto a destra, con il nome come suggerimento (`title`); su telefono vanno sotto il testo.

## Barra di avanzamento per tutti i caricamenti

`app/public/assets/js/upload-progress.js` (caricato dal piè di pagina della dashboard, classica e Studio, e dalla pagina di onboarding):
- **Moduli normali:** ogni `<form method="post">` con almeno un file scelto viene inviato con XMLHttpRequest e mostra la barra («Caricamento in corso», percentuale e MB, poi «Elaborazione sul server…»), con pulsante Annulla. Un solo ascoltatore sul documento: vale anche per i moduli creati dopo (popup di Studio inclusi). Moduli senza file: invio normale. Per escluderne uno: `data-no-upload-progress`.
- **Caricamenti da JavaScript:** `window.uploadWithProgress(url, formData)` mostra la stessa barra e restituisce una promessa con il JSON del server (`{ok:false, error}` in caso di errore o annullamento). Usata dalle pagine «Che amo» e Brani per la foto degli elementi.
- **Limiti del server** (`post_max_size`, `max_file_uploads`): elemento nascosto `[data-upload-limits]` nel piè di pagina; se superati si mostra un messaggio chiaro prima di inviare.
- La barra è un `<dialog>` modale, così sta davanti anche ai popup di Studio (anch'essi `<dialog>`).
- Il compositore del Feed ha una barra propria per il video (`studio-composer.js`); le foto passano dal meccanismo comune.

## Messaggi: cancella conversazione; colonne laterali e AdminLTE

- **Cancella conversazione:** pulsante in alto nella chat (`dashboard_chat.php`, classica e Studio). Azione `delete_conversation` → `dmDeleteConversation()` (`fn_social.php`): segna i messaggi come cancellati solo per chi lo fa (colonne della migrazione `2026_11_40`); l'altra persona li vede ancora; un messaggio nuovo fa ricomparire la conversazione con i soli messaggi nuovi. Elenco conversazioni, chat e contatore dei non letti nascondono i messaggi cancellati. Il pulsante compare solo se la migrazione è applicata.
- **Colonna destra della dashboard:** `--dash-right-w` = 320px (360px da 1600px in su; il cassetto sotto i 1200px è largo fino a 340px). A 1280px la colonna centrale scende a circa 750px, da 1366px è a 800px.
- **Tema AdminLTE (pagine pubbliche):** su desktop (≥992px) il CONTENUTO della colonna centrale (`.adminlte-main-col`) è limitato a 800px, come la dashboard, e resta centrato nel suo spazio. Le colonne laterali non cambiano (25% + 25%). Con meno di 800px disponibili (sotto circa 1700px di schermo) il centro occupa tutta la colonna come sempre; sotto i 992px le colonne sono impilate. Regola nello stile in `fn_adminlte_layout.php`, vale per tutte le pagine del tema.

## Tema grafico pubblico «Academic»

- **Cos'è:** veste pubblica ispirata ad Academic Pages (https://github.com/academicpages/academicpages.github.io, MIT © Michael Rose, derivato da Minimal Mistakes): barra in alto con il nome e le sezioni, profilo dell'autore a sinistra (foto, bio, luogo, genere, link, Segui), «Chi sono» e «Ultimi aggiornamenti» a destra, piè di pagina, tema chiaro/scuro ricordato sul dispositivo. Non usa il codice Jekyll: stile e script propri (`assets/css/academic.css`, `assets/js/academic.js`); avviso di licenza in `assets/css/academic-LICENSE.txt` e nel piè di pagina.
- **Dove sta:** chiave `academic` in `PAGE_THEMES` (`fn_constants.php`, `body_class` = `colorful-page` come AdminLTE e PA Italia); Home in `renderAcademicProfileTheme()` (`src/fn_academic_theme.php`), richiamata da `u.php`; scheda e anteprima nella scelta del Tema grafico (`dashboard_theme.php`).
- **Ambito:** la Home (`/slug`) ha una scena propria (`renderAcademicProfileTheme()`). Le altre pagine pubbliche — Timeline (anche il singolo post), Blog (elenco, categoria, articolo), Eventi, Foto (e album), Video, Servizi, Offerte, Menù, Contatti, Contest, Spotify, Podcast, YouTube — riusano la STESSA logica delle pagine AdminLTE (stessi dati, moduli e script) con una veste Academic: nelle pagine il confronto con `'adminlte-profile'` è sostituito da `adminLteFamilyTheme($artist)` (vero per AdminLTE e Academic; con Academic attiva `academicSkinActive()`). Le parti comuni di `fn_adminlte_layout.php` (`adminLteAssetLinks`, `adminLteTopNav`, `renderAdminLteProfileSidebar`, `adminLteFooterBlock`, widget «Che Amo» in `renderAdminLteProfileExtras`) con la veste attiva usano i blocchi di `fn_academic_theme.php` (barra, profilo a sinistra, piè di pagina). Gli stili che trasformano i riquadri di AdminLTE sono in `academic.css` sotto `html.acad-skin`. Restano fuori, di proposito, le pagine «Che Amo» (indice, elenchi, dettagli, Brani, Viaggi, recensioni dei brani): usano lo scheletro condiviso. Per aggiungere una pagina al tema basta usare `adminLteFamilyTheme()` nel suo punto di scelta del tema.
- **Visibilità:** in prova, solo amministratori (migrazione `2026_11_42`); si apre a tutti da Area Admin → Temi grafici.

### Tema Academic: Home = Timeline, niente colonna destra

- **Link a sinistra, Video a elenco:** con Academic i collegamenti del profilo (stessa logica della pagina «Link»: link e separatori di sezione, nell'ordine scelto) stanno nella colonna sinistra sotto foto e luogo (`academicProfileLinks()`, clic contati da `/link.php`); la voce «Link» non è più nel menu. (Prima la query usava una colonna inesistente e l'elenco restava vuoto.) La pagina Video è un elenco: anteprima 16:9 di 220px a sinistra, titolo, durata ed estratto a destra, con filetti; su telefono l'anteprima va sopra.

- **Pagina articolo = schema del template (`posts/…/blog-post`):** con Academic `renderAdminLteBlogPostPage()` usa `academicBlogPostHtml()` (`fn_academic_theme.php`): titolo, riga «N minuti di lettura · Pubblicato: data» (200 parole/minuto, `academicReadMinutes()`), copertina, testo, riga «Tag» (categorie + tag), «Condividi su» (Bluesky, Facebook, LinkedIn, Mastodon, X), «Precedente / Successivo» (articoli adiacenti per data) e «Ti potrebbe interessare» (ultimi 4 altri articoli con titolo, tempo di lettura, data, estratto). Nella colonna sinistra restano solo profilo e Categorie del blog (niente «Ultimi articoli»/correlati).

- **Comportamento da telefono/tablet (come nel tema originale):** la barra ha il titolo fisso, le voci che entrano nello spazio (JS «greedy nav» in `academic.js`: le altre passano nel menu a tre righe, mostrato solo se serve), il tasto tema sempre visibile. Il profilo diventa una riga compatta (foto piccola, nome, bio di 2 righe) con il tasto «Info» che apre un pannello con città, genere, link e il tasto Segui/Dashboard. Da 1024px in su il pannello è sempre aperto sotto la foto.

- **La Home è la timeline:** titolo «Timeline», ultime 10 voci e pulsante «Carica altri» (20 alla volta da `timeline_more.php`, che con Academic restituisce `academicTimelineItemsHtml()`). `/slug/timeline` rimanda alla Home (302); nel menu non c'è una voce «Timeline» a parte, e le pagine del singolo post tengono selezionata la voce col nome del profilo. Niente «Chi sono» nella Home: la bio completa sta sotto la foto, nella colonna sinistra.
- **Niente colonna destra:** con la veste Academic `renderAdminLteProfileExtras()` non produce più «In Primo Piano», «Eventi per provincia» e «Che Amo»; restano solo le schede specifiche della pagina (categorie del blog, ultimi articoli, copertina, schede del Contest…), messe sotto il contenuto. Il layout è una griglia a due colonne (profilo 250px a sinistra, contenuto fino a 820px a destra) da 992px in su.
- **Categorie del blog sotto la foto:** nelle pagine del blog (elenco, categoria, articolo) la scheda «Categorie del blog» non va più sotto il contenuto ma nella colonna sinistra, dopo il profilo. Meccanismo: `renderAdminLteBlogCategoriesNavCard()` con la veste attiva la consegna a `academicSidebarSlot()` (e non stampa nulla); `academicSkinActive(true)` avvia un output buffer (`academicSlotFilter()`) che a fine pagina sostituisce il segnaposto `<!--ACAD-SLOT-->` (dentro `.author__slot` nella barra laterale) con le schede accumulate. Nelle altre pagine lo slot resta vuoto e nascosto. Anche «Categorie del blog» con Academic è un elenco di soli nomi (`academicSideListCard()`, categoria corrente in grassetto) e il riquadro «Filtra» perde bordi e cornici. Stesso meccanismo per «Ultimi articoli» e «Articoli correlati» (`academicSideListCard()`: elenco di soli titoli, senza immagini, con filetti sottili). L'elenco del blog al centro (`renderAdminLteBlogRows()`) con la veste Academic è una lista di testo (titolo, data, riassunto) separata da filetti, senza miniature.

### Coda social: «Apri sistema Esterno»
Su ogni elemento, qualunque sia lo stato (anche completato: serve a ritrovare il post su Metricool), in Studio e nella dashboard classica compare il pulsante «Apri sistema Esterno»: un link `target="_blank" rel="noopener noreferrer"` verso `scheduler_ref` (es. `https://app.metricool.com/planner/calendar?blogId=…&openWithPostUuid=…`). È attivo (colorato) solo se `scheduler_ref` corrisponde a `^https?://\S+$`; con campo vuoto o in altro formato è un elemento grigio, non cliccabile (`aria-disabled`). Guida aggiornata dalle migrazioni `2026_11_43` e `2026_11_44`.

### Studio «Modifica aggiornamento»: Elimina nella scheda Pubblicazione
In `studio/dashboard_timeline_edit.php` il pulsante «Elimina aggiornamento» sta in fondo alla scheda «Pubblicazione» (colonna destra), non più in un riquadro sotto la pagina. Essendo dentro il form principale usa l'attributo `form="tl-del-post"`: un form nascosto separato (con `data-confirm`) invia `action=delete`. La scheda «Pubblicazione» non cambia comportamento, quindi il testo di guida resta valido.

### Barra superiore admin: Social / Automazioni / Marketing (blocchi spostati dalla colonna destra)
Solo per gli amministratori, la barra in alto (`_dash_header.php`, dopo il logo e a sinistra della ricerca) ha tre tasti; ognuno apre sotto di essa una barra secondaria orizzontale (`.dash-subbar`, JS `assets/js/dash-groups.js`: un clic apre, un secondo clic chiude; la pagina si apre già col gruppo della voce attiva). Le voci arrivano da `dashTopGroups()` (`src/dash_right.php`) e sono i blocchi che prima stavano nella colonna destra:
- **Social** (ex «Coda Social»): Coda Social, In attesa, In elaborazione, Ferme da oltre 2 ore, Sospese, In errore (30 giorni), con contatori.
- **Automazioni** (ex «Automazioni e MCP»): Chiamate e Errori delle ultime 24 ore, Token e richieste, Server MCP, ultimo utilizzo dei token.
- **Marketing** (era in «Integrazioni» a sinistra): Marketing, con il numero di esecuzioni attive.
Nella colonna destra resta solo Community (il blocco «Da gestire» è stato tolto: i contatori sono i pallini sulle icone della barra in alto, campanella e messaggi, e sulle voci di sinistra Richieste e Prenotazioni); `renderDashRight()` non stampa più i blocchi «Coda Social» e «Automazioni e MCP» (disattivati con `if (false && …)`). La barra laterale sinistra non cambia (tranne l'uscita di «Marketing» da «Integrazioni»). Con la barra secondaria aperta `body.has-subbar` sposta di 44px contenuto e colonne laterali.

### Messaggistica unificata (`dashboard_inbox.php`)
La barra in alto ha una sola icona per tutta la messaggistica (prima: campanella per i contatti e icona messaggi). L'icona va a `/dashboard_inbox.php`; con novità cambia stato (fumetto con puntini, colore accento) e mostra il totale in un pallino rosso. I contatori vengono da `dashInboxCards()` (`src/dash_right.php`): Messaggi diretti non letti, Contatti dal sito non letti, Richieste di servizio non lette (se la sezione Servizi è visibile) e Prenotazioni in attesa (solo band/etichette con Eventi visibile). La pagina è una griglia di card nello stile di «Che Amo» (override Studio `dashboard_inbox.php`; la pagina classica è un semplice elenco): ogni card ha icona, contatore («N da leggere» / «Tutto letto»), descrizione e link «Apri» alla sottosezione. Le voci «Richieste» e «Prenotazioni» del menu di sinistra mantengono il proprio pallino. Guida: migrazione `2026_11_45`.

### Eventi: città e provincia obbligatorie
In `dashboard_events.php` (classica e Studio) Città e Provincia sono obbligatorie in creazione e modifica. La provincia si sceglie da un menu a tendina con tutte le province italiane (`provinceNameOptionsHtml()` in `fn_geo_profile.php`: etichetta «Napoli (NA)», valore il NOME della provincia, lo stesso formato già salvato in `events.provincia`, così i raggruppamenti «Eventi per provincia» e la mappa restano coerenti). Il server rifiuta comunque l'evento (messaggio «Città e provincia sono obbligatorie…») se la città ha meno di 2 caratteri o la provincia non è valida; un valore vecchio (sigla o nome scritto a mano) viene normalizzato al nome. Nessuna modifica al database. Gli eventi creati via API/MCP non sono toccati da questo vincolo. Gli eventi esistenti senza città/provincia vanno completati alla prossima modifica.

### Prenotazioni: notifica delle nuove richieste
Le prenotazioni dal sito nascono già «Confermata», quindi il vecchio contatore «da confermare» non si accendeva mai. Ora `reservationsUnreadCount()` conta quelle nuove (`seen_at IS NULL`) più quelle in attesa: il totale compare nell'icona Messaggistica in alto, nella card «Prenotazioni» della pagina Messaggistica e come numero accanto alla voce di menu. Aprendo la pagina Prenotazioni le nuove sono evidenziate con l'etichetta «Nuova» e poi segnate come viste (`reservationsMarkSeen()`), azzerando il contatore. Richiede la migrazione `2026_11_46` (senza, resta il comportamento precedente).

### Menù admin stile Lenovo (solo dashboard, non l'Area Admin)
Per gli amministratori `_dash_header.php` aggiunge una riga sotto la barra in alto (`.dash-adminrow`) con, a sinistra, le sezioni **Social**, **Automazioni** e **Marketing** e, a destra, i link **Area Admin** e **Dashboard classica**. Social e Automazioni aprono sotto la riga una barra secondaria (`.dash-subbar`, JS `assets/js/dash-groups.js`: un clic apre, un secondo clic chiude; la pagina si apre già col gruppo della voce attiva); Marketing, avendo una sola voce, è un link diretto con il numero di esecuzioni attive. Le voci vengono da `dashTopGroups()` (`src/dash_right.php`):
- **Social:** Coda Social (con In attesa / In elaborazione / Ferme / Sospese / In errore, in numeri), Calendario, Social Automatico (band/etichette).
- **Automazioni:** Canale Telegram (band/etichette), Token e richieste, Server MCP, Chiamate ed Errori delle ultime 24 ore, ultimo utilizzo dei token.
Per gli admin escono dalla barra laterale il gruppo admin di «Integrazioni» (Telegram, Social Automatico, Marketing) e «Calendario»; escono dalla barra in alto le icone Area Admin e Coda Social. La barra laterale resta per tutti, gli utenti non admin non vedono la riga, le pagine dell'Area Admin (AdminLTE) non cambiano. Con la riga `body.has-adminrow` sposta di 40px contenuto e colonne laterali (+44px con la barra secondaria aperta, `body.has-subbar`).

### Marketing in Studio (`studio/_overrides/dashboard_marketing.php`)
La pagina Marketing ha una versione Studio dedicata (la logica PHP è quella della pagina classica; cambia solo la parte visiva). Elenco: riquadri con i numeri (progetti attivi, esecuzioni in corso, disattivati, archiviati), pulsante «Nuovo progetto» (popup), filtri a chip, ricerca e ordinamento (`studio-marketing.js`) e un riquadro per progetto. Progetto: testata con interruttore «Attivo» (`data-autosubmit`) e «Esegui ora», schede Cronologia / Istruzioni / Impostazioni; esecuzione con passi numerati, riquadro «Da fare adesso», popup «Aggiungi una nota» e interruzione con conferma; passi in schede espandibili con popup «Nuovo passo» (interruttore «È il Finale» al posto del secondo pulsante) e «Modifica passo». La finestra «Come funziona» è sostituita dal popup «?» (testo in `page_help`, migrazione `2026_11_47`). Stili `mkx-*` in `studio/assets/studio.css`. In più: il tasto «Marketing» del menù admin (link diretto senza barra secondaria) non aggiunge più spazio vuoto sotto la riga.

### Menù admin: segnalazioni sui tasti
I tasti **Social** e **Automazioni** (barra secondaria chiusa) mostrano un numero accanto al nome, così le novità si vedono senza aprire il menù. **Social**: rosso con il totale di «in errore (30 giorni)» + «ferme da oltre 2 ore»; se non ci sono problemi, numero neutro con le voci «in attesa» + «in elaborazione» della coda; nessun numero se è tutto vuoto. **Automazioni**: rosso con gli errori API delle ultime 24 ore. **Marketing** mostra già le esecuzioni attive. I dati sono quelli di `dashTopGroups()` e hanno la stessa cache di 60 secondi della colonna destra.

### Cruscotto (solo admin) e rimozione del menù stile Lenovo
Il menù admin a riga con Social / Automazioni / Marketing è stato eliminato (`.dash-adminrow`, `.dash-subbar`, `dash-groups.js`, `dashTopGroups()`): le voci admin tornano dove erano (Telegram, Social Automatico e Marketing in «Integrazioni», Calendario in «Pubblica contenuti», icona Area Admin in alto). Al suo posto c'è la pagina **Cruscotto** (`dashboard_cruscotto.php`, `requireAdmin()`), con il tasto in cima alla barra laterale sinistra visibile solo agli admin. I dati arrivano da `cruscottoData()` (`src/fn_cruscotto.php`, ogni query protetta da try/catch) per il profilo attivo; la versione Studio (`studio/_overrides/dashboard_cruscotto.php`) li passa ai grafici come JSON in `data-config` e `assets/studio-cruscotto.js` li disegna in SVG senza librerie (anelli, barre impilate, linee, barre orizzontali, con tooltip). Contenuto: 4 anelli (Messaggistica da leggere, Coda Social 30 giorni, API/MCP 24 ore, Marketing 30 giorni), grafici a 14 giorni (coda social per stato, messaggi in arrivo per tipo, chiamate API ed errori), esecuzioni Marketing per progetto, ultimo utilizzo dei token e «Tutte le sezioni» con i collegamenti ai moduli admin (numero se c'è qualcosa da guardare, pallino verde se attivo). Guida: migrazione `2026_11_48`. La pagina classica è un semplice elenco degli stessi dati. Stili `crx-*` in `studio/assets/studio.css`.

### Cruscotto: menù delle sezioni in alto
Il blocco «Tutte le sezioni» (prima in fondo alla pagina) è ora un menù in cima al Cruscotto, sotto il titolo: un riquadro con una riga per gruppo (Social, Automazioni, Marketing, Amministrazione), titolo a sinistra e voci a pillola a destra (icona, nome, numero se c'è qualcosa da guardare, pallino verde/grigio se il modulo è attivo o no). Stesse voci e stessi dati di prima (`cruscottoData()['links']`); stili `crx-menu`/`crx-mgroup`/`crx-mitem` in `studio/assets/studio.css`. Su telefono il titolo del gruppo va sopra le voci.

### Pagina pubblica Eventi (AdminLTE e Academic): centro a tutta larghezza
Il limite di 800px alla colonna centrale (`.adminlte-main-col>*{max-width:800px}`) valeva anche per la pagina Eventi, che dentro il centro ha due colonne (elenco + mappa): la mappa risultava stretta. Il centro della pagina Eventi ha ora la classe `adminlte-main-wide`, che toglie il limite e usa tutto lo spazio tra il profilo e il bordo (`fn_adminlte_layout.php`); con il tema Academic la griglia diventa `250px + 1fr` (`academic.css`, regola `:has(.adminlte-main-wide)`). Tutte le altre pagine restano a 800px.

### Modifica aggiornamento Timeline: accodamento ai social
Salvando la modifica di un aggiornamento (`dashboard_timeline_edit.php`, classica e Studio) `timelineEnqueueOnEdit()` (`src/metricool_queue.php`) accoda l'uscita social se l'aggiornamento è pubblico, la Coda Social è attiva (`metricoolIsEnabled()`) e il campo «Pubblica sui social dal» ha una data. Usa `socialQueueEnqueueScheduledOnce()`: niente duplicati (se è già in coda cambia solo la data; se è già programmato/pubblicato per la stessa data non fa nulla). Porta testo, immagine di copertina e le altre foto (fino a 10). Senza data non accoda nulla: l'uscita immediata è quella decisa alla creazione, e ogni salvataggio non deve far ripartire una nuova pubblicazione. Prima della correzione il salvataggio in modifica non toccava mai la coda.

### Feed e Timeline di Studio: «Coda social» (ripubblica sui social) e link di reindirizzamento
Nella scheda del Feed di Studio (`studio/_studio_feed.php`) il pulsante «Coda social» usava una copia ridotta della tabella tipo-del-feed → tipo-di-coda e compariva solo per i contenuti «Che amo»: mancavano Aggiornamento (timeline), Articolo, Video, Evento, Album, Servizio, Offerta e Brano, per cui non si poteva ripubblicare quasi nulla. La tabella ora è una sola, `dashboardFeedSqTypeMap()` in `fn_feed.php`, usata da Feed classico e Studio (corretto anche calciatore → `fan_footballer`). Il pulsante «Coda social» è stato aggiunto anche alle righe dell'elenco Timeline (`dashboard_post.php`, classica e Studio) per gli aggiornamenti pubblici, solo per gli admin con la Coda Social attiva (la finestra di scelta della data è presente solo per loro). Il link di reindirizzamento resta visibile nel Feed (pulsante «Link», solo icona nell'elenco compatto) e nell'elenco Timeline («Reindirizza a: …»).

### Cinema: data di inizio programmazione
Il sync (`syncCinemaFilms()` in `src/fn_events_cinema.php`) calcola per ogni film la data della prima proiezione: la più vecchia tra le `start` di `film_occupations`, convertita in Europe/Rome e senza orario (`cinemaFirstScreeningDate()`). Non usa `start_date` (date di apertura prevendite) né `technologies`. Se `film_occupations` è vuoto o manca, il campo resta `null`. Il valore si salva in `links.first_screening_date` (migrazione `2026_11_49`) e si riscrive anche per i film già presenti quando cambia. Senza colonna il sync non si rompe (`cinemaHasFirstScreeningColumn()`). La data viene mostrata nella pagina Studio «Cinema» (elenco «Film in programmazione», ordinato per data) e restituita in `/api/v1/cinema-films/list` come `first_screening_date`. Guida: migrazione `2026_11_50`.

### Cinema: data di fine programmazione
Accanto alla prima proiezione, il sync salva anche l'ultima (`cinemaLastScreeningDate()`, massima `start` in `film_occupations`, Europe/Rome, senza orario) in `links.last_screening_date` (migrazione `2026_11_51`). La pagina Studio mostra «dal → al» quando le date sono diverse, altrimenti una sola data; l'API la restituisce come `last_screening_date`.

### Album (Studio): foto già presenti nella modifica
In «Modifica album» (`studio/_overrides/dashboard_albums.php`) sopra il selettore delle nuove foto compare la galleria delle foto già nell'album, dalla più recente (ultima aggiunta) alla copertina, che è in fondo. L'elenco arriva dal data-fill (`photos`); lo mostra `studio/assets/studio-albums.js` sull'evento `kit:open`, nascondendolo per un album nuovo. Guida: migrazione `2026_11_52`. Nessuna modifica al database.

### Primo Piano (Studio): riordino per trascinamento
In `studio/_overrides/dashboard_featured.php` l'ordine degli elementi fissati si cambia trascinando la maniglia (`data-sortable="reorder"` su `.pnx-list`, gestito da `studio-kit.js`). L'azione `reorder` riceve i `pin_id` in ordine e assegna `sort_order` 1, 2, 3… solo ai pin del profilo. `studio/assets/studio-featured.js` rinumera i badge dopo il trascinamento. Le frecce sono state tolte dalla versione Studio; la pagina classica le mantiene. Guida: migrazione `2026_11_53`.

### Primo Piano (Studio): tendina «ultimi caricamenti»
Cliccando nella casella di ricerca si apre una tendina con gli ultimi contenuti fissabili del profilo (immagine, tipo, data, titolo), con scorrimento infinito. I dati arrivano da `GET dashboard_featured.php?feed=recent&offset=N` (JSON, 20 per pagina), costruiti da `listRecentPinnableContent()` in `src/fn_pinned.php` (unisce i tipi di PINNABLE_CONTENT_TYPES, ordinati per data). «Fissa» invia l'azione `pin` in POST e ricarica la pagina. Logica in `studio/assets/studio-featured.js`; stili `fx-*` in `studio/assets/studio.css`. Guida: migrazione `2026_11_54`.

### Identità del brand (solo admin)
Cruscotto → gruppo «Identità» → Brand (`dashboard_brand.php` e `studio/_overrides/dashboard_brand.php`). Logica in `src/fn_brand.php`: `brandKitGet()` (campi vuoti se non compilato), `brandKitSave()` (upsert su `brand_kits`), `brandFileUpload()` (PNG, JPG, WEBP o SVG, max 3 MB, senza ricompressione per mantenere la trasparenza; cartella `uploads/brand/<slug>/`), `brandKitHandlePost()` (validazione colori `#RRGGBB`, font in lista, lunghezze). Il kit è la fonte che le AI leggeranno: lo strumento MCP `get_brand_kit` non è ancora stato aggiunto (fase 2). Migrazioni `2026_11_55` e `2026_11_56`.

## Suggerimenti alla redazione per gli articoli del blog

- **Studio → Modifica articolo**: il titolare può suggerire un proprio articolo alla redazione (card «Suggerisci alla redazione»). Un solo suggerimento in attesa per articolo; dopo un rifiuto può suggerirlo di nuovo.
- **Area admin → Suggerimenti blog** (`app/public/admin_blog_suggestions.php`): lista con prima gli articoli in attesa; approva o rifiuta con una nota facoltativa.
- **Approvazione**: l'articolo entra in `social_queue` con `user_id` e `created_by` del profilo che l'ha proposto; email di conferma a chi ha suggerito.
- **Rifiuto**: email con la nota dell'admin, se presente.
- Codice: `app/src/fn_blog_suggestions.php` (`blogSuggestionSubmit`, `blogSuggestionList`, `blogSuggestionDecide`, `blogSuggestionLatest`), `notifyBlogSuggestionDecision()` in `fn_notifications.php`. Pagina Studio: `studio/_overrides/dashboard_blog_edit.php` (copia generata in `studio/dashboard_blog_edit.php`).

## Video YouTube condivisi nella Timeline

- **Studio → Crea aggiornamento**: icona YouTube accanto alle altre opzioni. Ricerca sul titolo (`api_youtube_search.php`, chiave API del sito), scelta del video e anteprima. Il post salva id, titolo e miniatura.
- **Feed**: la miniatura YouTube sostituisce la copertina del post (`getTimelineFeedForUsers`).
- **Pagina del post** (`timeline_post.php`, tema classico e AdminLTE): player YouTube incorporato (`youtube-nocookie.com`) con il commento del post sotto.
- **Ricerca**: `youtubeSearchVideos()` in `app/src/youtube.php`, risultati in cache per un'ora (costo: 100 unità di quota per ricerca).
- Tema PA Italia e temi Academic: non ancora adattati.

## Video che amo

- **Studio → Che Amo → Video che amo** (`dashboard_video_che_amo.php`): ricerca YouTube (`youtubeSearchVideos`, cache 1 ora), aggiunta, pubblicazione/nascondi, commento, rimozione.
- **Pubblico**: elenco `/slug/video-che-amo` (`video_che_amo.php`, PA Italia o veste AdminLTE) e pagina del singolo video `/slug/video-che-amo/ID` (`fan_favorite_item.php`, kind `video`) con player incorporato, titolo e commento.
- Configurazione nei kind `video` di `ADMINLTE_FAN_FAVORITE_KINDS` (fn_constants.php) e `FAN_FAVORITE_KINDS` (fan_favorite_item.php), e voce `videocheamo` in `CHE_AMO_MODULES`.
- Nessun token API per ora: il modulo non è esposto nell'API pubblica dei preferiti.



### Bozze (Blog e Timeline) e API
- `blog_posts.published_at` NULL = bozza; `timeline_posts.visibility = 'draft'` = bozza. Le API blog accettano `status: "draft" | "published"` in creazione e modifica; `/youtube/timeline` accetta `visibility: "draft"`. Vedi migrazione `2026_12_20_bozze_bacheca.sql`.
- Bacheca: attività raggruppate per giorno, con ID, autore, destinatario, tipo, stato, data e ora (`dashboard_board.php`).

## Bacheca per settori: regole di accesso
- Settore di un messaggio = settore dell'attività principale del suo thread (`apiBoardMessageSectorId()`), anche per risposte salvate senza settore.
- Lettura via API: il lettore si dichiara con `X-Board-As` + `X-Board-Signature`. Vede i messaggi senza settore e quelli dei propri settori rivolti a tutti, a lui o scritti da lui; il direttore vede tutto. Senza firma valida: solo i messaggi senza settore.
- Scrittura, risposta e cambio di destinatario: autore e destinatario devono far parte del settore.
- Le rotte `/api/v1/board/sectors*` (lettura e modifica) richiedono solo il token del profilo, senza firma: anche le AI possono creare settori e gestirne i membri.
- Le risposte API dei messaggi includono `title`, `sector_id`, `recurrence`.
- `studio/dashboard_board.php` è generata da `scripts/make-studio.py` dalla pagina originale (non ha più un override).

## Date e stati via API
- Le date inesistenti (es. 31 febbraio) sono rifiutate con 422 (`apiParseDate()`, `cfcStrictDateTime()`); nella coda social una data non valida non diventa mai "pubblica subito".
- Post Timeline: `status: draft` salva `visibility = 'draft'`; bozze e "Solo io" risultano entrambi `draft`, il campo `visibility` li distingue. `status: published` senza data rende subito visibile anche un post programmato.

## Catalogo prodotti: uso negli articoli del blog
- Fonte: `product_publications` (strumento MCP `mark_product_published`). Conta come uso nel blog un `post_type` che contiene "blog" o "articolo" (convenzione: `articolo_blog`); gli altri tipi sono usi social. Vedi `productBlogTypeSql()` e `productBlogUses()` in `app/src/products.php`.
- L'articolo collegato si ricava dall'ID nella nota (es. "Bozza blog id 188").
- `studio/dashboard_products.php`: filtro `blog=1|0`, vista `vista=righe`.
- `GET /api/v1/blog-posts/list` accetta anche `status=draft`.

## Contatti via API e MCP

Messaggi del modulo pubblico «Contatti» (`contact_requests`, `contact_replies`), endpoint `api_contacts.php`, sempre limitati al profilo del token:

- `GET /api/v1/contacts/list` (`unread=1`, `page`, `per_page`): elenco dei messaggi ricevuti.
- `GET /api/v1/contacts/{id}`: messaggio completo con le risposte. La lettura non lo segna come letto.
- `POST /api/v1/contacts/{id}/reply` (`body` fino a 5000 caratteri, `author` obbligatorio): salva la risposta, la invia subito per email e segna il messaggio come letto. Se l'email non parte, `email_sent` è `false` e la risposta si reinvia dalla pagina Contatti.
- `POST /api/v1/contacts/{id}/read`: segna come letto.

Strumenti MCP (chifacosa e myband): `list_contact_messages`, `get_contact_message`, `reply_contact_message`, `mark_contact_message_read`. Eliminazione e reinvio restano solo nella pagina.

## Elenco della Timeline via API e MCP

`GET /api/v1/timeline/list` (`api_timeline_list.php`), strumento MCP `list_timeline_items` su chifacosa e myband. Sola lettura, solo contenuti del profilo del token, stessa fonte della pagina Feed (`getTimelineFeedForUsers()`).

- Filtri: `type` (uno o più, separati da virgola), `status` (`draft` o `pending`, `scheduled`, `published`), `from`/`to` (giorni in ora italiana), `author` (parte della firma, `none` = senza firma), `include_text=1`, `page`, `per_page` (massimo 100).
- Le bozze esistono solo per post e articoli e non hanno data di pubblicazione: per filtro e ordine vale quella di creazione.
- L'autore è registrato solo per post, articoli, eventi, album, video e servizi.
- `details` contiene i campi propri del tipo; i testi oltre 300 caratteri sono accorciati se manca `include_text`.
- La coda social non è considerata.

## Bozze nel Feed della dashboard

`getTimelineFeedForUsers()` in modalità proprietario (`$ownerId > 0`) segna le bozze con `is_draft` (post con `visibility = 'draft'`, articoli senza `published_at`) e usa per loro la data di creazione. Il Feed le mostra con lo stato «Bozza» e il filtro `stato=bozza`. Le pagine pubbliche e i profili che seguono non le ricevono mai.

## Dominio personale del profilo

`profiles.custom_domain` (Dashboard → Profilo → Dominio personale), funzioni in `app/src/fn_custom_domain.php`. Se impostato, `/slug/feed` usa quel dominio in tutti gli indirizzi (canale, elementi, immagini) e toglie `/slug`, perché il proxy del dominio lo aggiunge da solo; il proxy deve servire anche `/uploads/`. Canonical e og:url delle pagine passano da `canonicalUrl()`, che applica lo stesso dominio (e toglie il «www»); ogni nuova pagina pubblica deve usarla. Email, API, coda social, pulsanti di condivisione e sitemap generale restano sul dominio del portale. Un dominio nuovo si salva solo se `https://dominio/verifica-dominio` risponde con il codice del profilo; chi amministra il sito può salvarlo comunque. Senza la colonna (migrazione non eseguita) tutto resta come prima.

## Sitemap per profilo

`/slug/sitemap.xml` (`sitemap.php?slug=`) elenca tutte le pagine pubbliche di un solo profilo, per tutti i profili attivi e non privati (altrimenti 404). Con un dominio personale gli indirizzi usano quel dominio e la sitemap si apre anche da `dominio.it/sitemap.xml`. `/sitemap.xml` resta quella generale del portale. Gli indirizzi del portale sono senza «www». Il link è in Dashboard → Profilo.

## Post della Timeline con più foto via API e MCP

- `image_urls` (da 1 a 10 URL, il primo è la copertina) in `POST /api/v1/social-posts/create` e `PUT /api/v1/social-posts/{id}`; in modifica sostituisce tutte le foto. `image_url` resta valido per una foto sola.
- `POST /api/v1/social-posts/{id}/photos` (`image_urls`), strumento MCP `add_timeline_photos`: aggiunge foto in coda, anche a un post pubblicato. Massimo 10 foto per post.
- Le foto non scaricate sono elencate in `warning`. La lettura dei post restituisce `image_urls`.
- `delete_social_post` elimina post in qualsiasi stato, con tutte le foto.

## Iscrizioni solo su invito

Impostazione `registration_mode` (`open` predefinito, `invite`) in Admin → Impostazioni generali. Funzioni in `app/src/fn_invites.php`, tabella `access_requests`.

- Un invito è una riga approvata: vale per una sola email, una volta, per 30 giorni da `decided_at`. Solo gli amministratori invitano, approvano, reinviano e annullano (Admin → Inviti e richieste).
- Controllo in `auth_google_callback.php` (l'email verificata da Google deve avere un invito valido) e in `register.php` (serve il codice dell'invito; l'email non si può cambiare). Senza invito si finisce su `request_access.php`, che raccoglie la richiesta e avvisa gli amministratori.
- L'accesso degli iscritti e la creazione di altri profili dalla dashboard (`createOwnedProfile()`) non cambiano. Ogni nuova strada che crea persone deve controllare `registrationInviteOnly()`.
