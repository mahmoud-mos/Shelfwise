<?php
/* ==========================================================================
   api/register.php   POST   create an account (and log the new user in)
   --------------------------------------------------------------------------
   Request  (JSON): { "username": "nour_a", "email": "nour@example.com", "password": "Secret123" }
   Success  201   : { "ok": true, "user": { "id": 1, "username": "nour_a", "email": "nour@example.com" } }
   Errors   422   : invalid data   -> error.fields = { "email": "Enter a valid email address, ..." }
            409   : username / email already used -> error.fields says which one
            415/400/403/405 : wrong content type / bad JSON / other website / wrong method

   Flow: method -> same-origin -> read JSON -> validate (regex) -> duplicates?
         -> hash the password -> INSERT -> log in (session) -> answer.
   ========================================================================== */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validate.php';

api_bootstrap();
require_method('POST');
require_same_origin();

$input = read_json_body();

// 1. Server-side validation (the browser's validate.js may have been bypassed).
$errors = validate_register($input);
if ($errors !== []) {
    json_error(422, 'validation', 'Please fix the highlighted fields.', $errors);
}

$username = trim($input['username']);
$email    = strtolower(trim($input['email']));   // stored in lower case
$password = $input['password'];

// 2. Is the username or email already taken? (COLLATE NOCASE makes "Nour" = "nour")
$taken = db_query(
    'SELECT username, email FROM users WHERE username = ? COLLATE NOCASE OR email = ? COLLATE NOCASE',
    [$username, $email]
)->fetchAll();

$conflicts = [];
foreach ($taken as $row) {
    if (strcasecmp($row['username'], $username) === 0) {
        $conflicts['username'] = 'This username is already taken.';
    }
    if (strcasecmp($row['email'], $email) === 0) {
        $conflicts['email'] = 'An account with this email already exists.';
    }
}
if ($conflicts !== []) {
    json_error(409, 'duplicate', 'That username or email is already registered.', $conflicts);
}

// 3. Store the user. password_hash() makes a salted bcrypt hash (about 60 characters).
//    The plain password is never saved, logged or sent back.
$hash = password_hash($password, PASSWORD_DEFAULT);

try {
    db_query(
        'INSERT INTO users (username, email, password_hash) VALUES (?, ?, ?)',
        [$username, $email, $hash]
    );
} catch (PDOException $e) {
    // Two people registering the same name at the same instant both pass step 2;
    // the UNIQUE constraint in the table stops the second one (SQLite code 19).
    if (($e->errorInfo[1] ?? 0) === 19) {
        json_error(409, 'duplicate', 'That username or email is already registered.');
    }
    throw $e;   // anything else is a real error -> the 500 handler
}

$userId = (int) db()->lastInsertId();

// 4. Log the new user in straight away and answer.
login_user($userId);

json_ok(['user' => ['id' => $userId, 'username' => $username, 'email' => $email]], 201);
