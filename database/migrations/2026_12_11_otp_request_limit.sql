-- Limite di richieste del codice OTP: 60 secondi tra due richieste, al massimo 5 codici all'ora.
ALTER TABLE users
  ADD COLUMN otp_last_sent DATETIME DEFAULT NULL AFTER otp_attempts,
  ADD COLUMN otp_sent_count INT NOT NULL DEFAULT 0 AFTER otp_last_sent,
  ADD COLUMN otp_sent_window DATETIME DEFAULT NULL AFTER otp_sent_count;
