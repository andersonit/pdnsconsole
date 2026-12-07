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
 * PDNS Console - REST API v1
 *
 * Path: /api/v1/... (pretty URLs reach this file through the
 * index.php fallback in webroot/index.php; direct access via
 * /api/v1.php/... with PATH_INFO or ?path= works too)
 *
 * Auth: per-user API keys, sent as "Authorization: Bearer <key>".
 * Scopes are hierarchical: read < write < admin. A key inherits its
 * owner's role and tenant assignments; tenant isolation is enforced
 * on every zone/record access. Admin endpoints additionally require
 * the key owner to be a super admin.
 *
 * All responses are JSON. Success: {"data": ..., "meta": {...}}
 * Errors:  {"error": {"code": ..., "message": ...}}
 *
 * Full contract: docs/openapi.yaml. Guide: docs/REST_API.md.
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../classes/PdnsApiClient.php';

// Guarantee clean JSON output even if something echoed earlier
if (function_exists('ob_get_level') && ob_get_level() === 0) { ob_start(); }

// The REST API authenticates with Bearer keys only. Suppress any
// ambient web-session identity so the Domain/Records classes do not
// write their own audit entries — the API logs every write itself,
// with the API key identity attached.
if (isset($_SESSION['user_id'])) { unset($_SESSION['user_id']); }

/* ---------------------------------------------------------------------
 * Response helpers
 * ------------------------------------------------------------------- */

function api_respond($status, $payload) {
    http_response_code($status);
    if ($status === 204) {
        // No Content: flush any buffered output and send an empty body
        if (function_exists('ob_get_level') && ob_get_level() > 0) {
            while (ob_get_level() > 0) { ob_end_clean(); }
        }
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    $json = json_encode($payload, JSON_UNESCAPED_SLASHES);
    if (function_exists('ob_get_level') && ob_get_level() > 0) {
        while (ob_get_level() > 0) { ob_end_clean(); }
    }
    echo $json;
    exit;
}

function api_data($status, $data, $meta = null) {
    $payload = ['data' => $data];
    if ($meta !== null) { $payload['meta'] = $meta; }
    api_respond($status, $payload);
}

function api_error_response($status, $code, $message, $retryAfter = null) {
    if ($retryAfter !== null) {
        header('Retry-After: ' . max(1, (int)$retryAfter));
    }
    api_respond($status, ['error' => ['code' => $code, 'message' => $message]]);
}

/** Throw an ApiException (caught by the dispatcher at the bottom). */
function api_fail($status, $code, $message) {
    throw new ApiException($status, $code, $message);
}

/**
 * Map exceptions thrown by the Domain/Records classes (plain
 * Exception with a message) onto API errors.
 */
function api_map_class_exception(Exception $e) {
    $msg = $e->getMessage();
    if (stripos($msg, 'not found or access denied') !== false) {
        return new ApiException(404, 'not_found', $msg);
    }
    if (stripos($msg, 'already exists') !== false) {
        return new ApiException(409, 'conflict', $msg);
    }
    if (stripos($msg, 'slave') !== false) {
        return new ApiException(403, 'zone_read_only', $msg);
    }
    if (stripos($msg, 'limit') !== false) {
        return new ApiException(422, 'limit_reached', $msg);
    }
    return new ApiException(422, 'validation_failed', $msg);
}

/* ---------------------------------------------------------------------
 * Request helpers
 * ------------------------------------------------------------------- */

/** Decode the JSON request body (empty body => empty array). */
function api_body() {
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        api_fail(400, 'invalid_json', 'Request body must be a valid JSON object.');
    }
    return $data;
}

/** Pagination parameters: [page, per_page, offset]. */
function api_pagination() {
    $page = max(1, (int)($_GET['page'] ?? 1));
    $perPage = (int)($_GET['per_page'] ?? 25);
    $perPage = max(1, min(100, $perPage));
    return [$page, $perPage, ($page - 1) * $perPage];
}

function api_pagination_meta($page, $perPage, $total) {
    return [
        'page' => $page,
        'per_page' => $perPage,
        'total' => (int)$total,
        'total_pages' => (int)ceil(((int)$total) / max(1, $perPage))
    ];
}

/* ---------------------------------------------------------------------
 * Audit helper — every API write is logged with the key identity
 * ------------------------------------------------------------------- */

function api_audit($auth, $action, $table, $recordId, $oldValues, $newValues, $extraMeta = []) {
    $meta = array_merge([
        'via' => 'api',
        'api_key_id' => (int)$auth['key']['id'],
        'api_key_name' => $auth['key']['name']
    ], $extraMeta);
    (new AuditLog())->logAction(
        (int)$auth['user']['id'], $action, $table, $recordId,
        $oldValues, $newValues, null, $meta
    );
}

/* ---------------------------------------------------------------------
 * Tenant / zone resolution
 * ------------------------------------------------------------------- */

/**
 * Fetch a zone and enforce tenant isolation. Zones outside the key
 * owner's tenants are reported as 404 so their existence is not
 * leaked to other tenants.
 */
