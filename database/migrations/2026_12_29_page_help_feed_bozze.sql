-- Testo di aiuto della pagina Feed: bozze visibili e filtrabili. Nessuna modifica alle tabelle.
INSERT INTO page_help (page_key, title, body, more, sort_order) VALUES
('dashboard_timeline', 'Feed', 'Il Feed raccoglie in un unico elenco tutto ciò che compare sul tuo profilo e sui profili che segui: articoli, aggiornamenti, brani, foto, video ed eventi. Con l''icona YouTube puoi cercare un video su YouTube e condividerlo nel post: il post mostra la miniatura e apre una pagina con il video e il tuo commento.', 'Usa **Filtri** per scegliere cosa vedere (stato, visibilità, Feed, autore) e il selettore **Lista / Card** per cambiare la vista. Ogni elemento si apre con un clic.

I tuoi contenuti in bozza, programmati o «Solo io» compaiono qui con il loro stato, ma li vedi solo tu. Le bozze sono ordinate per data di creazione: per vedere solo quelle scegli **Filtri → Stato → Bozza**.', 1010)
ON DUPLICATE KEY UPDATE title = VALUES(title), body = VALUES(body), more = VALUES(more);
