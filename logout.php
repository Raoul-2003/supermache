<?php
session_start();
session_destroy();
header('Location: /supert/index.php');
exit;
?>
