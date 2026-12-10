<?php

/* TRANSITIONAL: see header.php. Wraps the captured page HTML in layouts/main. */

Layout::renderSite(
    (string) ob_get_clean(),
    array_intersect_key(get_defined_vars(), array_flip(Layout::PAGE_KEYS))
);
