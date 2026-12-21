<?php
/**
 * /blog/<id>/ — one Swell Report post on its own page (rewritten here by .htaccess).
 *
 * Until Dec 2026 posts only existed as blog.html?p=<id>, drawn by JavaScript, with
 * blog.html's own title, description and canonical. Google saw seven copies of
 * the blog index and none of the posts. This page serves the same blog.html, but
 * with the post's own title, description, canonical, share image, Article +
 * Breadcrumb markup, and the article already in the HTML. Old ?p= links are
 * sent here with a 301 (.htaccess). Previews (?preview=…) stay on blog.html.
 *
 * Author is the business, never a person: the posts are written with Claude.
 */
const BP_BASE = 'https://yourenergybest.com';

function bp_e($s) { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/** Same rule as cms.js postId(): the saved id, else date + title. */
function bp_id(array $p) {
  if (!empty($p['id'])) return preg_replace('/[^a-z0-9-]/i', '', (string)$p['id']);
  $t = html_entity_decode(strip_tags((string)($p['title'] ?? '')), ENT_QUOTES, 'UTF-8');
  return substr(strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', ($p['date'] ?? '') . '-' . $t), '-')), 0, 70);
}

/** Same allowlist as cms.js safeHtml(): a few text tags, and only http(s) or site links. */
function bp_safe_html($html) {
  $html = preg_replace('#<(script|style|iframe|object)\b[^>]*>.*?</\1\s*>#is', '', (string)$html);
  $html = strip_tags($html, '<p><br><strong><b><em><i><u><a><ul><ol><li><h2><h3><h4><blockquote>');
  return preg_replace_callback('#<(/?)([a-z0-9]+)\b([^>]*)>#i', function ($m) {
    $tag = strtolower($m[2]);
    if ($m[1] === '/' || $tag !== 'a') return '<' . $m[1] . $tag . '>';
    if (!preg_match('/\bhref\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $m[3], $h)) return '<a>';
    $url = html_entity_decode($h[2] !== '' ? $h[2] : ($h[3] ?? ''), ENT_QUOTES, 'UTF-8');
    if (preg_match('#^https?://#i', $url)) return '<a href="' . bp_e($url) . '" target="_blank" rel="noopener">';
    if (substr($url, 0, 1) === '/') return '<a href="' . bp_e($url) . '">';
    return '<a>';
  }, $html);
}

function bp_text($html) { return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', (string)$html)), ENT_QUOTES, 'UTF-8'))); }

function bp_cut($s, $n) {
  // Characters, not bytes; works with or without the mbstring extension
  $chars = preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY);
  if (count($chars) <= $n) return $s;
  $s = implode('', array_slice($chars, 0, $n));
  return preg_replace('/\s+\S*$/u', '', $s) . '…';
}

function bp_image(array $p) {
  $i = (string)($p['image'] ?? '');
  if (!preg_match('#^(https?://|/|img/|uploads/)#', $i)) return '';
  return preg_match('#^https?://#', $i) ? $i : BP_BASE . '/' . ltrim($i, '/');
}

// ---- find the post
$want = preg_replace('/[^a-z0-9-]/i', '', (string)($_GET['id'] ?? ''));
$content = json_decode(@file_get_contents(__DIR__ . '/content.json') ?: '', true) ?: [];
$post = null;
foreach (($content['blog_posts'] ?? []) as $p) {
  if (!is_array($p) || !empty($p['draft'])) continue;
  if ($want !== '' && bp_id($p) === $want) { $post = $p; break; }
}
if (!$post) {   // renamed, unpublished or mistyped: the lineup rather than a dead end
  header('Location: /blog.html', true, 302);
  exit;
}

$id      = bp_id($post);
$url     = BP_BASE . '/blog/' . $id . '/';
$title   = bp_text($post['title'] ?? 'Swell Report');
$isHtml  = preg_match('/^\s*</', (string)($post['body'] ?? ''));
$body    = $isHtml ? bp_safe_html($post['body']) : '';
$desc    = bp_cut(bp_text($isHtml ? $body : ($post['body'] ?? '')), 155);
$image   = bp_image($post) ?: BP_BASE . '/img/gallery-1770755863-698b9717bd812.jpeg';
$date    = preg_match('/^\d{4}-\d{2}-\d{2}/', $post['date'] ?? '') ? substr($post['date'], 0, 10) : null;

$schema = [
  ['@context' => 'https://schema.org', '@type' => 'BlogPosting', 'headline' => bp_cut($title, 110),
   'description' => $desc, 'image' => [$image], 'mainEntityOfPage' => $url, 'url' => $url,
   'author' => ['@type' => 'Organization', 'name' => 'Your Energy Best', 'url' => BP_BASE . '/'],
   'publisher' => ['@type' => 'Organization', 'name' => 'Your Energy Best', 'logo' => ['@type' => 'ImageObject', 'url' => BP_BASE . '/img/logo.png']]]
    + ($date ? ['datePublished' => $date, 'dateModified' => $date] : []),
  ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Swell Report', 'item' => BP_BASE . '/blog.html'],
    ['@type' => 'ListItem', 'position' => 2, 'name' => $title, 'item' => $url]]],
];

// ---- blog.html, with this post's head and article
$page = file_get_contents(__DIR__ . '/blog.html');
// Google shows ~60 characters: keep the brand only when it fits
$t = bp_e(count(preg_split('//u', $title, -1, PREG_SPLIT_NO_EMPTY)) <= 46 ? $title . ' | Your Energy Best' : $title);
$swap = [
  '#<title>.*?</title>#s'                                    => '<title>' . $t . '</title>',
  '#<link rel="canonical" href="[^"]*">#'                    => '<link rel="canonical" href="' . bp_e($url) . '">',
  '#<meta property="og:type" content="[^"]*">#'              => '<meta property="og:type" content="article">',
  '#<meta property="og:url" content="[^"]*">#'               => '<meta property="og:url" content="' . bp_e($url) . '">',
  '#<meta property="og:title" content="[^"]*">#'             => '<meta property="og:title" content="' . bp_e($title) . '">',
  '#<meta property="og:description" content="[^"]*">#'       => '<meta property="og:description" content="' . bp_e($desc) . '">',
  '#<meta property="og:image" content="[^"]*">#'             => '<meta property="og:image" content="' . bp_e($image) . '">',
  '#<meta name="description" content="[^"]*" ?/?>#'          => '<meta name="description" content="' . bp_e($desc) . '" />',
];
foreach ($swap as $re => $with) $page = preg_replace($re, str_replace(['\\', '$'], ['\\\\', '\\$'], $with), $page, 1);

$ld = '<script type="application/ld+json">' . json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '</script>'
    . "\n<script>window.BLOG_POST = " . json_encode($id) . ";</script>\n</head>";
$page = str_replace('<h1>What\'s coming in.</h1>', '<p class="sb-h1">What\'s coming in.</p>', $page);
$page = preg_replace('#</head>#', str_replace('$', '\\$', $ld), $page, 1);

// The article itself, in the HTML (blog.html's script leaves it alone: window.BLOG_POST).
// A post still written in markdown is drawn by cms.js as before; its head is still right.
if ($isHtml) {
  $meta = '<div class="sb-meta"><span class="sb-tag">' . bp_e(bp_text($post['tag'] ?? 'Swell report')) . '</span><span>' . bp_e($post['date'] ?? '') . '</span>'
        . (!empty($post['readtime']) ? '<span>' . bp_e(bp_text($post['readtime'])) . '</span>' : '') . '</div>';
  $cover = bp_image($post)
    ? '<div style="width:100%;aspect-ratio:16/7;overflow:hidden;border-radius:var(--radius-lg);margin-bottom:var(--space-xl);"><img src="' . bp_e($image) . '" alt="" style="width:100%;height:100%;object-fit:cover;display:block;object-position:'
      . (preg_match('/^\d{1,3}(\.\d+)?% \d{1,3}(\.\d+)?%$/', $post['imagePos'] ?? '') ? $post['imagePos'] : '50% 50%') . ';"></div>'
    : '';
  $article = '<div class="sb-article" data-ssr="1"><article>'
    . '<a href="/blog.html" class="sb-back">← Back to the lineup</a>'
    . $cover . $meta . '<h1>' . bp_e($title) . '</h1>'
    . '<div class="sb-body">' . $body . '</div>'
    . '<div class="sb-cta"><b>Want to know what this means for your house?</b><p>Straight answers either way, whether you already have solar or you&rsquo;re thinking about it.</p>'
    . '<div class="sb-ctas"><a href="/audit/" class="sb-btn">Book Audit of My System →<small>Already have solar · free through Jan 7</small></a>'
    . '<a href="/quote/" class="sb-btn sb-btn--alt">Get a Custom Quote for a New System →<small>No solar yet · no obligation</small></a></div></div>'
    . '</article>'
    . '<aside class="sb-side">'
    . '<a class="sb-tile" href="/solar-audit-results/"><b>📊 Audit results</b><span>What our audits found in real Southern California homes, and what we fixed.</span></a>'
    . '<a class="sb-tile" href="/sdcp-battery-rebate/"><b>🔋 SDCP battery rebate</b><span>Who qualifies, the rules, and how the payments work.</span></a>'
    . '<a class="sb-tile" href="/knowledge/"><b>🌊 Knowledge Center</b><span>Straight answers to the questions solar owners ask most.</span></a>'
    . '<a class="sb-tile sb-tile--dark" href="https://www.lumaria.energy/"><b>Join lumaria early</b><span>The free app for solar owners. Early access is open.</span></a>'
    . '</aside></div>';
  $page = str_replace('<div id="cms-blog"></div>', '<div id="cms-blog">' . $article . '</div>', $page);
}

header('Content-Type: text/html; charset=UTF-8');
echo $page;
