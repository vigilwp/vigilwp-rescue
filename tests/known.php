<?php
/**
 * A complaint of PHP that we know, as a pattern. It must become empty again: see code.php and site.php.
 *
 * PHP 8.6 dislikes a line in lib/engine.php that only runs on PHP 8.3 and older, on servers without cURL. PHP still reads it, and the
 * tool works the same. The next version of the plugin should do without that line, and then this file can go too.
 */
return '/(?:PHP )?Deprecated: +The predefined locally scoped \$http_response_header variable is deprecated, call http_get_last_response_headers\(\) instead in \/w\/lib\/engine\.php on line \d+\s*/';
