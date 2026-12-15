-- "Video che amo": video YouTube scelti dall'artista (ricerca YouTube, nessun file caricato).
CREATE TABLE IF NOT EXISTS fan_favorite_videos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    youtube_video_id VARCHAR(20) NOT NULL,
    video_title VARCHAR(200) NOT NULL,
    video_channel VARCHAR(160) DEFAULT NULL,
    video_thumb VARCHAR(300) DEFAULT NULL,
    note TEXT DEFAULT NULL,
    is_public TINYINT(1) NOT NULL DEFAULT 1,
    in_feed TINYINT(1) NOT NULL DEFAULT 1,
    publish_at DATETIME DEFAULT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_fav_video (user_id, youtube_video_id),
    KEY idx_fav_video_sort (user_id, sort_order),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