function api_resolve_domain($auth, $domainId) {
    $domain = (new Domain())->getDomainById((int)$domainId);
    if (!$domain) {
        api_fail(404, 'zone_not_found', 'Zone not found.');
    }
    if (!$auth['is_super_admin']) {
        $tid = isset($domain['tenant_id']) && $domain['tenant_id'] !== null ? (int)$domain['tenant_id'] : null;
        if ($tid === null || !in_array($tid, $auth['tenant_ids'], true)) {
            api_fail(404, 'zone_not_found', 'Zone not found.');
        }
    }
    return $domain;
}

/** The tenant id to pass to Domain/Records methods for a zone row. */
function api_domain_tenant($domain) {
    return isset($domain['tenant_id']) && $domain['tenant_id'] !== null ? (int)$domain['tenant_id'] : null;
}

/**
 * Decide which tenant a zone creation belongs to.
 */
function api_resolve_create_tenant($auth, $body) {
    if ($auth['is_super_admin']) {
        $rows = Database::getInstance()->fetchAll("SELECT id FROM tenants WHERE is_active = 1");
        $candidates = array_map(function ($r) { return (int)$r['id']; }, $rows);
    } else {
        $candidates = $auth['tenant_ids'];
    }

    if (isset($body['tenant_id']) && $body['tenant_id'] !== '' && $body['tenant_id'] !== null) {
        $tid = (int)$body['tenant_id'];
        if (!in_array($tid, $candidates, true)) {
            api_fail(403, 'tenant_forbidden', 'The key owner does not have access to the requested tenant.');
        }
        return $tid;
    }
    if (count($candidates) === 1) {
        return $candidates[0];
    }
    if (count($candidates) === 0) {
        api_fail(403, 'no_tenant', 'The key owner is not assigned to any tenant.');
    }
    api_fail(422, 'tenant_required', 'tenant_id is required: the key owner has access to multiple tenants.');
}

/* ---------------------------------------------------------------------
 * Resource shapes
 * ------------------------------------------------------------------- */

function api_zone_shape($row) {
    return [
        'id' => (int)$row['id'],
        'name' => $row['name'],
        'type' => strtoupper((string)($row['type'] ?? 'NATIVE')),
        'zone_type' => $row['zone_type'] ?? 'forward',
        'master' => $row['master'] ?? null,
        'tenant_id' => isset($row['tenant_id']) && $row['tenant_id'] !== null ? (int)$row['tenant_id'] : null,
        'tenant_name' => $row['tenant_name'] ?? null,
        'record_count' => isset($row['record_count']) ? (int)$row['record_count'] : null,
        'dnssec_enabled' => isset($row['dnssec_enabled']) ? ((int)$row['dnssec_enabled'] > 0) : null,
        'created_at' => $row['domain_created'] ?? null
    ];
}

function api_record_shape($row, $domainId = null) {
    return [
        'id' => (int)$row['id'],
        'domain_id' => isset($row['domain_id']) ? (int)$row['domain_id'] : ($domainId !== null ? (int)$domainId : null),
        'name' => $row['name'],
        'type' => $row['type'],
        'content' => $row['content'],
        'ttl' => isset($row['ttl']) ? (int)$row['ttl'] : null,
        'prio' => isset($row['prio']) ? (int)$row['prio'] : 0,
        'disabled' => isset($row['disabled']) ? ((int)$row['disabled'] === 1) : false,
        'auth' => isset($row['auth']) ? ((int)$row['auth'] === 1) : true
    ];
}

function api_user_shape($row) {
    return [
        'id' => (int)$row['id'],
        'username' => $row['username'],
        'email' => $row['email'],
        'role' => $row['role'],
        'is_active' => ((int)($row['is_active'] ?? 0) === 1),
        'created_at' => $row['created_at'] ?? null,
        'last_login' => $row['last_login'] ?? null
    ];
}

/* ---------------------------------------------------------------------
 * Zone handlers
 * ------------------------------------------------------------------- */

function api_zones_list($auth) {
    ApiKey::requireScope($auth, 'read');
    [$page, $perPage, $offset] = api_pagination();
    $search = trim((string)($_GET['search'] ?? ''));
    $zoneType = trim((string)($_GET['zone_type'] ?? ''));
    if ($zoneType !== '' && !in_array($zoneType, ['forward', 'reverse'], true)) {
        api_fail(422, 'validation_failed', "zone_type must be 'forward' or 'reverse'.");
    }
    $domainObj = new Domain();

    if ($auth['is_super_admin']) {
        $tenantFilter = isset($_GET['tenant_id']) && $_GET['tenant_id'] !== '' ? (int)$_GET['tenant_id'] : '';
        $rows = $domainObj->getAllDomains($search, $zoneType, $tenantFilter, $perPage, $offset);
        $total = $domainObj->getAllDomainsCount($search, $zoneType, $tenantFilter);
    } elseif (count($auth['tenant_ids']) === 1) {
        $tid = $auth['tenant_ids'][0];
        $rows = $domainObj->getDomainsForTenant($tid, $search, $zoneType, $perPage, $offset);
        $total = $domainObj->getDomainCountForTenant($tid, $search, $zoneType);
    } else {
        // Multiple tenants: merge per-tenant lists, then paginate.
        $all = [];
        foreach ($auth['tenant_ids'] as $tid) {
            $all = array_merge($all, $domainObj->getDomainsForTenant($tid, $search, $zoneType, 100000, 0));
        }
        usort($all, function ($a, $b) { return strcmp($a['name'], $b['name']); });
        $total = count($all);
        $rows = array_slice($all, $offset, $perPage);
    }

    api_data(200, array_map('api_zone_shape', $rows), api_pagination_meta($page, $perPage, $total));
}

