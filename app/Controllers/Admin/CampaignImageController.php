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

    private function show(int $id, array $errors = [], array $old = []): void
    {
        $campaign = Campaign::find($id) ?? throw new HttpException(404, 'Campaign tidak ditemukan.');
        View::render('admin/campaign_images', ['title' => 'Gambar campaign', 'active' => 'campaign', 'campaign' => $campaign, 'rows' => CampaignImage::forCampaign($id), 'errors' => $errors, 'old' => $old], 'admin', $errors ? 422 : 200);
    }
}
