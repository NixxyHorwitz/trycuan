CREATE TABLE banners (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(120) NOT NULL,
  image_desktop VARCHAR(40) CHARACTER SET ascii NOT NULL,
  image_mobile VARCHAR(40) CHARACTER SET ascii NULL,
  link_url VARCHAR(300) NULL,
  place ENUM('dashboard','home','both') NOT NULL DEFAULT 'dashboard',
  status ENUM('active','hidden') NOT NULL DEFAULT 'active',
  sort INT NOT NULL DEFAULT 0,
  clicks INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (status, place, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE announcements MODIFY body TEXT NOT NULL;

CREATE TABLE announcement_views (
  announcement_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  viewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (announcement_id, user_id),
  INDEX (user_id),
  CONSTRAINT fk_notice_view FOREIGN KEY (announcement_id) REFERENCES announcements(id) ON DELETE CASCADE,
  CONSTRAINT fk_notice_viewer FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
