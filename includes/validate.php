<?php
/* ==========================================================================
   includes/validate.php - the server-side input checks (regular expressions)
   --------------------------------------------------------------------------
   RULE: the browser (validate.js, Person C) checks input to be friendly; THIS
   file checks it to be safe. A user can bypass JavaScript, so the server must
   never trust the front end.

   Person C must use the SAME patterns in validate.js. The JavaScript versions
   are written in the comment next to each pattern - copy them exactly.

   Every validate_xxx() function returns:
        null            when the value is fine
        "message"       when it is not (the message is shown to the user)
   ========================================================================== */

declare(strict_types=1);

// ---- the rules (change a rule here and in validate.js together) ------------

// 3-20 letters, digits or underscores.          JS: /^[A-Za-z0-9_]{3,20}$/
// The /D flag makes "$" mean "end of text only" (without it "$" would also accept a trailing newline).
const USERNAME_REGEX = '/^[A-Za-z0-9_]{3,20}$/D';

// A practical email shape: name@domain.tld.     JS: /^[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}$/
const EMAIL_REGEX = '/^[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(\.[A-Za-z0-9\-]+)*\.[A-Za-z]{2,}$/D';
const EMAIL_MAX_LENGTH = 254;

// A book id: letters, digits, ".", "-" and "_". JS: /^[A-Za-z0-9_.-]{1,150}$/
// The dot is needed because the Goodreads ids look like "3.Harry_Potter_and_the_Sorcerer_s_Stone".
const BOOK_ID_REGEX = '/^[A-Za-z0-9_.\-]{1,150}$/D';

// Password: 8-72 characters, at least one letter and one digit.
//   JS: value.length >= 8 && value.length <= 72 && /[A-Za-z]/.test(value) && /[0-9]/.test(value)
// 72 is a real limit: bcrypt (PHP's default hash) only reads the first 72 BYTES,
// so a longer password would be silently cut. We refuse it instead.
const PASSWORD_MIN_LENGTH = 8;
const PASSWORD_MAX_LENGTH = 72;

// ---- single-value checks ----------------------------------------------------

/** Username: required, 3-20 characters, letters / digits / underscore. */
function validate_username(mixed $value): ?string
{
    if (!is_string($value)) {
        return 'Username must be text.';
    }
    $value = trim($value);
    if ($value === '') {
        return 'Username is required.';
    }
    if (!preg_match(USERNAME_REGEX, $value)) {
        return 'Username must be 3-20 characters: letters, numbers and underscores only.';
    }
    return null;
}

/** Email: required, at most 254 characters, name@domain.tld shape. */
function validate_email(mixed $value): ?string
{
    if (!is_string($value)) {
        return 'Email must be text.';
    }
    $value = trim($value);
    if ($value === '') {
        return 'Email is required.';
    }
    if (strlen($value) > EMAIL_MAX_LENGTH || !preg_match(EMAIL_REGEX, $value)) {
        return 'Enter a valid email address, like name@example.com.';
    }
    return null;
}

/** Password: 8-72 characters with at least one letter and one digit. (Never trimmed: spaces count.) */
function validate_password(mixed $value): ?string
{
    if (!is_string($value)) {
        return 'Password must be text.';
    }
    if ($value === '') {
        return 'Password is required.';
    }
    if (strlen($value) < PASSWORD_MIN_LENGTH) {          // strlen = bytes, matching bcrypt's limit
        return 'Password must be at least ' . PASSWORD_MIN_LENGTH . ' characters.';
    }
    if (strlen($value) > PASSWORD_MAX_LENGTH) {
        return 'Password must be at most ' . PASSWORD_MAX_LENGTH . ' characters.';
    }
    if (!preg_match('/[A-Za-z]/', $value) || !preg_match('/[0-9]/', $value)) {
        return 'Password must contain at least one letter and one number.';
    }
    return null;
}

/** Book id: letters, digits, ".", "-" and "_", 1-150 characters. */
function validate_book_id(mixed $value): ?string
{
    if (!is_string($value) || !preg_match(BOOK_ID_REGEX, $value)) {
        return 'Book id is missing or not valid.';
    }
    return null;
}

/**
 * Whole-number URL parameter such as page=2.
 * Outcome : the number, or null when it is not an integer between $min and $max.
 */
function validate_int_param(mixed $raw, int $min, int $max): ?int
{
    if (!is_string($raw) && !is_int($raw)) {
        return null;
    }
    $n = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    return $n === false ? null : $n;
}

// ---- whole-form checks --------------------------------------------------------

/**
 * Checks the registration form.
 * Outcome : [] when everything is valid, otherwise ["field" => "message", ...]
 *           listing every problem at once (so the user fixes them in one go).
 */
function validate_register(array $input): array
{
    $errors = [];
    foreach ([
        'username' => validate_username($input['username'] ?? null),
        'email'    => validate_email($input['email'] ?? null),
        'password' => validate_password($input['password'] ?? null),
    ] as $field => $message) {
        if ($message !== null) {
            $errors[$field] = $message;
        }
    }
    return $errors;
}

/**
 * Checks the login form. Only "is something there?" - we do NOT apply the
 * password rules here, so old accounts and wrong guesses get the same answer.
 */
function validate_login(array $input): array
{
    $errors = [];
    $identifier = $input['identifier'] ?? null;
    $password   = $input['password'] ?? null;

    if (!is_string($identifier) || trim($identifier) === '' || strlen($identifier) > EMAIL_MAX_LENGTH) {
        $errors['identifier'] = 'Enter your username or email.';
    }
    if (!is_string($password) || $password === '' || strlen($password) > 1024) {
        $errors['password'] = 'Enter your password.';
    }
    return $errors;
}
