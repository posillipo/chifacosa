-- Regola generale del settore: testo che tutti i membri del settore devono seguire.
ALTER TABLE board_sectors ADD COLUMN description TEXT NULL AFTER name;
