SET NAMES utf8mb4;
-- Guida di «Primo Piano»: la casella di ricerca mostra gli ultimi caricamenti con immagine e scorrimento. Si può rieseguire (ON DUPLICATE KEY UPDATE). Richiede la 2026_11_30.
INSERT INTO page_help (page_key, title, body, more, sort_order) VALUES
('dashboard_featured', 'Primo Piano', 'Scegli quali contenuti mettere in evidenza in cima alla tua pagina pubblica, in un carosello. Clicca nella casella di ricerca per vedere gli ultimi caricamenti e fissa quello che ti serve.', 'Serve almeno un secondo elemento perché il carosello compaia. Cliccando nella casella si apre l''elenco degli ultimi contenuti, con immagine e data: scorri in basso per vederne altri. Scrivi una parola e premi «Cerca» per filtrare per titolo. Per cambiare l''ordine trascina l''elemento dalla maniglia a sinistra: il nuovo ordine si salva da solo. Togliendo il segno un contenuto torna normale.', 1040)
ON DUPLICATE KEY UPDATE title = VALUES(title), body = VALUES(body), more = VALUES(more);