function api_zones_create($auth) {
    ApiKey::requireScope($auth, 'write');
    $body = api_body();
    $tenantId = api_resolve_create_tenant($auth, $body);
    $domainObj = new Domain();

    $type = strtolower(trim((string)($body['type'] ?? 'native')));
    $zoneType = strtolower(trim((string)($body['zone_type'] ?? 'forward')));
    if (!in_array($zoneType, ['forward', 'reverse'], true)) {
        api_fail(422, 'validation_failed', "zone_type must be 'forward' or 'reverse'.");
    }

    try {
        if ($type === 'slave') {
            $name = trim((string)($body['name'] ?? ''));
            if ($name === '') {
                api_fail(422, 'validation_failed', 'name is required.');
            }
            if (empty($body['masters'])) {
                api_fail(422, 'validation_failed', 'masters is required for slave zones (comma-separated host[:port] list).');
            }
            $domainId = $domainObj->createSlaveDomain($name, $tenantId, (string)$body['masters']);
        } elseif ($type === 'native') {
            $name = trim((string)($body['name'] ?? ''));
            $subnet = isset($body['subnet']) ? trim((string)$body['subnet']) : null;
            if ($zoneType === 'forward' && $name === '') {
                api_fail(422, 'validation_failed', 'name is required.');
            }
            if ($zoneType === 'reverse' && ($subnet === null || $subnet === '')) {
                api_fail(422, 'validation_failed', 'subnet is required for reverse zones.');
            }
            $domainId = $domainObj->createDomain($name, $tenantId, 'NATIVE', $zoneType, $subnet);
        } else {
            api_fail(422, 'validation_failed', "type must be 'native' or 'slave'.");
        }
    } catch (ApiException $e) {
        throw $e;
    } catch (Exception $e) {
        throw api_map_class_exception($e);
    }

    $domain = $domainObj->getDomainById($domainId);
    api_audit($auth, 'DOMAIN_CREATE', 'domains', (int)$domainId, null, [
        'name' => $domain['name'] ?? null,
        'type' => $domain['type'] ?? null,
        'zone_type' => $domain['zone_type'] ?? null,
        'tenant_id' => $tenantId
    ]);
    api_data(201, api_zone_shape($domain));
}

function api_zones_get($auth, $domainId) {
    ApiKey::requireScope($auth, 'read');
    $domain = api_resolve_domain($auth, $domainId);
    $db = Database::getInstance();
    $countRow = $db->fetch("SELECT COUNT(*) AS c FROM records WHERE domain_id = ?", [(int)$domainId]);
    $domain['record_count'] = (int)($countRow['c'] ?? 0);
    $keyRow = $db->fetch("SELECT COUNT(*) AS c FROM cryptokeys WHERE domain_id = ? AND active = 1", [(int)$domainId]);
    $domain['dnssec_enabled'] = (int)($keyRow['c'] ?? 0);
    $createdRow = $db->fetch("SELECT created_at FROM domain_tenants WHERE domain_id = ?", [(int)$domainId]);
    $domain['domain_created'] = $createdRow['created_at'] ?? null;
    api_data(200, api_zone_shape($domain));
}

function api_zones_update($auth, $domainId) {
    ApiKey::requireScope($auth, 'write');
    $domain = api_resolve_domain($auth, $domainId);
    $body = api_body();

    // Currently the only mutable zone field via the API is the master
    // list of a slave zone (validated exactly as at creation time).
    if (array_key_exists('masters', $body)) {
        if (strtoupper((string)$domain['type']) !== 'SLAVE') {
            api_fail(422, 'validation_failed', 'masters can only be set on slave zones.');
        }
        $domainObj = new Domain();
        try {
            $normalized = $domainObj->normalizeMasterList((string)$body['masters']);
        } catch (Exception $e) {
            throw api_map_class_exception($e);
        }
        Database::getInstance()->execute(
            "UPDATE domains SET master = ? WHERE id = ?",
            [$normalized, (int)$domainId]
        );
        api_audit($auth, 'DOMAIN_UPDATE', 'domains', (int)$domainId,
            ['master' => $domain['master'] ?? null], ['master' => $normalized]);
        $domain['master'] = $normalized;
        api_data(200, api_zone_shape($domain));
    }

    api_fail(422, 'validation_failed', 'Nothing to update. Supported field: masters (slave zones only).');
}

function api_zones_delete($auth, $domainId) {
    ApiKey::requireScope($auth, 'write');
    $domain = api_resolve_domain($auth, $domainId);
    $domainObj = new Domain();
    try {
        $domainObj->deleteDomain((int)$domainId, api_domain_tenant($domain));
    } catch (Exception $e) {
        throw api_map_class_exception($e);
    }
    api_audit($auth, 'DOMAIN_DELETE', 'domains', (int)$domainId, [
        'name' => $domain['name'] ?? null,
        'type' => $domain['type'] ?? null,
        'tenant_id' => api_domain_tenant($domain)
    ], null);
    api_respond(204, null);
}

