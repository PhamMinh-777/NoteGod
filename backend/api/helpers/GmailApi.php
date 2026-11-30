<?php

final class GmailApi {
    public static function send(string $to, string $subject, string $html, string $text): bool {
        $mime = self::buildMessage($to, $subject, $html, $text);
        $credentials = [
            'client_id' => getenv('GOOGLE_CLIENT_ID'),
            'client_secret' => getenv('GOOGLE_CLIENT_SECRET'),
            'refresh_token' => getenv('GOOGLE_REFRESH_TOKEN'),
            'grant_type' => 'refresh_token',
        ];
        if (in_array(false, $credentials, true) || in_array('', $credentials, true)) {
            return self::failure('oauth', 'missing_configuration');
        }
        $token = self::post('oauth', 'https://oauth2.googleapis.com/token',
            ['Content-Type: application/x-www-form-urlencoded'], http_build_query($credentials));
        if ($token === null) {
            return false;
        }
        if (empty($token['access_token']) || !is_string($token['access_token'])) {
            return self::failure('oauth', 'missing_access_token');
        }

        $raw = rtrim(strtr(base64_encode($mime), '+/', '-_'), '=');
        $message = self::post('gmail', 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send',
            ['Content-Type: application/json', 'Authorization: Bearer ' . $token['access_token']],
            json_encode(['raw' => $raw], JSON_THROW_ON_ERROR));
        if ($message === null) {
            return false;
        }
        return !empty($message['id']) || self::failure('gmail', 'missing_message_id');
    }

    private static function buildMessage(string $to, string $subject, string $html, string $text): string {
        $from = getenv('GMAIL_USER') ?: '';
        foreach ([$from, $to] as $address) {
            if (!filter_var($address, FILTER_VALIDATE_EMAIL) || strpbrk($address, "\r\n") !== false) {
                throw new InvalidArgumentException('Invalid sender or recipient address');
            }
        }

        $name = getenv('MAIL_FROM_NAME') ?: 'FinalNote';
        $boundary = 'finalnote_' . bin2hex(random_bytes(16));
        $lines = [
            'Date: ' . date(DATE_RFC2822),
            'From: =?UTF-8?B?' . base64_encode($name) . '?= <' . $from . '>',
            'To: <' . $to . '>',
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'MIME-Version: 1.0',
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            '',
        ];
        foreach (['plain' => $text, 'html' => $html] as $type => $body) {
            $lines[] = '--' . $boundary;
            $lines[] = 'Content-Type: text/' . $type . '; charset=UTF-8';
            $lines[] = 'Content-Transfer-Encoding: base64';
            $lines[] = '';
            $lines[] = rtrim(chunk_split(base64_encode($body), 76, "\r\n"));
        }
        $lines[] = '--' . $boundary . '--';
        return implode("\r\n", $lines) . "\r\n";
    }

    private static function failure(string $stage, string $reason, int $status = 0, int $curlError = 0): bool {
        error_log(json_encode(['event' => 'mail.delivery_failed', 'stage' => $stage, 'reason' => $reason,
            'http_status' => $status, 'curl_errno' => $curlError]));
        return false;
    }

    private static function post(string $stage, string $url, array $headers, string $body): ?array {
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
        if ($response === false) {
            self::failure($stage, 'network_error', $status, curl_errno($request));
            return null;
        }
        $data = json_decode($response, true);
        if ($status < 200 || $status >= 300) {
            $code = $data['error'] ?? null;
            if (is_array($code)) {
                $code = $code['status'] ?? null;
            }
            $known = ['invalid_grant', 'invalid_client', 'unauthorized_client', 'invalid_scope',
                'UNAUTHENTICATED', 'PERMISSION_DENIED', 'RESOURCE_EXHAUSTED', 'INVALID_ARGUMENT'];
            self::failure($stage, in_array($code, $known, true) ? $code : 'provider_error', $status);
            return null;
        }
        if (!is_array($data)) {
            self::failure($stage, 'invalid_response', $status);
            return null;
        }
        return $data;
    }
}
