<?php
/* ==========================================================================
   api/ask.php   POST   Ask AI book recommendations (Groq)
   --------------------------------------------------------------------------
   Request : { "query": "I want a dark fantasy with magic school" }
   Success : { "ok": true, "answer": "...", "books": [ ...book objects... ] }
   Errors  : 400/405/415/422 validation, 500/502 server/upstream issues
   ========================================================================== */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/json.php';

api_bootstrap();
require_method('POST');
require_same_origin();

/**
 * Loads KEY=VALUE lines from V2/.env when not already set in the environment.
 * Values may be quoted with single or double quotes.
 */
function load_env_file(string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        return;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$name, $value] = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value);
        if ($name === '') {
            continue;
        }
        if ((str_starts_with($value, '"') && str_ends_with($value, '"')) ||
            (str_starts_with($value, "'") && str_ends_with($value, "'"))) {
            $value = substr($value, 1, -1);
        }
        putenv($name . '=' . $value);
        $_ENV[$name] = $value;
    }
}

function tokenize_query(string $query): array
{
    $parts = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $stop = ['a','an','the','and','or','but','to','of','in','on','for','with','about','i','me','my','want','like','looking','book','books','read','something','that','is','it','by','from'];
    $words = [];
    foreach ($parts as $part) {
        if (mb_strlen($part) < 3 || in_array($part, $stop, true)) {
            continue;
        }
        $words[$part] = true;
    }
    return array_slice(array_keys($words), 0, 6);
}

function fetch_books_by_words(array $words, int $limit): array
{
    if ($words === []) {
        return [];
    }
    $where = [];
    $params = [];
    foreach ($words as $word) {
        $cols = [];
        foreach (['title', 'author', 'genre', 'series', 'description'] as $column) {
            $cols[] = "$column LIKE ? OR $column LIKE ?";
            $params[] = $word . '%';
            $params[] = '% ' . $word . '%';
        }
        $where[] = '(' . implode(' OR ', $cols) . ')';
    }
    $sql = 'SELECT ' . book_columns() . ' FROM books WHERE ' . implode(' OR ', $where)
         . ' ORDER BY rating DESC, num_ratings DESC, title COLLATE NOCASE LIMIT ?';
    $params[] = $limit;
    return db_query($sql, $params)->fetchAll();
}

function fetch_fallback_books(int $limit): array
{
    return db_query(
        'SELECT ' . book_columns() . ' FROM books ORDER BY rating DESC, num_ratings DESC, title COLLATE NOCASE LIMIT ?',
        [$limit]
    )->fetchAll();
}

function book_prompt_line(array $book): string
{
    $rating = isset($book['rating']) ? number_format((float)$book['rating'], 2) . '/5' : 'unrated';
    $series = trim((string)($book['series'] ?? ''));
    $seriesText = $series !== '' ? '; series: ' . $series : '';
    $desc = trim((string)($book['description'] ?? ''));
    if (mb_strlen($desc) > 180) {
        $desc = mb_substr($desc, 0, 177) . '...';
    }
    return '- ' . $book['title'] . ' by ' . $book['author']
        . ' (' . $book['genre'] . $seriesText . '; rating: ' . $rating . '; id: ' . $book['id'] . ')'
        . ($desc !== '' ? ': ' . $desc : '');
}

$body = read_json_body();
$query = $body['query'] ?? null;
if (!is_string($query) || trim($query) === '') {
    json_error(422, 'validation', 'Please enter a question or description.', ['query' => 'Query is required.']);
}
$query = trim($query);
if (mb_strlen($query) > 500) {
    json_error(422, 'validation', 'Your request is too long.', ['query' => 'Please keep your request under 500 characters.']);
}

load_env_file(dirname(__DIR__) . '/.env');
$apiKey = getenv('GROQ_API_KEY') ?: ($_ENV['GROQ_API_KEY'] ?? '');
if (!is_string($apiKey) || trim($apiKey) === '') {
    json_error(500, 'server_error', 'Ask AI is not configured yet. Add GROQ_API_KEY to V2/.env.');
}
$apiKey = trim($apiKey);

$model = getenv('GROQ_MODEL') ?: ($_ENV['GROQ_MODEL'] ?? 'llama-3.3-70b-versatile');
if (!is_string($model) || trim($model) === '') {
    $model = 'llama-3.3-70b-versatile';
}
$model = trim($model);

$words = tokenize_query($query);
$rows = fetch_books_by_words($words, 8);
if ($rows === []) {
    $rows = fetch_fallback_books(6);
}
$books = array_map('format_book', $rows);

$catalog = implode("\n", array_map('book_prompt_line', $books));
$messages = [
    [
        'role' => 'system',
        'content' => "You are Shelfwise's book assistant. Recommend books using only the catalog candidates provided. "
            . "Be concise (2-5 short sentences), friendly, and explain why the picks fit the user's request. "
            . "If the request is vague, suggest 2-3 good starting options from the candidates. "
            . "Do not invent books, authors, or facts not present in the candidates."
    ],
    [
        'role' => 'user',
        'content' => "User request:\n" . $query . "\n\nCatalog candidates:\n" . $catalog
    ],
];

