<?php
/* ==========================================================================
   api/books.php   GET   search, filter and page through the catalogue
   --------------------------------------------------------------------------
   Query string (all optional):
     q         words to search for in title, author, genre, series and description
               (each word must match the START of a word: "sci" finds "Science Fiction",
               "war" does NOT find "dwarves"; several words = all must match)
     genre     exact genre,  e.g. ?genre=Fantasy
     author    exact author, e.g. ?author=Frank%20Herbert
     series    exact series, e.g. ?series=Dune
     page      page number, 1 or more                (default 1)
     per_page  books per page, 1-50                  (default 12)
   Filters can be combined:  ?genre=Fantasy&q=wizard&page=1

   Success 200 : { "ok": true,
                   "books": [ {id,title,author,genre,series,description,pages,price,color,cover,cover_img,rating,num_ratings}, ... ],
                   "page": 1, "per_page": 12, "total": 2000, "total_pages": 167 }
                 (a page past the end gives "books": [] - not an error)
   Errors  422 : a parameter is invalid (error.fields says which)

   Every user value goes into the SQL as a ? parameter - never into the text.
   The only things written into the SQL text are the fixed column names below.
   ========================================================================== */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/json.php';
require_once __DIR__ . '/../includes/validate.php';

api_bootstrap();
require_method('GET');

$errors = [];
$where  = [];     // pieces of the WHERE clause, joined with AND at the end
$params = [];     // the values for the ? marks, in the same order

// ---- exact filters ------------------------------------------------------------
// The column names come from this fixed list (never from the visitor), so writing
// them into the SQL is safe. The VALUES are still bound as parameters.
foreach (['genre', 'author', 'series'] as $column) {
    if (!isset($_GET[$column]) || $_GET[$column] === '') {
        continue;
    }
    if (!is_string($_GET[$column]) || strlen($_GET[$column]) > 200) {
        $errors[$column] = "Invalid $column.";
        continue;
    }
    $where[]  = "$column = ?";
    $params[] = $_GET[$column];
}

// ---- text search ---------------------------------------------------------------
$q = $_GET['q'] ?? '';
if (!is_string($q) || strlen($q) > 100) {
    $errors['q'] = 'Search text must be at most 100 characters.';
} elseif (trim($q) !== '') {
    // Split into words made ONLY of letters and digits (so no LIKE wildcards such as % or _
    // can reach the query), lower-case them, ignore 1-letter words, keep at most 5.
    $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $words = array_slice(array_filter($words, fn(string $w): bool => mb_strlen($w) >= 2), 0, 5);

    foreach ($words as $word) {
        // One word must be found at the START of a word in at least ONE of these columns:
        //   column LIKE 'word%'   -> the text starts with the word
        //   column LIKE '% word%' -> the word follows a space
        $anyColumn = [];
        foreach (['title', 'author', 'genre', 'series', 'description'] as $column) {
            $anyColumn[] = "$column LIKE ? OR $column LIKE ?";
            $params[]    = $word . '%';
            $params[]    = '% ' . $word . '%';
        }
        $where[] = '(' . implode(' OR ', $anyColumn) . ')';
    }
}

// ---- paging ---------------------------------------------------------------------
$page    = 1;
$perPage = 12;
if (isset($_GET['page'])) {
    $page = validate_int_param($_GET['page'], 1, 100000);
    if ($page === null) {
        $errors['page'] = 'page must be a whole number of 1 or more.';
    }
}
if (isset($_GET['per_page'])) {
    $perPage = validate_int_param($_GET['per_page'], 1, 50);
    if ($perPage === null) {
        $errors['per_page'] = 'per_page must be a whole number from 1 to 50.';
    }
}

if ($errors !== []) {
    json_error(422, 'validation', 'Some parameters are not valid.', $errors);
}

// ---- run the two queries ---------------------------------------------------------
$whereSql = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);

// 1) how many books match in total (for the page numbers)
$total = (int) db_query("SELECT COUNT(*) FROM books $whereSql", $params)->fetchColumn();

// 2) only the books of the requested page
$rows = db_query(
    'SELECT ' . book_columns() . " FROM books $whereSql
     ORDER BY title COLLATE NOCASE, id
     LIMIT ? OFFSET ?",
    array_merge($params, [$perPage, ($page - 1) * $perPage])
)->fetchAll();

json_ok([
    'books'       => array_map('format_book', $rows),
    'page'        => $page,
    'per_page'    => $perPage,
    'total'       => $total,
    'total_pages' => (int) ceil($total / $perPage),
]);
