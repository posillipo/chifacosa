SET NAMES utf8mb4;
-- Guida di «Album»: in modifica compaiono le foto già nell'album (le più recenti per prime). Si può rieseguire (ON DUPLICATE KEY UPDATE). Richiede la 2026_11_29.
INSERT INTO page_help (page_key, title, body, more, sort_order) VALUES
('dashboard_albums', 'Album', 'Un album è un gruppo di foto con un titolo e una descrizione, mostrato nella sezione pubblica "Foto" insieme alle foto prese dai tuoi post Timeline. Puoi caricare fino a {album_max_photos} foto per album.', 'Pubblico/Solo io e la programmazione funzionano come nel resto del sito: un album privato non compare nella pagina pubblica né nel Feed, uno programmato compare automaticamente alla data scelta. In «Modifica album» vedi in alto le foto già presenti, dalla più recente: così sai cosa hai già caricato prima di aggiungerne altre.', 1020)
ON DUPLICATE KEY UPDATE title = VALUES(title), body = VALUES(body), more = VALUES(more);
