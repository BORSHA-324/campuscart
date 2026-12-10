<?php

/*
 * TRANSITIONAL (MVC migration): admin pages that are not converted to a controller
 * yet still include admin-header.php / admin-footer.php around their HTML.
 * Every admin page calls Auth::requireAdmin() BEFORE including this file.
 * Deleted once every admin page has a controller.
 */

ob_start();
