-- Profil Threads yang dibaca saat akun ditautkan, ditampilkan di kartu akun terhubung
ALTER TABLE threads_accounts
  ADD full_name VARCHAR(100) NULL,
  ADD bio VARCHAR(500) NULL,
  ADD avatar VARCHAR(40) NULL,
  ADD followers INT UNSIGNED NULL,
  ADD is_verified TINYINT(1) NOT NULL DEFAULT 0,
  ADD profile_at DATETIME NULL;

-- Utas demo boleh milik akun Threads asli yang sudah terhubung, tanpa akun demo
ALTER TABLE demo_posts
  MODIFY demo_account_id BIGINT UNSIGNED NULL,
  ADD account_id BIGINT UNSIGNED NULL AFTER demo_account_id,
  ADD INDEX (account_id),
  ADD CONSTRAINT fk_demo_post_real FOREIGN KEY (account_id) REFERENCES threads_accounts(id) ON DELETE CASCADE
