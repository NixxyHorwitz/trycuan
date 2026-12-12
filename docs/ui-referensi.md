# Gaya UI referensi (dashboard worker gelap)

Catatan dari dua tangkapan layar: halaman Dashboard dan Profile and security. Ini acuan gaya, bukan untuk ditiru persis. Nama, logo, teks, dan ikon merek tetap milik TryCuan.

## Kesan umum

- Gelap penuh, hampir hitam, dengan satu warna aksen oranye-merah yang hangat.
- Padat tapi lega: banyak informasi per layar, tetap rapi karena kartu dan baris punya jarak yang konsisten.
- Halaman disusun sebagai "panel kerja": satu kartu besar di atas sebagai pusat perhatian, lalu kartu-kartu kerja di bawahnya.
- Setiap halaman punya panduan langkah demi langkah (1 dari 4) supaya pengguna baru tahu harus apa.

## Warna

| Peran | Kira-kira | Dipakai untuk |
|---|---|---|
| Latar halaman | `#0B0B0D` | Body, di luar kartu |
| Sidebar | `#111114` | Kolom kiri, sedikit lebih terang dari latar |
| Kartu | `#141418` | Semua panel |
| Kartu bersarang | `#1A1A1F` | Baris di dalam kartu, ubin jaringan, item langkah |
| Garis | `#26262C` | Batas kartu dan pemisah baris, 1px |
| Teks utama | `#F2F2F4` | Judul dan angka |
| Teks redup | `#8A8A94` | Keterangan, label kolom |
| Aksen | `#FF5A1F` ke `#E8381B` | Tombol aktif sidebar, progres, tautan "Read", "All tasks" |
| Hijau | `#22C55E` | Status selesai, "Works" |
| Ungu, biru, toska | lembut | Ikon kartu (Premium, How it works, Linked accounts) |

Ciri khusus: kartu utama punya **cahaya oranye kemerahan dari tepi bawah dan sudut kanan atas** (radial gradient tipis di atas latar gelap), sehingga kartu terasa hangat tanpa menjadi oranye.

## Tipografi

- Sans-serif geometris yang tegas (mirip Inter, Manrope, atau Poppins tebal). Judul halaman 24px semibold, dengan label kecil di atasnya ("Worker").
- Angka saldo sangat besar (sekitar 56px, bold, rapat). Desimal ".00" berwarna lebih redup.
- Label bagian memakai huruf kapital kecil dengan jarak huruf lebar: `BALANCE`, `GETTING STARTED`, `EARN`, `ACCOUNT`, `HELP`.
- Isi 13 sampai 14px. Keterangan 12px berwarna redup.

## Tata letak

- **Sidebar** sekitar 240px, menempel di kiri:
  - Logo di atas, lalu sakelar segmen dua pilihan (Worker | Advertiser).
  - Menu dikelompokkan per label kecil.
  - Item aktif berupa pil oranye penuh dengan teks putih.
  - Lencana angka di kanan item (184, ikon gembok, titik oranye).
  - Di bawah: tautan sosial, pemilih bahasa, tema, dan kartu pengguna (avatar huruf berwarna, nama, status "New account", tombol keluar).
- **Kepala halaman:** label kecil dan judul di kiri, tombol pil berbatas di kanan ("Live" dengan grafik mini, "How this page works").
- **Bilah berita** setipis satu baris: lencana "News", judul, waktu, dan tautan "Read" di kanan, bisa ditutup.
- **Kartu pahlawan** dua kolom: saldo, progres, dan dua tombol di kiri; daftar langkah bernomor di kanan.
- **Grid bawah:** dua pertiga kiri (kerja utama) dan sepertiga kanan (bantuan atau keamanan).
- Konten dibatasi lebar sekitar 1180px, rata tengah. Jarak antar kartu 16 sampai 20px.

## Komponen

- **Kartu:** sudut 16 sampai 20px, garis 1px, tanpa bayangan berat. Kepala kartu berisi ikon persegi membulat berwarna (40px, gradien lembut), judul tebal, subjudul redup, dan tautan aksi di kanan ("All tasks >", tombol "Link").
- **Daftar langkah:** setiap langkah adalah baris kartu bersarang dengan lingkaran nomor di kiri. Langkah aktif diberi garis aksen tipis dan tombol kecil di dalamnya. Langkah selesai memakai lingkaran hijau dengan centang dan teks redup. Di atasnya ada bilah progres tipis dengan penanda "1 of 4".
- **Ubin jaringan:** grid 6 kolom; ikon merek 40px di tengah, nama tebal, jumlah redup. Jaringan terkunci diberi gembok kecil di sudut ikon. Ubin terakhir "+12 more networks".
- **Tombol:**
  - Utama: putih penuh dengan teks gelap dan panah ("Find tasks →").
  - Kedua: gelap berbatas ("How it works").
  - Tautan aksen: teks oranye dengan chevron.
- **Baris pengaturan:** ikon di kotak gelap kiri, judul dan keterangan, pil status di kanan ("Not verified", "Off", "Not connected"), lalu chevron.
- **Tabel ringan:** kepala kolom kapital kecil redup, baris dengan avatar sosial, status pil hijau "✓ Works".
- **Bilah progres:** 4 sampai 6px, jalur gelap, isi oranye bulat; ada titik merah kecil di awal untuk nilai nol.
- **Lencana:** pil kecil 18 sampai 20px, latar gelap dan teks redup, atau oranye untuk notifikasi.

## Gerak dan nuansa

- Minim animasi. Hover hanya menerangkan latar kartu atau garis.
- Indikator "Live" berupa grafik batang mini bergerak.
- Semua ikon garis tipis (gaya Lucide), konsisten 18 sampai 20px.

## Penerapan ke TryCuan

- Tambahkan tema gelap "panel" sebagai gaya utama halaman freelancer, dengan aksen tetap mengikuti pengaturan warna admin.
- Beranda: kartu saldo dengan cahaya hangat, daftar "Mulai dari sini" bernomor di kanan, grid campaign dan ubin status di bawahnya.
- Sidebar: label grup kapital kecil, item aktif berupa pil aksen penuh, lencana angka, dan kartu pengguna di bawah.
- Profil dan keamanan: kartu profil dengan lencana pencapaian, daftar langkah penyiapan akun, dan baris pengaturan berstatus pil.
- Di HP sidebar menjadi menu bawah seperti sekarang; kartu pahlawan menjadi satu kolom dengan langkah di bawah saldo.
