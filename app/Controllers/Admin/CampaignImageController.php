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
use App\Models\Campaign;
use App\Models\CampaignExample;
use App\Models\CampaignImage;
use App\Services\PayoutException;
use App\Services\SiteImage;

/** Gambar campaign: dipotong ke 3:1 untuk desktop dan 16:9 untuk HP, sama seperti banner. */
final class CampaignImageController
{
    public function index(int $id): void
    {
        $this->show($id);
    }

    public function upload(int $id): void
    {
        $campaign = Campaign::find($id) ?? throw new HttpException(404, 'Campaign tidak ditemukan.');
        $title = Validate::cleanName(post('title')) ?: $campaign['title'];
        $new = [];
        try {
            if (($_FILES['image_desktop']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) throw new PayoutException('Unggah gambar desktop.');
            $new['image_desktop'] = SiteImage::store($_FILES['image_desktop'], ...Banner::DESKTOP);
            if (($_FILES['image_mobile']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) $new['image_mobile'] = SiteImage::store($_FILES['image_mobile'], ...Banner::MOBILE);
        } catch (PayoutException $error) {
            foreach ($new as $name) SiteImage::delete($name);
            $this->show($id, [isset($new['image_desktop']) ? 'image_mobile' : 'image_desktop' => $error->getMessage()], ['title' => $title]);
            return;
        }
        $imageId = CampaignImage::add($id, mb_substr($title, 0, 120), $new['image_desktop'], $new['image_mobile'] ?? null);
        Audit::add((int) Auth::user()['id'], 'campaign.image_added', "campaign:$id", ['image' => $imageId]);
        Session::flash('Gambar ditambahkan.');
        redirect("/admin/campaign/$id/gambar");
    }

    public function update(int $id): void
    {
        $image = CampaignImage::find($id) ?? throw new HttpException(404, 'Gambar tidak ditemukan.');
        $campaignId = (int) $image['campaign_id'];
        switch (post('tindakan')) {
            case 'naik':
            case 'turun':
                CampaignImage::move($image, post('tindakan') === 'naik' ? -1 : 1);
                break;
            case 'hapus':
                CampaignImage::delete($id);
                SiteImage::delete($image['image_desktop']);
                if ($image['image_mobile']) SiteImage::delete($image['image_mobile']);
                Audit::add((int) Auth::user()['id'], 'campaign.image_deleted', "campaign:$campaignId", ['image' => $id]);
                Session::flash('Gambar dihapus.');
                break;
            default:
                throw new HttpException(400, 'Tindakan tidak dikenal.');
        }
        redirect("/admin/campaign/$campaignId/gambar");
    }

    /** Cover 16:9 dan ikon persegi campaign: unggah baru menggantikan yang lama. */
    public function media(int $id): void
    {
        $campaign = Campaign::find($id) ?? throw new HttpException(404, 'Campaign tidak ditemukan.');
        $action = post('tindakan');
        $field = ['cover' => 'cover', 'ikon' => 'icon', 'hapus-cover' => 'cover', 'hapus-ikon' => 'icon'][$action] ?? throw new HttpException(400, 'Tindakan tidak dikenal.');
        $name = null;
        if (!str_starts_with($action, 'hapus')) {
            $key = $field === 'cover' ? 'cover' : 'icon';
            try {
                if (($_FILES[$key]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) throw new PayoutException('Pilih gambar dulu.');
                $name = $field === 'cover' ? SiteImage::store($_FILES[$key], 1200, 675) : SiteImage::logo($_FILES[$key]);
            } catch (PayoutException $error) {
                $this->show($id, [$key => $error->getMessage()]);
                return;
            }
        }
        Campaign::setMedia($id, $field, $name);
        if ($campaign[$field]) SiteImage::delete((string) $campaign[$field]);
        Audit::add((int) Auth::user()['id'], "campaign.{$field}_" . ($name ? 'set' : 'removed'), "campaign:$id");
        Session::flash(($field === 'cover' ? 'Cover' : 'Ikon') . ($name ? ' dipasang.' : ' dihapus.'));
        redirect("/admin/campaign/$id/gambar");
    }

    /** Contoh kerja: gambar dengan rasio asli plus keterangan. */
    public function example(int $id): void
    {
        Campaign::find($id) ?? throw new HttpException(404, 'Campaign tidak ditemukan.');
        $caption = trim((string) preg_replace('/[\s\p{C}]+/u', ' ', post('caption')));
        try {
            if (count(CampaignExample::forCampaign($id)) >= CampaignExample::MAX) throw new PayoutException('Maksimal ' . CampaignExample::MAX . ' contoh kerja. Hapus yang lama dulu.');
            if (mb_strlen($caption) > 200) throw new PayoutException('Keterangan maksimal 200 karakter.');
            if (($_FILES['example']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) throw new PayoutException('Pilih gambar contoh kerja.');
            $image = SiteImage::photo($_FILES['example']);
        } catch (PayoutException $error) {
            $this->show($id, ['example' => $error->getMessage()], ['caption' => $caption]);
            return;
        }
        $exampleId = CampaignExample::add($id, $image, $caption !== '' ? $caption : null);
        Audit::add((int) Auth::user()['id'], 'campaign.example_added', "campaign:$id", ['example' => $exampleId]);
        Session::flash('Contoh kerja ditambahkan.');
        redirect("/admin/campaign/$id/gambar#contoh");
    }

    /** Tampilan grid contoh kerja: rasio kotak, jumlah kolom, dan bagian gambar yang diutamakan saat dipotong. */
    public function exampleLayout(int $id): void
    {
        Campaign::find($id) ?? throw new HttpException(404, 'Campaign tidak ditemukan.');
        try {
            CampaignExample::setLayout($id, post('rasio'), (int) post('kolom'), post('fokus'));
        } catch (\InvalidArgumentException) {
            throw new HttpException(400, 'Pilihan tampilan tidak dikenal.');
        }
        Audit::add((int) Auth::user()['id'], 'campaign.example_layout', "campaign:$id", ['ratio' => post('rasio'), 'cols' => (int) post('kolom'), 'focus' => post('fokus')]);
        Session::flash('Tampilan contoh kerja disimpan.');
        redirect("/admin/campaign/$id/gambar#contoh");
    }

    public function exampleAction(int $id): void
    {
        $row = CampaignExample::find($id) ?? throw new HttpException(404, 'Contoh kerja tidak ditemukan.');
        $campaignId = (int) $row['campaign_id'];
        switch (post('tindakan')) {
            case 'naik':
            case 'turun':
                CampaignExample::move($row, post('tindakan') === 'naik' ? -1 : 1);
                break;
            case 'hapus':
                CampaignExample::delete($id);
                SiteImage::delete($row['image']);
                Audit::add((int) Auth::user()['id'], 'campaign.example_deleted', "campaign:$campaignId", ['example' => $id]);
                Session::flash('Contoh kerja dihapus.');
                break;
            default:
                throw new HttpException(400, 'Tindakan tidak dikenal.');
        }
        redirect("/admin/campaign/$campaignId/gambar#contoh");
    }

    private function show(int $id, array $errors = [], array $old = []): void
    {
        $campaign = Campaign::find($id) ?? throw new HttpException(404, 'Campaign tidak ditemukan.');
        View::render('admin/campaign_images', ['title' => 'Gambar dan contoh', 'active' => 'campaign', 'campaign' => $campaign, 'rows' => CampaignImage::forCampaign($id), 'examples' => CampaignExample::forCampaign($id), 'errors' => $errors, 'old' => $old], 'admin', $errors ? 422 : 200);
    }
}
