<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Http;
use App\Models\Setting;

/**
 * Balasan Asisten AI lewat API yang kompatibel dengan OpenAI (chat completions).
 * Pengetahuannya hanya panduan dan tanya jawab situs; data saldo dan akun tidak dikirim.
 */
final class ChatAi
{
    /** @param ?\Closure $fake untuk tes: menerima pesan, mengembalikan teks balasan */
    public static ?\Closure $fake = null;

    public static function reply(int $sessionId, ?string $note = null): string
    {
        $session = LiveChat::find($sessionId);
        $st = Database::pdo()->prepare("SELECT sender, message FROM chat_messages WHERE session_id = ? AND sender IN ('user', 'ai', 'admin') AND message <> '' ORDER BY id DESC LIMIT 20");
        $st->execute([$sessionId]);
        $messages = [['role' => 'system', 'content' => self::system($session['name'] ?? '')]];
        foreach (array_reverse($st->fetchAll()) as $row) {
            $messages[] = ['role' => $row['sender'] === 'user' ? 'user' : 'assistant', 'content' => mb_substr($row['message'], 0, 2000)];
        }
        if ($note !== null) $messages[] = ['role' => 'user', 'content' => $note];
        if (self::$fake) return (self::$fake)($messages);
        return self::call($messages);
    }

    private static function system(string $name): string
    {
        $site = Setting::str('site_name');
        $prompt = str_replace('{situs}', $site, Setting::str('ai_system_prompt'));
        $faq = implode("\n", array_map(static fn (array $r): string => "T: {$r[0]}\nJ: {$r[1]}", Seo::faq()));
        $guide = mb_substr(Setting::str('guide_text'), 0, 6000);
        $first = trim(explode(' ', $name)[0] ?? '');
        return $prompt
            . "\n\nWaktu server: " . date('d/m/Y H:i') . ' WIB.'
            . ($first !== '' ? "\nNama depan user: $first." : '')
            . "\nJangan mengarang angka saldo, fee, atau status akun. Untuk hal itu arahkan user ke halaman terkait atau ke Mode Admin."
            . "\n\nPANDUAN SITUS:\n$guide\n\nTANYA JAWAB:\n$faq";
    }

    private static function call(array $messages): string
    {
        $key = Setting::secret('ai_api_key');
        if ($key === '') return 'Maaf, Asisten AI sedang tidak tersedia. Silakan beralih ke Mode Admin.';
        $curl = curl_init(rtrim(Setting::str('ai_base_url'), '/') . '/chat/completions');
        curl_setopt_array($curl, Http::curlHttpsOnly() + [
            CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 40,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $key],
            CURLOPT_POSTFIELDS => json_encode(['model' => Setting::str('ai_model'), 'messages' => $messages, 'max_tokens' => 600, 'temperature' => 0.6], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
        $body = curl_exec($curl);
        $code = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $data = is_string($body) ? json_decode($body, true) : null;
        $text = is_array($data) ? trim((string) ($data['choices'][0]['message']['content'] ?? '')) : '';
        if ($code !== 200 || $text === '') {
            // Hanya kode dan jenis error; kunci API tidak pernah ditulis ke log.
            error_log('Asisten AI gagal: HTTP ' . $code . ' ' . (is_array($data) ? mb_substr((string) ($data['error']['type'] ?? $data['error']['code'] ?? ''), 0, 60) : curl_error($curl)));
            return 'Maaf, Asisten AI sedang sibuk. Coba lagi sebentar, atau beralih ke Mode Admin.';
        }
        return mb_substr($text, 0, 4000);
    }
}
