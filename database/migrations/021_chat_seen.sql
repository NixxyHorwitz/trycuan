-- Penanda pesan admin terakhir yang sudah dilihat freelancer, untuk lencana dan suara notifikasi.
ALTER TABLE chat_sessions ADD user_seen_id BIGINT UNSIGNED NOT NULL DEFAULT 0
