#!/usr/bin/env bash
# ==========================================================================
# tests/run_tests.sh - automatic test of the whole API with real HTTP requests
# --------------------------------------------------------------------------
# Run from the shelfwise-server folder:      bash tests/run_tests.sh
#
# What it does
#   1. builds a temporary 16-book database with tools/seed.php (data/shelfwise.db is NOT touched)
#   2. starts PHP's built-in server on port 8099 using that copy
#   3. sends requests with curl and checks the HTTP status and a piece of the answer
#   4. prints PASS / FAIL for every check, stops the server, exits 1 if anything failed
# Needs: php (with pdo_sqlite) and curl.
# ==========================================================================

set -u
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
PORT=8099
BASE="http://127.0.0.1:$PORT"
TMP="$(mktemp -d)"
# the tests build their OWN small database from tools/seed.php, so they never depend on (or touch) data/shelfwise.db
SHELFWISE_DB="$TMP/test.db" php "$ROOT/tools/seed.php" >/dev/null || { echo "seed.php failed"; exit 1; }

SHELFWISE_DB="$TMP/test.db" php -S "127.0.0.1:$PORT" -t "$ROOT" "$ROOT/router.php" >"$TMP/server.log" 2>&1 &
SERVER_PID=$!
trap 'kill $SERVER_PID 2>/dev/null; rm -rf "$TMP"' EXIT

# wait until the server answers
for _ in $(seq 1 50); do
  curl -s -o /dev/null "$BASE/api/me.php" && break
  sleep 0.1
done

PASS=0; FAIL=0; STATUS=""; BODY=""

# call METHOD PATH [JSON-BODY] [extra curl options...]
# -> sets STATUS (HTTP code) and BODY (answer text)
call() {
  local method="$1" path="$2" data="${3:-}"; shift 3 2>/dev/null || shift $#
  local out
  if [ -n "$data" ]; then
    out=$(curl -s -w '\n%{http_code}' -X "$method" -H 'Content-Type: application/json' --data "$data" "$@" "$BASE/$path")
  else
    out=$(curl -s -w '\n%{http_code}' -X "$method" "$@" "$BASE/$path")
  fi
  STATUS="${out##*$'\n'}"
  BODY="${out%$'\n'*}"
}

# check "name" expected-status "text the body must contain" ["text the body must NOT contain"]
check() {
  local name="$1" want="$2" has="$3" hasnt="${4:-}"
  if [ "$STATUS" = "$want" ] && [[ "$BODY" == *"$has"* ]] && { [ -z "$hasnt" ] || [[ "$BODY" != *"$hasnt"* ]]; }; then
    PASS=$((PASS+1)); echo "PASS  $name"
  else
    FAIL=$((FAIL+1)); echo "FAIL  $name   (got $STATUS, wanted $want containing '$has')"; echo "      $BODY" | cut -c1-300
  fi
}

J1="$TMP/user1.jar"; J2="$TMP/user2.jar"

echo "--- catalogue (no login needed) ---"
call GET "api/books.php"                         ""; check "books: all, first page"         200 '"total":16'
call GET "api/books.php?per_page=5&page=4"       ""; check "books: paging (4 pages of 5)"    200 '"total_pages":4'
call GET "api/books.php?genre=Fantasy"           ""; check "books: filter by genre"          200 '"total":3'
call GET "api/books.php?series=Dune"             ""; check "books: filter by series"         200 '"total":2'
call GET "api/books.php?q=sci"                   ""; check "books: search 'sci' (word start)" 200 '"id":"dune"'
call GET "api/books.php?q=war"                   ""; check "books: 'war' does not match dwarves" 200 'Dune Messiah' '"id":"the-hobbit"'
call GET "api/books.php?q=wizard&genre=Fantasy"  ""; check "books: search + filter combined" 200 '"total":1'
call GET "api/books.php?page=99"                 ""; check "books: page past the end is empty" 200 '"books":[]'
call GET "api/books.php?per_page=0"              ""; check "books: per_page=0 rejected"      422 '"per_page"'
call GET "api/books.php?page=abc"                ""; check "books: page=abc rejected"        422 '"page"'
call GET "api/books.php?per_page=51"             ""; check "books: per_page=51 rejected"     422 '"per_page"'
call GET "api/book.php?id=dune"                  ""; check "book: found"                     200 '"title":"Dune"'
call GET "api/book.php?id=nope"                  ""; check "book: unknown id -> 404"         404 'not_found'
call GET "api/book.php?id=bad!id"                ""; check "book: invalid id -> 422"         422 '"id"'
call GET "api/book.php"                          ""; check "book: missing id -> 422"         422 'validation'
call GET "api/facets.php"                        ""; check "facets: lists genres/authors/series" 200 '"genres":["Classics"'
call POST "api/books.php"                        ""; check "books: POST not allowed -> 405"  405 'method_not_allowed'

