<?php
/**
 * PDNS Console
 * Copyright (c) 2025 Neowyze LLC
 *
 * Licensed under the PDNS Console License.
 * You may use this file in compliance with the license terms.
 *
 * License details: https://github.com/andersonit/pdnsconsole/blob/main/LICENSE.md
 */

/**
 * PDNS Console - Header Include
 */

// Ensure we have required variables
if (!isset($branding)) {
    $branding = $settings->getBranding();
}

if (!isset($pageTitle)) {
    $pageTitle = 'Dashboard';
}

// Get theme info including dark mode
$themeInfo = $settings->getThemeInfo();
$bodyClasses = $themeInfo['effective_dark'] ? 'dark-mode' : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($pageTitle . ' - ' . $branding['site_name']); ?></title>
    <?php if (!empty($branding['site_favicon'])): ?>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars($branding['site_favicon']); ?>">
    <link rel="shortcut icon" href="<?php echo htmlspecialchars($branding['site_favicon']); ?>">
    <?php else: ?>
    <link rel="icon" type="image/png" href="/assets/img/pdns-favicon.png">
    <link rel="shortcut icon" href="/assets/img/pdns-favicon.png">
    <?php endif; ?>
    <?php 
    // Inject DNSSEC hold period meta if available
    try { $dnssecHold = $settings->get('dnssec_hold_period_days'); if ($dnssecHold) { echo '<meta name="dnssec-hold-days" content="'.htmlspecialchars($dnssecHold).'">'; } } catch (Exception $e) { /* ignore */ }
    ?>
    
    <!-- Bootstrap CSS Theme -->
    <link href="<?php echo $settings->getThemeUrl(); ?>" rel="stylesheet" id="theme-stylesheet" data-theme="<?php echo htmlspecialchars($settings->getCurrentTheme()); ?>" data-mode="<?php echo htmlspecialchars($settings->getThemeMode()); ?>">
    <?php include __DIR__ . '/theme_auto.php'; ?>
    
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" crossorigin="anonymous">
    
    <!-- Bootstrap Icons Fallback -->
    <link rel="preload" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/fonts/bootstrap-icons.woff2" as="font" type="font/woff2" crossorigin="anonymous">
    <link rel="preload" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/fonts/bootstrap-icons.woff" as="font" type="font/woff" crossorigin="anonymous">
    
    <!-- Custom CSS with cache-busting -->
    <?php 
        $customCssPath = $_SERVER['DOCUMENT_ROOT'] . '/assets/css/custom.css';
        $themeSysCssPath = $_SERVER['DOCUMENT_ROOT'] . '/assets/css/theme-system.css';
        $customCssVer = @filemtime($customCssPath) ?: 1;
        $themeSysCssVer = @filemtime($themeSysCssPath) ?: 1;
    ?>
    <link href="/assets/css/custom.css?v=<?php echo $customCssVer; ?>" rel="stylesheet">
    
    <!-- Theme System CSS with cache-busting -->
    <link href="/assets/css/theme-system.css?v=<?php echo $themeSysCssVer; ?>" rel="stylesheet">
    
    <!-- CSRF Token for JavaScript -->
    <script>
        // Helper function for AJAX requests with CSRF protection
        function makeRequest(url, options = {}) {
            options.headers = options.headers || {};
            
            // Add CSRF token if available (can be implemented later)
            const csrfToken = document.querySelector('meta[name="csrf-token"]');
            if (csrfToken) {
                options.headers['X-CSRF-Token'] = csrfToken.getAttribute('content');
            }
            
            return fetch(url, options);
        }
        
        // Show alert message
        function showAlert(type, message) {
            const alertDiv = document.createElement('div');
            alertDiv.className = `alert alert-${type} alert-dismissible fade show alert-notification`;
            alertDiv.innerHTML = `
                ${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            `;
            document.body.appendChild(alertDiv);
            // Auto-remove THIS alert after 5 seconds
            setTimeout(() => {
                if (alertDiv) {
                    const bsAlert = new bootstrap.Alert(alertDiv);
                    bsAlert.close();
                }
            }, 5000);
        }
        
        // Add some interactive enhancements
        document.addEventListener('DOMContentLoaded', function() {
            // Debug Bootstrap Icons loading (temporarily disabled)
            // checkBootstrapIcons();
            
            // Add tooltips to buttons
            var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
            var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
                return new bootstrap.Tooltip(tooltipTriggerEl);
            });
        });
        
        // Check if Bootstrap Icons are loading properly
        function checkBootstrapIcons() {
            // Create a test element to check Bootstrap Icons
            var testElement = document.createElement('i');
            testElement.className = 'bi bi-house';
            testElement.style.position = 'absolute';
            testElement.style.left = '-9999px';
            testElement.style.fontSize = '16px';
            document.body.appendChild(testElement);
            
            // Check if the icon is rendered after a delay
            setTimeout(function() {
                var computedStyle = window.getComputedStyle(testElement, ':before');
                var content = computedStyle.getPropertyValue('content');
                var fontFamily = computedStyle.getPropertyValue('font-family');
                
                console.log('Bootstrap Icons check:', {
                    content: content,
                    fontFamily: fontFamily,
                    element: testElement
                });
                
                if (!content || content === 'none' || content === '""') {
                    console.warn('Bootstrap Icons not rendering properly');
                    // Force reload Bootstrap Icons
                    reloadBootstrapIcons();
                } else {
                    console.log('Bootstrap Icons loaded successfully');
                }
                
                document.body.removeChild(testElement);
            }, 500);
        }
        
        // Force reload Bootstrap Icons
        function reloadBootstrapIcons() {
            console.log('Attempting to reload Bootstrap Icons...');
            
            // Remove existing Bootstrap Icons link
            var existingLink = document.querySelector('link[href*="bootstrap-icons"]');
            if (existingLink) {
                existingLink.remove();
            }
            
            // Add new Bootstrap Icons link with cache busting
            var newLink = document.createElement('link');
            newLink.rel = 'stylesheet';
            newLink.href = 'https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css?v=' + Date.now();
            newLink.crossOrigin = 'anonymous';
            document.head.appendChild(newLink);
            
            console.log('Bootstrap Icons CSS reloaded');
        }
    </script>
    
    <!-- CSRF Token Meta Tag -->
    <?php 
    // Ensure CSRF token meta tag is always present after bootstrap
    $headerCsrf = isset($csrfToken) ? $csrfToken : (function_exists('csrf_token') ? csrf_token() : '');
    if (!empty($headerCsrf)): ?>
        <meta name="csrf-token" content="<?php echo htmlspecialchars($headerCsrf); ?>">
    <?php endif; ?>
