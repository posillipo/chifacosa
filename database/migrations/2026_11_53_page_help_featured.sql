SET NAMES utf8mb4;
-- Guida di «Primo Piano»: l'ordine si cambia trascinando gli elementi (non più con le frecce). Si può rieseguire (ON DUPLICATE KEY UPDATE). Richiede la 2026_11_30.
INSERT INTO page_help (page_key, title, body, more, sort_order) VALUES
('dashboard_featured', 'Primo Piano', 'Scegli quali contenuti mettere in evidenza in cima alla tua pagina pubblica, in un carosello. Cerca un contenuto e fissalo.', 'Serve almeno un secondo elemento perché il carosello compaia. Per cambiare l''ordine trascina l''elemento dalla maniglia a sinistra (il numero indica la posizione); il nuovo ordine si salva da solo. Togliendo il segno un contenuto torna normale.', 1040)
ON DUPLICATE KEY UPDATE title = VALUES(title), body = VALUES(body), more = VALUES(more);
