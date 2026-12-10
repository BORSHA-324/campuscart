<?php

/* TRANSITIONAL: see admin-header.php. Wraps the captured page HTML in layouts/admin. */

Layout::renderAdmin(
    (string) ob_get_clean(),
    array_intersect_key(get_defined_vars(), array_flip(Layout::PAGE_KEYS))
);
