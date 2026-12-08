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
 * PDNS Console - Theme Switcher API
 */

// Bootstrap loads the config, core classes and the database-backed session
// handler, so $_SESSION is the real login session (same pattern as
// api/pdns.php). This file previously started its own file-based session,
// which never sees the login state.
require_once __DIR__ . '/../includes/bootstrap.php';

// Set JSON response header
header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

// Authentication: theme settings are global (they change the UI for every
// user), so reads and writes both require a logged-in session.
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

// No CORS headers: this API is only consumed by the console's own same-origin
// UI. The previous Access-Control-Allow-Origin: * (with preflight handling)
// let any website drive this API from a logged-in admin's browser.

try {
    // Initialize settings (Database is initialized as singleton inside Settings)
    $settings = new Settings();

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        // Get available themes and current theme with dark mode info
        $themeInfo = $settings->getThemeInfo();

        $response = [
            'success' => true,
            'current_theme' => $themeInfo['theme'],
            'mode' => $themeInfo['mode'],
            'theme_name' => $themeInfo['theme_name'],
            'dark_mode' => $themeInfo['dark_mode'],
            'naturally_dark' => $themeInfo['naturally_dark'],
            'effective_dark' => $themeInfo['effective_dark'],
            'available_themes' => AVAILABLE_THEMES,
            'theme_categories' => THEME_CATEGORIES,
            'naturally_dark_themes' => NATURALLY_DARK_THEMES,
            'theme_url' => $themeInfo['theme_url']
        ];

        echo json_encode($response);

    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Handle theme change or dark mode toggle
        $input = json_decode(file_get_contents('php://input'), true);

        if (isset($input['mode'])) {
            // Appearance mode: auto (system) / light / dark
            $mode = $input['mode'];

            if (!in_array($mode, ['auto', 'light', 'dark'], true)) {
                throw new Exception('Invalid appearance mode');
            }

            $success = $settings->setThemeMode($mode);

            if ($success) {
                $themeInfo = $settings->getThemeInfo();
                $response = [
                    'success' => true,
                    'message' => 'Appearance updated successfully',
                    'theme' => $themeInfo['theme'],
                    'mode' => $themeInfo['mode'],
                    'theme_name' => $themeInfo['theme_name'],
                    'dark_mode' => $themeInfo['dark_mode'],
                    'naturally_dark' => $themeInfo['naturally_dark'],
                    'effective_dark' => $themeInfo['effective_dark'],
                    'theme_url' => $themeInfo['theme_url']
                ];
            } else {
                throw new Exception('Failed to update appearance mode');
            }

        } elseif (isset($input['theme'])) {
            // Change theme
            $theme = $input['theme'];

            if (!$settings->isValidTheme($theme)) {
                throw new Exception('Invalid theme name');
            }

            $success = $settings->setTheme($theme);

            if ($success) {
                $themeInfo = $settings->getThemeInfo();
                $response = [
                    'success' => true,
                    'message' => 'Theme updated successfully',
                    'theme' => $themeInfo['theme'],
                    'mode' => $themeInfo['mode'],
                    'theme_name' => $themeInfo['theme_name'],
                    'dark_mode' => $themeInfo['dark_mode'],
                    'naturally_dark' => $themeInfo['naturally_dark'],
                    'effective_dark' => $themeInfo['effective_dark'],
                    'theme_url' => $themeInfo['theme_url']
                ];
            } else {
                throw new Exception('Failed to update theme');
            }

        } elseif (isset($input['dark_mode'])) {
            // Toggle dark mode
            $darkMode = (bool)$input['dark_mode'];
            $success = $settings->setDarkMode($darkMode);

            if ($success) {
                $themeInfo = $settings->getThemeInfo();
                $response = [
                    'success' => true,
                    'message' => 'Dark mode ' . ($darkMode ? 'enabled' : 'disabled'),
                    'theme' => $themeInfo['theme'],
                    'mode' => $themeInfo['mode'],
                    'theme_name' => $themeInfo['theme_name'],
                    'dark_mode' => $themeInfo['dark_mode'],
                    'naturally_dark' => $themeInfo['naturally_dark'],
                    'effective_dark' => $themeInfo['effective_dark'],
                    'theme_url' => $themeInfo['theme_url']
                ];
            } else {
                throw new Exception('Failed to update dark mode setting');
            }

        } else {
            throw new Exception('Either theme or dark_mode parameter required');
        }

        echo json_encode($response);

    } else {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    }

} catch (Exception $e) {
    // Full details go to the server error log only. The client gets a generic
    // message: the previous response included the exception message plus the
    // file path, line number and full stack trace.
    error_log("Theme API Error: " . $e->getMessage());
    error_log("Stack trace: " . $e->getTraceAsString());

    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Internal server error'
    ]);
}
?>
