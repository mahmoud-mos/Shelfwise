<?php
/* ==========================================================================
   api/book.php   GET   one book by id      e.g. api/book.php?id=dune
   --------------------------------------------------------------------------
   Success 200 : { "ok": true, "book": { id, title, author, genre, series, description, pages, price, color, cover, cover_img, rating, num_ratings } }
   Errors  422 : id missing or not valid (letters, digits, ".", "-" and "_" only)
           404 : no book with that id  -> book.html shows its "not found" message
   ========================================================================== */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/json.php';
require_once __DIR__ . '/../includes/validate.php';

api_bootstrap();
require_method('GET');

$id = $_GET['id'] ?? null;
$problem = validate_book_id($id);
if ($problem !== null) {
    json_error(422, 'validation', $problem, ['id' => $problem]);
}

$row = db_query('SELECT ' . book_columns() . ' FROM books WHERE id = ?', [$id])->fetch();
if (!$row) {
    json_error(404, 'not_found', 'We could not find that book.');
}

json_ok(['book' => format_book($row)]);
