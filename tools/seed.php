<?php
/* ==========================================================================
   tools/seed.php - builds a ready-to-use data/shelfwise.db   (run from a terminal)
   --------------------------------------------------------------------------
   Usage (from the shelfwise-server folder):
       php tools/seed.php            create the database (refuses if it exists)
       php tools/seed.php --force    delete the old database and create it again

   What it does
     1. creates data/shelfwise.db and runs schema.sql  (the 4 tables)
     2. inserts the 16 sample books from tools/seed_books.json
        (the same books as the Phase 1 books.js)
     3. fills `neighbors` with a PLACEHOLDER similarity (same series = 3,
        same author = 2, same genre = 1 - the rule the Phase 1 front end used)

   This exists so Person B and Person C can start working on day 1.
   Person A's notebook will replace the `books` and `neighbors` data with the
   real thing; the rest of the server does not change.
   ========================================================================== */

declare(strict_types=1);

// This script must never be reachable from a browser.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root   = dirname(__DIR__);
$dbFile = getenv('SHELFWISE_DB') ?: $root . '/data/shelfwise.db';   // env var is used by tests/run_tests.sh
$force  = in_array('--force', $argv, true);

if (file_exists($dbFile)) {
    if (!$force) {
        fwrite(STDERR, "data/shelfwise.db already exists. Use --force to rebuild it.\n");
        exit(1);
    }
    unlink($dbFile);
}

if (!is_dir(dirname($dbFile))) {
    mkdir(dirname($dbFile), 0775, true);
}

$pdo = new PDO('sqlite:' . $dbFile, null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec('PRAGMA foreign_keys = ON');

// 1. the tables -------------------------------------------------------------
$pdo->exec(file_get_contents($root . '/schema.sql'));

// 2. the books --------------------------------------------------------------
$books = json_decode(file_get_contents(__DIR__ . '/seed_books.json'), true, 512, JSON_THROW_ON_ERROR);

$pdo->beginTransaction();   // one transaction = all or nothing, and much faster
$insert = $pdo->prepare(
    'INSERT INTO books (id, title, author, genre, series, description, pages, price, cover)
     VALUES (:id, :title, :author, :genre, :series, :description, :pages, :price, :cover)'
);
foreach ($books as $b) {
    $insert->execute($b);
}

// 3. placeholder neighbours ---------------------------------------------------
$insertN = $pdo->prepare('INSERT INTO neighbors (book_id, neighbor_id, score) VALUES (?, ?, ?)');
$pairs = 0;
foreach ($books as $a) {
    foreach ($books as $b) {
        if ($a['id'] === $b['id']) {
            continue;
        }
        $score = 0;
        if ($a['series'] !== '' && $a['series'] === $b['series']) {
            $score += 3;
        }
        if ($a['author'] === $b['author']) {
            $score += 2;
        }
        if ($a['genre'] === $b['genre']) {
            $score += 1;
        }
        if ($score > 0) {
            $insertN->execute([$a['id'], $b['id'], $score]);
            $pairs++;
        }
    }
}
$pdo->commit();

echo "Created $dbFile with " . count($books) . " books and $pairs neighbour rows.\n";
