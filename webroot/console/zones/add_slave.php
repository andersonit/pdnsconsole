<?php
/**
 * PDNS Console
 * Copyright (c) 2025 Neowyze LLC
 *
 * Licensed under the Business Source License 1.0.
 * You may use this file in compliance with the license terms.
 *
 * License details: https://github.com/andersonit/pdnsconsole/blob/main/LICENSE.md
 */

// Ensure database instance is available before any license checks/output
if (!isset($db)) {
    $db = Database::getInstance();
}

// License near-limit warning (captured for later display inside page body)
$licenseBannerHtml = '';
if (class_exists('LicenseManager')) {
    $ls = LicenseManager::getStatus();
    if (!$ls['unlimited']) {
        $row = $db->fetch("SELECT COUNT(*) c FROM domains");
        $used = (int)($row['c'] ?? 0);
        $limit = (int)$ls['max_domains'];
        if ($used >= $limit) {
            $licenseBannerHtml = '<div class="alert alert-danger d-flex align-items-center" role="alert"><i class="bi bi-exclamation-triangle me-2"></i><div>You have reached your domain limit ('.htmlspecialchars($limit).'). Upgrade your license to add more domains.</div><a class="btn btn-sm btn-light ms-auto" href="?page=admin_license">Upgrade</a></div>';
        } else {
            $percent = ($limit>0)?($used/$limit*100):0;
            if ($percent >= 80) {
                $licenseBannerHtml = '<div class="alert alert-warning d-flex align-items-center" role="alert"><i class="bi bi-exclamation-circle me-2"></i><div>You are nearing your domain limit: '.htmlspecialchars($used).' / '.htmlspecialchars($limit).' ('.round($percent).'%). Consider upgrading.</div><a class="btn btn-sm btn-outline-dark ms-auto" href="?page=admin_license">Upgrade</a></div>';
            }
        }
    }
}
/**
 * PDNS Console - Add Slave Zone
 *
 * A slave (secondary) zone is a read-only copy of a zone hosted on an
 * external master DNS server. PowerDNS pulls the zone in via AXFR; no
 * records are created or edited in this console.
 */

// Get classes (currentUser is already set by index.php)
$user = new User();
$domain = new Domain();

// Check if user is super admin
$isSuperAdmin = $user->isSuperAdmin($currentUser['id']);

// Get user's tenants
$userTenants = [];
$selectedTenantId = null;

if (!$isSuperAdmin) {
    $tenantData = $user->getUserTenants($currentUser['id']);
    $userTenants = $tenantData;
    if (empty($userTenants)) {
        $error = 'No tenants assigned to your account. Please contact an administrator.';
    } else {
        $selectedTenantId = $userTenants[0]['tenant_id']; // Default to first tenant
    }
} else {
    // Super admin can see all tenants
    $db = Database::getInstance();
    $userTenants = $db->fetchAll("SELECT id as tenant_id, name FROM tenants WHERE is_active = 1 ORDER BY name");
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($error)) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Security token mismatch. Please try again.';
    } else {
    $domainName = trim($_POST['domain_name'] ?? '');
    $masters = trim($_POST['masters'] ?? '');
    $tenantId = intval($_POST['tenant_id'] ?? $selectedTenantId);

    try {
        if (empty($domainName)) {
            throw new Exception('Zone name is required.');
        }

        if (empty($masters)) {
            throw new Exception('At least one master server is required.');
        }

        if (empty($tenantId)) {
            throw new Exception('Tenant selection is required.');
        }

        // Verify tenant access
        if (!$isSuperAdmin) {
            $hasAccess = false;
            foreach ($userTenants as $tenant) {
                if ($tenant['tenant_id'] == $tenantId) {
                    $hasAccess = true;
                    break;
                }
            }
            if (!$hasAccess) {
                throw new Exception('Access denied to selected tenant.');
            }
        }

        // Create the slave zone (row only; records arrive via AXFR)
        $newDomainId = $domain->createSlaveDomain($domainName, $tenantId, $masters);

        // Best effort: ask PowerDNS to transfer the zone right away.
        // Failure is not fatal — the zone also transfers on PowerDNS's
        // own schedule once a node with secondary support sees it.
        $transferNote = '';
        try {
            require_once __DIR__ . '/../../classes/PdnsApiClient.php';
            $client = new PdnsApiClient();
            $client->axfrRetrieve($domainName);
            $transferNote = ' A zone transfer was requested from the master.';
        } catch (Exception $eTransfer) {
            $transferNote = ' The zone will transfer automatically once PowerDNS checks the master; you can also use "Request Transfer Now" on the records page.';
        }

        $_SESSION['success'] = "Slave zone '$domainName' created successfully.$transferNote Records appear once the first transfer completes.";

        // Redirect to the new zone's records page
        header("Location: ?page=records&domain_id=$newDomainId&created=1");
        exit;

    } catch (Exception $e) {
        $error = $e->getMessage();
    }
    }
}

// Page title
$pageTitle = 'Add Slave Zone';
?>