echo "--- SQL injection attempts must do nothing ---"
call GET "api/books.php?genre=Fantasy%27%20OR%20%271%27%3D%271" ""; check "injection in genre filter finds nothing" 200 '"total":0'
call GET "api/books.php?q=%27%3B%20DROP%20TABLE%20books%3B--"   ""; check "injection in search does not crash"     200 '"ok":true'
call GET "api/books.php"                                        ""; check "books table still has 16 rows"          200 '"total":16'
call GET "api/book.php?id=dune%27%20OR%20%271%27%3D%271"        ""; check "injection in book id rejected by regex" 422 'validation'

echo "--- login is required for the library ---"
call GET "api/me.php"          ""; check "me: not logged in -> user null"  200 '"user":null'
call GET "api/library.php"     ""; check "library GET without login -> 401" 401 'not_logged_in'
call POST "api/library.php" '{"book_id":"dune"}'; check "library POST without login -> 401" 401 'not_logged_in'

echo "--- registration ---"
call POST "api/register.php" '{"username":"ab","email":"nope","password":"short"}'
check "register: all three fields invalid" 422 '"username"'
[[ "$BODY" == *'"email"'* && "$BODY" == *'"password"'* ]] && { PASS=$((PASS+1)); echo "PASS  register: errors list every bad field"; } || { FAIL=$((FAIL+1)); echo "FAIL  register: errors list every bad field"; }
call POST "api/register.php" '{"username":"nour_a","email":"nour@example.com","password":"Secret123"}' -c "$J1" -D "$TMP/h1"
check "register: valid -> 201 + user" 201 '"username":"nour_a"' 'password'
grep -qi 'set-cookie: shelfwise_sid=.*HttpOnly' "$TMP/h1" && grep -qi 'SameSite=Lax' "$TMP/h1" \
  && { PASS=$((PASS+1)); echo "PASS  session cookie is HttpOnly + SameSite=Lax"; } || { FAIL=$((FAIL+1)); echo "FAIL  session cookie flags"; }
call POST "api/register.php" '{"username":"NOUR_A","email":"other@example.com","password":"Secret123"}'
check "register: same username other case -> 409" 409 '"username"'
call POST "api/register.php" '{"username":"someone","email":"Nour@Example.com","password":"Secret123"}'
check "register: same email other case -> 409" 409 '"email"'
call POST "api/register.php" '{"username":"x_y_z","email":"a@b.co","password":"Secret123"}' -H 'Origin: http://evil.example'
check "register: request from another site -> 403" 403 'forbidden_origin'
# (plain curl here: call() always adds a JSON content type, and this test needs a form one)
out=$(curl -s -w '\n%{http_code}' -X POST -H 'Content-Type: application/x-www-form-urlencoded' --data 'username=a&password=b' "$BASE/api/register.php")
STATUS="${out##*$'\n'}"; BODY="${out%$'\n'*}"
check "register: form content-type -> 415" 415 'unsupported_media_type'
call POST "api/register.php" '{not json'
check "register: broken JSON -> 400" 400 'bad_json'
call GET "api/register.php" ""; check "register: GET -> 405" 405 'method_not_allowed'

