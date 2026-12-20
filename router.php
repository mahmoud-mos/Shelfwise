<?php
/* ==========================================================================
   router.php - ONLY for development with PHP's built-in web server
   --------------------------------------------------------------------------
   Start the site (from the shelfwise-server folder):
       php -S localhost:8000 router.php
   then open  http://localhost:8000/

   The built-in server ignores .htaccess files, so without this router anybody
   could download http://localhost:8000/data/shelfwise.db. The router answers 404
   for private paths and returns false for everything else, which means
   "serve the file / run the script normally".
   (Apache and XAMPP do not use this file; they use the .htaccess files.)
   ========================================================================== */

declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = rawurldecode($path);

$base = basename($path);
$private = preg_match('#^/(data|includes|tools|tests|ML)(/|$)#', $path)
        || preg_match('#\.(db|sqlite|sql|md|json|csv|ipynb)$#i', $path)
        || $base === '.env'
        || (str_starts_with($base, '.env.') && $base !== '.env.example')
        || $path === '/router.php';

if ($private) {
    http_response_code(404);
    echo 'Not found';
    return true;
}

return false;   // normal handling