<?php include __DIR__ . '/../../includes/header.php'; ?>

<div class="container-fluid py-4">
    <?php include_once $_SERVER['DOCUMENT_ROOT'] . '/includes/breadcrumbs.php';
        renderBreadcrumb([
            ['label' => 'Zones', 'url' => '?page=zone_manage'],
            ['label' => 'Add Slave Zone']
        ], $isSuperAdmin);
    ?>
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <?php if (!empty($licenseBannerHtml)): ?>
                <div class="mb-3"><?= $licenseBannerHtml; ?></div>
            <?php endif; ?>
            <!-- Page Header -->
            <div class="mb-4">
                <h2 class="h4 mb-2">
                    <i class="bi bi-cloud-download me-2 text-primary"></i>
                    Add Slave Zone
                </h2>
                <p class="text-muted mb-0">Host a read-only copy of a zone that lives on an external DNS server</p>
            </div>

            <div class="alert alert-info alert-static">
                <i class="bi bi-info-circle me-2"></i>
                <strong>Use this only for domains hosted on external DNS servers.</strong>
                A slave zone is pulled from its master server by zone transfer (AXFR) and is
                <strong>read-only</strong> in this console — records can be viewed but not added,
                edited, or deleted here. All changes must be made on the master server.
                For zones managed in this console, use <a href="?page=zone_add" class="alert-link">Add Zone</a> instead.
            </div>

            <?php if (isset($error)): ?>
                <div class="alert alert-danger">
                    <i class="bi bi-exclamation-triangle me-2"></i>
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <?php if (!isset($error) || !empty($userTenants)): ?>
                <!-- Add Slave Zone Form -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="bi bi-globe2 me-2"></i>
                            Slave Zone Configuration
                        </h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" id="slaveZoneForm">
                            <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">

                            <div class="mb-3">
                                <label for="domain_name" class="form-label">
                                    Zone Name <span class="text-danger">*</span>
                                </label>
                                <input type="text"
                                       class="form-control form-control-lg"
                                       id="domain_name"
                                       name="domain_name"
                                       placeholder="example.com"
                                       value="<?php echo htmlspecialchars($_POST['domain_name'] ?? ''); ?>">
                                <div class="form-text">
                                    The zone exactly as it exists on the master server (e.g., example.com)
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="masters" class="form-label">
                                    Master Server(s) <span class="text-danger">*</span>
                                </label>
                                <input type="text"
                                       class="form-control form-control-lg"
                                       id="masters"
                                       name="masters"
                                       placeholder="192.0.2.53"
                                       value="<?php echo htmlspecialchars($_POST['masters'] ?? ''); ?>">
                                <div class="form-text">
                                    IP address or hostname of the external master. Multiple masters can be
                                    separated with commas. A non-standard port can be added as
                                    <code>host:port</code> (e.g., <code>192.0.2.53:5353</code>).
                                    The master must allow zone transfers (AXFR) from this server.
                                </div>
                            </div>

                            <?php if (count($userTenants) > 1 || $isSuperAdmin): ?>
                                <div class="mb-3">
                                    <label for="tenant_id" class="form-label">
                                        <?php echo $isSuperAdmin ? 'Assign to Tenant' : 'Tenant'; ?>
                                        <span class="text-danger">*</span>
                                    </label>
                                    <select class="form-select" id="tenant_id" name="tenant_id" required>
                                        <?php if ($isSuperAdmin): ?>
                                            <option value="">Select a tenant...</option>
                                        <?php endif; ?>
                                        <?php foreach ($userTenants as $tenant): ?>
                                            <?php
                                            $tenantId = $tenant['tenant_id'] ?? $tenant['id'];
                                            $tenantName = $tenant['name'];
                                            $isSelected = (isset($_POST['tenant_id']) && $_POST['tenant_id'] == $tenantId) ||
                                                         (!isset($_POST['tenant_id']) && $tenantId == $selectedTenantId);
                                            ?>
                                            <option value="<?php echo $tenantId; ?>" <?php echo $isSelected ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($tenantName); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            <?php else: ?>
                                <input type="hidden" name="tenant_id" value="<?php echo $selectedTenantId; ?>">
                            <?php endif; ?>

                            <div class="alert alert-warning">
                                <i class="bi bi-exclamation-circle me-2"></i>
                                <strong>Server requirement:</strong>
                                <span class="mb-0">
                                    At least one PowerDNS server using this database must run with
                                    secondary (slave) support enabled and be able to reach the master,
                                    or the zone will never transfer. No SOA or NS records are created
                                    locally — the zone starts empty and fills in on the first transfer.
                                </span>
                            </div>

                            <div class="d-flex justify-content-between">
                                <a href="?page=zone_manage" class="btn btn-secondary">
                                    <i class="bi bi-arrow-left me-1"></i>
                                    Back to Zones
                                </a>
                                <button type="submit" class="btn btn-primary">
                                    <i class="bi bi-cloud-download me-1"></i>
                                    Create Slave Zone
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
