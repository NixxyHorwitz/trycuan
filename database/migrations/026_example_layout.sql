-- Tampilan grid contoh kerja per campaign: rasio, jumlah kolom, dan titik fokus potongan
ALTER TABLE campaigns
  ADD ex_ratio VARCHAR(8) CHARACTER SET ascii NOT NULL DEFAULT 'auto',
  ADD ex_cols TINYINT UNSIGNED NOT NULL DEFAULT 3,
  ADD ex_focus VARCHAR(8) CHARACTER SET ascii NOT NULL DEFAULT 'top';

-- Ukuran asli tiap gambar, untuk menghitung rasio rata-rata
ALTER TABLE campaign_examples
  ADD width SMALLINT UNSIGNED NULL,
  ADD height SMALLINT UNSIGNED NULL
