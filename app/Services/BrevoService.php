<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Response;
use Throwable;

class BrevoService
{
    private const API_URL = 'https://api.brevo.com/v3/smtp/email';

    /**
     * Mengirim email transaksional via Brevo API v3.
     */
    public static function send(string $toEmail, string $toName, string $subject, string $htmlContent): array
    {
        $apiKey = SettingsService::get('brevo_api_key');
        $senderEmail = SettingsService::get('brevo_sender_email');
        $senderName = SettingsService::get('brevo_sender_name') ?: 'ERP MNA';

        if (empty($apiKey) || empty($senderEmail)) {
            Logger::brevo('WARNING', 'Gagal kirim email: Brevo API Key atau email pengirim belum diatur.', ['to' => $toEmail]);
            return ['ok' => false, 'message' => 'Konfigurasi Brevo belum lengkap pada sistem.'];
        }

        $payload = [
            'sender'      => ['name' => $senderName, 'email' => $senderEmail],
            'to'          => [['email' => $toEmail, 'name' => $toName]],
            'subject'     => $subject,
            'htmlContent' => $htmlContent,
        ];

        $ch = curl_init(self::API_URL);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER     => [
                'accept: application/json',
                'api-key: ' . $apiKey,
                'content-type: application/json',
            ],
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);

        $response = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError !== '') {
            Logger::brevo('ERROR', 'Koneksi cURL Brevo gagal: ' . $curlError, ['to' => $toEmail]);
            return ['ok' => false, 'message' => 'Gagal menghubungi server email Brevo: ' . $curlError];
        }

        $resData = json_decode((string) $response, true);

        if ($httpCode >= 200 && $httpCode < 300) {
            Logger::brevo('INFO', 'Email berhasil terkirim via Brevo.', [
                'to'         => $toEmail,
                'message_id' => $resData['messageId'] ?? null,
            ]);
            return ['ok' => true, 'message' => 'Email berhasil dikirim.', 'message_id' => $resData['messageId'] ?? null];
        }

        $errMessage = $resData['message'] ?? 'Respon error dari Brevo (HTTP ' . $httpCode . ')';
        Logger::brevo('ERROR', 'Brevo API merespon error: ' . $errMessage, ['code' => $httpCode, 'response' => $resData]);
        return ['ok' => false, 'message' => $errMessage];
    }

    /**
     * Membuat token reset password dan mengirimkannya ke email user.
     */
    public static function sendPasswordReset(string $email): array
    {
        $db = Database::getInstance();
        $user = $db->fetch('SELECT id, name, email FROM users WHERE email = :email AND is_active = 1 AND deleted_at IS NULL LIMIT 1', [
            'email' => strtolower(trim($email)),
        ]);

        if ($user === null) {
            // Hindari user enumeration: kembalikan sukses meski email tidak ada
            return ['ok' => true, 'message' => 'Jika email terdaftar, tautan reset password telah dikirim ke kotak masuk Anda.'];
        }

        // Generate token kriptografi acak 64 char hex
        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);

        $ttlMinutes = 30;
        $expiresAt = date('Y-m-d H:i:s', time() + ($ttlMinutes * 60));

        $db->execute('DELETE FROM password_resets WHERE user_id = :uid', ['uid' => $user['id']]);
        $db->execute(
            'INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (:uid, :th, :exp)',
            ['uid' => $user['id'], 'th' => $tokenHash, 'exp' => $expiresAt]
        );

        $baseUrl = SettingsService::get('app_url') ?: Response::basePath();
        $resetUrl = rtrim($baseUrl, '/') . '/reset-password.php?token=' . $rawToken;

        $subject = 'Instruksi Reset Password Akun ERP MNA';
        $html = sprintf(
            '<div style="font-family:sans-serif;max-width:540px;margin:auto;padding:24px;border:1px solid #e2e8f0;border-radius:12px;background:#ffffff;">
                <h2 style="color:#2563eb;margin-top:0;">Permintaan Reset Password</h2>
                <p>Halo <strong>%s</strong>,</p>
                <p>Kami menerima permintaan untuk mereset kata sandi akun ERP MNA Anda. Klik tombol di bawah ini untuk membuat kata sandi baru:</p>
                <div style="text-align:center;margin:30px 0;">
                    <a href="%s" style="background:#2563eb;color:#ffffff;text-decoration:none;padding:12px 24px;border-radius:8px;font-weight:bold;display:inline-block;">Reset Password Sekarang</a>
                </div>
                <p style="font-size:13px;color:#64748b;">Tautan ini berlaku selama <strong>%d menit</strong>. Jika Anda tidak meminta reset kata sandi, abaikan email ini.</p>
                <hr style="border:none;border-top:1px solid #e2e8f0;margin:20px 0;">
                <p style="font-size:11px;color:#94a3b8;">Sistem ERP MNA — Email ini dikirim secara otomatis.</p>
            </div>',
            htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($resetUrl, ENT_QUOTES, 'UTF-8'),
            $ttlMinutes
        );

        return self::send($user['email'], $user['name'], $subject, $html);
    }
}