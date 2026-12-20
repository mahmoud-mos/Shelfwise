<?php
/* ==========================================================================
   includes/auth.php - sessions: who is logged in?
   --------------------------------------------------------------------------
   How login works (the whole idea in 5 lines):
     1. The user sends username + password to api/login.php.
     2. We check the password against the stored HASH with password_verify().
     3. We start a PHP SESSION: PHP stores {"user_id": 7} in a file on the
        server and gives the browser a random id in a cookie (shelfwise_sid).
     4. On every later request the browser sends that cookie back, so
        current_user() can find "this is user 7".
     5. Logging out deletes the session. The password is never stored or sent back.

   Use in an endpoint:
        $user = require_login();   // answers 401 and stops if nobody is logged in
        $user['id']                // the logged-in user's id
   ========================================================================== */

declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/json.php';

const SESSION_NAME = 'shelfwise_sid';

// A real bcrypt hash of a random throw-away password. login.php verifies against
// it when the username does not exist, so "unknown user" and "wrong password"
// take the same time (otherwise an attacker could measure which usernames exist).
const DUMMY_PASSWORD_HASH = '$2y$10$DbWWUJ9.BFbQ78MkPLDlX.w9MwVyNBrfVZpJmBBWRcL0W/MyE4rB2';

/** True when the page was requested over HTTPS (the cookie then also gets the "Secure" flag). */
function is_https(): bool
{
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
}

/**
 * Starts the PHP session with safe cookie settings (does nothing if already started).
 *   httponly  JavaScript cannot read the cookie, so an XSS bug cannot steal it
 *   samesite  Lax: the browser does not send it on cross-site POST requests (CSRF defence)
 *   secure    only over HTTPS when the site runs on HTTPS
 *   lifetime  0 = a "session cookie": gone when the browser is closed
 *   strict mode: PHP refuses a session id it did not create (stops session fixation)
 */
function session_open(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Who is logged in right now?
 * Targets : the session cookie, then the users table.
 * Outcome : ["id" => 7, "username" => "nour", "email" => "..."] or null.
 * Notes   : visitors without a cookie get no session at all (no useless files).
 *           The session is closed right after reading so that two requests from
 *           the same browser (the pages fire several fetch() calls) do not wait for each other.
 *           The user is re-read from the database, so a deleted account is logged out at once.
 */
function current_user(): ?array
{
    static $loaded = false;
    static $user   = null;
    if ($loaded) {
        return $user;
    }
    $loaded = true;

    if (!isset($_COOKIE[SESSION_NAME])) {
        return null;
    }

    session_open();
    $id = $_SESSION['user_id'] ?? null;
    session_write_close();           // release the session file lock
    if (!is_int($id)) {
        return null;
    }

    $row  = db_query('SELECT id, username, email FROM users WHERE id = ?', [$id])->fetch();
    $user = $row ? public_user($row) : null;
    return $user;
}

/** For endpoints that need a logged-in user: answers 401 and stops otherwise. */
function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        json_error(401, 'not_logged_in', 'Please log in first.');
    }
    return $user;
}

/**
 * Marks the visitor as logged in as $userId.
 * session_regenerate_id(true) gives them a NEW session id and deletes the old one.
 * Without it an attacker who planted a known id in the victim's browser
 * ("session fixation") would become logged in too.
 */
function login_user(int $userId): void
{
    session_open();
    session_regenerate_id(true);
    $_SESSION = ['user_id' => $userId];
    session_write_close();
}

/**
 * Logs out: empties and destroys the session and tells the browser to delete the cookie.
 * Safe to call when nobody is logged in.
 */
function logout_user(): void
{
    if (!isset($_COOKIE[SESSION_NAME])) {
        return;
    }
    session_open();
    $_SESSION = [];
    $params = session_get_cookie_params();
    setcookie(SESSION_NAME, '', [
        'expires'  => time() - 3600,
        'path'     => $params['path'],
        'secure'   => $params['secure'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'],
    ]);
    session_destroy();
}

/**
 * The only user fields that ever leave the server.
 * The password hash is deliberately NOT here: it cannot leak because it is never selected into this shape.
 */
function public_user(array $row): array
{
    return [
        'id'       => (int) $row['id'],
        'username' => (string) $row['username'],
        'email'    => (string) $row['email'],
    ];
}
