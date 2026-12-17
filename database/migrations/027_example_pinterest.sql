-- Grid contoh kerja bawaan bergaya Pinterest: tinggi asli tiap gambar, tanpa dipotong
ALTER TABLE campaigns MODIFY ex_ratio VARCHAR(8) CHARACTER SET ascii NOT NULL DEFAULT 'asli';
UPDATE campaigns SET ex_ratio = 'asli' WHERE ex_ratio = 'auto'
