-- Arsip campaign: disembunyikan dari daftar admin dan dari freelancer yang belum ikut, tanpa menghapus data uang.
ALTER TABLE campaigns ADD archived_at DATETIME NULL, ADD KEY archived (archived_at)
