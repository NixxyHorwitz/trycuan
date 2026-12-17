-- Sesi disimpan di database: umurnya diatur aplikasi, bukan GC berkas PHP, dan bisa dilihat serta diakhiri admin.
-- id adalah hash SHA-256 dari ID sesi, jadi isi tabel ini tidak bisa dipakai untuk membajak sesi.
CREATE TABLE sessions (
  id CHAR(64) CHARACTER SET ascii NOT NULL PRIMARY KEY,
  area ENUM('freelancer','admin') NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  data MEDIUMBLOB NOT NULL,
  ip VARCHAR(45) CHARACTER SET ascii NOT NULL DEFAULT '',
  user_agent VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  login_at DATETIME NULL,
  last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at INT UNSIGNED NOT NULL,
  INDEX (user_id),
  INDEX (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
