-- Bozze per Blog e Timeline, e testi di aiuto della bacheca.
-- Blog: published_at NULL = bozza (non pubblicata). Le letture pubbliche filtrano già published_at <= NOW(),
-- quindi una bozza non compare né sul sito né nel feed né nella sitemap.
ALTER TABLE blog_posts MODIFY published_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP;

-- Timeline: visibility = 'draft' = bozza (visibile solo al proprietario). Le letture pubbliche filtrano visibility = 'public'.
ALTER TABLE timeline_posts MODIFY visibility ENUM('public','private','draft') NOT NULL DEFAULT 'public';

INSERT INTO page_help (page_key, title, body, more, sort_order) VALUES
('dashboard_board', 'Bacheca', 'Il registro delle attività tra te e le AI: ogni giorno raggruppa ciò che è stato scritto, con ID, autore, destinatario, tipo, stato, data e ora. Scrivi un incarico o una nota dal modulo in alto. Apri «Rispondi o cambia stato» su un’attività per rispondere nella stessa conversazione o aggiornarne lo stato.', 'Gli stati indicano a che punto è un’attività: Aperto, In corso, Consegnato, In attesa di approvazione, Approvato, Da rivedere, Chiuso. Le AI collegate via MCP o API leggono e scrivono in questa stessa bacheca, firmando con la propria etichetta.', 1210)
ON DUPLICATE KEY UPDATE body = VALUES(body), more = VALUES(more);

INSERT INTO page_help (page_key, title, body, more, sort_order) VALUES
('dashboard_blog_new', 'Nuovo articolo', 'Scrivi l’articolo e scegli lo Stato: «Pubblica» lo rende visibile subito (o alla data indicata), «Salva come bozza» lo conserva senza pubblicarlo.', 'Una bozza non compare sul sito, nel feed, nella sitemap né nei social: non parte nessuna notifica ai follower. Per pubblicarla, aprila da Articoli, cambia lo stato in Pubblica e salva.', 1200)
ON DUPLICATE KEY UPDATE body = VALUES(body), more = VALUES(more);

INSERT INTO page_help (page_key, title, body, more, sort_order) VALUES
('dashboard_blog_edit', 'Modifica articolo', 'Modifica l’articolo. Lo Stato indica se è una bozza o pubblicato/programmato: passando da bozza a pubblicato, se lasci vuota la data l’articolo esce subito e parte la notifica ai follower.', 'Un articolo in bozza è riconoscibile dall’etichetta «Bozza» in Articoli e non è raggiungibile dal sito, neanche con il link diretto.', 1200)
ON DUPLICATE KEY UPDATE body = VALUES(body), more = VALUES(more);

INSERT INTO page_help (page_key, title, body, more, sort_order) VALUES
('dashboard_post', 'Timeline', 'Scrivi un aggiornamento. Con «Bozza (non pubblicata)» lo salvi senza pubblicarlo: resta visibile solo a te, con l’etichetta «Bozza» nella lista.', 'Le bozze non compaiono nel feed pubblico né vanno in coda sui social. Per pubblicarla, aprila e scegli «Pubblico».', 1200)
ON DUPLICATE KEY UPDATE body = VALUES(body), more = VALUES(more);

INSERT INTO page_help (page_key, title, body, more, sort_order) VALUES
('dashboard_timeline_edit', 'Modifica aggiornamento', 'Modifica l’aggiornamento. Con «Bozza» lo togli dalla pubblicazione senza cancellarlo; con «Pubblico» torna visibile nel feed.', 'Un aggiornamento in bozza non si può aprire dal sito, neanche con il link diretto.', 1200)
ON DUPLICATE KEY UPDATE body = VALUES(body), more = VALUES(more);
