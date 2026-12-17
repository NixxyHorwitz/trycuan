-- Nomor transaksi acak untuk ditampilkan ke freelancer, menggantikan ID baris
ALTER TABLE withdrawals
  ADD trx_id VARCHAR(16) CHARACTER SET ascii NULL,
  ADD source ENUM('request', 'manual', 'test') NOT NULL DEFAULT 'request',
  ADD note VARCHAR(200) NULL;
UPDATE withdrawals SET trx_id = CONCAT('TC', UPPER(LEFT(SHA2(CONCAT(id, '-', RAND(), '-', NOW(6)), 256), 12))) WHERE trx_id IS NULL;
ALTER TABLE withdrawals ADD UNIQUE KEY trx_id (trx_id)
