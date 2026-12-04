SET NAMES utf8mb4;
-- Identità del brand (Cruscotto → Brand, solo admin): un kit per profilo. Da eseguire UNA volta.
CREATE TABLE IF NOT EXISTS brand_kits (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL UNIQUE,
    logo_path VARCHAR(255) NULL,
    logo_light_path VARCHAR(255) NULL,
    logo_dark_path VARCHAR(255) NULL,
    icon_path VARCHAR(255) NULL,
    colors TEXT NULL,
    font_title VARCHAR(80) NULL,
    font_body VARCHAR(80) NULL,
    voice_words VARCHAR(255) NULL,
    voice_say TEXT NULL,
    voice_avoid TEXT NULL,
    voice_examples TEXT NULL,
    platform_rules TEXT NULL,
    editorial_themes TEXT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
