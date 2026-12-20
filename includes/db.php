<?php
/* ==========================================================================
   includes/db.php - the ONE place that talks to the SQLite database
   --------------------------------------------------------------------------
   Every endpoint does   require_once __DIR__ . '/../includes/db.php';
   (auth.php already includes it) and then uses:

     db()                         the PDO connection (created once per request)
     db_query($sql, $params)      run a PREPARED statement, get a PDOStatement
     book_columns($alias)         the column list for a book row
     format_book($row)            turns a database row into the JSON shape

   Why PDO + prepared statements?
     User input is NEVER glued into the SQL text. It is sent separately as
     "parameters" (the ? marks), so the database treats it as data, not as SQL.
     That is what stops SQL injection.
   ========================================================================== */

declare(strict_types=1);

/**
 * Opens (once) and returns the database connection.
 *
 * Targets : the file data/shelfwise.db (or the path in the SHELFWISE_DB
 *           environment variable - the tests use this).
 * Affects : turns ON foreign keys and a busy timeout for this connection.
 * Outcome : a PDO object that throws exceptions on any SQL error.
 */
function db(): PDO
{
    static $pdo = null;          // "static" = remembered between calls in the same request
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $path = getenv('SHELFWISE_DB') ?: dirname(__DIR__) . '/data/shelfwise.db';

    // Without this check SQLite would silently create an EMPTY database file
    // and every query would fail with a confusing "no such table".
    if (!is_file($path)) {
        throw new RuntimeException("Database file not found: $path (place shelfwise.db inside data/)");
    }

    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // errors become exceptions, never silent
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,         // rows come back as ['title' => '...']
        PDO::ATTR_EMULATE_PREPARES   => false,                    // real prepared statements (safer)
        PDO::ATTR_TIMEOUT            => 5,                        // wait up to 5 s if the file is busy
    ]);

    // SQLite ignores FOREIGN KEY rules unless this is switched on, and it must be
    // switched on for EVERY new connection (it is not stored in the file).
    $pdo->exec('PRAGMA foreign_keys = ON');
    if ((int) $pdo->query('PRAGMA foreign_keys')->fetchColumn() !== 1) {
        throw new RuntimeException('Could not enable SQLite foreign keys.');
    }

    return $pdo;
}

/**
 * Runs one prepared statement.
 *
 * @param string $sql    SQL with ? placeholders, e.g. 'SELECT * FROM books WHERE id = ?'
 * @param array  $params values for the ? marks, in order. Integers are bound as
 *                       integers (needed for LIMIT/OFFSET), everything else as text.
 * @return PDOStatement  call ->fetch() for one row, ->fetchAll() for all rows,
 *                       ->fetchColumn() for a single value, ->rowCount() after INSERT/DELETE.
 */
function db_query(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    foreach (array_values($params) as $i => $value) {
        $stmt->bindValue($i + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->execute();
    return $stmt;
}

/**
 * The columns of a book, optionally with a table alias: book_columns('b') -> 'b.id, b.title, ...'
 * (Listing columns explicitly means a new column in the table can never leak by accident.)
 */
function book_columns(string $alias = ''): string
{
    $prefix  = $alias === '' ? '' : $alias . '.';
    $columns = ['id', 'title', 'author', 'genre', 'series', 'description', 'pages', 'price', 'cover',
                'cover_img', 'rating', 'num_ratings'];
    return implode(', ', array_map(fn(string $c): string => $prefix . $c, $columns));
}

/**
 * Turns a database row into the JSON object the front end receives.
 * Database values can come back as text, so numbers are cast to real numbers:
 * "412" -> 412 (the front end can then do price.toFixed(2) safely).
 */
function format_book(array $row): array
{
    $cover = (string) ($row['cover'] ?? $row['color'] ?? '#3f7cac');
    return [
        'id'          => (string) $row['id'],
        'title'       => (string) $row['title'],
        'author'      => (string) $row['author'],
        'genre'       => (string) $row['genre'],
        'series'      => (string) $row['series'],
        'description' => (string) $row['description'],
        'pages'       => (int) $row['pages'],
        'price'       => (float) $row['price'],
        'cover'       => $cover,                             // colour fallback, e.g. "#3f7cac"
        'color'       => $cover,                             // alias for compatibility
        'cover_img'   => (string) ($row['cover_img'] ?? ''), // real cover image URL ('' if none)
        'rating'      => isset($row['rating']) ? (float) $row['rating'] : null,
        'num_ratings' => (int) ($row['num_ratings'] ?? 0),
    ];
}
