<?php
/* ==========================================================================
   api/facets.php   GET   all genres, authors and series      (an EXTRA endpoint, for Person C)
   --------------------------------------------------------------------------
   Why it exists: the Phase 1 search box suggested every author / genre / series,
   which it could do because ALL books were in the browser. With paging the browser
   only holds one page, so it asks the server for these lists instead.

   Success 200 : { "ok": true,
                   "genres":  ["Classics", "Fantasy", ...],
                   "authors": ["Agatha Christie", ...],
                   "series":  ["Dune", "Earthsea", ...] }     (sorted, no empty values)
   ========================================================================== */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/json.php';

api_bootstrap();
require_method('GET');

// The column names are written here by us (not taken from the request), so this is safe.
$distinct = function (string $column): array {
    return db_query(
        "SELECT DISTINCT $column FROM books WHERE $column <> '' ORDER BY $column COLLATE NOCASE"
    )->fetchAll(PDO::FETCH_COLUMN);
};

json_ok([
    'genres'  => $distinct('genre'),
    'authors' => $distinct('author'),
    'series'  => $distinct('series'),
]);
