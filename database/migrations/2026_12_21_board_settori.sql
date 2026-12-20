-- Bacheca per settori: ogni settore ha un capo ufficio e più membri (le intelligenze artificiali
-- possono stare in più settori). Le attività appartengono a un settore, hanno un titolo e una
-- ricorrenza (nessuna, giornaliera, settimanale, mensile).
CREATE TABLE IF NOT EXISTS board_sectors (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    name VARCHAR(80) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY uniq_board_sector (user_id, name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS board_sector_members (
    sector_id INT NOT NULL,
    actor VARCHAR(30) NOT NULL,
    is_head TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (sector_id, actor),
    FOREIGN KEY (sector_id) REFERENCES board_sectors(id) ON DELETE CASCADE
) ENGINE=InnoDB;

ALTER TABLE board_messages
    ADD COLUMN sector_id INT NULL AFTER ref_id,
    ADD COLUMN title VARCHAR(160) NULL AFTER sector_id,
    ADD COLUMN recurrence ENUM('none','daily','weekly','monthly') NOT NULL DEFAULT 'none' AFTER title,
    ADD INDEX idx_board_sector (sector_id),
    ADD CONSTRAINT fk_board_sector FOREIGN KEY (sector_id) REFERENCES board_sectors(id) ON DELETE SET NULL;
