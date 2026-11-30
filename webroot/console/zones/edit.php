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

/**
 * PDNS Console - Edit Zone
 */

// Get classes (currentUser is already set by index.php)
$user = new User();
$domain = new Domain();

// Check if user is super admin
$isSuperAdmin = $user->isSuperAdmin($currentUser['id']);

// Get domain ID
$domainId = intval($_GET['id'] ?? 0);
if (empty($domainId)) {
    header('Location: ?page=zone_manage');
    exit;
}

// Get user's tenants for non-super admin users
$userTenants = [];
if (!$isSuperAdmin) {
    $tenantData = $user->getUserTenants($currentUser['id']);
    $userTenants = array_column($tenantData, 'id');
    if (empty($userTenants)) {
        $error = 'No tenants assigned to your account. Please contact an administrator.';
    }
}

// Get domain info
$domainInfo = null;
try {
    $tenantId = null;
    if (!$isSuperAdmin && !empty($userTenants)) {
        $tenantId = $userTenants[0]; // Use first tenant for simplicity
    }
    
    $domainInfo = $domain->getDomainById($domainId, $tenantId);
    if (!$domainInfo) {
        $error = 'Zone not found or access denied.';
    }
} catch (Exception $e) {
    $error = 'Error loading zone: ' . $e->getMessage();
}

// Slave zones get a read-only variant of this page: their settings come
// from the master server, but the page still provides zone information
// and deletion of the local copy
$isSlaveZone = $domainInfo && strtoupper((string)($domainInfo['type'] ?? '')) === 'SLAVE';

// Get all tenants for super admin
$allTenants = [];
if ($isSuperAdmin && $domainInfo) {
    $db = Database::getInstance();
    $allTenants = $db->fetchAll("SELECT id, name FROM tenants WHERE is_active = 1 ORDER BY name");
}

// Handle form submission (never for slave zones: this handler would
// rewrite the zone type to NATIVE and corrupt the slave definition)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $domainInfo && $isSlaveZone) {
    $error = 'This is a slave zone. Its settings are managed on the master server and cannot be changed here.';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $domainInfo && !$isSlaveZone) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $error = 'Security token mismatch. Please try again.';
    } else {
    // Force Native mode for PDNS domains (UI removed)
    $domainType = 'NATIVE';
    $account = $_POST['account'] ?? $domainInfo['account'];
    $newTenantId = null;
    
    // Handle tenant assignment for super admin
    if ($isSuperAdmin && isset($_POST['tenant_id'])) {
        $newTenantId = intval($_POST['tenant_id']);
    }
    
    try {
        $updateData = [];
        
        // Update domain type if changed
        if ($domainType !== $domainInfo['type']) {
            $updateData['type'] = $domainType;
        }
        
        // Update account if changed
        if ($account !== $domainInfo['account']) {
            $updateData['account'] = $account;
        }
        
        // Update domain if there are changes
        if (!empty($updateData)) {
            $domain->updateDomain($domainId, $updateData, $tenantId);
        }
        
        // Handle tenant reassignment (super admin only)
        if ($isSuperAdmin && $newTenantId && $newTenantId != $domainInfo['tenant_id']) {
            $db = Database::getInstance();
            $db->beginTransaction();
            
            try {
                // Remove old tenant assignment
                $db->execute("DELETE FROM domain_tenants WHERE domain_id = ?", [$domainId]);
                
                // Add new tenant assignment
                $db->execute(
                    "INSERT INTO domain_tenants (domain_id, tenant_id) VALUES (?, ?)",
                    [$domainId, $newTenantId]
                );
                
                $db->commit();
                
                // Log the tenant change (uses trusted-proxy aware IP)
                (new AuditLog())->logAction(
                    $currentUser['id'],
                    'DOMAIN_TENANT_CHANGE',
                    'domain_tenants',
                    $domainId,
                    ['old_tenant_id' => $domainInfo['tenant_id']],
                    ['new_tenant_id' => $newTenantId]
                );
                
            } catch (Exception $e) {
                $db->rollback();
                throw $e;
            }
        }
        
        $success = 'Domain updated successfully!';
        
        // Refresh domain info
        $domainInfo = $domain->getDomainById($domainId, $tenantId);
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
    }
}

