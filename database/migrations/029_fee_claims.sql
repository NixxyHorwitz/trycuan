-- Klaim fee oleh freelancer: masuk antrean Pencairan fee admin, baru masuk saldo setelah disetujui
CREATE TABLE fee_claims (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  participation_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  trx_id VARCHAR(16) CHARACTER SET ascii NOT NULL,
  amount INT UNSIGNED NOT NULL,
  credited INT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
  reason VARCHAR(300) NULL,
  decided_by BIGINT UNSIGNED NULL,
  decided_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY trx_id (trx_id),
  KEY status_created (status, created_at),
  KEY part_status (participation_id, status),
  KEY user_created (user_id, created_at),
  CONSTRAINT fk_claim_part FOREIGN KEY (participation_id) REFERENCES participations (id) ON DELETE CASCADE,
  CONSTRAINT fk_claim_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT fk_claim_admin FOREIGN KEY (decided_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
