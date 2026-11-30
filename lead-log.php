<?php
/**
 * lead-log.php — Admin → Lead problems (Nov 2026). Website leads that were held
 * as possible spam or did not reach Zoho (lead-alerts.php keeps them in
 * .lead_problems.json, blocked from the web).
 *
 *   GET                                  → { entries: [...] } newest first
 *   POST { action:'retry', id }          → sends the lead to zoho.php again as an
 *                                          internal call (no spam check); resolved on success
 *   POST { action:'dismiss', id }        → marked dismissed (kept, greyed)
 *   POST { action:'reopen', id }         → back to open
 *   POST { action:'resolve', id }        → marked done by hand (added to Zoho yourself)
 */
require_once __DIR__ . '/security-config.php';
header('Content-Type: application/json');
require_admin_auth();
require_once __DIR__ . '/lead-alerts.php';
if (file_exists(__DIR__ . '/config.php')) require_once __DIR__ . '/config.php';   // AUDIT_ACCESS_SECRET, for the retry

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  $list = json_decode(@file_get_contents(YEB_LEAD_PROBLEMS) ?: '[]', true) ?: [];
  echo json_encode(['entries' => $list, 'retry' => defined('AUDIT_ACCESS_SECRET') && AUDIT_ACCESS_SECRET !== '']);
  exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo json_encode(['error' => 'GET or POST']); exit; }
validate_csrf();
$in = json_decode(file_get_contents('php://input'), true) ?: [];
$id = (string)($in['id'] ?? '');
$action = (string)($in['action'] ?? '');
$list = json_decode(@file_get_contents(YEB_LEAD_PROBLEMS) ?: '[]', true) ?: [];
$entry = null;
foreach ($list as $e) if (($e['id'] ?? '') === $id) { $entry = $e; break; }
if (!$entry) { http_response_code(404); echo json_encode(['error' => 'No such entry']); exit; }

if (in_array($action, ['dismiss', 'reopen', 'resolve'], true)) {
  $state = $action === 'dismiss' ? 'dismissed' : ($action === 'resolve' ? 'resolved' : 'open');
  $e = yeb_lead_problem_update($id, ['state' => $state] + ($action === 'resolve' ? ['resolved_by' => 'hand'] : []));
  echo json_encode(['ok' => true, 'entry' => $e]);
  exit;
}

if ($action === 'retry') {
  if (($entry['kind'] ?? 'lead') !== 'lead') { http_response_code(400); echo json_encode(['error' => 'Warm Up answers cannot be retried from here — add them to the Lead in Zoho.']); exit; }
  if (!defined('AUDIT_ACCESS_SECRET') || AUDIT_ACCESS_SECRET === '') { http_response_code(500); echo json_encode(['error' => 'AUDIT_ACCESS_SECRET is not set in config.php.']); exit; }
  $body = json_encode(array_merge((array)($entry['data'] ?? []), ['retry_of' => $id, 'source_form' => ($entry['source'] ?: 'Website') . '_Retry']));
  $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
  $ch = curl_init($scheme . '://' . $_SERVER['HTTP_HOST'] . '/zoho.php');
  curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-YEB-Internal: ' . hash_hmac('sha256', $body, AUDIT_ACCESS_SECRET)]]);
  $res = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
  $j = json_decode((string)$res, true) ?: [];
  $after = null;
  foreach (json_decode(@file_get_contents(YEB_LEAD_PROBLEMS) ?: '[]', true) ?: [] as $e) if (($e['id'] ?? '') === $id) { $after = $e; break; }
  if (!empty($j['zoho_id'])) { echo json_encode(['ok' => true, 'zoho_id' => $j['zoho_id'], 'entry' => $after]); exit; }
  echo json_encode(['ok' => false, 'error' => $j['note'] ?? ('Zoho did not take it (' . $code . ')'), 'entry' => $after]);
  exit;
}
http_response_code(400); echo json_encode(['error' => 'Unknown action']);