/* ---------------------------------------------------------------------
 * Record handlers — all writes go through the Records class, so every
 * existing validation applies (content patterns, CNAME conflicts, TXT
 * semantic checks for SPF/DKIM/DMARC, slave-zone read-only guards).
 * ------------------------------------------------------------------- */

function api_records_list($auth, $domainId) {
    ApiKey::requireScope($auth, 'read');
    $domain = api_resolve_domain($auth, $domainId);
    [$page, $perPage, $offset] = api_pagination();
    $type = strtoupper(trim((string)($_GET['type'] ?? '')));
    $search = trim((string)($_GET['search'] ?? ''));
    $records = new Records();
    try {
        $rows = $records->getRecordsForDomain((int)$domainId, api_domain_tenant($domain), $type, $search, $perPage, $offset);
        $total = $records->getRecordCountForDomain((int)$domainId, api_domain_tenant($domain), $type, $search);
    } catch (Exception $e) {
        throw api_map_class_exception($e);
    }
    $shaped = array_map(function ($r) use ($domainId) { return api_record_shape($r, (int)$domainId); }, $rows);
    api_data(200, $shaped, api_pagination_meta($page, $perPage, $total));
}

/** Shared create path for single + bulk record creation. */
function api_record_create_one($auth, $domain, $input) {
    $name = isset($input['name']) ? (string)$input['name'] : '';
    $type = strtoupper(trim((string)($input['type'] ?? '')));
    if ($type === '' || !isset($input['content'])) {
        api_fail(422, 'validation_failed', 'Each record requires type and content.');
    }
    $ttl = isset($input['ttl']) ? (int)$input['ttl'] : 3600;
    $prio = isset($input['prio']) ? (int)$input['prio'] : 0;
    $records = new Records();
    try {
        $recordId = $records->createRecord(
            (int)$domain['id'], $name, $type, (string)$input['content'],
            $ttl, $prio, api_domain_tenant($domain)
        );
    } catch (Exception $e) {
        throw api_map_class_exception($e);
    }
    $row = $records->getRecordById($recordId, api_domain_tenant($domain));
    return [$recordId, $row];
}

function api_records_create($auth, $domainId) {
    ApiKey::requireScope($auth, 'write');
    $domain = api_resolve_domain($auth, $domainId);
    $body = api_body();
    [$recordId, $row] = api_record_create_one($auth, $domain, $body);
    api_audit($auth, 'RECORD_CREATE', 'records', (int)$recordId, null, [
        'name' => $row['name'], 'type' => $row['type'], 'content' => $row['content'],
        'ttl' => (int)$row['ttl'], 'prio' => (int)$row['prio'], 'domain_id' => (int)$domainId
    ]);
    api_data(201, api_record_shape($row));
}

function api_records_bulk_create($auth, $domainId) {
    ApiKey::requireScope($auth, 'write');
    $domain = api_resolve_domain($auth, $domainId);
    if ((new Domain())->isSlaveDomain((int)$domainId)) {
        api_fail(403, 'zone_read_only', 'This is a slave zone. Its records are managed on the master server and cannot be changed here.');
    }
    $body = api_body();
    $items = $body['records'] ?? null;
    if (!is_array($items) || empty($items)) {
        api_fail(422, 'validation_failed', 'Body must contain a non-empty "records" array.');
    }
    if (count($items) > 100) {
        api_fail(422, 'validation_failed', 'Bulk create is limited to 100 records per request.');
    }

    $created = [];
    $failed = [];
    foreach ($items as $index => $input) {
        if (!is_array($input)) {
            $failed[] = ['index' => $index, 'error' => 'Record entry must be an object.'];
            continue;
        }
        try {
            [$recordId, $row] = api_record_create_one($auth, $domain, $input);
            $created[] = api_record_shape($row);
        } catch (ApiException $e) {
            $failed[] = ['index' => $index, 'error' => $e->getMessage()];
        }
    }

    (new AuditLog())->logBulkRecordCreate(
        (int)$auth['user']['id'], (int)$domainId, $created, $failed,
        ['via' => 'api', 'api_key_id' => (int)$auth['key']['id'], 'api_key_name' => $auth['key']['name']]
    );

    api_data(empty($failed) ? 201 : 200, ['created' => $created, 'failed' => $failed]);
}

function api_record_resolve($auth, $domain, $recordId) {
    $records = new Records();
    $row = $records->getRecordById((int)$recordId, api_domain_tenant($domain));
    if (!$row || (int)$row['domain_id'] !== (int)$domain['id']) {
        api_fail(404, 'record_not_found', 'Record not found in this zone.');
    }
    return $row;
}

function api_records_get($auth, $domainId, $recordId) {
    ApiKey::requireScope($auth, 'read');
    $domain = api_resolve_domain($auth, $domainId);
    $row = api_record_resolve($auth, $domain, $recordId);
    api_data(200, api_record_shape($row));
}

