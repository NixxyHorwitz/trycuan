-- Kabar keputusan admin untuk freelancer: tampil sampai freelancer menutupnya.
ALTER TABLE submissions ADD decision_seen_at DATETIME NULL;
UPDATE submissions SET decision_seen_at = NOW() WHERE reviewed_at IS NOT NULL
