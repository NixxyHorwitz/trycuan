-- Klaim awal: freelancer boleh menarik fee yang sudah terhitung sebelum masa tahan selesai.
ALTER TABLE campaigns
  ADD early_claim TINYINT(1) NOT NULL DEFAULT 0,
  ADD early_claim_min BIGINT UNSIGNED NOT NULL DEFAULT 10000,
  ADD early_claim_gap SMALLINT UNSIGNED NOT NULL DEFAULT 24;

-- fee_secured: bagian fee_credited yang sudah disetujui admin, tidak pernah ditarik kembali.
-- credit_seq: nomor urut mutasi supaya kunci idempotensi tidak bentrok setelah penarikan kembali.
ALTER TABLE participations
  ADD fee_secured BIGINT UNSIGNED NOT NULL DEFAULT 0,
  ADD claimed_at DATETIME NULL,
  ADD credit_seq INT UNSIGNED NOT NULL DEFAULT 0;

UPDATE participations SET fee_secured = fee_credited;

ALTER TABLE ledger MODIFY type ENUM('fee','withdrawal','refund','claim','clawback') NOT NULL;
