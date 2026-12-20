-- Più progetti marketing per settore (molti a molti). Copia le associazioni già fatte con
-- board_sectors.marketing_project_id, poi quella colonna non viene più usata.
CREATE TABLE IF NOT EXISTS board_sector_projects (
    sector_id INT NOT NULL,
    marketing_project_id INT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (sector_id, marketing_project_id),
    FOREIGN KEY (sector_id) REFERENCES board_sectors(id) ON DELETE CASCADE,
    FOREIGN KEY (marketing_project_id) REFERENCES marketing_projects(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT IGNORE INTO board_sector_projects (sector_id, marketing_project_id)
SELECT id, marketing_project_id FROM board_sectors WHERE marketing_project_id IS NOT NULL;
