-- Bank dan e-wallet tujuan pencairan, diatur admin: aktif, urutan, warna, dan logo.
CREATE TABLE payout_providers (
  code VARCHAR(20) CHARACTER SET ascii NOT NULL PRIMARY KEY,
  name VARCHAR(40) NOT NULL,
  kind ENUM('ewallet','bank') NOT NULL,
  color CHAR(7) CHARACTER SET ascii NOT NULL DEFAULT '#3a3a43',
  logo VARCHAR(40) CHARACTER SET ascii NULL,
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  sort INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO payout_providers (code, name, kind, color, sort) VALUES
  ('GOPAY', 'GoPay', 'ewallet', '#00AED6', 10),
  ('SHOPEEPAY', 'ShopeePay', 'ewallet', '#EE4D2D', 20),
  ('DANA', 'DANA', 'ewallet', '#118EEA', 30),
  ('OVO', 'OVO', 'ewallet', '#4C3494', 40),
  ('LINKAJA', 'LinkAja', 'ewallet', '#E82529', 50),
  ('JAGO', 'Bank Jago', 'bank', '#FDB913', 10),
  ('BCA', 'BCA', 'bank', '#0060AF', 20),
  ('BRI', 'BRI', 'bank', '#00529C', 30),
  ('BNI', 'BNI', 'bank', '#F15A23', 40),
  ('MANDIRI', 'Mandiri', 'bank', '#003D79', 50),
  ('BSI', 'BSI', 'bank', '#00A39D', 60),
  ('CIMB', 'CIMB Niaga', 'bank', '#7B1416', 70),
  ('PERMATA', 'Permata', 'bank', '#1E9A48', 80),
  ('SEABANK', 'SeaBank', 'bank', '#FF6A13', 90);
