<?php
// Shared page top: head + navbar + base styles
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

// SEO bootstrap: per-page overrides can be provided via $seo = ['title'=>..., 'description'=>..., 'image'=>..., 'robots'=>..., 'type'=>...]
$host = $_SERVER['HTTP_HOST'] ?? 'pdnsconsole.com';
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$canonical = $scheme . '://' . $host . $requestPath;
$siteName = 'PDNS Console';
$defaultDesc = 'PDNS Console is a self‑hosted PowerDNS web admin for MySQL/MariaDB with DNSSEC lifecycle management, Dynamic DNS, multi‑tenant architecture, and enterprise security.';

// Generate readable page label from path
$slug = trim($requestPath, '/');
// Strip .php extension if present and normalize
$slugNoExt = preg_replace('/\.php$/i', '', $slug);
$slugNoExt = ltrim($slugNoExt, '/');

// Friendly names for common routes
$friendlyNames = [
  '' => 'Home',
  'index' => 'Home',
  'contact' => 'Contact Us',
  'demo' => 'Demo',
  'client/login' => 'Client Login',
  'client/index' => 'Client Area',
  'client/profile' => 'Profile',
  'purchase' => 'Purchase',
  'purchase/index' => 'Purchase',
  'purchase/success' => 'Purchase Success',
  'purchase/cancel' => 'Purchase Canceled',
  'admin/plans' => 'Plans',
  'admin/keygen' => 'Key Generator',
];

if (array_key_exists($slugNoExt, $friendlyNames)) {
  $pageLabel = $friendlyNames[$slugNoExt];
} else {
  // Fallback: humanize path segments
  $pageLabel = ucwords(str_replace(['-', '_', '/'], [' ', ' ', ' – '], $slugNoExt));
  if ($pageLabel === '') { $pageLabel = 'Home'; }
}

// Defaults with automatic uniqueness
$computedTitle = ($pageLabel === 'Home') ? ($siteName . ' – Self‑Hosted PowerDNS Web Admin') : ($pageLabel . ' - ' . $siteName);
$computedDesc  = ($pageLabel === 'Home') ? $defaultDesc : ($pageLabel . ' — ' . $defaultDesc);

// Default robots; make client area and admin non-indexable unless overridden
$defaultRobots = (strpos($requestPath, '/client/') === 0 || strpos($requestPath, '/admin/') === 0) ? 'noindex,nofollow,noarchive' : 'index,follow';

