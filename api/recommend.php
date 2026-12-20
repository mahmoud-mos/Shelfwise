<?php
/* ==========================================================================
   api/recommend.php   GET   recommendations for the logged-in user   (Person A)
   --------------------------------------------------------------------------
   Parameters : limit  (optional, 1-50, default 12)
   Success 200: { "ok": true, "saved_count": 3,
                  "books": [ { ...book fields..., "score": 1.2345, "reason": "Because you saved X" } ] }
                "books" is [] when the user has not saved anything yet.
   Errors     : 401 not_logged_in, 405 method_not_allowed, 422 validation

   How it works
     For every book the user saved, `neighbors` holds the 15 most similar books
     (TF-IDF cosine similarity from the notebook). We add up the scores of each
     candidate across ALL saved books, drop books that are already saved, and
     keep the highest totals. The saved book with the strongest single link to
     the candidate becomes the "Because you saved ..." reason.
   ========================================================================== */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';   // also loads db.php and json.php
require_once __DIR__ . '/../includes/validate.php';

api_bootstrap();
require_method('GET');
$user = require_login();

$limit = 12;
if (isset($_GET['limit'])) {
    $parsed = validate_int_param($_GET['limit'], 1, 50);
    if ($parsed === null) {
        json_error(422, 'validation', 'Invalid limit parameter.', ['limit' => 'Must be a whole number between 1 and 50.']);
    }
    $limit = $parsed;
}

$savedCount = (int) db_query('SELECT COUNT(*) FROM library WHERE user_id = ?', [$user['id']])->fetchColumn();
if ($savedCount === 0) {
    json_ok(['saved_count' => 0, 'books' => []]);
}

$rows = db_query(
    'SELECT ' . book_columns('b') . ',
            ROUND(SUM(n.score), 4) AS score,
            (SELECT src.title
               FROM library l2
               JOIN neighbors n2 ON n2.book_id = l2.book_id
               JOIN books src    ON src.id = l2.book_id
              WHERE l2.user_id = ? AND n2.neighbor_id = b.id
              ORDER BY n2.score DESC
              LIMIT 1) AS best_source_title
       FROM library l
       JOIN neighbors n ON n.book_id = l.book_id
       JOIN books b     ON b.id = n.neighbor_id
      WHERE l.user_id = ?
        AND n.neighbor_id NOT IN (SELECT book_id FROM library WHERE user_id = ?)
      GROUP BY b.id
      ORDER BY score DESC, b.title ASC
      LIMIT ?',
    [$user['id'], $user['id'], $user['id'], $limit]
)->fetchAll();

$books = array_map(static function (array $row): array {
    $book = format_book($row);
    $book['score']  = (float) $row['score'];
    $source         = (string) ($row['best_source_title'] ?? '');
    $book['reason'] = $source !== '' ? 'Because you saved ' . $source : 'Based on your saved library';
    return $book;
}, $rows);

json_ok(['saved_count' => $savedCount, 'books' => $books]);
