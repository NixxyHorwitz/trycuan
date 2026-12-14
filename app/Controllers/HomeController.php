<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\View;
use App\Models\Announcement;
use App\Models\Banner;
use App\Models\Campaign;
use App\Models\Setting;
use App\Services\Markdown;
use App\Services\Seo;

final class HomeController
{
    public function index(): void
    {
        $open = Setting::int('public_campaigns') ? array_slice(Campaign::visible(null), 0, 3) : [];
        View::render('home', ['title' => Setting::str('seo_home_title'), 'seo' => Seo::page('home', '/') + ['faq' => Seo::faq() !== []], 'campaigns' => $open, 'faq' => Seo::faq()]);
    }

    public function guide(): void
    {
        $markdown = new Markdown('p-');
        $html = $markdown->render(Setting::str('guide_text'));
        View::render('guide', ['title' => Setting::str('seo_panduan_title'), 'seo' => Seo::page('panduan', '/panduan') + ['image' => 'og-panduan', 'type' => 'article', 'crumbs' => ['Panduan' => '/panduan']], 'html' => $html, 'toc' => $markdown->toc]);
    }

    public function tutorial(): void
    {
        $steps = [
        ['file' => "01-daftar", 'part' => "Persiapan", 'title' => "Buat akun gratis", 'text' => "Isi nama, email, dan password. Akun langsung aktif tanpa biaya apa pun.", 'alt' => "Langkah: Buat akun gratis"],
        ['file' => "02-kode", 'part' => "Persiapan", 'title' => "Hubungkan akun Threads", 'text' => "Buka menu Akun, tulis username Threads-mu, lalu salin kode verifikasi yang muncul.", 'alt' => "Langkah: Hubungkan akun Threads"],
        ['file' => "03-bio-kode", 'part' => "Persiapan", 'title' => "Tempel kode di bio", 'text' => "Di Threads: Profil, Edit profil, tempel kode di Bio, lalu simpan. Kembali ke web dan tekan Verifikasi.", 'alt' => "Langkah: Tempel kode di bio", 'tip' => "Kode boleh dihapus dari bio setelah akun terverifikasi."],
        ['file' => "04-campaign", 'part' => "Campaign", 'title' => "Cek fee, lalu ikut campaign", 'text' => "Fee dihitung per 1.000 views dari semua utas yang disetujui. Baca brief dan syaratnya sebelum ikut.", 'alt' => "Langkah: Cek fee, lalu ikut campaign"],
        ['file' => "05-link", 'part' => "Campaign", 'title' => "Salin link pribadimu", 'text' => "Setiap akun punya satu link. Salin dari menu Akun, pasang di profil Threads, lalu tekan Cek link.", 'alt' => "Langkah: Salin link pribadimu"],
        ['file' => "06-bio-link", 'part' => "Campaign", 'title' => "Pasang link di profil", 'text' => "Edit profil, bagian Tautan, tempel link pribadimu. Pasang sebelum posting: utas yang lebih dulu tidak dihitung.", 'alt' => "Langkah: Pasang link di profil", 'tip' => "Jangan lepas link selama campaign berjalan, klik dari link ini ikut dinilai."],
        ['file' => "07-kit", 'part' => "Posting", 'title' => "Ambil bahan dari kit posting", 'text' => "Setelah ikut, kit posting terbuka: tutorial, contoh utas siap salin, dan aset gambar.", 'alt' => "Langkah: Ambil bahan dari kit posting"],
        ['file' => "08-tulis", 'part' => "Posting", 'title' => "Tulis dan posting utas", 'text' => "Tulis dengan gayamu sendiri, sertakan kata wajib campaign seperti #trycuan, lalu posting.", 'alt' => "Langkah: Tulis dan posting utas", 'tip' => "Tulis ulang contoh dengan gayamu. Utas yang sama persis dengan orang lain mudah ditolak."],
        ['file' => "09-salin", 'part' => "Posting", 'title' => "Salin link utas", 'text' => "Ketuk titik tiga atau tombol bagikan di utasmu, lalu pilih Salin tautan.", 'alt' => "Langkah: Salin link utas"],
        ['file' => "10-kirim", 'part' => "Posting", 'title' => "Kirim link di TryCuan", 'text' => "Buka menu Utas, tempel link-nya, lalu tekan Kirim utas. Statusnya langsung terlihat di daftar.", 'alt' => "Langkah: Kirim link di TryCuan"],
        ['file' => "11-status", 'part' => "Pantau", 'title' => "Pantau status utas", 'text' => "Utas melewati empat tanda: terkirim, disetujui admin, views tercatat, dan masuk hitungan fee.", 'alt' => "Langkah: Pantau status utas"],
        ['file' => "12-insight-threads", 'part' => "Pantau", 'title' => "Screenshot insight utas", 'text' => "Views utas baru sering belum tampil di web. Buka insight utas di Threads, lalu screenshot angka views-nya.", 'alt' => "Langkah: Screenshot insight utas"],
        ['file' => "13-update-views", 'part' => "Pantau", 'title' => "Setor lewat Update views", 'text' => "Pilih utasnya, isi angka views, unggah screenshot. Setelah disetujui admin, views dan fee bertambah.", 'alt' => "Langkah: Setor lewat Update views", 'tip' => "Screenshot harus utuh dan tidak diedit."],
        ['file' => "14-insight", 'part' => "Pantau", 'title' => "Lihat klik secara langsung", 'text' => "Menu Insight menampilkan klik link bio, kualitas klik, dan perkiraan fee. Diperbarui tiap 15 detik.", 'alt' => "Langkah: Lihat klik secara langsung"],
        ['file' => "15-alur-fee", 'part' => "Pencairan", 'title' => "Kenapa saldo belum langsung masuk?", 'text' => "Fee melewati masa tahan dan pemeriksaan admin dulu. Selama campaign berjalan, angkanya masih estimasi.", 'alt' => "Langkah: Kenapa saldo belum langsung masuk?", 'tip' => "Sudah 1.000 views tapi saldo belum bertambah itu normal: fee sedang di masa tahan."],
        ['file' => "16-tarik", 'part' => "Pencairan", 'title' => "Tarik ke e-wallet atau bank", 'text' => "Pilih GoPay, ShopeePay, DANA, atau bank. Ajukan nominal, admin mentransfer dalam 1 sampai 3 jam.", 'alt' => "Langkah: Tarik ke e-wallet atau bank"],
        ];
        View::render('tutorial', ['title' => 'Tutorial memulai freelance Threads', 'steps' => $steps, 'parts' => ['persiapan' => 'Persiapan', 'campaign' => 'Campaign', 'posting' => 'Posting', 'pantau' => 'Pantau', 'pencairan' => 'Pencairan'],
            'seo' => ['path' => '/tutorial', 'image' => 'og-tutorial', 'type' => 'article', 'crumbs' => ['Tutorial' => '/tutorial'], 'description' => 'Tutorial bergambar dari membuat akun, posting utas Threads, sampai menarik fee ke GoPay, ShopeePay, DANA, atau bank.']]);
    }