function api_records_update($auth, $domainId, $recordId) {
    ApiKey::requireScope($auth, 'write');
    $domain = api_resolve_domain($auth, $domainId);
    $existing = api_record_resolve($auth, $domain, $recordId);
    $body = api_body();

    $name = array_key_exists('name', $body) ? (string)$body['name'] : $existing['name'];
    $type = array_key_exists('type', $body) ? strtoupper(trim((string)$body['type'])) : $existing['type'];
    $content = array_key_exists('content', $body) ? (string)$body['content'] : $existing['content'];
    $ttl = array_key_exists('ttl', $body) ? (int)$body['ttl'] : (int)$existing['ttl'];
    $prio = array_key_exists('prio', $body) ? (int)$body['prio'] : (int)$existing['prio'];

    $records = new Records();
    try {
        $records->updateRecord((int)$recordId, $name, $type, $content, $ttl, $prio, api_domain_tenant($domain));
    } catch (Exception $e) {
        throw api_map_class_exception($e);
    }
    $row = $records->getRecordById((int)$recordId, api_domain_tenant($domain));
    api_audit($auth, 'RECORD_UPDATE', 'records', (int)$recordId,
        ['name' => $existing['name'], 'type' => $existing['type'], 'content' => $existing['content'], 'ttl' => (int)$existing['ttl'], 'prio' => (int)$existing['prio']],
        ['name' => $row['name'], 'type' => $row['type'], 'content' => $row['content'], 'ttl' => (int)$row['ttl'], 'prio' => (int)$row['prio']],
        ['domain_id' => (int)$domainId]);
    api_data(200, api_record_shape($row));
}

function api_records_delete($auth, $domainId, $recordId) {
    ApiKey::requireScope($auth, 'write');
    $domain = api_resolve_domain($auth, $domainId);
    $existing = api_record_resolve($auth, $domain, $recordId);
    $records = new Records();
    try {
        $records->deleteRecord((int)$recordId, api_domain_tenant($domain));
    } catch (Exception $e) {
        throw api_map_class_exception($e);
    }
    api_audit($auth, 'RECORD_DELETE', 'records', (int)$recordId, [
        'name' => $existing['name'], 'type' => $existing['type'], 'content' => $existing['content'],
        'domain_id' => (int)$domainId
    ], null);
    api_respond(204, null);
}

/* ---------------------------------------------------------------------
 * DNSSEC handlers — reuse the same PdnsApiClient code paths (and
 * zone-name candidate handling) as the web UI's api/pdns.php. Serial
 * bumps after key changes happen here, as they do there.
 * ------------------------------------------------------------------- */

/** Zone-name candidates for the PowerDNS API (trailing dot / case). */
function api_pdns_candidates($domainName) {
    $base = rtrim((string)$domainName, '.');
    return array_values(array_unique([$base . '.', $base, strtolower($base) . '.', strtolower($base)]));
}

/** Run a PowerDNS API call against the candidate zone names. */
function api_pdns_try($client, $domainName, $callable) {
    $last = null;
    foreach (api_pdns_candidates($domainName) as $candidate) {
        try {
            return [$callable($client, $candidate), $candidate];
        } catch (Exception $e) {
            $last = $e;
        }
    }
    api_fail(502, 'pdns_api_error', 'PowerDNS API call failed: ' . ($last ? $last->getMessage() : 'unknown error'));
}

function api_pdns_client_or_fail() {
    try {
        return new PdnsApiClient();
    } catch (Exception $e) {
        api_fail(502, 'pdns_api_error', 'PowerDNS API is not available: ' . $e->getMessage());
    }
}

function api_bump_serial($domainId) {
    try {
        (new Records())->updateDomainSerial((int)$domainId);
    } catch (Throwable $e) {
        error_log('REST API: SOA serial bump failed for domain ' . $domainId . ': ' . $e->getMessage());
    }
}

function api_dnssec_status($auth, $domainId) {
    ApiKey::requireScope($auth, 'read');
    $domain = api_resolve_domain($auth, $domainId);
    $client = api_pdns_client_or_fail();
    [$zoneData, $usedName] = api_pdns_try($client, $domain['name'], function ($c, $z) { return $c->getZone($z); });

    $keys = [];
    $ds = [];
    try { $keys = $client->listKeys($usedName); } catch (Exception $e) { /* keys stay empty */ }
    try { $ds = $client->getDsRecords($usedName); } catch (Exception $e) { /* DS stays empty */ }

    api_data(200, [
        'zone_id' => (int)$domainId,
        'zone' => $domain['name'],
        'dnssec' => (bool)($zoneData['dnssec'] ?? false),
        'serial' => $zoneData['serial'] ?? null,
        'nsec3param' => $zoneData['nsec3param'] ?? null,
        'keys' => is_array($keys) ? $keys : [],
        'ds' => $ds
    ]);
}

