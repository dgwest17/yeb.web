<?php
/**
 * lead-alerts.php — tell David when a website lead did NOT reach Zoho.
 * Used by zoho.php and prep.php. The visitor still sees success (their details are
 * backed up and emailed), so this email is the only signal that something broke.
 *
 * THE LEAD PROBLEMS LOG (Nov 2026): every lead that was held as possible spam or
 * did not reach Zoho is also kept in .lead_problems.json (a dotfile, blocked from
 * the web by .htaccess), so Admin → Lead problems can list them, retry them into
 * Zoho, or dismiss them. Newest 500 kept.
 */
const YEB_ALERT_TO = 'info@yourenergybest.com, dwest@yourenergybest.com';
const YEB_LEAD_PROBLEMS = __DIR__ . '/.lead_problems.json';

/**
 * Keep one problem lead. $kind: 'lead' (zoho.php — can be retried) or 'prep' (Warm Up answers).
 * $status: 'held' (possible spam), 'token' (could not sign in to Zoho), 'zoho' (Zoho said no).
 */
function yeb_lead_problem($kind, $status, $why, $data = [], $source = '') {
  $clean = [];
  foreach ((array)$data as $k => $v) {
    if (in_array($k, ['website', 'company_url', '_ts', 'zoho_note', 'test'], true)) continue;
    $clean[$k] = is_scalar($v) || $v === null ? $v : json_decode(json_encode($v), true);
  }
  $fp = @fopen(YEB_LEAD_PROBLEMS, 'c+');
  if (!$fp) return null;
  flock($fp, LOCK_EX);
  $list = json_decode(stream_get_contents($fp) ?: '[]', true) ?: [];
  $id = date('Ymd-His') . '-' . substr(bin2hex(random_bytes(4)), 0, 6);
  array_unshift($list, ['id' => $id, 'at' => date('c'), 'kind' => $kind, 'status' => $status, 'why' => substr((string)$why, 0, 400),
    'source' => $source, 'ip' => $_SERVER['REMOTE_ADDR'] ?? '', 'state' => 'open', 'data' => $clean]);
  $list = array_slice($list, 0, 500);
  ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($list, JSON_UNESCAPED_UNICODE));
  fflush($fp); flock($fp, LOCK_UN); fclose($fp);
  return $id;
}

/** Change one entry: ['state' => 'resolved', 'zoho_id' => …] etc. Returns the entry, or null. */
function yeb_lead_problem_update($id, $patch) {
  $fp = @fopen(YEB_LEAD_PROBLEMS, 'c+');
  if (!$fp) return null;
  flock($fp, LOCK_EX);
  $list = json_decode(stream_get_contents($fp) ?: '[]', true) ?: [];
  $hit = null;
  foreach ($list as &$e) { if (($e['id'] ?? '') === $id) { $e = array_merge($e, $patch, ['changed' => date('c')]); $hit = $e; break; } }
  unset($e);
  if ($hit) { ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($list, JSON_UNESCAPED_UNICODE)); fflush($fp); }
  flock($fp, LOCK_UN); fclose($fp);
  return $hit;
}

function yeb_lead_alert($what, $why, $data = [], $log = null) {
  // Logged for Admin → Lead problems unless the caller already did ($log === false).
  if ($log !== false) yeb_lead_problem(is_array($log) ? ($log['kind'] ?? 'lead') : 'lead', is_array($log) ? ($log['status'] ?? 'zoho') : 'zoho', $why, $data, is_array($log) ? ($log['source'] ?? '') : '');
  $body = "$what\n\nWhy: $why\n\nThis person is not in Zoho. Add or contact them yourself, or use Admin → Lead problems → Retry.\n\n";
  foreach ($data as $k => $v) {
    if (in_array($k, ['website', 'company_url', '_ts', 'zoho_note'], true) || $v === '' || $v === null) continue;
    $body .= ucfirst(str_replace('_', ' ', (string)$k)) . ': ' . (is_scalar($v) ? $v : json_encode($v, JSON_UNESCAPED_UNICODE)) . "\n";
  }
  $body .= "\nZoho connection check: https://yourenergybest.com/zoho-health.php\n";
  return @mail(YEB_ALERT_TO, 'ACTION: ' . str_replace(["\r", "\n"], ' ', $what), $body, "From: noreply@yourenergybest.com\r\n");
}
