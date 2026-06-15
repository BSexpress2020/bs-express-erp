<?php
require_once __DIR__ . '/common.php';
session_start();

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        redirect('pages/login.php');
    }
}

function getCurrentUser() {
    if (isLoggedIn()) {
        require_once __DIR__ . '/functions.php';
        $userManager = new UserManager();
        return $userManager->getUserById($_SESSION['user_id']);
    }
    return null;
}

function logout() {
    session_destroy();
    redirect('pages/login.php');
}
?>