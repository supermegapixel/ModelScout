<?php
/**
 * Local preview of the shortcode without a full WordPress install.
 * The chrome around the directory is only for screenshots. Plugin CSS stays inside .smp-models-app.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/tests/wp-shim.php';
require $root . '/includes/class-smp-normalizer.php';
require $root . '/includes/class-smp-catalog.php';
require $root . '/includes/class-smp-shortcode.php';

$preload = SMP_Shortcode::preload_markup();
$html = SMP_Shortcode::render();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>AI Models — SuperMegaPixel</title>
    <link rel="icon" href="data:," />
    <?php echo $preload; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    <link rel="stylesheet" href="/assets/css/app.css" />
    <style>
        body { margin: 0; background: #fff; color: #474747; font-family: Helvetica, Arial, sans-serif; }
        .site-header { background: #b70000; color: #fff; }
        .site-header-inner, .site-footer-inner { max-width: 1280px; margin-inline: auto; padding: 18px 20px; display: flex; align-items: center; justify-content: space-between; gap: 16px; }
        .site-logo { font-weight: 700; letter-spacing: -0.5px; font-size: 20px; }
        .site-nav { display: flex; gap: 18px; align-items: center; font-weight: 700; }
        .site-nav a { color: #fff; text-decoration: none; }
        .site-nav a[aria-current="page"] { border-bottom: 2px solid #efefde; }
        .nav-cta { background: #222; color: #fff; border-radius: 22px; padding: 8px 14px; }
        .site-main { padding: 28px 20px 64px; }
        .site-footer { background: #efefde; color: #474747; }
        .site-footer a { color: #9e1616; }
        @media (max-width: 720px) {
            .site-nav a:not([aria-current="page"]):not(.nav-cta) { display: none; }
            .site-header-inner { padding: 14px 16px; }
        }
    </style>
</head>
<body>
    <header class="site-header">
        <div class="site-header-inner">
            <div class="site-logo">SuperMegaPixel</div>
            <nav class="site-nav" aria-label="Primary">
                <a href="#work">Work</a>
                <a href="#seo">SEO</a>
                <a href="#models" aria-current="page">Models</a>
                <a class="nav-cta" href="#start">Start a project</a>
            </nav>
        </div>
    </header>
    <main class="site-main" id="models">
        <?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plugin HTML is escaped internally. ?>
    </main>
    <footer class="site-footer">
        <div class="site-footer-inner">
            <span>SuperMegaPixel · WordPress, SEO, and the models behind the work.</span>
            <a href="https://supermegapixel.com">supermegapixel.com</a>
        </div>
    </footer>
    <script src="/assets/js/state.js"></script>
    <script src="/assets/js/app.js"></script>
</body>
</html>
