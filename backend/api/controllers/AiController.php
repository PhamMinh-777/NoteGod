<?php
/**
 * AI Controller
 * Standalone controller for LLM-powered features (AI Summary).
 */

require_once __DIR__ . '/../helpers/Response.php';
require_once __DIR__ . '/../helpers/Auth.php';
require_once __DIR__ . '/../helpers/GeminiClient.php';

class AiController {
    private const MIN_WORDS = 15;

    /** POST /api/ai/summarize */
    public static function summarize(): void {
        Auth::requireAuth();

        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            Response::error('Invalid JSON request body.', 400);
        }

        $title = trim((string) ($input['title'] ?? ''));
        $text = trim((string) ($input['text'] ?? ''));

        $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if ($text === '' || !is_array($words) || count($words) < self::MIN_WORDS) {
            Response::error('Note is too short to summarize. Write at least ' . self::MIN_WORDS . ' words.', 422);
        }

        $result = GeminiClient::summarize($title, $text);
        if (!$result['ok']) {
            Response::error($result['error'], $result['status']);
        }

        Response::json(['summary' => $result['summary']]);
    }
}