echo "--- password is stored hashed ---"
HASHROW=$(SHELFWISE_DB="$TMP/test.db" php -r 'require "'"$ROOT"'/includes/db.php"; echo db_query("SELECT password_hash FROM users WHERE username = ?", ["nour_a"])->fetchColumn();')
[[ "$HASHROW" == '$2y$'* && "$HASHROW" != *Secret123* ]] \
  && { PASS=$((PASS+1)); echo "PASS  stored value is a bcrypt hash, not the password"; } || { FAIL=$((FAIL+1)); echo "FAIL  password hash"; }

echo "--- session ---"
call GET "api/me.php" "" -b "$J1"; check "me: logged in after register" 200 '"username":"nour_a"' 'password_hash'

echo "--- library (user 1) ---"
call GET  "api/library.php" "" -b "$J1";                              check "library: starts empty"            200 '"count":0'
call POST "api/library.php" '{"book_id":"dune"}' -b "$J1";            check "library: save a book -> 201"      201 '"already_saved":false'
call POST "api/library.php" '{"book_id":"dune"}' -b "$J1";            check "library: save again -> 200, no duplicate" 200 '"already_saved":true'
call POST "api/library.php" '{"book_id":"the-hobbit"}' -b "$J1";      check "library: save a second book"      201 '"count":2'
call POST "api/library.php" '{"book_id":"nope"}' -b "$J1";            check "library: unknown book -> 404"     404 'not_found'
call POST "api/library.php" '{"book_id":"x y"}' -b "$J1";             check "library: invalid id -> 422"       422 '"book_id"'
call POST "api/library.php" '{}' -b "$J1";                            check "library: missing id -> 422"       422 'validation'
call GET  "api/library.php" "" -b "$J1";                              check "library: lists ids in saved order" 200 '"ids":["dune","the-hobbit"]'
call POST "api/library.php" '{"book_id":"gone-girl"}' -b "$J1" -H 'Origin: http://evil.example'
check "library: cross-site POST blocked" 403 'forbidden_origin'

echo "--- another user cannot see user 1's library ---"
call POST "api/register.php" '{"username":"second","email":"second@example.com","password":"Another99"}' -c "$J2"
check "register second user" 201 '"username":"second"'
call GET "api/library.php" "" -b "$J2"; check "user 2 library is empty (isolated)" 200 '"count":0'

echo "--- merged features: dotted Goodreads ids, new book fields, recommendations ---"
SHELFWISE_DB="$TMP/test.db" php -r 'require "'"$ROOT"'/includes/db.php";
  db_query("INSERT INTO books (id,title,author,genre,cover,cover_img,rating,num_ratings) VALUES (?,?,?,?,?,?,?,?)",
           ["3.Dotted_Book","Dotted Book","Some Author","Fantasy","#112233","https://example.com/c.jpg",4.5,1234]);
  db_query("INSERT INTO neighbors (book_id,neighbor_id,score) VALUES (?,?,?)", ["dune","3.Dotted_Book",9.0]);'
