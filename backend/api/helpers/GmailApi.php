<?php

use PHPMailer\PHPMailer\PHPMailer;

final class GmailApi {
    public static function send(PHPMailer $mail): bool {
        $credentials = [
            'client_id' => getenv('GOOGLE_CLIENT_ID'),
            'client_secret' => getenv('GOOGLE_CLIENT_SECRET'),
            'refresh_token' => getenv('GOOGLE_REFRESH_TOKEN'),
            'grant_type' => 'refresh_token',
        ];
        if (in_array(false, $credentials, true) || in_array('', $credentials, true)) {
            throw new RuntimeException('Missing Gmail OAuth configuration');
        }
        $token = self::post('https://oauth2.googleapis.com/token',
            ['Content-Type: application/x-www-form-urlencoded'], http_build_query($credentials));
        if (empty($token['access_token'])) {
            throw new RuntimeException('Google returned no access token');
        }

        $mail->preSend();
        $raw = rtrim(strtr(base64_encode($mail->getSentMIMEMessage()), '+/', '-_'), '=');
        $message = self::post('https://gmail.googleapis.com/gmail/v1/users/me/messages/send',
            ['Content-Type: application/json', 'Authorization: Bearer ' . $token['access_token']],
            json_encode(['raw' => $raw], JSON_THROW_ON_ERROR));
        return !empty($message['id']);
    }

    private static function post(string $url, array $headers, string $body): array {
        $request = curl_init($url);
        curl_setopt_array($request, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
        ]);
        $response = curl_exec($request);
        $status = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
        if ($response === false || $status < 200 || $status >= 300) {
            throw new RuntimeException(parse_url($url, PHP_URL_HOST) . ' returned HTTP ' . $status);
        }
        return json_decode($response, true, 512, JSON_THROW_ON_ERROR);
    }
}
