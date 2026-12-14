-- Penyesuaian saldo oleh admin (selalu dengan alasan, terlihat oleh user) dan catatan internal admin per user.
ALTER TABLE ledger MODIFY type ENUM('fee','withdrawal','refund','claim','clawback','adjust') NOT NULL, ADD note VARCHAR(300) NULL;

CREATE TABLE user_notes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  admin_id BIGINT UNSIGNED NULL,
  body VARCHAR(1000) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (user_id, id),
  CONSTRAINT fk_note_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_note_admin FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
