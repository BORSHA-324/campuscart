<?php

/*
 * TRANSITIONAL (MVC migration): pages that are not converted to a controller yet
 * still do  require header.php; ...HTML...; require footer.php.
 * This file only starts capturing the page's HTML; footer.php then shows it inside
 * layouts/main. Deleted once every page has a controller.
 */

ob_start();
