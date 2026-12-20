# Shelfwise

![Shelfwise preview](Pictures/Website-Preview.png)

Shelfwise is a web app for browsing books, saving a personal library, and getting book recommendations.  
This version includes the front end (HTML/CSS/JS) and a PHP + SQLite backend API.

## Features

- Browse the book catalog with search, genre filtering, and pagination
- View book details and related books
- User accounts (register, login, logout, session-based auth)
- Personal library (save/remove books per user)
- Recommendations based on saved books (TF-IDF neighbor scores)
- "Ask AI" page for natural-language book requests (Groq-powered endpoint)
- Dark mode and responsive UI

## Tech Stack

- **Frontend:** HTML, CSS, Vanilla JavaScript
- **Backend:** PHP (API endpoints under `api/`)
- **Database:** SQLite (`data/shelfwise.db`)
- **Recommendation data:** Precomputed neighbor scores stored in the `neighbors` table

## Project Structure

```text
shelfwise/
  api/
    ask.php
    book.php
    books.php
    facets.php
    library.php
    login.php
    logout.php
    me.php
    recommend.php
    register.php
  data/
    .htaccess
    shelfwise.db
  includes/
    .htaccess
    auth.php
    db.php
    json.php
    validate.php
  ML/
    .htaccess
    books_1.Best_Books_Ever.csv
    recommender_local.ipynb
  Pictures/
    Website-Preview.png
  tests/
    .htaccess
    run_tests.sh
  tools/
    .htaccess
    seed_books.json
    seed.php
  .env
  .env.example
  .gitignore
  .htaccess
  ask.html
  ask.js
  auth.html
  auth.js
  book.html
  book.js
  books.js
  common.js
  DOCUMENTATION.md
  index.html
  README.md
  router.php
  schema.sql
  script.js
  SERVER_GUIDE.md
  Shelfwise Phase 1 Documentation.pdf
  style.css
  validate.js
```

## Prerequisites

- PHP 8+ with SQLite extensions enabled (`pdo_sqlite`, `sqlite3`)
- A local web server option:
  - PHP built-in server (recommended for local dev), or
  - Apache/XAMPP

## Setup (Local Development)

1. Open a terminal in the `shelfwise` folder.
2. Create your environment file:

   ```bash
   cp .env.example .env
   ```

   On Windows PowerShell:

   ```powershell
   Copy-Item .env.example .env
   ```

3. Edit `.env` and set your own values:
   - `GROQ_API_KEY` (required for `api/ask.php` / Ask AI)
   - `GROQ_MODEL` (optional, defaults can be adjusted in code/env)

4. Start the PHP dev server (from inside `shelfwise`):

   ```bash
   php -S localhost:8000 router.php
   ```

5. Open the app:

   - `http://localhost:8000/`

> Use `router.php` with the PHP built-in server. It blocks direct access to private files (e.g. `.env`, database, includes, tools).

## Database Notes

- The app expects a SQLite database at `data/shelfwise.db`.
- `schema.sql` defines the tables (`users`, `books`, `library`, `neighbors`).
- `tools/seed.php` can build a sample database from `tools/seed_books.json`:

  ```bash
  php tools/seed.php
  ```

  Rebuild (deletes existing DB):

  ```bash
  php tools/seed.php --force
  ```

- If you already have a prepared `data/shelfwise.db` (e.g. full catalog + neighbors), do **not** run `--force` unless you want to replace it.

## Running Tests

API tests are available in `tests/run_tests.sh` (runs against a temporary test database):

```bash
bash tests/run_tests.sh
```

## API Endpoints (Summary)

- `GET /api/books.php` - list/search/filter books
- `GET /api/book.php?id=...` - single book details
- `GET /api/facets.php` - genre/author/series filter data
- `POST /api/register.php` - create account
- `POST /api/login.php` - log in
- `POST /api/logout.php` - log out
- `GET /api/me.php` - current session user
- `GET/POST/DELETE /api/library.php` - user library
- `GET /api/recommend.php` - personalized recommendations
- `POST /api/ask.php` - AI book assistant (Groq)
