<?php
declare(strict_types=1);

function local_base(string $base): string
{
    if (!preg_match('#^https?://(localhost|127\.0\.0\.1|[\w.-]+\.test)(:\d+)?$#D', $base)) exit("Hanya boleh ke server lokal.\n");
    return $base;
}

final class Client
{
    private CurlHandle $curl;
    public int $status = 0;
    public string $body = '';
    public string $headers = '';

    public function __construct(private string $base)
    {
        $this->curl = curl_init();
        curl_setopt_array($this->curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_COOKIEFILE => '', CURLOPT_TIMEOUT => 15]);
    }

    public function get(string $path): self
    {
        curl_setopt($this->curl, CURLOPT_HTTPGET, true);
        return $this->send($path);
    }

    public function post(string $path, array $data, ?string $formPath = null, bool $multipart = false): self
    {
        if ($formPath) $data['_csrf'] = $this->get($formPath)->csrf();
        curl_setopt($this->curl, CURLOPT_POST, true);
        curl_setopt($this->curl, CURLOPT_POSTFIELDS, $multipart ? $data : http_build_query($data));
        return $this->send($path);
    }

    public function csrf(): string
    {
        preg_match('/name="_csrf" value="(\w+)"/', $this->body, $m);
        return $m[1] ?? '';
    }

    public function cookie(): string
    {
        foreach (curl_getinfo($this->curl, CURLINFO_COOKIELIST) as $line) {
            if (str_contains($line, "	trycuan_session	")) return substr((string) strrchr($line, "	"), 1);
        }
        return '';
    }

    private function send(string $path): self
    {
        curl_setopt($this->curl, CURLOPT_URL, $this->base . $path);
        $raw = (string) curl_exec($this->curl);
        $this->status = curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE);
        $size = curl_getinfo($this->curl, CURLINFO_HEADER_SIZE);
        $this->headers = substr($raw, 0, $size);
        $this->body = substr($raw, $size);
        return $this;
    }
}

/** Pengaturan sementara selama tes; nilai asli dikembalikan saat tes selesai, dari panggilan terakhir ke pertama. */
function test_settings(array $values): void
{
    static $stack = null;
    $db = App\Core\Database::pdo();
    if ($stack === null) {
        $stack = [];
        register_shutdown_function(static function () use (&$stack, $db): void {
            foreach (array_reverse($stack) as $before) {
                foreach ($before as $key => $value) {
                    if ($value === false) $db->prepare('DELETE FROM settings WHERE setting_key = ?')->execute([$key]);
                    else $db->prepare('REPLACE INTO settings (setting_key, setting_value) VALUES (?, ?)')->execute([$key, $value]);
                }
            }
        });
    }
    $before = [];
    foreach ($values as $key => $value) {
        $st = $db->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
        $st->execute([$key]);
        $before[$key] = $st->fetchColumn();
        App\Models\Setting::set($key, $value);
    }
    $stack[] = $before;
}

// Tes ditulis untuk mode bawaan: banyak campaign, satu per akun.
test_settings(['campaign_mode' => 'one', 'register_open' => '1', 'maintenance' => '0', 'insight_open' => '1', 'withdraw_open' => '1', 'public_campaigns' => '1', 'seo_index' => '1']);
