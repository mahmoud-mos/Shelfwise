<?php
/* ==========================================================================
   api/logout.php   POST   log out
   --------------------------------------------------------------------------
   Request  : POST with an empty body (no JSON needed)
   Success  200 : { "ok": true, "logged_out": true }
   Safe to call when nobody is logged in (it still answers ok).
   It is POST, not GET, so that a random <img src="logout.php"> on another
   site cannot log people out.
   ========================================================================== */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';

api_bootstrap();
require_method('POST');
require_same_origin();

logout_user();

json_ok(['logged_out' => true]);
