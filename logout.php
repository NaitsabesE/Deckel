<?php
require __DIR__ . '/inc/bootstrap.php';
if (is_post()) {
    csrf_check();
    logout_user(!empty($_POST['alle']));
}
redirect('login.php');
