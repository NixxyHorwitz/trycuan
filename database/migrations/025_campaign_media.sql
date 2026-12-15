-- Cover dan ikon campaign untuk kartu dan judul halaman
ALTER TABLE campaigns
  ADD cover VARCHAR(40) CHARACTER SET ascii NULL,
  ADD icon VARCHAR(40) CHARACTER SET ascii NULL;

-- Contoh kerja: gambar utas atau hasil yang baik sebagai acuan freelancer
CREATE TABLE campaign_examples (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  campaign_id BIGINT UNSIGNED NOT NULL,
  image VARCHAR(40) CHARACTER SET ascii NOT NULL,
  caption VARCHAR(200) NULL,
  sort INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (campaign_id, sort),
  CONSTRAINT fk_example_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
