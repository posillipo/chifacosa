-- Suggerimenti alla redazione per gli articoli del blog (pulsante nello Studio, revisione in area admin).
CREATE TABLE IF NOT EXISTS blog_suggestions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    post_id INT NOT NULL,
    user_id INT NOT NULL,
    status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    admin_note VARCHAR(500) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME NULL,
    reviewed_by INT NULL,
    KEY idx_bs_status (status, created_at),
    KEY idx_bs_post (post_id, id),
    FOREIGN KEY (post_id) REFERENCES blog_posts(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Testo di aiuto della pagina Modifica articolo: aggiunto il suggerimento alla redazione.
INSERT INTO page_help (page_key, title, body, more, sort_order) VALUES
('dashboard_blog_edit', 'Modifica articolo', 'Modifica testo, immagine, categorie, tag e data di pubblicazione dell''articolo. Le modifiche valgono subito per i lettori. Se l''articolo ti sembra adatto, puoi suggerirlo alla redazione: un admin lo approva o lo rifiuta. Se approvato, entra in coda social con il tuo profilo come autore.', 'Puoi scegliere Pubblico o Solo io, programmare la pubblicazione e, in fondo alla pagina, eliminare l''articolo (operazione definitiva).', 1080)
ON DUPLICATE KEY UPDATE title = VALUES(title), body = VALUES(body), more = VALUES(more);
