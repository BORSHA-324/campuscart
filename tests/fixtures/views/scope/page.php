<?php

/* Test template: a page whose $active must survive the layout's own $active. */

?>
<?= View::fetch('layout/nav') ?>
chat=<?= e($active) ?>
