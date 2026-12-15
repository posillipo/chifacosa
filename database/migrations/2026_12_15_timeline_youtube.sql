-- Video YouTube condiviso nella Timeline: id del video, titolo e miniatura (nessun file caricato).
ALTER TABLE timeline_posts
    ADD COLUMN youtube_video_id VARCHAR(20) NULL AFTER redirect_link,
    ADD COLUMN youtube_title VARCHAR(200) NULL AFTER youtube_video_id,
    ADD COLUMN youtube_thumb VARCHAR(300) NULL AFTER youtube_title;

-- Testo di aiuto del composer Timeline: aggiunta la condivisione di video YouTube.
UPDATE page_help SET body = CONCAT(body, ' Con l''icona YouTube puoi cercare un video su YouTube e condividerlo nel post: il post mostra la miniatura e apre una pagina con il video e il tuo commento.') WHERE page_key = 'dashboard_timeline' AND body NOT LIKE '%icona YouTube%';