function api_dnssec_enable($auth, $domainId) {
    ApiKey::requireScope($auth, 'write');
    $domain = api_resolve_domain($auth, $domainId);
    $client = api_pdns_client_or_fail();
    [, $usedName] = api_pdns_try($client, $domain['name'], function ($c, $z) { return $c->enableDnssec($z); });
    (new AuditLog())->logDNSSECEnabled((int)$auth['user']['id'], (int)$domainId, [
        'zone' => $usedName, 'via' => 'api',
        'api_key_id' => (int)$auth['key']['id'], 'api_key_name' => $auth['key']['name']
    ]);
    api_bump_serial($domainId);
    api_data(200, ['zone_id' => (int)$domainId, 'zone' => $domain['name'], 'dnssec' => true]);
}

function api_dnssec_disable($auth, $domainId) {
    ApiKey::requireScope($auth, 'write');
    $domain = api_resolve_domain($auth, $domainId);
    $client = api_pdns_client_or_fail();
    [, $usedName] = api_pdns_try($client, $domain['name'], function ($c, $z) { return $c->disableDnssec($z); });
    (new AuditLog())->logDNSSECDisabled((int)$auth['user']['id'], (int)$domainId, [
        'zone' => $usedName, 'via' => 'api',
        'api_key_id' => (int)$auth['key']['id'], 'api_key_name' => $auth['key']['name']
    ]);
    api_bump_serial($domainId);
    api_data(200, ['zone_id' => (int)$domainId, 'zone' => $domain['name'], 'dnssec' => false]);
}

function api_dnssec_rollover($auth, $domainId) {
    ApiKey::requireScope($auth, 'write');
    $domain = api_resolve_domain($auth, $domainId);
    $body = api_body();

    // Defaults mirror the web UI's key creation (api/pdns.php).
    $keytype = strtolower(trim((string)($body['keytype'] ?? 'zsk')));
    if (!in_array($keytype, ['ksk', 'zsk', 'csk'], true)) {
        api_fail(422, 'validation_failed', "keytype must be 'ksk', 'zsk' or 'csk'.");
    }
    $algorithm = trim((string)($body['algorithm'] ?? 'RSASHA256'));
    $payload = ['keytype' => $keytype, 'active' => true, 'algorithm' => $algorithm];
    if (stripos($algorithm, 'RSA') === 0) {
        $payload['bits'] = isset($body['bits']) ? (int)$body['bits'] : 2048;
    }

    $client = api_pdns_client_or_fail();
    [$newKey, $usedName] = api_pdns_try($client, $domain['name'], function ($c, $z) use ($payload) { return $c->createKey($z, $payload); });

    api_audit($auth, 'DNSSEC_KEY_CREATE', 'cryptokeys',
        isset($newKey['id']) ? (int)$newKey['id'] : null, null, is_array($newKey) ? $newKey : null,
        ['zone' => $usedName, 'mode' => 'add']);
    api_bump_serial($domainId);
    api_data(201, ['zone_id' => (int)$domainId, 'zone' => $domain['name'], 'key' => $newKey]);
}

/* ---------------------------------------------------------------------
 * Admin handlers — admin-scope key owned by a super admin only
 * ------------------------------------------------------------------- */

function api_users_list($auth) {
    ApiKey::requireAdmin($auth);
    [$page, $perPage] = api_pagination();
    $result = (new User())->getAll($page, $perPage,
        trim((string)($_GET['search'] ?? '')), trim((string)($_GET['role'] ?? '')));
    api_data(200, array_map('api_user_shape', $result['users']),
        api_pagination_meta($page, $perPage, $result['total']));
}

function api_users_get($auth, $userId) {
    ApiKey::requireAdmin($auth);
    $row = (new User())->getById((int)$userId);
    if (!$row) {
        api_fail(404, 'user_not_found', 'User not found.');
    }
    api_data(200, api_user_shape($row));
}

function api_users_create($auth) {
    ApiKey::requireAdmin($auth);
    $body = api_body();
    $username = trim((string)($body['username'] ?? ''));
    $email = trim((string)($body['email'] ?? ''));
    $password = (string)($body['password'] ?? '');
    $role = trim((string)($body['role'] ?? 'tenant_admin'));
    if (!in_array($role, ['super_admin', 'tenant_admin'], true)) {
        api_fail(422, 'validation_failed', "role must be 'super_admin' or 'tenant_admin'.");
    }
    $result = (new User())->create($username, $email, $password, $role);
    if (!$result['success']) {
        api_fail(422, 'validation_failed', $result['error']);
    }
    (new AuditLog())->logUserCreated((int)$auth['user']['id'], (int)$result['user_id'], [
        'username' => $username, 'email' => $email, 'role' => $role
    ], ['via' => 'api', 'api_key_id' => (int)$auth['key']['id'], 'api_key_name' => $auth['key']['name']]);
    $row = (new User())->getById((int)$result['user_id']);
    api_data(201, api_user_shape($row));
}

function api_tenant_shape($row) {
    $limit = isset($row['max_domains']) ? (int)$row['max_domains'] : 0;
    return [
        'id' => (int)$row['id'],
        'name' => $row['name'],
        'contact_email' => $row['contact_email'] ?? null,
        'max_domains' => $limit,
        'domains_limit' => $limit === 0 ? null : $limit, // null = unlimited
        'domains_used' => isset($row['domains_used']) ? (int)$row['domains_used'] : null,
        'users_count' => isset($row['users_count']) ? (int)$row['users_count'] : null,
        'is_active' => ((int)($row['is_active'] ?? 0) === 1),
        'created_at' => $row['created_at'] ?? null
    ];
}

