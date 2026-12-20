<?php
/* ==========================================================================
   api/me.php   GET   "who am I?"      (an EXTRA endpoint, added for Person C)
   --------------------------------------------------------------------------
   The front end calls this on every page load to decide what the header shows:
   "Log in" (user is null) or "Log out" + the username.

   Success 200 : { "ok": true, "user": null }                                  not logged in
                 { "ok": true, "user": { "id": 1, "username": "...", "email": "..." } }
   Not being logged in is NOT an error here, so the answer is 200, not 401.
   ========================================================================== */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

api_bootstrap();
require_method('GET');

json_ok(['user' => current_user()]);
