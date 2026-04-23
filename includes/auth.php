<?php
session_start();
define('BASE_URL', '/supert');

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: ' . BASE_URL . '/index.php');
        exit;
    }
}

function hasRole($role) {
    return isset($_SESSION['role']) && $_SESSION['role'] === $role;
}

function canAccess($requiredRole) {
    $hierarchy = ['caissier' => 1, 'gestionnaire' => 2, 'directeur' => 3, 'admin' => 4];
    $userLevel = $hierarchy[$_SESSION['role']] ?? 0;
    $requiredLevel = $hierarchy[$requiredRole] ?? 99;
    return $userLevel >= $requiredLevel;
}

function getCurrentUser() {
    return [
        'id'   => $_SESSION['user_id']  ?? null,
        'nom'  => $_SESSION['nom']      ?? '',
        'role' => $_SESSION['role']     ?? '',
    ];
}
?>
