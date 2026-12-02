<?php
require 'app.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();

    $_SESSION = [];
    session_destroy();
}

redirect('login.php');
