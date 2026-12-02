SET NAMES utf8mb4;
-- Film Cinema: data di fine programmazione (ultima proiezione del feed, fuso Europe/Rome).
-- Da eseguire UNA volta (una seconda esecuzione dà «Duplicate column» ed è innocua).
ALTER TABLE links ADD COLUMN last_screening_date DATE NULL DEFAULT NULL AFTER first_screening_date;