// Page title
$pageTitle = 'Edit Domain' . ($domainInfo ? ' - ' . $domainInfo['name'] : '');
?>

<?php include __DIR__ . '/../../includes/header.php'; ?>

<div class="container-fluid py-4">
    <?php if ($domainInfo): ?>
        <?php include_once $_SERVER['DOCUMENT_ROOT'] . '/includes/breadcrumbs.php';
            renderBreadcrumb([
                ['label' => 'Zones', 'url' => '?page=zone_manage'],
                ['label' => 'Edit Zone']
            ], $isSuperAdmin);
        ?>
    <?php endif; ?>
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <!-- Page Header -->
            <div class="mb-4">
                <h2 class="h4 mb-2">
                    <i class="bi bi-pencil me-2 text-primary"></i>
                    Edit Zone
                </h2>
                <?php if ($domainInfo): ?>
                    <?php if ($isSlaveZone): ?>
                        <p class="text-muted mb-0">Slave zone hosted on <strong><?php echo htmlspecialchars($domainInfo['master'] ?? ''); ?></strong> — read-only</p>
                    <?php else: ?>
                        <p class="text-muted mb-0">Modify settings for <strong><?php echo htmlspecialchars($domainInfo['name']); ?></strong></p>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <?php if (isset($error)): ?>
                <div class="alert alert-danger">
                    <i class="bi bi-exclamation-triangle me-2"></i>
                    <?php echo htmlspecialchars($error); ?>
                </div>
                
                <?php if (!$domainInfo): ?>
                    <div class="text-center">
                        <a href="?page=zone_manage" class="btn btn-primary">
                            <i class="bi bi-arrow-left me-1"></i>
                            Back to Zones
                        </a>
                    </div>
                <?php endif; ?>
            <?php endif; ?>

            <?php if (isset($success)): ?>
                <div class="alert alert-success">
                    <i class="bi bi-check-circle me-2"></i>
                    <?php echo htmlspecialchars($success); ?>
                </div>
            <?php endif; ?>

            <?php if ($domainInfo): ?>
                <!-- Zone Edit Form -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="bi bi-gear me-2"></i>
                            Zone Settings
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php if ($isSlaveZone): ?>
                            <div class="alert alert-info alert-static">
                                <i class="bi bi-cloud-download me-2"></i>
                                <strong>Slave Zone — Read-Only.</strong>
                                This zone is hosted on the external master server
                                <code><?php echo htmlspecialchars($domainInfo['master'] ?? ''); ?></code>
                                and pulled in by zone transfer. Its settings and records are managed
                                on the master and cannot be changed here. You can delete the local
                                copy below — that does not affect the master.
                            </div>
                        <?php endif; ?>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Zone Name</label>
                                        <input type="text" class="form-control" 
                                               value="<?php echo htmlspecialchars($domainInfo['name']); ?>" 
                                               readonly>
                                        <div class="form-text">Zone name cannot be changed after creation</div>
                                    </div>
                                </div>
                                <!-- Domain Type UI removed; system operates in Native mode -->
                            </div>

                            <div class="mb-3">
                                <label for="account" class="form-label">Account</label>
                                <input type="text" class="form-control" id="account" name="account"
                                       value="<?php echo htmlspecialchars($domainInfo['account'] ?? ''); ?>"
                                       placeholder="Optional account identifier" <?php echo $isSlaveZone ? 'readonly' : ''; ?>>
                                <div class="form-text">Used for organizing domains (optional)</div>
                            </div>

                            <?php if ($isSuperAdmin && !empty($allTenants)): ?>
                                <div class="mb-3">
                                    <label for="tenant_id" class="form-label">Assigned Tenant</label>
                                    <select class="form-select" id="tenant_id" name="tenant_id" <?php echo $isSlaveZone ? 'disabled' : ''; ?>>
                                        <option value="">Unassigned</option>
                                        <?php foreach ($allTenants as $tenant): ?>
                                            <option value="<?php echo $tenant['id']; ?>" 
                                                    <?php echo $domainInfo['tenant_id'] == $tenant['id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($tenant['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="form-text">Assign zone to a tenant organization</div>
                                </div>
                            <?php endif; ?>

                            <div class="d-flex justify-content-between">
                                <a href="?page=zone_manage" class="btn btn-secondary">
                                    <i class="bi bi-arrow-left me-1"></i>
                                    Back to Zones
                                </a>
                                <div>
                                    <a href="?page=records&domain_id=<?php echo $domainInfo['id']; ?>"
                                       class="btn btn-outline-primary me-2">
                                        <i class="bi bi-list-ul me-1"></i>
                                        Manage Records
                                    </a>
                                    <?php if (!$isSlaveZone): ?>
                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-check-circle me-1"></i>
                                        Update Domain
                                    </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Domain Information -->
                <div class="row mt-4">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h6 class="card-title mb-0">
                                    <i class="bi bi-info-circle me-2"></i>
                                    Domain Information
                                </h6>
                            </div>
                            <div class="card-body">
                                <dl class="row mb-0">
                                    <dt class="col-sm-4">Domain ID:</dt>
                                    <dd class="col-sm-8"><?php echo $domainInfo['id']; ?></dd>
                                    
                                    <dt class="col-sm-4">Type:</dt>
                                    <dd class="col-sm-8">
                                        <span class="badge bg-secondary">
                                            <?php echo htmlspecialchars($domainInfo['type']); ?>
                                        </span>
                                    </dd>

                                    <?php if ($isSlaveZone): ?>
                                        <dt class="col-sm-4">Master:</dt>
                                        <dd class="col-sm-8">
                                            <code><?php echo htmlspecialchars($domainInfo['master'] ?? ''); ?></code>
                                        </dd>

                                        <dt class="col-sm-4">Last Check:</dt>
                                        <dd class="col-sm-8">
                                            <?php echo !empty($domainInfo['last_check']) ? htmlspecialchars(date('M j, Y H:i:s', (int)$domainInfo['last_check'])) : 'Never'; ?>
                                        </dd>
                                    <?php endif; ?>

                                    <?php if ($domainInfo['tenant_name']): ?>
                                        <dt class="col-sm-4">Tenant:</dt>
                                        <dd class="col-sm-8">
                                            <span class="badge bg-primary">
                                                <?php echo htmlspecialchars($domainInfo['tenant_name']); ?>
                                            </span>
                                        </dd>
                                    <?php endif; ?>
                                </dl>
                            </div>
                        </div>
                    </div>
                    
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h6 class="card-title mb-0">
                                    <i class="bi bi-activity me-2"></i>
                                    Quick Actions
                                </h6>
                            </div>
                            <div class="card-body">
                                <div class="d-grid gap-2">
                                    <a href="?page=records&domain_id=<?php echo $domainInfo['id']; ?>"
                                       class="btn btn-outline-primary btn-sm">
                                        <i class="bi bi-list-ul me-1"></i>
                                        Manage DNS Records
                                    </a>
                                    <?php if (!$isSlaveZone): ?>
                                    <a href="?page=records&domain_id=<?php echo $domainInfo['id']; ?>&action=add"
                                       class="btn btn-outline-success btn-sm">
                                        <i class="bi bi-plus-circle me-1"></i>
                                        Add New Record
                                    </a>
                                    <?php endif; ?>
                                    <?php if ($isSuperAdmin): ?>
                    <button type="button" class="btn btn-outline-danger btn-sm" 
                        onclick="openZoneDeleteModal(<?php echo $domainInfo['id']; ?>, '<?php echo htmlspecialchars($domainInfo['name'], ENT_QUOTES); ?>')">
                                            <i class="bi bi-trash me-1"></i>
                                            Delete Domain
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-exclamation-triangle text-danger me-2"></i>
                    Confirm Domain Deletion
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you absolutely sure you want to delete the zone <strong id="deleteDomainName"></strong>?</p>
                <?php if ($isSlaveZone): ?>
                <div class="alert alert-info alert-static small">
                    <i class="bi bi-cloud-download me-2"></i>
                    <strong>Slave zone:</strong> only the local copy is removed. The zone on the
                    master server (<code><?php echo htmlspecialchars($domainInfo['master'] ?? ''); ?></code>)
                    is not affected, and the slave zone can be re-added at any time.
                </div>
                <?php endif; ?>
                <div class="alert alert-warning mb-3">
                    <i class="bi bi-exclamation-triangle me-2"></i>
                    <strong>Irreversible operation.</strong> This will permanently remove:
                    <ul class="mt-2 mb-0 small">
                        <li>All DNS records (A, AAAA, CNAME, MX, TXT, etc.)</li>
                        <li>DNSSEC keys and signing metadata</li>
                        <li>Zone metadata and comments</li>
                        <li>Tenant association</li>
                        <li>Dynamic DNS configuration (if present)</li>
                    </ul>
                    <div class="mt-2 small">This action cannot be undone.</div>
                </div>
                <div class="alert alert-danger small">
                    <i class="bi bi-shield-exclamation me-2"></i>
                    Ensure any dependent services are reconfigured before deleting this zone.
                </div>
                <div class="mb-2 small fw-semibold" id="deleteInstruction"></div>
                <div class="mb-3">
                    <input type="text" class="form-control form-control-sm" id="deleteConfirmInput" placeholder="Type here to confirm" autocomplete="off">
                </div>
                <div class="small text-muted" id="deleteConfirmHint"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <form method="POST" action="?page=zone_delete" class="d-inline" id="deleteDomainForm">
                    <input type="hidden" name="domain_id" id="deleteDomainId">
                    <input type="hidden" name="confirm_value" id="deleteConfirmValue">
                    <input type="hidden" name="csrf_token" value="<?php echo csrf_token(); ?>">
                    <button type="submit" class="btn btn-danger" id="deleteSubmitBtn" disabled>
                        <i class="bi bi-trash me-1"></i>
                        Delete Domain
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
const zoneType = <?php echo json_encode($domainInfo['zone_type'] ?? 'forward'); ?>;
const zoneName = <?php echo json_encode($domainInfo['name'] ?? ''); ?>;
let requiredDeleteText = zoneType === 'reverse' ? 'confirm' : zoneName;

function openZoneDeleteModal(domainId, domainName) {
    document.getElementById('deleteDomainId').value = domainId;
    document.getElementById('deleteDomainName').textContent = domainName;
    requiredDeleteText = (zoneType === 'reverse') ? 'confirm' : domainName;
    const instruction = zoneType === 'reverse'
        ? 'Type \"confirm\" to permanently delete this reverse zone.'
        : 'Type the full zone name exactly to confirm deletion.';
    document.getElementById('deleteInstruction').textContent = instruction;
    document.getElementById('deleteConfirmHint').textContent = 'Required: ' + requiredDeleteText;
    const input = document.getElementById('deleteConfirmInput');
    input.value = '';
    document.getElementById('deleteSubmitBtn').disabled = true;
    
    const modal = new bootstrap.Modal(document.getElementById('deleteModal'));
    modal.show();
}

document.addEventListener('DOMContentLoaded', () => {
    const input = document.getElementById('deleteConfirmInput');
    const hidden = document.getElementById('deleteConfirmValue');
    const btn = document.getElementById('deleteSubmitBtn');
    if (input) {
        input.addEventListener('input', () => {
            const val = input.value.trim();
            const match = zoneType === 'reverse' ? (val.toLowerCase() === requiredDeleteText) : (val === requiredDeleteText);
            btn.disabled = !match;
            hidden.value = val;
        });
    }
});
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