// Merge with per-page overrides if provided
$seo = $seo ?? [];
$seoTitle = isset($seo['title']) ? (string)$seo['title'] : $computedTitle;
$seoDesc  = isset($seo['description']) ? (string)$seo['description'] : $computedDesc;
$seoType  = isset($seo['type']) ? (string)$seo['type'] : 'website';
$seoImage = isset($seo['image']) ? (string)$seo['image'] : '';
$seoRobots= isset($seo['robots']) ? (string)$seo['robots'] : $defaultRobots;
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="format-detection" content="telephone=no">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="msapplication-TileColor" content="#0d6efd">
  <meta name="msapplication-config" content="/browserconfig.xml">
  <title><?= htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8') ?></title>
  <meta name="description" content="<?= htmlspecialchars($seoDesc, ENT_QUOTES, 'UTF-8') ?>">
  <meta name="robots" content="<?= htmlspecialchars($seoRobots, ENT_QUOTES, 'UTF-8') ?>">
  <link rel="canonical" href="<?= htmlspecialchars($canonical, ENT_QUOTES, 'UTF-8') ?>">
  <link rel="alternate" href="<?= htmlspecialchars($canonical, ENT_QUOTES, 'UTF-8') ?>" hreflang="en" />
  <meta name="theme-color" content="#0d6efd">
  
  <!-- Open Graph -->
  <meta property="og:title" content="<?= htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:description" content="<?= htmlspecialchars($seoDesc, ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:type" content="<?= htmlspecialchars($seoType, ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:url" content="<?= htmlspecialchars($canonical, ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:site_name" content="<?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:locale" content="en_US">
  <?php if (!empty($seoImage)): ?>
  <meta property="og:image" content="<?= htmlspecialchars($seoImage, ENT_QUOTES, 'UTF-8') ?>">
  <?php endif; ?>

  <!-- Twitter Card -->
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="<?= htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8') ?>">
  <meta name="twitter:description" content="<?= htmlspecialchars($seoDesc, ENT_QUOTES, 'UTF-8') ?>">
  <?php if (!empty($seoImage)): ?>
  <meta name="twitter:image" content="<?= htmlspecialchars($seoImage, ENT_QUOTES, 'UTF-8') ?>">
  <?php endif; ?>

  <!-- Favicons and PWA manifest -->
  <link rel="icon" type="image/svg+xml" href="/img/favicon.png">
  <link rel="apple-touch-icon" href="/img/apple-touch-icon.png">
  <link rel="manifest" href="/site.webmanifest">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="default">
  <meta name="apple-mobile-web-app-title" content="PDNS Console">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  
  <!-- Google Analytics 4 (gtag.js) -->
  <script async src="https://www.googletagmanager.com/gtag/js?id=G-0E0E85ENRZ"></script>
  <script>
    window.dataLayer = window.dataLayer || [];
    function gtag(){dataLayer.push(arguments);} 
    gtag('js', new Date());
    gtag('config', 'G-0E0E85ENRZ');
  </script>

  <!-- Structured Data: Organization -->
  <script type="application/ld+json">
  {
    "@context": "https://schema.org",
    "@type": "Organization",
    "name": "<?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?>",
    "url": "<?= htmlspecialchars($scheme . '://' . $host, ENT_QUOTES, 'UTF-8') ?>",
    "logo": "<?= htmlspecialchars($scheme . '://' . $host, ENT_QUOTES, 'UTF-8') ?>/img/favicon.svg",
    "description": "<?= htmlspecialchars($defaultDesc, ENT_QUOTES, 'UTF-8') ?>",
    "contactPoint": {
      "@type": "ContactPoint",
      "contactType": "customer support",
      "url": "<?= htmlspecialchars($scheme . '://' . $host, ENT_QUOTES, 'UTF-8') ?>/contact.php"
    },
    "sameAs": [
      "https://github.com/andersonit/pdnsconsole"
    ]
  }
  </script>
  <!-- Structured Data: WebSite -->
  <script type="application/ld+json">
  {
    "@context": "https://schema.org",
    "@type": "WebSite",
    "name": "<?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?>",
    "url": "<?= htmlspecialchars($scheme . '://' . $host, ENT_QUOTES, 'UTF-8') ?>",
    "description": "<?= htmlspecialchars($defaultDesc, ENT_QUOTES, 'UTF-8') ?>",
    "publisher": {
      "@type": "Organization",
      "name": "<?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?>"
    }
  }
  </script>
  <!-- Structured Data: SoftwareApplication -->
  <script type="application/ld+json">
  {
    "@context": "https://schema.org",
    "@type": "SoftwareApplication",
    "name": "<?= htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8') ?>",
    "description": "<?= htmlspecialchars($defaultDesc, ENT_QUOTES, 'UTF-8') ?>",
    "applicationCategory": "BusinessApplication",
    "operatingSystem": "Linux",
    "offers": [
      {
        "@type": "Offer",
        "price": "0",
        "priceCurrency": "USD",
        "name": "Free Edition",
        "description": "Up to 5 DNS zones with full functionality"
      },
      {
        "@type": "Offer", 
        "price": "50",
        "priceCurrency": "USD",
        "name": "Commercial 50",
        "description": "Up to 50 DNS zones with priority support"
      }
    ],
    "downloadUrl": "https://github.com/andersonit/pdnsconsole",
    "screenshot": "<?= htmlspecialchars($scheme . '://' . $host, ENT_QUOTES, 'UTF-8') ?>/img/screenshot.png"
  }
  </script>
  <!-- Structured Data: WebPage -->
  <script type="application/ld+json">
  {
    "@context": "https://schema.org",
    "@type": "WebPage",
    "name": "<?= htmlspecialchars($seoTitle, ENT_QUOTES, 'UTF-8') ?>",
    "url": "<?= htmlspecialchars($canonical, ENT_QUOTES, 'UTF-8') ?>",
    "description": "<?= htmlspecialchars($seoDesc, ENT_QUOTES, 'UTF-8') ?>"
  }
  </script>
  <style>
  :root { 
    --pc-primary: #0d6efd; 
    --pc-dark: #0b2a45; 
    --pc-mid: #1e3a5f; 
    --pc-light: #f3f6f9;
    --pc-success: #198754;
    --pc-info: #0dcaf0;
    --pc-warning: #ffc107;
  }
  html, body { height: 100%; }
  body { min-height: 100vh; display: flex; flex-direction: column; }
  main { flex: 1 0 auto; }
  .navbar-brand{font-weight:700;letter-spacing:.2px}
  .section-muted{background:var(--pc-light)}
  .feature-icon{width:44px;height:44px;border-radius:.5rem;display:inline-flex;align-items:center;justify-content:center;background:#e7f1ff;color:var(--pc-primary)}
  .footer{color:#7a8595}
  .check li{margin-bottom:.5rem}
  .check i{color:#198754}
  .card.shadow-soft{box-shadow:0 .25rem .75rem rgba(0,0,0,.05)}
  .license-pre{background:#222;color:#eee;padding:1rem;border-radius:6px;overflow:auto;font-size:13px;white-space:pre-wrap;word-break:break-word;overflow-wrap:anywhere}
  .install-id{font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,"Liberation Mono","Courier New",monospace;font-size:12px;word-break:break-all}
  
  /* Footer styling */
  .footer {
    color: #7a8595;
    flex-shrink: 0;
  }
  /* Keep navbar links consistent even when visited */
  .navbar .nav-link:visited { color: var(--bs-nav-link-color) !important; }
  .footer a {
    color: #6c757d;
    transition: color 0.2s ease;
  }
  .footer a:hover {
    color: var(--pc-primary);
  }
  .footer .list-unstyled a {
    color: #6c757d;
    font-size: 0.9rem;
  }
  .footer .list-unstyled a:hover {
    color: var(--pc-primary);
  }
  </style>
  </head>
<?php $isLoggedIn = !empty($_SESSION['user_id']); ?>
<body class="bg-white">
  <nav class="navbar navbar-expand-lg navbar-light bg-white border-bottom sticky-top">
    <div class="container py-2">
      <a class="navbar-brand" href="/"><i class="bi bi-shield-check me-2 text-primary"></i>PDNS Console</a>
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#topnav" aria-controls="topnav" aria-expanded="false" aria-label="Toggle navigation">
        <span class="navbar-toggler-icon"></span>
      </button>
      <div class="collapse navbar-collapse" id="topnav">
        <ul class="navbar-nav me-auto mb-2 mb-lg-0">
          <li class="nav-item"><a class="nav-link" href="/#features">Features</a></li>
          <li class="nav-item"><a class="nav-link" href="/#how">How it works</a></li>
          <li class="nav-item"><a class="nav-link" href="/#pricing">Pricing</a></li>
          <li class="nav-item"><a class="nav-link" href="/#faq">FAQ</a></li>
          <li class="nav-item"><a class="nav-link" href="/demo.php">Demo</a></li>
          <li class="nav-item"><a class="nav-link" href="https://github.com/andersonit/pdnsconsole/blob/main/README.md" target="_blank" rel="noopener">Docs</a></li>
          <li class="nav-item"><a class="nav-link" href="/contact.php">Contact</a></li>
        </ul>
        <div class="d-flex align-items-center gap-2">
          <a class="btn btn-outline-primary btn-sm" href="https://lists.neowyze.com/subscription/form" target="_blank" rel="noopener">
            <i class="bi bi-envelope"></i> Subscribe for Updates
          </a>
          <a class="btn btn-outline-secondary btn-sm" href="https://github.com/andersonit/pdnsconsole" target="_blank" rel="noopener">
            <i class="bi bi-github"></i> GitHub
          </a>
          <?php if ($isLoggedIn): ?>
            <a class="btn btn-primary btn-sm" href="/client/index.php" title="Client Area">Client Area</a>
            <a class="btn btn-outline-secondary btn-sm" href="/client/support.php" title="Support">Support</a>
          <?php else: ?>
            <a class="btn btn-primary btn-sm" href="/client/login.php" title="Client Login">Client Login</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </nav>
  <main>
