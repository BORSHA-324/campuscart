<?php

/* Test template: reports whether variables from outside leaked in. */

?>
<?= isset($secret) ? 'secret:leaked' : 'secret:clean' ?>|<?= isset($name) ? 'name:leaked' : 'name:clean' ?>|<?= isset($this) ? 'this:leaked' : 'this:clean' ?>
