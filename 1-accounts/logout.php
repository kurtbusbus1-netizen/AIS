<?php
require __DIR__ . '/../shared/bootstrap.php';

if (is_post()) {
    verify_csrf();
    logout_user();
    flash('ok', "You're logged out.");
}
redirect('1-accounts/login.php');
