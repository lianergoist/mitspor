<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/db.php';
require_once __DIR__ . '/../app/vejledning.php';

header('Content-Type: application/xml; charset=UTF-8');

// Kun forsiden og vejledningen: alle ruter og grupper er private.
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <url>
        <loc><?= htmlspecialchars(APP_BASE_URL, ENT_QUOTES, 'UTF-8') ?>/</loc>
        <changefreq>daily</changefreq>
        <priority>1.0</priority>
    </url>
    <url>
        <loc><?= htmlspecialchars(APP_BASE_URL, ENT_QUOTES, 'UTF-8') ?>/vejledning/</loc>
        <lastmod><?= date('Y-m-d', (int) filemtime(__DIR__ . '/vejledning/index.php')) ?></lastmod>
        <changefreq>monthly</changefreq>
        <priority>0.8</priority>
    </url>
<?php foreach (vejledning_kapitler() as $slug => $kapitel): ?>
<?php if ($kapitel['klar']): ?>
    <url>
        <loc><?= htmlspecialchars(APP_BASE_URL . '/vejledning/' . $slug . '.php', ENT_QUOTES, 'UTF-8') ?></loc>
<?php $vjFil = __DIR__ . '/vejledning/' . $slug . '.php'; ?>
<?php if (is_file($vjFil)): ?>
        <lastmod><?= date('Y-m-d', (int) filemtime($vjFil)) ?></lastmod>
<?php endif; ?>
        <changefreq>monthly</changefreq>
        <priority>0.6</priority>
    </url>
<?php endif; ?>
<?php endforeach; ?>
</urlset>
