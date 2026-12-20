<?php
/* ==========================================================================
   api/login.php   POST   log in with username OR email + password
   --------------------------------------------------------------------------
   Request  (JSON): { "identifier": "nour_a", "password": "Secret123" }
   Success  200   : { "ok": true, "user": { "id": 1, "username": "nour_a", "email": "..." } }
                    + the session cookie (shelfwise_sid) is set by PHP
   Errors   422   : a field is empty
            401   : wrong username/email or password (ONE message for both cases)

   Security notes
     - password_verify() compares the typed password with the stored hash.
     - If the user does not exist we still run password_verify() on a dummy hash,
       so the answer takes the same time and cannot be used to discover usernames.
     - The error message never says WHICH part was wrong.
     - password_needs_rehash(): if PHP's default hashing gets stronger later,
       the stored hash is upgraded automatically at the next successful login.
   ========================================================================== */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/validate.php';

api_bootstrap();
require_method('POST');
require_same_origin();

$input  = read_json_body();
$errors = validate_login($input);
if ($errors !== []) {
    json_error(422, 'validation', 'Please fill in both fields.', $errors);
}

$identifier = trim($input['identifier']);
$password   = $input['password'];

// The identifier can be the username or the email (case-insensitive lookup via COLLATE NOCASE).
$row = db_query(
    'SELECT id, username, email, password_hash FROM users WHERE username = ? COLLATE NOCASE OR email = ? COLLATE NOCASE',
    [$identifier, $identifier]
)->fetch();

$hash  = $row ? $row['password_hash'] : DUMMY_PASSWORD_HASH;
$valid = password_verify($password, $hash);

if (!$row || !$valid) {
    json_error(401, 'bad_credentials', 'Wrong username/email or password.');
}

// Upgrade an old hash if the default algorithm/cost changed.
if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
    db_query(
        'UPDATE users SET password_hash = ? WHERE id = ?',
        [password_hash($password, PASSWORD_DEFAULT), (int) $row['id']]
    );
}

login_user((int) $row['id']);

json_ok(['user' => public_user($row)]);
