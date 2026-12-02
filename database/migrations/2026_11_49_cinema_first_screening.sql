SET NAMES utf8mb4;
-- Film Cinema: data di inizio programmazione (prima proiezione del feed, fuso Europe/Rome).
-- Da eseguire UNA volta (una seconda esecuzione dà «Duplicate column» ed è innocua).
-- Senza questa migrazione il sync dei film funziona come prima, senza date.
ALTER TABLE links ADD COLUMN first_screening_date DATE NULL DEFAULT NULL AFTER external_ref;
