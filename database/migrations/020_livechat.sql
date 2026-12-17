-- Live chat freelancer dengan Asisten AI atau admin, antrean saat penuh, dan sambungan topik Telegram.
CREATE TABLE chat_sessions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  mode ENUM('ai','admin') NOT NULL DEFAULT 'ai',
  status ENUM('open','closed') NOT NULL DEFAULT 'open',
  is_kept TINYINT(1) NOT NULL DEFAULT 0,
  close_reason VARCHAR(300) NULL,
  tg_thread_id BIGINT NULL,
  admin_seen_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_message_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  closed_at DATETIME NULL,
  INDEX (user_id, status),
  INDEX (status, last_message_at),
  INDEX (tg_thread_id),
  CONSTRAINT fk_chat_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE chat_messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  session_id BIGINT UNSIGNED NOT NULL,
  sender ENUM('user','ai','admin','system') NOT NULL,
  admin_name VARCHAR(80) NULL,
  message TEXT NOT NULL,
  attachment VARCHAR(80) CHARACTER SET ascii NULL,
  attachment_name VARCHAR(120) NULL,
  tg_msg_id BIGINT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (session_id, id),
  CONSTRAINT fk_chat_msg_session FOREIGN KEY (session_id) REFERENCES chat_sessions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE chat_queue (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  mode ENUM('ai','admin') NOT NULL DEFAULT 'ai',
  status ENUM('waiting','ready','cancelled') NOT NULL DEFAULT 'waiting',
  session_id BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_ping_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (status, id),
  INDEX (user_id, status),
  CONSTRAINT fk_chat_queue_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE users ADD can_chat TINYINT(1) NOT NULL DEFAULT 1