function api_tenants_list($auth) {
    ApiKey::requireAdmin($auth);
    $rows = Database::getInstance()->fetchAll(
        "SELECT t.*,
                (SELECT COUNT(*) FROM domain_tenants dt WHERE dt.tenant_id = t.id) AS domains_used,
                (SELECT COUNT(*) FROM user_tenants ut WHERE ut.tenant_id = t.id) AS users_count
         FROM tenants t
         ORDER BY t.name"
    );
    api_data(200, array_map('api_tenant_shape', $rows));
}

function api_tenants_get($auth, $tenantId) {
    ApiKey::requireAdmin($auth);
    $row = Database::getInstance()->fetch(
        "SELECT t.*,
                (SELECT COUNT(*) FROM domain_tenants dt WHERE dt.tenant_id = t.id) AS domains_used,
                (SELECT COUNT(*) FROM user_tenants ut WHERE ut.tenant_id = t.id) AS users_count
         FROM tenants t
         WHERE t.id = ?",
        [(int)$tenantId]
    );
    if (!$row) {
        api_fail(404, 'tenant_not_found', 'Tenant not found.');
    }
    api_data(200, api_tenant_shape($row));
}

function api_license_status($auth) {
    ApiKey::requireAdmin($auth);
    $status = LicenseManager::getStatus();
    unset($status['raw']); // never expose the license key itself
    $countRow = Database::getInstance()->fetch("SELECT COUNT(*) AS c FROM domains");
    $status['domains_used'] = (int)($countRow['c'] ?? 0);
    $status['installation_code'] = LicenseManager::getInstallationCode();
    api_data(200, $status);
}

function api_soa_serial_format_get($auth) {
    ApiKey::requireAdmin($auth);
    api_data(200, ['soa_serial_format' => (new Settings())->get('soa_serial_format', 'date')]);
}

function api_soa_serial_format_update($auth) {
    ApiKey::requireAdmin($auth);
    $body = api_body();
    $format = strtolower(trim((string)($body['soa_serial_format'] ?? ($body['format'] ?? ''))));
    if (!in_array($format, ['date', 'counter'], true)) {
        api_fail(422, 'validation_failed', "soa_serial_format must be 'date' or 'counter'.");
    }
    $settings = new Settings();
    $old = $settings->get('soa_serial_format', 'date');
    $settings->set('soa_serial_format', $format, 'SOA serial format (date or counter)', 'dns');
    (new AuditLog())->logSettingUpdated((int)$auth['user']['id'], 'soa_serial_format', $old, $format, [
        'via' => 'api', 'api_key_id' => (int)$auth['key']['id'], 'api_key_name' => $auth['key']['name']
    ]);
    api_data(200, ['soa_serial_format' => $format]);
}

/* ---------------------------------------------------------------------
 * System handlers
 * ------------------------------------------------------------------- */

function api_health() {
    $dbOk = false;
    try { $dbOk = Database::getInstance()->testConnection(); } catch (Throwable $e) { $dbOk = false; }
    api_data($dbOk ? 200 : 503, [
        'status' => $dbOk ? 'ok' : 'degraded',
        'database' => $dbOk ? 'ok' : 'error',
        'app_version' => defined('APP_VERSION') ? APP_VERSION : null,
        'api_version' => '1',
        'timestamp' => date('c')
    ]);
}

function api_version($auth) {
    ApiKey::requireScope($auth, 'read');
    api_data(200, [
        'app_version' => defined('APP_VERSION') ? APP_VERSION : null,
        'api_version' => '1'
    ]);
}

/* ---------------------------------------------------------------------
 * Routing / dispatch
 *
 * The route path comes from (in order): the index.php dispatch
 * global, PATH_INFO (direct /api/v1.php/... access), the REQUEST_URI
 * suffix, or ?path=.
 * ------------------------------------------------------------------- */

function api_route_segments() {
    $route = $GLOBALS['PDNS_API_ROUTE'] ?? null;
    if ($route === null && !empty($_SERVER['PATH_INFO'])) {
        $route = $_SERVER['PATH_INFO'];
    }
    if ($route === null) {
        $uri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
        if (preg_match('#/api/v1(?:\.php)?(/.*)?$#', $uri, $m)) {
            $route = $m[1] ?? '';
        }
    }
    if ($route === null && isset($_GET['path'])) {
        $route = '/' . trim((string)$_GET['path'], '/');
    }
    $segments = [];
    foreach (explode('/', trim((string)$route, '/')) as $part) {
        if ($part !== '') {
            $segments[] = urldecode($part);
        }
    }
    return $segments;
}

function api_method_not_allowed($allowed) {
    header('Allow: ' . implode(', ', $allowed));
    api_fail(405, 'method_not_allowed', 'Method not allowed for this endpoint. Allowed: ' . implode(', ', $allowed) . '.');
}

