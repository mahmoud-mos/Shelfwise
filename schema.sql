-- ==========================================================================
-- schema.sql - the Shelfwise database (SQLite)
-- --------------------------------------------------------------------------
-- MERGED version: Person B's tables + Person A's extra book columns
-- (cover_img, rating, num_ratings). This is the single schema for the project;
-- the notebook (ML/recommender_local.ipynb) and tools/seed.php both build from it.
--
-- The four tables from the team plan:
--   users      who can log in
--   books      the catalogue
--   library    which user saved which book (many-to-many link table)
--   neighbors  for each book, similar books with a score (Person A's ML output)
--
-- IMPORTANT: SQLite does NOT enforce foreign keys unless you run
--   PRAGMA foreign_keys = ON;
-- on EVERY connection. includes/db.php does that. (Keep this in mind if you
-- open the file in a DB browser: turn "Foreign Keys" on there too.)
-- ==========================================================================

PRAGMA foreign_keys = ON;

-- --------------------------------------------------------------------------
-- users
--   username / email are UNIQUE and compared case-insensitively (NOCASE), so
--   "Nour" and "nour" cannot both register.
--   password_hash holds the output of PHP password_hash() - NEVER the password.
-- --------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    username      TEXT NOT NULL UNIQUE COLLATE NOCASE,
    email         TEXT NOT NULL UNIQUE COLLATE NOCASE,
    password_hash TEXT NOT NULL,
    created_at    TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- --------------------------------------------------------------------------
-- books
--   id     is a TEXT slug such as "dune" (this is what the Phase 1 front end
--          already uses in URLs: book.html?id=dune). If Person A prefers
--          integer ids that is fine: the PHP code treats ids as opaque
--          strings, but A, B and C must all use the SAME kind.
--   series is '' (empty text) for stand-alone books, like in books.js.
--   cover  is a CSS colour such as "#3f7cac" for now. Later it can hold an
--          image URL; the front end decides how to draw it.
-- --------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS books (
    id          TEXT PRIMARY KEY,
    title       TEXT NOT NULL,
    author      TEXT NOT NULL,
    genre       TEXT NOT NULL,
    series      TEXT NOT NULL DEFAULT '',
    description TEXT NOT NULL DEFAULT '',
    pages       INTEGER NOT NULL DEFAULT 0 CHECK (pages >= 0),
    price       REAL    NOT NULL DEFAULT 0 CHECK (price >= 0),
    cover       TEXT NOT NULL DEFAULT '#3f7cac',
    cover_img   TEXT NOT NULL DEFAULT '',     -- real cover image URL (Goodreads); '' = use the colour in `cover`
    rating      REAL CHECK (rating IS NULL OR (rating >= 0 AND rating <= 5)),  -- average rating, NULL = unknown
    num_ratings INTEGER NOT NULL DEFAULT 0 CHECK (num_ratings >= 0)
);

-- Indexes make the filters in api/books.php fast when there are many books.
CREATE INDEX IF NOT EXISTS idx_books_genre  ON books (genre);
CREATE INDEX IF NOT EXISTS idx_books_author ON books (author);
CREATE INDEX IF NOT EXISTS idx_books_series ON books (series);

-- --------------------------------------------------------------------------
-- library: one row = "this user saved this book"
--   PRIMARY KEY (user_id, book_id) means the same book cannot be saved twice.
--   ON DELETE CASCADE: deleting a user or a book also deletes its library rows.
--   added_at is an EXTRA column (not in the original plan) so the library can
--   be shown in the order the books were saved.
-- --------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS library (
    user_id  INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    book_id  TEXT    NOT NULL REFERENCES books (id) ON DELETE CASCADE,
    added_at TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, book_id)
);

CREATE INDEX IF NOT EXISTS idx_library_book ON library (book_id);

-- --------------------------------------------------------------------------
-- neighbors: Person A's ML output (TF-IDF cosine similarity, top 15 per book). For each book, the books most similar to
--   it and a score (higher = more similar). api/recommend.php adds up the
--   scores of the neighbours of the saved books.
--   tools/seed.php fills this with a simple PLACEHOLDER (same series / author /
--   genre) so recommend.php can be tested before A's notebook is ready.
-- --------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS neighbors (
    book_id     TEXT NOT NULL REFERENCES books (id) ON DELETE CASCADE,
    neighbor_id TEXT NOT NULL REFERENCES books (id) ON DELETE CASCADE,
    score       REAL NOT NULL,
    PRIMARY KEY (book_id, neighbor_id)
);
