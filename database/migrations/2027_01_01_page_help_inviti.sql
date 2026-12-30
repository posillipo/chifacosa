-- Testo di aiuto della pagina Invita: iscrizioni aperte o solo su invito. Nessuna modifica alle tabelle.
INSERT INTO page_help (page_key, title, body, more, sort_order) VALUES
('dashboard_invite', 'Invita', 'Condividi il tuo link personale con chi vuoi portare su {site_name}. Con le iscrizioni aperte chi lo apre può registrarsi subito; se {site_name} è solo su invito, da quel link può chiedere un invito e la richiesta viene approvata da chi amministra il sito.', 'Appena la persona si iscrive, inizierete a seguirvi a vicenda automaticamente.', 240)
ON DUPLICATE KEY UPDATE title = VALUES(title), body = VALUES(body), more = VALUES(more);
