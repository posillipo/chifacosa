SET NAMES utf8mb4;
-- Registro delle modifiche al kit del brand (chi ha scritto, quali campi). Da eseguire UNA volta.
CREATE TABLE IF NOT EXISTS brand_kit_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    actor VARCHAR(120) NOT NULL,
    fields VARCHAR(500) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_brand_log_user (user_id, id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