$payload = json_encode([
    'model' => $model,
    'messages' => $messages,
    'temperature' => 0.4,
    'max_tokens' => 350,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

function extract_groq_answer(mixed $decoded): ?string
{
    if (!is_array($decoded)) {
        return null;
    }
    $message = $decoded['choices'][0]['message'] ?? null;
    if (!is_array($message)) {
        return null;
    }
    $content = $message['content'] ?? null;
    if (is_string($content) && trim($content) !== '') {
        return trim($content);
    }
    if (is_array($content)) {
        $parts = [];
        foreach ($content as $part) {
            if (is_string($part)) {
                $parts[] = $part;
            } elseif (is_array($part) && is_string($part['text'] ?? null)) {
                $parts[] = $part['text'];
            }
        }
        $joined = trim(implode("\n", $parts));
        if ($joined !== '') {
            return $joined;
        }
    }
    // Some models may return only a reasoning field when token budget is tight.
    $reasoning = $message['reasoning'] ?? null;
    if (is_string($reasoning) && trim($reasoning) !== '') {
        $clean = trim(preg_replace('/\s+/', ' ', $reasoning) ?? $reasoning);
        if (mb_strlen($clean) > 300) {
            $clean = mb_substr($clean, 0, 297) . '...';
        }
        return $clean;
    }
    return null;
}

function call_groq(string $apiKey, string $payload): array
{
    if (function_exists('curl_init')) {
        $ch = curl_init('https://api.groq.com/openai/v1/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $apiKey,
            ],
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_TIMEOUT => 20,
        ]);
        $responseBody = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);
        if ($responseBody === false) {
            return [0, null, 'Request failed: ' . $curlErr];
        }
        return [$status, json_decode($responseBody, true), null];
    }

    $context = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nAuthorization: Bearer " . $apiKey . "\r\n",
            'content' => $payload,
            'timeout' => 20,
            'ignore_errors' => true,
        ],
    ]);
    $responseBody = @file_get_contents('https://api.groq.com/openai/v1/chat/completions', false, $context);
    $statusLine = $http_response_header[0] ?? '';
    preg_match('/\s(\d{3})\s/', $statusLine, $m);
    $status = isset($m[1]) ? (int)$m[1] : 0;
    if ($responseBody === false) {
        return [0, null, 'Request failed.'];
    }
    return [$status, json_decode($responseBody, true), $statusLine];
}

$answer = null;
$errorDetail = null;
$modelsToTry = [$model];
foreach (['qwen/qwen3.8-27b', 'openai/gpt-oss-20b', 'openai/gpt-oss-120b'] as $fallbackModel) {
    if (!in_array($fallbackModel, $modelsToTry, true)) {
        $modelsToTry[] = $fallbackModel;
    }
}

foreach ($modelsToTry as $index => $modelName) {
    $payload = json_encode([
        'model' => $modelName,
        'messages' => $messages,
        'temperature' => 0.4,
        'max_tokens' => 350,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    [$status, $decoded, $transportError] = call_groq($apiKey, $payload);
    if ($transportError !== null && $status === 0) {
        $errorDetail = $transportError;
        break;
    }
    if ($status >= 200 && $status < 300) {
        $answer = extract_groq_answer($decoded);
        if ($answer !== null) {
            break;
        }
        $errorDetail = 'Empty model response from model ' . $modelName . '.';
        continue;
    }

    $errorDetail = is_array($decoded) ? ($decoded['error']['message'] ?? ('HTTP ' . $status)) : ('HTTP ' . $status);
    $code = is_array($decoded) ? ($decoded['error']['code'] ?? '') : '';
    $looksMissingModel = $status === 404 || $code === 'model_not_found' || stripos((string)$errorDetail, 'does not exist') !== false;
    if (!$looksMissingModel) {
        break;
    }
}

if ($answer === null) {
    error_log('[shelfwise] ask.php Groq error: ' . (string)$errorDetail);
    $detail = (string)$errorDetail;
    if (stripos($detail, 'invalid api key') !== false || stripos($detail, 'invalid_api_key') !== false || $status === 401) {
        json_error(502, 'upstream_error', 'Invalid Groq API key. Check GROQ_API_KEY in V2/.env.');
    }
    if (stripos($detail, 'model') !== false && stripos($detail, 'does not exist') !== false) {
        json_error(502, 'upstream_error', 'Configured Groq model is unavailable. Set GROQ_MODEL in V2/.env to an available model.');
    }
    json_error(502, 'upstream_error', 'The AI service is unavailable right now. Please try again.');
}

json_ok([
    'answer' => $answer,
    'books' => $books,
    'query' => $query,
]);