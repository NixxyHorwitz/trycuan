<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Session;
use App\Core\Validate;
use App\Core\View;
use App\Models\Audit;
use App\Models\PayoutProvider;
use App\Models\Setting;
use App\Services\PayoutException;
use App\Services\SiteImage;

/** Bank dan e-wallet tujuan pencairan: aktif, urutan, warna, dan logo. */
final class ProviderController
{
    public function index(): void
    {
        $this->show();
    }

    public function action(): void
    {
        $admin = (int) Auth::user()['id'];
        $action = post('tindakan');
        if ($action === 'simpan') {
            $code = post('kode');
            $this->save($code === '' ? null : (PayoutProvider::find($code) ?? throw new HttpException(404, 'Metode tidak ditemukan.')));
            return;
        }
        if ($action === 'jenis') {
            $kind = post('jenis');
            if (!isset(PayoutProvider::KINDS[$kind])) throw new HttpException(400, 'Jenis tidak dikenal.');
            $on = post('nilai') === '1';
            $other = $kind === 'bank' ? 'payout_ewallet' : 'payout_bank';
            if (!$on && Setting::int('withdraw_open') && !Setting::int($other)) {
                $this->show(['form' => 'Bank dan e-wallet tidak bisa ditutup bersamaan selama penarikan dibuka. Tutup penarikan di Aturan penarikan dulu.']);
                return;
            }
            $key = $kind === 'bank' ? 'payout_bank' : 'payout_ewallet';
            Setting::set($key, $on ? 1 : 0);
            Audit::add($admin, 'settings.updated', 'settings:penarikan', [$key => ['after' => $on ? '1' : '0']]);
            Session::flash(PayoutProvider::KINDS[$kind] . ($on ? ' dibuka.' : ' ditutup.'));
            redirect('/admin/pencairan');
        }
        $row = PayoutProvider::find(post('kode')) ?? throw new HttpException(404, 'Metode tidak ditemukan.');
        switch ($action) {
            case 'naik':
            case 'turun':
                PayoutProvider::move($row['code'], $action === 'naik' ? -1 : 1);
                break;
            case 'status':
                $on = post('nilai') === '1';
                PayoutProvider::setEnabled($row['code'], $on);
                Audit::add($admin, $on ? 'payout_provider.enabled' : 'payout_provider.disabled', "payout_provider:{$row['code']}", []);
                Session::flash($row['name'] . ($on ? ' diaktifkan.' : ' dinonaktifkan.'));
                break;
            case 'hapus':
                $users = PayoutProvider::users($row['code']);
                if ($users > 0) {
                    $this->show(['form' => "{$row['name']} masih dipakai $users freelancer. Nonaktifkan saja supaya tidak bisa dipilih lagi."]);
                    return;
                }
                PayoutProvider::delete($row['code']);
                if ($row['logo']) SiteImage::delete($row['logo']);
                Audit::add($admin, 'payout_provider.deleted', "payout_provider:{$row['code']}", ['name' => $row['name']]);
                Session::flash($row['name'] . ' dihapus.');
                break;
            default:
                throw new HttpException(400, 'Tindakan tidak dikenal.');
        }
        redirect('/admin/pencairan');
    }

    private function save(?array $row): void
    {
        $name = Validate::cleanName(post('nama'));
        $data = ['name' => $name, 'kind' => post('kind'), 'color' => strtoupper(post('color')), 'enabled' => post('enabled') === '0' ? 0 : 1, 'logo' => $row['logo'] ?? null];
        // Kode dibuat dari nama saat ditambah, lalu tetap: tujuan yang tersimpan merujuk ke kode ini.
        $code = $row['code'] ?? substr(strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $name)), 0, 20);
        $errors = array_filter([
            'nama' => mb_strlen($name) < 2 || mb_strlen($name) > 40 ? 'Nama 2 sampai 40 karakter.'
                : (!$row && (strlen($code) < 2 || PayoutProvider::find($code)) ? 'Nama ini sudah ada atau kurang huruf.' : null),
            'kind' => isset(PayoutProvider::KINDS[$data['kind']]) ? null : 'Pilih jenis.',
            'color' => preg_match('/^#[0-9A-F]{6}$/D', $data['color']) ? null : 'Pilih warna.',
        ]);
        $new = null;
        if (!$errors && ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $new = SiteImage::logo($_FILES['logo']);
            } catch (PayoutException $error) {
                $errors['logo'] = $error->getMessage();
            }
        }
        if ($errors) {
            $this->show($errors, $data, $row['code'] ?? null);
            return;
        }
        if ($new) $data['logo'] = $new;
        elseif ($row && post('hapus_logo') === '1') $data['logo'] = null;
        PayoutProvider::save($code, $data, $row === null);
        if ($row && $row['logo'] && $row['logo'] !== $data['logo']) SiteImage::delete($row['logo']);
        Audit::add((int) Auth::user()['id'], $row ? 'payout_provider.updated' : 'payout_provider.created', "payout_provider:$code", ['name' => $name, 'kind' => $data['kind'], 'enabled' => $data['enabled']]);
        Session::flash($name . ' disimpan.');
        redirect('/admin/pencairan');
    }

    private function show(array $errors = [], array $old = [], ?string $editing = null): void
    {
        $editing ??= query('ubah') !== '' && PayoutProvider::find(query('ubah')) ? query('ubah') : null;
        View::render('admin/providers', ['title' => 'Metode pencairan', 'active' => 'providers', 'rows' => PayoutProvider::all(), 'errors' => $errors, 'old' => $old, 'editing' => $editing], 'admin', $errors ? 422 : 200);
    }
}