try {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $segments = api_route_segments();
    $seg = function ($i) use ($segments) { return $segments[$i] ?? null; };

    // Public endpoints (no key required)
    if ($segments === [] && $method === 'GET') {
        api_data(200, [
            'name' => 'PDNS Console REST API',
            'api_version' => '1',
            'documentation' => 'docs/openapi.yaml'
        ]);
    }
    if ($seg(0) === 'health') {
        if ($method !== 'GET') { api_method_not_allowed(['GET']); }
        api_health();
    }

    // Everything below requires a valid API key
    $auth = (new ApiKey())->authenticate();

    if ($seg(0) === 'version') {
        if ($method !== 'GET') { api_method_not_allowed(['GET']); }
        api_version($auth);
    }

    if ($seg(0) === 'zones') {
        if (count($segments) === 1) {
            if ($method === 'GET') { api_zones_list($auth); }
            if ($method === 'POST') { api_zones_create($auth); }
            api_method_not_allowed(['GET', 'POST']);
        }
        $zoneId = $seg(1);
        if (!ctype_digit((string)$zoneId)) {
            api_fail(404, 'zone_not_found', 'Zone not found.');
        }
        if (count($segments) === 2) {
            if ($method === 'GET') { api_zones_get($auth, (int)$zoneId); }
            if ($method === 'PATCH') { api_zones_update($auth, (int)$zoneId); }
            if ($method === 'DELETE') { api_zones_delete($auth, (int)$zoneId); }
            api_method_not_allowed(['GET', 'PATCH', 'DELETE']);
        }
        if ($seg(2) === 'records') {
            if (count($segments) === 3) {
                if ($method === 'GET') { api_records_list($auth, (int)$zoneId); }
                if ($method === 'POST') { api_records_create($auth, (int)$zoneId); }
                api_method_not_allowed(['GET', 'POST']);
            }
            if ($seg(3) === 'bulk' && count($segments) === 4) {
                if ($method !== 'POST') { api_method_not_allowed(['POST']); }
                api_records_bulk_create($auth, (int)$zoneId);
            }
            if (count($segments) === 4 && ctype_digit((string)$seg(3))) {
                $recordId = (int)$seg(3);
                if ($method === 'GET') { api_records_get($auth, (int)$zoneId, $recordId); }
                if ($method === 'PUT') { api_records_update($auth, (int)$zoneId, $recordId); }
                if ($method === 'DELETE') { api_records_delete($auth, (int)$zoneId, $recordId); }
                api_method_not_allowed(['GET', 'PUT', 'DELETE']);
            }
            api_fail(404, 'route_not_found', 'Route not found.');
        }
        if ($seg(2) === 'dnssec') {
            if (count($segments) === 3) {
                if ($method !== 'GET') { api_method_not_allowed(['GET']); }
                api_dnssec_status($auth, (int)$zoneId);
            }
            if (count($segments) === 4 && $method === 'POST') {
                if ($seg(3) === 'enable') { api_dnssec_enable($auth, (int)$zoneId); }
                if ($seg(3) === 'disable') { api_dnssec_disable($auth, (int)$zoneId); }
                if ($seg(3) === 'rollover') { api_dnssec_rollover($auth, (int)$zoneId); }
            }
            if (count($segments) === 4) { api_method_not_allowed(['POST']); }
            api_fail(404, 'route_not_found', 'Route not found.');
        }
        api_fail(404, 'route_not_found', 'Route not found.');
    }

    if ($seg(0) === 'users') {
        if (count($segments) === 1) {
            if ($method === 'GET') { api_users_list($auth); }
            if ($method === 'POST') { api_users_create($auth); }
            api_method_not_allowed(['GET', 'POST']);
        }
        if (count($segments) === 2 && ctype_digit((string)$seg(1))) {
            if ($method !== 'GET') { api_method_not_allowed(['GET']); }
            api_users_get($auth, (int)$seg(1));
        }
        api_fail(404, 'route_not_found', 'Route not found.');
    }

    if ($seg(0) === 'tenants') {
        if (count($segments) === 1) {
            if ($method !== 'GET') { api_method_not_allowed(['GET']); }
            api_tenants_list($auth);
        }
        if (count($segments) === 2 && ctype_digit((string)$seg(1))) {
            if ($method !== 'GET') { api_method_not_allowed(['GET']); }
            api_tenants_get($auth, (int)$seg(1));
        }
        api_fail(404, 'route_not_found', 'Route not found.');
    }

    if ($seg(0) === 'license') {
        if ($method !== 'GET') { api_method_not_allowed(['GET']); }
        api_license_status($auth);
    }

    if ($seg(0) === 'settings' && $seg(1) === 'soa-serial-format') {
        if ($method === 'GET') { api_soa_serial_format_get($auth); }
        if ($method === 'PUT') { api_soa_serial_format_update($auth); }
        api_method_not_allowed(['GET', 'PUT']);
    }

    api_fail(404, 'route_not_found', 'Route not found.');
} catch (ApiException $e) {
    api_error_response($e->httpStatus, $e->errorCode, $e->getMessage(), $e->retryAfter);
} catch (Throwable $e) {
    error_log('REST API v1 error: ' . $e->getMessage());
    api_error_response(500, 'server_error', 'Internal server error.');
}
?>
