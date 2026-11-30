<?php
/**
 * Google Gemini REST API client for note summarization.
 */

final class GeminiClient {
    private const DEFAULT_MODEL = 'gemini-2.5-flash';
    private const MAX_INPUT_CHARS = 12000;
    private const TIMEOUT_SECONDS = 25;

    /**
     * Summarize note content via Gemini generateContent API.
     * Returns ['ok' => true, 'summary' => string] on success,
     * or ['ok' => false, 'status' => int, 'error' => string] on failure.
     */
    public static function summarize(string $title, string $content): array {
        $apiKey = trim((string) (getenv('GEMINI_API_KEY') ?: ''));
        if ($apiKey === '') {
            error_log('GeminiClient: GEMINI_API_KEY is not configured');
            return [
                'ok'     => false,
                'status' => 503,
                'error'  => 'AI summary is not configured on the server.',
            ];
        }

        $model = trim((string) (getenv('GEMINI_MODEL') ?: self::DEFAULT_MODEL));
        if ($model === '' || !preg_match('/^[a-zA-Z0-9._-]+$/', $model)) {
            $model = self::DEFAULT_MODEL;
        }

        $cleanText = mb_substr(trim($content), 0, self::MAX_INPUT_CHARS);
        $cleanTitle = mb_substr(trim($title), 0, 200);
        $userPrompt = ($cleanTitle !== '' ? "Title: {$cleanTitle}\n\n" : '') . "Content:\n{$cleanText}";

        $payload = [
            'system_instruction' => [
                'parts' => [[
                    'text' => 'You are a concise note assistant. Summarize the user note clearly in 3-5 short bullet points (or 1-2 short sentences if the note is brief). Always reply in the same language as the note. Do not invent facts outside the note.'
                ]]
            ],
            'contents' => [[
                'parts' => [['text' => $userPrompt]]
            ]],
            'generationConfig' => [
                'temperature'     => 0.3,
                'maxOutputTokens' => 450,
            ],
        ];

        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => self::TIMEOUT_SECONDS,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'x-goog-api-key: ' . $apiKey,
            ],
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);

        $raw = curl_exec($ch);
        $httpStatus = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErrno = curl_errno($ch);
        curl_close($ch);

        if ($raw === false || $curlErrno !== 0) {
            error_log("GeminiClient curl error: errno={$curlErrno}");
            return [
                'ok'     => false,
                'status' => 502,
                'error'  => 'Could not reach the AI service. Please try again.',
            ];
        }

        if ($httpStatus === 429) {
            return [
                'ok'     => false,
                'status' => 429,
                'error'  => 'AI rate limit reached. Please wait a moment and try again.',
            ];
        }

        if ($httpStatus < 200 || $httpStatus >= 300) {
            error_log("GeminiClient HTTP {$httpStatus}: " . substr((string) $raw, 0, 300));
            return [
                'ok'     => false,
                'status' => 502,
                'error'  => 'AI service returned an unexpected error.',
            ];
        }

        $data = json_decode((string) $raw, true);
        $summary = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
        if (!is_string($summary) || trim($summary) === '') {
            error_log('GeminiClient: empty candidate response');
            return [
                'ok'     => false,
                'status' => 502,
                'error'  => 'AI could not generate a summary for this note.',
            ];
        }

        return [
            'ok'      => true,
            'summary' => trim($summary),
        ];
    }
}