call GET "api/book.php?id=3.Dotted_Book" "";  check "book: id containing a dot is accepted"  200 '"title":"Dotted Book"'
call GET "api/book.php?id=3.Dotted_Book" "";  check "book: has cover_img, rating, num_ratings" 200 '"cover_img":"https://example.com/c.jpg"'
call GET "api/book.php?id=dune" "";           check "book: rating is null when unknown"      200 '"rating":null'
call GET "api/book.php?id=bad%20id" "";       check "book: space in id still refused"        422 'validation'
call GET "api/book.php?id=a%2Fb" "";          check "book: slash in id still refused"        422 'validation'
call GET "api/book.php?id=$(printf 'a%.0s' $(seq 1 151))" ""; check "book: 151-character id refused" 422 'validation'
call POST "api/library.php" '{"book_id":"3.Dotted_Book"}' -b "$J1"; check "library: save a book whose id has a dot" 201 '"already_saved":false'
call DELETE "api/library.php?book_id=3.Dotted_Book" "" -b "$J1";    check "library: remove it again" 200 '"removed":true'
call GET "api/recommend.php" "";                          check "recommend: 401 when logged out"  401 'not_logged_in'
call GET "api/recommend.php" "" -b "$J2";                 check "recommend: empty library -> empty list" 200 '"saved_count":0'
call GET "api/recommend.php" "" -b "$J1";                 check "recommend: returns neighbours of saved books" 200 '"dune-messiah"'
call GET "api/recommend.php" "" -b "$J1";                 check "recommend: has a reason text" 200 'Because you saved'
call GET "api/recommend.php" "" -b "$J1";                 check "recommend: never returns a saved book" 200 '"ok":true' '"id":"dune"'
call GET "api/recommend.php?limit=1" "" -b "$J1";         check "recommend: limit=1 returns one book" 200 '"books":[{' '},{"id"'
call GET "api/recommend.php?limit=0" "" -b "$J1";         check "recommend: limit=0 -> 422" 422 'validation'
call GET "api/recommend.php?limit=abc" "" -b "$J1";       check "recommend: limit=abc -> 422" 422 'validation'
call POST "api/recommend.php" '{}' -b "$J1";              check "recommend: POST -> 405" 405 'method_not_allowed'

echo "--- removing books ---"
call DELETE "api/library.php?book_id=dune" "" -b "$J1";               check "library: DELETE with ?book_id"     200 '"removed":true'
call DELETE "api/library.php" '{"book_id":"the-hobbit"}' -b "$J1";    check "library: DELETE with JSON body"    200 '"count":0'
call DELETE "api/library.php?book_id=dune" "" -b "$J1";               check "library: removing again is harmless" 200 '"removed":false'

echo "--- login and logout ---"
call POST "api/login.php" '{"identifier":"nour_a","password":"WrongPass1"}';  check "login: wrong password -> 401" 401 'Wrong username/email or password'
call POST "api/login.php" '{"identifier":"nobody","password":"WrongPass1"}';  check "login: unknown user -> SAME 401 message" 401 'Wrong username/email or password'
call POST "api/login.php" '{"identifier":"","password":""}';                  check "login: empty fields -> 422" 422 '"identifier"'
call POST "api/login.php" '{"identifier":"nour@example.com","password":"Secret123"}' -c "$TMP/j3.jar"
check "login: by email works" 200 '"username":"nour_a"'
call GET "api/me.php" "" -b "$TMP/j3.jar";   check "me: logged in after login" 200 '"username":"nour_a"'
call POST "api/logout.php" '' -b "$TMP/j3.jar" -c "$TMP/j3.jar"; check "logout" 200 '"logged_out":true'
call GET "api/me.php" "" -b "$TMP/j3.jar";   check "me: logged out afterwards" 200 '"user":null'
call GET "api/library.php" "" -b "$TMP/j3.jar"; check "library: 401 after logout" 401 'not_logged_in'

echo "--- database rules and private files ---"
FK=$(SHELFWISE_DB="$TMP/test.db" php -r 'require "'"$ROOT"'/includes/db.php"; try { db_query("INSERT INTO library (user_id, book_id) VALUES (1, ?)", ["no-such-book"]); echo "ALLOWED"; } catch (PDOException $e) { echo "REFUSED"; }')
[ "$FK" = "REFUSED" ] && { PASS=$((PASS+1)); echo "PASS  foreign keys are enforced (bad book_id refused)"; } || { FAIL=$((FAIL+1)); echo "FAIL  foreign keys not enforced"; }
call GET "data/shelfwise.db" "";  check "router hides data/shelfwise.db" 404 'Not found'
call GET "includes/auth.php" "";  check "router hides includes/"        404 'Not found'
call GET "schema.sql" "";         check "router hides schema.sql"       404 'Not found'

echo
echo "Result: $PASS passed, $FAIL failed"
[ "$FAIL" -eq 0 ]
