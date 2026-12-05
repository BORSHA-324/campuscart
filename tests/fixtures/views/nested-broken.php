<?php

/* Test template: an outer template whose inner template fails. */

?>
outer start
<?= View::fetch('broken') ?>