</head>
<body<?php if ($bodyClasses): ?> class="<?php echo $bodyClasses; ?>"<?php endif; ?>>
    <!-- Top Navigation -->
    <nav class="navbar navbar-dark sticky-top bg-dark py-1 shadow navbar-main">
        <div class="container-fluid">
            <?php $brandHome = $user->isSuperAdmin($currentUser['id']) ? 'admin_dashboard' : 'zone_manage'; ?>
            <a class="navbar-brand d-flex align-items-center px-2" href="?page=<?php echo $brandHome; ?>">
                <?php if (!empty($branding['site_logo'])): ?>
                    <img src="<?php echo htmlspecialchars($branding['site_logo']); ?>" alt="<?php echo htmlspecialchars($branding['site_name']); ?> logo" class="me-2 brand-logo">
                <?php else: ?>
                    <img src="/assets/img/pdns_logo.png" alt="<?php echo htmlspecialchars($branding['site_name']); ?> logo" class="me-2 brand-logo">
                <?php endif; ?>
                <span class="text-truncate brand-text"><?php echo htmlspecialchars($branding['site_name']); ?></span>
            </a>
            
            <div class="dropdown">
                <a class="nav-link dropdown-toggle text-white px-3 navbar-dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                     <i class="bi bi-person me-1"></i>
                     <?php echo htmlspecialchars($currentUser['username']); ?>
                 </a>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li><h6 class="dropdown-header">
                        <i class="bi bi-person-circle me-2"></i>
                        <?php echo htmlspecialchars($currentUser['username']); ?>
                    </h6></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="?page=profile">
                        <i class="bi bi-person-gear me-2"></i>Profile Settings
                    </a></li>
                    <?php if ($user->isSuperAdmin($currentUser['id'])): ?>
                    <li><a class="dropdown-item" href="#" onclick="toggleTheme()">
                        <i class="bi bi-palette me-2"></i>Theme Selection
                    </a></li>
                    <?php endif; ?>
                    <?php if ($user->isSuperAdmin($currentUser['id'])): ?>
                    <li><hr class="dropdown-divider"></li>
                    <li><h6 class="dropdown-header text-danger">
                        <i class="bi bi-award me-2"></i>
                        Super Admin
                    </h6></li>
                    <li><a class="dropdown-item" href="?page=admin_dashboard">
                        <i class="bi bi-speedometer2 me-2"></i>System Administration
                    </a></li>
                    <li><a class="dropdown-item" href="?page=admin_users">
                        <i class="bi bi-people me-2"></i>User Management
                    </a></li>
                    <li><a class="dropdown-item" href="?page=admin_tenants">
                        <i class="bi bi-building me-2"></i>Tenant Management
                    </a></li>
                    <li><a class="dropdown-item" href="?page=admin_settings">
                        <i class="bi bi-gear me-2"></i>Global Settings
                    </a></li>
                    <li><a class="dropdown-item" href="?page=admin_dns_settings">
                        <i class="bi bi-globe me-2"></i>DNS Settings
                    </a></li>
                    <li><a class="dropdown-item" href="?page=admin_email_settings">
                        <i class="bi bi-envelope me-2"></i>Email Settings
                    </a></li>
                    <li><a class="dropdown-item" href="?page=admin_license">
                        <i class="bi bi-shield-lock me-2"></i>License Management
                    </a></li>
                    <li><a class="dropdown-item" href="?page=admin_audit">
                        <i class="bi bi-clipboard-data me-2"></i>Audit Logs
                    </a></li>
                    <?php else: ?>
                    <?php 
                    // Check if user has tenant access (non-super admin with tenant assignments)
                    $userTenants = $user->getUserTenants($currentUser['id']);
                    if (!empty($userTenants)): 
                    ?>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item" href="?page=admin_tenants">
                        <i class="bi bi-building-gear me-2"></i>Tenant Management
                    </a></li>
                    <?php endif; ?>
                    <?php endif; ?>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item text-danger" href="?page=logout">
                        <i class="bi bi-box-arrow-right me-2"></i>Logout
                    </a></li>
                </ul>
            </div>
        </div>
    </nav>
