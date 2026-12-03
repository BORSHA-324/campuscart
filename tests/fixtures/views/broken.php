<?php

/* Test template: prints something, then fails. */

?>
half-rendered
<?php throw new RuntimeException('Template failed');
