<?php
/* ==========================================================================
   api/library.php   the logged-in user's saved books      (login required)
   --------------------------------------------------------------------------
   GET     list the saved books, in the order they were saved
           -> { "ok": true, "books": [ {...book...}, ... ], "ids": ["dune", ...], "count": 2 }
              ("ids" lets the front end mark the Save buttons without searching "books")

   POST    save a book          body: { "book_id": "dune" }
           -> 201 { "ok": true, "saved": true,  "already_saved": false, "count": 3 }
              200 when it was already saved (saving twice is harmless)

   DELETE  remove a book        body: { "book_id": "dune" }   or   ?book_id=dune
           -> 200 { "ok": true, "saved": false, "removed": true, "count": 2 }
              (removed is false when it was not saved; still 200)

   Errors  401 not logged in · 404 no such book · 422 book_id invalid · 405 other methods

   Every query includes "WHERE user_id = <the logged-in user>", and the user id
   comes from the SESSION, never from the request. So nobody can read or change
   another user's library by editing a number in the URL.
   ========================================================================== */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validate.php';

api_bootstrap();
$method = require_method('GET', 'POST', 'DELETE');

if ($method !== 'GET') {
    require_same_origin();       // POST and DELETE change data
}
$user   = require_login();       // 401 if nobody is logged in
$userId = $user['id'];

/** Number of books this user has saved. */
function library_count(int $userId): int
{
    return (int) db_query('SELECT COUNT(*) FROM library WHERE user_id = ?', [$userId])->fetchColumn();
}

// ---- GET: the whole library ---------------------------------------------------------
if ($method === 'GET') {
    $rows = db_query(
        'SELECT ' . book_columns('b') . '
         FROM library l
         JOIN books b ON b.id = l.book_id
         WHERE l.user_id = ?
         ORDER BY l.added_at, l.rowid',
        [$userId]
    )->fetchAll();

    $books = array_map('format_book', $rows);
    json_ok([
        'books' => $books,
        'ids'   => array_column($books, 'id'),
        'count' => count($books),
    ]);
}

// ---- POST and DELETE need a book id ----------------------------------------------------
if ($method === 'DELETE' && isset($_GET['book_id'])) {
    $bookId = $_GET['book_id'];                       // DELETE may carry the id in the URL
} else {
    $bookId = read_json_body()['book_id'] ?? null;    // otherwise in the JSON body
}

$problem = validate_book_id($bookId);
if ($problem !== null) {
    json_error(422, 'validation', $problem, ['book_id' => $problem]);
}

// ---- POST: save a book --------------------------------------------------------------------
if ($method === 'POST') {
    $exists = db_query('SELECT 1 FROM books WHERE id = ?', [$bookId])->fetchColumn();
    if (!$exists) {
        json_error(404, 'not_found', 'We could not find that book.');
    }

    // INSERT OR IGNORE: if (user_id, book_id) already exists, nothing happens
    // (the PRIMARY KEY would otherwise raise an error).
    $inserted = db_query(
        'INSERT OR IGNORE INTO library (user_id, book_id) VALUES (?, ?)',
        [$userId, $bookId]
    )->rowCount() === 1;

    json_ok([
        'saved'         => true,
        'already_saved' => !$inserted,
        'count'         => library_count($userId),
    ], $inserted ? 201 : 200);
}

// ---- DELETE: remove a book ------------------------------------------------------------------
$removed = db_query(
    'DELETE FROM library WHERE user_id = ? AND book_id = ?',
    [$userId, $bookId]
)->rowCount() === 1;

json_ok([
    'saved'   => false,
    'removed' => $removed,
    'count'   => library_count($userId),
]);
