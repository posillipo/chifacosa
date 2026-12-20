-- Ogni settore della bacheca può avere in gestione un progetto marketing.
ALTER TABLE board_sectors
    ADD COLUMN marketing_project_id INT NULL AFTER description,
    ADD CONSTRAINT fk_board_sector_project FOREIGN KEY (marketing_project_id) REFERENCES marketing_projects(id) ON DELETE SET NULL;
