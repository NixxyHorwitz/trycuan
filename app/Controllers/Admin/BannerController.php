<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Session;
use App\Core\Validate;
use App\Core\View;
use App\Models\Audit;
use App\Models\Banner;
use App\Services\PayoutException;
use App\Services\SiteImage;

/** Banner slider untuk beranda freelancer dan halaman depan. */
final class BannerController
{
    public function index(): void
    {
        $this->show();
    }

    public function create(): void
    {
        $this->save(null);
    }

    public function update(int $id): void
    {
        $banner = Banner::find($id) ?? throw new HttpException(404, 'Banner tidak ditemukan.');
        switch (post('tindakan')) {
            case 'simpan':
                $this->save($banner);
                return;
            case 'naik':
            case 'turun':
                Banner::move($id, post('tindakan') === 'naik' ? -1 : 1);
                break;
            case 'tampilkan':
            case 'sembunyikan':
                Banner::save($id, ['status' => post('tindakan') === 'tampilkan' ? 'active' : 'hidden'] + $banner);
                Session::flash(post('tindakan') === 'tampilkan' ? 'Banner ditampilkan.' : 'Banner disembunyikan.');
                break;
            case 'hapus':
                Banner::delete($id);
                SiteImage::delete($banner['image_desktop']);
                if ($banner['image_mobile']) SiteImage::delete($banner['image_mobile']);
                Audit::add((int) Auth::user()['id'], 'banner.deleted', "banner:$id", ['title' => $banner['title']]);
                Session::flash('Banner dihapus.');
                break;
            default:
                throw new HttpException(400, 'Tindakan tidak dikenal.');
        }
        redirect('/admin/banner');
    }

    private function save(?array $banner): void
    {
        $data = ['title' => Validate::cleanName(post('title')), 'link_url' => trim(post('link_url')), 'place' => post('place'), 'status' => post('status') === 'hidden' ? 'hidden' : 'active'];
        $errors = array_filter([
            'title' => mb_strlen($data['title']) >= 2 && mb_strlen($data['title']) <= 120 ? null : 'Judul 2 sampai 120 karakter.',
            'place' => isset(Banner::PLACES[$data['place']]) ? null : 'Pilih tempat tampil.',
            'link_url' => self::linkError($data['link_url']),
        ]);
        $new = [];
        if (!$errors) {
            try {
                foreach (['image_desktop' => Banner::DESKTOP, 'image_mobile' => Banner::MOBILE] as $key => [$w, $h]) {
                    if (($_FILES[$key]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) $new[$key] = SiteImage::store($_FILES[$key], $w, $h);
                }
            } catch (PayoutException $error) {
                $errors[isset($new['image_desktop']) ? 'image_mobile' : 'image_desktop'] = $error->getMessage();
            }
            if (!$banner && !isset($new['image_desktop']) && !$errors) $errors['image_desktop'] = 'Unggah gambar desktop.';
        }
        if ($errors) {
            foreach ($new as $name) SiteImage::delete($name);
            $this->show($errors, $data, $banner ? (int) $banner['id'] : null);
            return;
        }
        $mobile = $new['image_mobile'] ?? ($banner['image_mobile'] ?? null);
        if ($banner && post('hapus_mobile') === '1' && !isset($new['image_mobile'])) $mobile = null;
        $id = Banner::save($banner ? (int) $banner['id'] : null, $data + ['link_url' => $data['link_url'] ?: null, 'image_desktop' => $new['image_desktop'] ?? $banner['image_desktop'], 'image_mobile' => $mobile]);
        if ($banner) {
            if (isset($new['image_desktop'])) SiteImage::delete($banner['image_desktop']);
            if ($banner['image_mobile'] && $banner['image_mobile'] !== $mobile) SiteImage::delete($banner['image_mobile']);
        }
        Audit::add((int) Auth::user()['id'], $banner ? 'banner.updated' : 'banner.created', "banner:$id", ['title' => $data['title']]);
        Session::flash('Banner disimpan.');
        redirect('/admin/banner');
    }

    /** Tautan di situs ini (diawali /) atau https. */
    private static function linkError(string $url): ?string
    {
        if ($url === '') return null;
        if (preg_match('~^/(?!/)[\w\-./?=&%#]{0,200}$~D', $url)) return null;
        $parts = parse_url($url) ?: [];
        return strlen($url) <= 300 && filter_var($url, FILTER_VALIDATE_URL) && ($parts['scheme'] ?? '') === 'https' && !isset($parts['user']) ? null : 'Isi alamat https:// atau halaman situs seperti /campaign.';
    }

    private function show(array $errors = [], array $old = [], ?int $editing = null): void
    {
        View::render('admin/banners', ['title' => 'Banner', 'active' => 'banner', 'rows' => Banner::all(), 'errors' => $errors, 'old' => $old, 'editing' => $editing ?? (ctype_digit(query('ubah')) ? (int) query('ubah') : null)], 'admin', $errors ? 422 : 200);
    }
}