    public function programs(): void
    {
        $this->ensurePublic();
        if ($focus = Campaign::focus()) redirect("/program/$focus");
        View::render('programs', ['title' => Setting::str('seo_program_title'), 'seo' => Seo::page('program', '/program') + ['image' => 'og-program', 'crumbs' => ['Campaign' => '/program']], 'campaigns' => Campaign::visible(null)]);
    }

    public function program(int $id): void
    {
        $this->ensurePublic();
        $campaign = null;
        foreach (Campaign::visible(null) as $row) if ((int) $row['id'] === $id) $campaign = $row;
        if (!$campaign) throw new HttpException(404, 'Campaign tidak ditemukan atau sudah ditutup.');
        $until = date('d/m/Y', strtotime($campaign['ends_at']));
        View::render('program', ['title' => $campaign['title'], 'campaign' => $campaign, 'seo' => [
            'path' => "/program/$id", 'image' => 'og-program', 'crumbs' => ['Campaign' => '/program', $campaign['title'] => "/program/$id"],
            'description' => "Campaign {$campaign['title']}: fee " . rupiah((int) $campaign['rate_per_1k']) . ' per 1.000 views, maksimum ' . rupiah((int) $campaign['cap_per_account']) . " per akun, sampai $until.",
        ]]);
    }

    public function announcements(): void
    {
        $user = Auth::user();
        // Dibaca sebelum ditandai, supaya label Baru masih tampil sekali.
        $rows = Announcement::published();
        Announcement::markSeen((int) $user['id']);
        View::render('announcements', ['title' => 'Pengumuman', 'active' => 'notice', 'rows' => $rows, 'seen' => (int) $user['seen_announcement'], 'read' => Announcement::readBy((int) $user['id'])], 'app');
    }

    public function announcement(int $id): void
    {
        $note = Announcement::find($id) ?? throw new HttpException(404, 'Pengumuman tidak ditemukan.');
        Announcement::view($id, (int) Auth::user()['id']);
        $markdown = new Markdown('n-');
        View::render('announcement', ['title' => $note['title'], 'active' => 'notice', 'note' => $note, 'html' => $markdown->render($note['body']), 'others' => array_values(array_filter(Announcement::published(6), static fn (array $r): bool => (int) $r['id'] !== $id))], 'app');
    }

    public function privacy(): void
    {
        View::render('privacy', ['title' => 'Privasi', 'seo' => ['path' => '/privasi', 'description' => 'Penjelasan data yang dicatat ' . setting('site_name') . ' saat kamu mendaftar dan memakai layanan, kegunaannya, dan berapa lama data itu disimpan.']]);
    }

    /** Klik banner dicatat lalu diteruskan. */
    public function banner(int $id): void
    {
        redirect(Banner::click($id) ?? '/');
    }

    private function ensurePublic(): void
    {
        if (!Setting::int('public_campaigns')) throw new HttpException(404, 'Halaman tidak ditemukan.');
    }
}
