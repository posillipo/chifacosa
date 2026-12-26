# Schema del database CHI FA COSA

Database: `chifacosa` (MySQL 8.0, charset `utf8mb4`)

## Diagramma delle relazioni

```
users (1) ──── (1) profiles
  │
  ├──< links            (1 utente → N link)
  ├──< audio_tracks      (1 utente → N brani)
  ├──< events            (1 utente → N concerti)
  ├──< blog_posts        (1 utente → N articoli)
  └──< contact_requests  (1 utente → N richieste ricevute)

site_settings   (tabella indipendente, chiave/valore globale)
```

---

## `users`
Account degli utenti registrati (include anche l'account admin).

| Colonna | Tipo | Chiave / Vincoli | Descrizione |
|---|---|---|---|
| id | INT AUTO_INCREMENT | PK | Identificativo utente |
| slug | VARCHAR(60) | UNIQUE, NOT NULL | Nome pagina pubblica (`tuodominio.it/slug`) |
| email | VARCHAR(190) | UNIQUE, NOT NULL | Email di login |
| password_hash | VARCHAR(255) | NOT NULL | Password con hash bcrypt |
| is_active | TINYINT(1) | DEFAULT 1 | Account attivo/disattivato |
| is_admin | TINYINT(1) | DEFAULT 0 | Ruolo amministratore |
| created_at | DATETIME | DEFAULT NOW() | Data iscrizione |

## `profiles`
Dati del profilo pubblico, uno per utente.

| Colonna | Tipo | Chiave / Vincoli | Descrizione |
|---|---|---|---|
| user_id | INT | PK, FK → users.id (CASCADE) | Collegamento 1:1 con users |
| display_name | VARCHAR(120) | NOT NULL | Nome d'arte / band |
| bio | TEXT | — | Biografia |
| avatar_path | VARCHAR(255) | — | Percorso foto profilo |
| theme_color | VARCHAR(7) | DEFAULT `#6C5CE7` | Colore accento pagina pubblica |
| is_private | TINYINT(1) | NOT NULL DEFAULT 0 | Profilo privato: nascosto da ricerche, liste e sitemap; pagina pubblica chiusa ai non autorizzati (migrazione `2026_11_33_profile_is_private.sql`) |
| custom_domain | VARCHAR(190) | DEFAULT NULL | Dominio proprio del profilo, senza https:// e www (migrazione `2026_12_30_profile_custom_domain.sql`) |
| updated_at | DATETIME | AUTO UPDATE | Ultimo aggiornamento profilo |

## `links`
Link personalizzati mostrati nella pagina pubblica (Spotify, social, ecc.).

| Colonna | Tipo | Chiave / Vincoli | Descrizione |
|---|---|---|---|
| id | INT AUTO_INCREMENT | PK | — |
| user_id | INT | FK → users.id (CASCADE) | Proprietario del link |
| label | VARCHAR(120) | NOT NULL | Etichetta visualizzata |
| url | VARCHAR(500) | NOT NULL | URL di destinazione |
| icon | VARCHAR(40) | DEFAULT `link` | Icona (riservato, non ancora usato in UI) |
| sort_order | INT | DEFAULT 0 | Ordine di visualizzazione |
| click_count | INT | DEFAULT 0 | Contatore click (via `link.php`) |
| is_active | TINYINT(1) | DEFAULT 1 | Visibile/nascosto |

## `audio_tracks`
Brani audio caricati dall'utente.

| Colonna | Tipo | Chiave / Vincoli | Descrizione |
|---|---|---|---|
| id | INT AUTO_INCREMENT | PK | — |
| user_id | INT | FK → users.id (CASCADE) | Proprietario del brano |
| title | VARCHAR(150) | NOT NULL | Titolo brano |
| file_path | VARCHAR(255) | NOT NULL | Percorso file audio |
| sort_order | INT | DEFAULT 0 | Ordine di visualizzazione |
| created_at | DATETIME | DEFAULT NOW() | Data caricamento |

## `events`
Concerti/date in calendario.

| Colonna | Tipo | Chiave / Vincoli | Descrizione |
|---|---|---|---|
| id | INT AUTO_INCREMENT | PK | — |
| user_id | INT | FK → users.id (CASCADE) | Proprietario evento |
| title | VARCHAR(150) | NOT NULL | Nome evento |
| venue | VARCHAR(150) | — | Locale |
| city | VARCHAR(100) | — | Città |
| event_date | DATETIME | NOT NULL | Data e ora concerto |
| ticket_url | VARCHAR(500) | — | Link biglietti (opzionale) |

## `blog_posts`
Articoli del blog, con permalink SEO.

| Colonna | Tipo | Chiave / Vincoli | Descrizione |
|---|---|---|---|
| id | INT AUTO_INCREMENT | PK | — |
| user_id | INT | FK → users.id (CASCADE) | Autore |
| title | VARCHAR(200) | NOT NULL | Titolo articolo |
| slug | VARCHAR(180) | UNIQUE per (user_id, slug) | Slug per permalink `/blog/anno.mese.giorno.slug` |
| excerpt | VARCHAR(300) | — | Estratto per anteprime/social |
| content | TEXT | NOT NULL | Testo completo |
| published_at | DATETIME | DEFAULT NOW() | Data pubblicazione |

## `contact_requests`
Messaggi ricevuti dal form contatti/booking.

| Colonna | Tipo | Chiave / Vincoli | Descrizione |
|---|---|---|---|
| id | INT AUTO_INCREMENT | PK | — |
| user_id | INT | FK → users.id (CASCADE) | Destinatario |
| sender_name | VARCHAR(120) | NOT NULL | Nome mittente |
| sender_email | VARCHAR(190) | NOT NULL | Email mittente |
| message | TEXT | NOT NULL | Testo messaggio |
| is_read | TINYINT(1) | DEFAULT 0 | Letto/non letto |
| created_at | DATETIME | DEFAULT NOW() | Data ricezione |

## `site_settings`
Impostazioni globali chiave/valore (non legate a un utente specifico).

| Colonna | Tipo | Chiave / Vincoli | Descrizione |
|---|---|---|---|
| setting_key | VARCHAR(60) | PK | Nome impostazione (es. `privacy_script`) |
| setting_value | TEXT | — | Valore (es. script Iubenda) |

---

## Note

- Tutte le tabelle collegate a `users` hanno `ON DELETE CASCADE`: eliminando un utente vengono
  eliminati automaticamente profilo, link, brani, eventi, articoli e richieste di contatto
  collegate.
- `profiles.user_id` è sia chiave primaria che chiave esterna: garantisce la relazione 1:1 con
  `users` (un profilo per utente, non di più).
- `blog_posts` ha una chiave univoca composta su `(user_id, slug)`: due utenti diversi possono
  avere articoli con lo stesso slug, ma non lo stesso utente due volte.

- `page_help` (guide delle pagine, popup "?"): `page_key` (chiave primaria, nome del file della pagina senza `.php`),
  `title`, `body` (testo breve), `more` (approfondimento, opzionale), `doc_url` (link esterno "Approfondisci", opzionale),
  `sort_order`, `updated_at`. Nessuna chiave esterna. Migrazione `2026_11_29_page_help.sql`.

### social_queue.image_urls (migrazione 2026_11_35)
`TEXT NULL` — JSON con fino a 10 URL di immagini (carosello/galleria) passati esplicitamente a `enqueue_social_queue`; la prima è anche in `image_url`. Per i post Timeline l'elenco è letto dal post (foto principale + `timeline_post_photos`) quando la coda viene consegnata; le API (`pending`, `list`, `enqueue`) espongono sempre `image_urls` come lista (anche con una sola immagine o vuota).

### profiles.geo_lat / geo_lng / geo_query / indice provincia (migrazione 2026_11_37)
`geo_lat`, `geo_lng` DECIMAL(9,6) NULL: centro del comune del profilo, ricavato da `citta` + `provincia` (sigla). `geo_query` VARCHAR(255) NULL: testo cercato l'ultima volta («Portici, Napoli, NA»), per non ripetere la ricerca finché città/provincia non cambiano. `profiles.provincia` contiene ora la sigla maiuscola (NA, MI, RM…). Indice `idx_profiles_provincia`.

### direct_messages.deleted_by_sender / deleted_by_recipient (migrazione 2026_11_40)
`TINYINT(1) NOT NULL DEFAULT 0` — il messaggio è stato cancellato (nascosto) da chi l'ha scritto / da chi l'ha ricevuto. Le letture usano `dmHideDeletedSql()` (`fn_social.php`); il messaggio resta nel database e l'altra persona lo vede ancora.

### table_reservations.seen_at (migrazione 2026_11_46)
`seen_at DATETIME NULL`: quando il gestore ha aperto la pagina Prenotazioni dopo l'arrivo della richiesta (NULL = nuova, mai vista). Usato per il contatore «da leggere» (`reservationsUnreadCount()` in `src/dash_right.php`: `seen_at IS NULL OR status = 'pending'`).

### links.first_screening_date (migrazione 2026_11_49)
`first_screening_date DATE NULL`: data della prima proiezione di un film Cinema (`link_type='film'`), dal feed `film_occupations` (fuso Europe/Rome, senza orario). NULL se il feed non indica proiezioni. Esposta da `/api/v1/cinema-films/list` come `first_screening_date` (Y-m-d).

### links.last_screening_date (migrazione 2026_11_51)
`last_screening_date DATE NULL`: data dell'ultima proiezione di un film Cinema (dal feed, senza orario). Esposta da `/api/v1/cinema-films/list` come `last_screening_date`.

### brand_kits (migrazione 2026_11_55)
Un record per profilo (`user_id` unico): percorsi di logo, logo chiaro/scuro e icona (`uploads/brand/<slug>/`), `colors` (JSON testuale: primary, accent, background, text), font di titolo e testo, voce (aggettivi, cosa dire, cosa evitare, esempi), regole per piattaforma e temi editoriali. Letta da `brandKitGet()` in `src/fn_brand.php`.

### brand_kit_log (migrazione 2026_11_57)
Registro delle modifiche al kit fatte dalle AI tramite `/api/v1/brand` (`POST`) o MCP `update_brand_kit`: `user_id`, `actor` (etichetta del token), `fields` (campi cambiati, es. `colors, voice.words`), `created_at`. Mostrata in «Ultime modifiche» nella pagina Brand. Le ultime 10 righe.

### blog_suggestions (migrazione 2026_12_14)
Suggerimenti alla redazione per un proprio articolo, dalla pagina Modifica articolo dello Studio. `post_id` e `user_id` (chi suggerisce) con cancellazione a cascata; `status` (`pending`, `approved`, `rejected`); `admin_note` (nota facoltativa dell'admin, inviata via email in caso di rifiuto); `reviewed_at`/`reviewed_by` per la decisione. Un solo suggerimento in attesa per articolo. Approvando, l'articolo entra in `social_queue` con il profilo come autore.

### timeline_posts: video YouTube (migrazione 2026_12_15)
Colonne `youtube_video_id` (id del video, nessun file caricato), `youtube_title` e `youtube_thumb` (miniatura `i.ytimg.com`). Se valorizzate, il post mostra la miniatura nel feed e il player nella pagina del post.

### fan_favorite_videos (migrazione 2026_12_15)
Video YouTube scelti in "Video che amo": `youtube_video_id` (chiave unica per profilo), `video_title`, `video_channel`, `video_thumb`, `note`, `is_public`, `in_feed`, `publish_at`, `sort_order`.
