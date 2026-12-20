<?php
/* ==========================================================================
   includes/json.php - everything an endpoint needs to speak JSON
   --------------------------------------------------------------------------
   Every API answer has the same shape, so the front end (Person C) can write
   ONE piece of code to handle all of them:

     success:  { "ok": true,  ...data }                       HTTP 200 / 201
     failure:  { "ok": false, "error": { "code": "...",       HTTP 4xx / 5xx
                                         "message": "...",
                                         "fields": { "email": "..." } } }   (fields only for validation errors)

   Typical endpoint:
       require_once __DIR__ . '/../includes/auth.php';   // (includes this file)
       api_bootstrap();               // headers + error handling
       require_method('POST');        // reject other HTTP methods with 405
       require_same_origin();         // block requests coming from other websites
       $in = read_json_body();        // the JSON the browser sent
       ...
       json_ok(['user' => $user]);    // or json_error(422, 'validation', '...', $fields)
   ========================================================================== */

declare(strict_types=1);

const MAX_BODY_BYTES = 10240;   // 10 KB is plenty for any request here

/**
 * Call first in every endpoint.
 * Affects : response headers, and how PHP errors are reported.
 * Outcome : the answer is always JSON, never an HTML error page, and PHP
 *           error details never reach the browser (they go to the server log).
 */
function api_bootstrap(): void
{
    ini_set('display_errors', '0');   // do not print PHP errors into the response
    ini_set('log_errors', '1');       // write them to the server log instead

    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');  // the browser must trust our Content-Type
    header('Cache-Control: no-store');          // never cache API answers (they depend on who is logged in)

    // A PHP warning/notice becomes an exception, so it ends in the handler below
    // instead of half-working. Deprecation notices are ignored.
    set_error_handler(function (int $no, string $message, string $file, int $line): bool {
        if (!(error_reporting() & $no) || ($no & (E_DEPRECATED | E_USER_DEPRECATED))) {
            return false;
        }
        throw new ErrorException($message, 0, $no, $file, $line);
    });

    // Any exception nobody caught (a database error, a bug...) lands here.
    // The real reason goes to the log; the visitor only sees a generic message.
    set_exception_handler(function (Throwable $e): void {
        error_log('[shelfwise] ' . get_class($e) . ': ' . $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ')');
        send_json(500, ['ok' => false, 'error' => [
            'code'    => 'server_error',
            'message' => 'Something went wrong on the server. Please try again.',
        ]]);
    });
}

/** Sends a JSON answer with a status code and stops the script. */
function send_json(int $status, array $payload): never
{
    http_response_code($status);
    echo json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION
    );
    exit;
}

/** Success answer: {"ok": true, ...$data}. */
function json_ok(array $data = [], int $status = 200): never
{
    send_json($status, ['ok' => true] + $data);
}

/**
 * Failure answer.
 * @param int    $status  HTTP status (400 bad request, 401 not logged in, 404 not found, 409 conflict, 422 invalid data...)
 * @param string $code    short machine-readable name the front end can switch on, e.g. "validation"
 * @param string $message a sentence a human can read
 * @param array  $fields  for validation errors: ["email" => "Enter a valid email.", ...]
 */
function json_error(int $status, string $code, string $message, array $fields = []): never
{
    $error = ['code' => $code, 'message' => $message];
    if ($fields !== []) {
        $error['fields'] = $fields;
    }
    send_json($status, ['ok' => false, 'error' => $error]);
}

/**
 * Allows only the listed HTTP methods, e.g. require_method('GET', 'POST').
 * Outcome : returns the method that was used, or answers 405 and stops.
 */
function require_method(string ...$allowed): string
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed));
        json_error(405, 'method_not_allowed', 'Use ' . implode(' or ', $allowed) . ' for this endpoint.');
    }
    return $method;
}

/**
 * CSRF protection for requests that CHANGE data (POST / DELETE).
 *
 * The attack: a visitor is logged in to Shelfwise, then opens an evil page that
 * silently sends a request to our API. The browser would attach the session
 * cookie. Defences used together:
 *   1. session cookie is SameSite=Lax (see auth.php) - not sent on cross-site POSTs;
 *   2. here: if the browser says the request comes from another site
 *      (Sec-Fetch-Site / Origin header), refuse it;
 *   3. read_json_body() demands Content-Type: application/json, which a plain
 *      HTML form cannot send.
 * Requests with no Origin header at all (curl, same-site page loads) pass.
 */
function require_same_origin(): void
{
    if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') {
        json_error(403, 'forbidden_origin', 'Cross-site requests are not allowed.');
    }

    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin === '') {
        return;
    }
    $parts      = parse_url($origin);
    $originHost = strtolower(($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : ''));
    $ourHost    = strtolower($_SERVER['HTTP_HOST'] ?? '');
    if ($originHost === '' || $originHost !== $ourHost) {
        json_error(403, 'forbidden_origin', 'This request came from a different website.');
    }
}

/**
 * Reads and checks the JSON body of a POST request.
 * Outcome : the body as an array, e.g. ["username" => "nour", "password" => "..."];
 *           an empty body gives []. A wrong content type (415), a too big body (413)
 *           or broken JSON (400) answers with an error and stops.
 */
function read_json_body(): array
{
    $type = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
    if (!str_starts_with($type, 'application/json')) {
        json_error(415, 'unsupported_media_type', 'Send the body as JSON with the header Content-Type: application/json.');
    }

    // Read at most MAX_BODY_BYTES + 1 bytes: enough to notice a body that is too big.
    $raw = file_get_contents('php://input', false, null, 0, MAX_BODY_BYTES + 1);
    if ($raw === false || strlen($raw) > MAX_BODY_BYTES) {
        json_error(413, 'body_too_large', 'The request body is too large.');
    }
    if (trim($raw) === '') {
        return [];
    }

    try {
        $data = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);   // depth limit 8
    } catch (JsonException) {
        json_error(400, 'bad_json', 'The request body is not valid JSON.');
    }

    // We want an object like {"a": 1}, not a list like [1, 2] or a bare number.
    if (!is_array($data) || ($data !== [] && array_is_list($data))) {
        json_error(400, 'bad_json', 'The JSON body must be an object, for example {"book_id": "dune"}.');
    }
    return $data;
}
