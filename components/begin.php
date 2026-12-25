<?php
require_once __DIR__ . '/functions.php';

$pageTitle = $pageTitle ?? 'PartyHub — Drinking Games & Sörpong';
$activePage = $activePage ?? 'home';
?>
<!DOCTYPE html>
<html lang="hu">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <link rel="stylesheet" href="res/style.css">
</head>
<body>
<header class="site-header">
    <div class="container header-inner">
        <a href="index.php" class="brand">
            <img src="media/brand.png" alt="PartyHub" class="brand-img">
            <span>PartyHub</span>
        </a>

        <button type="button"
                class="nav-toggle"
                id="navToggle"
                aria-expanded="false"
                aria-controls="mainNavMenu"
                aria-label="Menü megnyitása">
            <span class="nav-toggle-icon" aria-hidden="true">☰</span>
            <span class="nav-toggle-label">Menü</span>
        </button>

        <nav class="main-nav" id="mainNavMenu" aria-label="Főmenü">
            <ul>
                <li><a href="index.php" class="<?= ($activePage ?? '') === 'home' ? 'active' : '' ?>">Kezdőlap</a></li>
                <li><a href="szabalyok.php" class="<?= ($activePage ?? '') === 'rules' ? 'active' : '' ?>">Szabályok</a></li>
                <li><a href="csapatok.php" class="<?= ($activePage ?? '') === 'teams' ? 'active' : '' ?>">Csapatelosztó</a></li>
                <li><a href="bracket.php" class="<?= ($activePage ?? '') === 'bracket' ? 'active' : '' ?>">Bracket</a></li>
                <li><a href="hozzaszolasok.php" class="<?= ($activePage ?? '') === 'submissions' ? 'active' : '' ?>">Szólj hozzá!</a></li>
            </ul>
        </nav>
    </div>
</header>

<script>
(() => {
    const toggleBtn = document.getElementById('navToggle');
    const mainNav = document.getElementById('mainNavMenu');
    if (!toggleBtn || !mainNav) return;

    const iconEl = toggleBtn.querySelector('.nav-toggle-icon');

    const setOpen = (isOpen) => {
        mainNav.classList.toggle('is-open', isOpen);
        toggleBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        toggleBtn.setAttribute('aria-label', isOpen ? 'Menü bezárása' : 'Menü megnyitása');
        if (iconEl) {
            iconEl.textContent = isOpen ? '✕' : '☰';
        }
    };

    toggleBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        setOpen(!mainNav.classList.contains('is-open'));
    });

    mainNav.querySelectorAll('a').forEach((link) => {
        link.addEventListener('click', () => setOpen(false));
    });

    document.addEventListener('click', (e) => {
        if (!mainNav.contains(e.target) && !toggleBtn.contains(e.target)) {
            setOpen(false);
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            setOpen(false);
        }
    });

    window.addEventListener('resize', () => {
        if (window.innerWidth > 768) {
            setOpen(false);
        }
    }, { passive: true });
})();
</script>

<section class="hero-banner">
    <div class="hero-banner-inner">
        <a href="index.php" class="hero-brand-link">
            <img src="media/brand.png" alt="PartyHub" class="hero-brand-img">
            <span>PartyHub</span>
        </a>
    </div>
</section>

<main class="site-main">
    <div class="container">