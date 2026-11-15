<?php

/**
 * Build standalone HTML copies of the Arabic and English guides.
 *
 * Usage:
 *   php docs/build.php
 *
 * Output (committed, no external assets needed to open or print):
 *   docs/html/craftpanel-guide.ar.html
 *   docs/html/craftpanel-guide.en.html
 *   docs/html/index.html
 *
 * The Markdown stays the single source of truth; re-run this command after
 * editing docs/ar/README.md or docs/en/README.md. Use the print button in the
 * generated page (or the browser's Print dialog) to save a PDF — no PDF engine
 * is required by the project.
 */

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use League\CommonMark\GithubFlavoredMarkdownConverter;

$root = dirname(__DIR__);
$outputDir = __DIR__.'/html';

if (! is_dir($outputDir) && ! mkdir($outputDir, 0755, true) && ! is_dir($outputDir)) {
    fwrite(STDERR, "Could not create {$outputDir}\n");
    exit(1);
}

/**
 * GitHub-style heading slug, matching the anchors already used by the guides.
 */
function headingSlug(string $text): string
{
    $text = trim(mb_strtolower($text));
    $text = str_replace(['`', '’', '‘', "'", '“', '”'], '', $text);
    $text = preg_replace('/[^\p{L}\p{N}\p{M}\s\-_]+/u', '', $text) ?? $text;
    $text = preg_replace('/\s+/u', '-', $text) ?? $text;

    return trim($text, '-');
}

/**
 * Convert one Markdown guide into a standalone HTML document.
 *
 * @return array{path: string, anchors: int, missing: list<string>}
 */
function buildGuide(string $lang, string $source, string $target, array $copy): array
{
    $markdown = (string) file_get_contents($source);

    $converter = new GithubFlavoredMarkdownConverter([
        'html_input' => 'strip',
        'allow_unsafe_links' => false,
    ]);

    $fragment = (string) $converter->convert($markdown);

    // Add stable heading ids so the hand-written table of contents works.
    $dom = new DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    $dom->loadHTML(
        '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>'.$fragment.'</body></html>',
        LIBXML_HTML_NODEFDTD,
    );
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    $body = $dom->getElementsByTagName('body')->item(0);
    $ids = [];

    if ($body !== null) {
        foreach (['h1', 'h2', 'h3', 'h4', 'h5', 'h6'] as $tag) {
            foreach ($dom->getElementsByTagName($tag) as $heading) {
                $slug = headingSlug($heading->textContent);

                if ($slug === '') {
                    continue;
                }

                $base = $slug;
                $counter = 2;

                while (in_array($slug, $ids, true)) {
                    $slug = $base.'-'.$counter++;
                }

                $heading->setAttribute('id', $slug);
                $ids[] = $slug;
            }
        }

        // CommonMark percent-encodes fragment links, while the heading ids are
        // raw UTF-8. Browsers decode both, but normalising keeps the anchors
        // readable and makes external link checkers agree. libxml re-escapes
        // attributes on save, so this is applied to the final document.
        $fragment = '';

        foreach ($body->childNodes as $child) {
            $fragment .= $dom->saveHTML($child);
        }
    }

    // Verify that every in-document TOC link has a matching heading.
    preg_match_all('/\]\(#([^)]+)\)/u', $markdown, $matches);
    $missing = array_values(array_unique(array_filter(
        $matches[1] ?? [],
        static fn (string $anchor): bool => ! in_array($anchor, $ids, true),
    )));

    $html = renderGuide($lang, $fragment, $copy);

    $html = preg_replace_callback(
        '/href="#([^"]*)"/u',
        static fn (array $match): string => 'href="#'.urldecode($match[1]).'"',
        $html,
    ) ?? $html;

    if (file_put_contents($target, $html) === false) {
        fwrite(STDERR, "Could not write {$target}\n");
        exit(1);
    }

    return [
        'path' => $target,
        'anchors' => count($ids),
        'missing' => $missing,
    ];
}

/**
 * Wrap the converted fragment in a self-contained, print-ready document.
 */
function renderGuide(string $lang, string $fragment, array $copy): string
{
    $title = htmlspecialchars($copy['title'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $printHint = htmlspecialchars($copy['print_hint'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $otherLabel = htmlspecialchars($copy['other_label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $otherHref = htmlspecialchars($copy['other_href'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $printLabel = htmlspecialchars($copy['print_label'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $footer = htmlspecialchars($copy['footer'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $direction = $lang === 'ar' ? 'rtl' : 'ltr';
    $font = $lang === 'ar'
        ? '"Segoe UI", "Noto Naskh Arabic", "Noto Sans Arabic", Tahoma, Arial, sans-serif'
        : 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif';

    return <<<HTML
<!DOCTYPE html>
<html lang="{$lang}" dir="{$direction}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title>{$title}</title>
<style>
:root{--fg:#1f2937;--muted:#64748b;--accent:#4f46e5;--accent-soft:#eef2ff;--border:#e2e8f0;--bg:#f1f5f9;--code-bg:#f1f5f9}
*{box-sizing:border-box}
html{scroll-behavior:smooth}
body{margin:0;background:var(--bg);color:var(--fg);font-family:{$font};font-size:16px;line-height:1.8;-webkit-text-size-adjust:100%}
.toolbar{position:sticky;top:0;z-index:10;background:rgba(255,255,255,.94);backdrop-filter:blur(8px);border-bottom:1px solid var(--border)}
.toolbar-inner{max-width:960px;margin:0 auto;padding:.7rem 1.25rem;display:flex;flex-wrap:wrap;gap:.75rem;align-items:center;justify-content:space-between}
.brand{display:flex;align-items:center;gap:.6rem;font-weight:700;letter-spacing:.01em}
.badge{font-size:.72rem;font-weight:600;color:var(--accent);background:var(--accent-soft);border:1px solid #c7d2fe;border-radius:999px;padding:.12rem .55rem}
.toolbar nav{display:flex;align-items:center;gap:.5rem;font-size:.88rem}
.toolbar a,.toolbar button{color:var(--accent);text-decoration:none;background:none;border:0;font:inherit;cursor:pointer;padding:.3rem .55rem;border-radius:8px}
.toolbar a:hover,.toolbar button:hover{background:var(--accent-soft)}
.toolbar button{border:1px solid #c7d2fe}
.wrap{max-width:960px;margin:0 auto;padding:1.5rem 1.25rem 3rem}
.doc{background:#fff;border:1px solid var(--border);border-radius:16px;box-shadow:0 18px 45px -30px rgba(15,23,42,.35);padding:clamp(1.25rem,4vw,3.5rem)}
h1,h2,h3,h4{line-height:1.35;color:#0f172a}
h1{font-size:clamp(1.7rem,4vw,2.3rem);margin:0 0 1rem}
h2{font-size:clamp(1.3rem,3vw,1.65rem);margin:2.4em 0 .8em;padding-top:.65em;border-top:1px solid var(--border)}
h3{font-size:1.15rem;margin:2em 0 .6em}
h4{font-size:1rem;margin:1.6em 0 .5em}
h2,h3,h4{scroll-margin-top:5rem}
p{margin:.75em 0}
a{color:var(--accent);text-underline-offset:2px}
a:hover{text-decoration-thickness:2px}
ul,ol{padding-inline-start:1.5em;margin:.6em 0}
li{margin:.35em 0}
li>ul,li>ol{margin:.35em 0}
code{font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,"Liberation Mono",monospace;background:var(--code-bg);border-radius:5px;padding:.12em .35em;font-size:.9em;direction:ltr;unicode-bidi:embed}
pre{background:#0f172a;color:#e2e8f0;padding:1rem 1.1rem;border-radius:10px;overflow:auto;direction:ltr;text-align:left;font-size:.86rem;line-height:1.6;margin:1em 0}
pre code{background:none;color:inherit;padding:0;font-size:inherit;border-radius:0}
blockquote{margin:1.2em 0;padding:.65em 1em;border-inline-start:4px solid var(--accent);background:var(--accent-soft);border-radius:8px;color:#3730a3}
blockquote p{margin:.3em 0}
hr{border:0;border-top:1px solid var(--border);margin:2.5em 0}
table{border-collapse:collapse;width:100%;margin:1.1em 0;font-size:.92rem;display:table}
th,td{border:1px solid var(--border);padding:.55rem .7rem;text-align:start;vertical-align:top}
thead th{background:#f8fafc;font-weight:700}
tbody tr:nth-child(even) td{background:#fbfcfe}
.print-hint{max-width:960px;margin:0 auto;padding:0 1.25rem;color:var(--muted);font-size:.85rem}
.print-hint p{margin:.6rem 0 0}
footer{max-width:960px;margin:0 auto;padding:0 1.25rem 2.5rem;color:var(--muted);font-size:.82rem}
footer p{margin:.4rem 0}
@media(max-width:640px){
 .toolbar-inner{align-items:flex-start}
 .doc{padding:1.1rem}
 table{font-size:.82rem}
 th,td{padding:.4rem .5rem}
}
@media print{
 @page{size:A4;margin:16mm 14mm}
 body{background:#fff;font-size:10.5pt;line-height:1.55}
 .toolbar,.print-hint{display:none!important}
 .wrap{max-width:none;padding:0}
 .doc{border:0;box-shadow:none;border-radius:0;padding:0}
 h1{font-size:20pt}
 h2{font-size:15pt;page-break-after:avoid}
 h3,h4{page-break-after:avoid}
 table,pre,blockquote,tr{page-break-inside:avoid}
 pre{background:#f6f8fa;color:#111;border:1px solid #d8dee4;font-size:8.5pt}
 code{background:#f3f4f6}
 a{color:inherit;text-decoration:none}
 footer{padding:1rem 0 0}
}
</style>
</head>
<body>
<div class="toolbar">
  <div class="toolbar-inner">
    <div class="brand"><span>CraftPanel</span><span class="badge">0.1.0-alpha.1</span></div>
    <nav>
      <a href="{$otherHref}">{$otherLabel}</a>
      <button type="button" onclick="window.print()">{$printLabel}</button>
    </nav>
  </div>
</div>
<div class="print-hint"><p>{$printHint}</p></div>
<div class="wrap"><main class="doc">
{$fragment}
</main></div>
<footer><p>{$footer}</p></footer>
</body>
</html>
HTML;
}

$guides = [
    'ar' => [
        'source' => __DIR__.'/ar/README.md',
        'target' => $outputDir.'/craftpanel-guide.ar.html',
        'copy' => [
            'title' => 'دليل CraftPanel الشامل — النسخة العربية',
            'print_hint' => 'لحفظ نسخة PDF: اضغط «طباعة / حفظ PDF» في الأعلى ثم اختر «حفظ كـ PDF» من نافذة الطباعة.',
            'print_label' => 'طباعة / حفظ PDF',
            'other_label' => 'English version',
            'other_href' => 'craftpanel-guide.en.html',
            'footer' => 'CraftPanel 0.1.0-alpha.1 — النواة والستاكات والثيمات وUI Builder بترخيص MIT، وحزمة craftpanel/pro تجارية. هذا الملف مولَّد من docs/ar/README.md.',
        ],
    ],
    'en' => [
        'source' => __DIR__.'/en/README.md',
        'target' => $outputDir.'/craftpanel-guide.en.html',
        'copy' => [
            'title' => 'CraftPanel Complete Guide — English',
            'print_hint' => 'To save a PDF: use “Print / Save PDF” above, then choose “Save as PDF” in the print dialog.',
            'print_label' => 'Print / Save PDF',
            'other_label' => 'النسخة العربية',
            'other_href' => 'craftpanel-guide.ar.html',
            'footer' => 'CraftPanel 0.1.0-alpha.1 — the core, stacks, themes and UI Builder are MIT; craftpanel/pro is commercial. Generated from docs/en/README.md.',
        ],
    ],
];

$results = [];
$failed = false;

foreach ($guides as $lang => $guide) {
    if (! is_file($guide['source'])) {
        fwrite(STDERR, "Missing source: {$guide['source']}\n");
        $failed = true;

        continue;
    }

    $result = buildGuide($lang, $guide['source'], $guide['target'], $guide['copy']);
    $results[] = [$lang, $result];

    $size = number_format(filesize($result['path']) / 1024, 1);
    echo "✔ {$lang}: {$result['path']} ({$size} KB, {$result['anchors']} heading ids)\n";

    if ($result['missing'] !== []) {
        fwrite(STDERR, '  ⚠ missing anchors: '.implode(', ', $result['missing'])."\n");
        $failed = true;
    }
}

$index = <<<'HTML'
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>CraftPanel guides</title>
<style>
body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f1f5f9;color:#1f2937;font-family:system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif}
main{width:min(680px,92vw);padding:2rem}
h1{margin:0 0 .4rem;font-size:1.7rem}
p{margin:0 0 1.5rem;color:#64748b;line-height:1.6}
.cards{display:grid;gap:1rem;grid-template-columns:repeat(auto-fit,minmax(240px,1fr))}
a.card{display:block;background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:1.2rem;text-decoration:none;color:#1f2937;box-shadow:0 12px 30px -24px rgba(15,23,42,.4);transition:transform .15s ease,border-color .15s ease}
a.card:hover{transform:translateY(-2px);border-color:#a5b4fc}
a.card strong{display:block;font-size:1.05rem;margin-bottom:.25rem}
a.card span{color:#64748b;font-size:.9rem;line-height:1.5}
code{background:#eef2ff;color:#4338ca;border-radius:5px;padding:.1em .35em;font-size:.88em}
small{display:block;margin-top:1.5rem;color:#94a3b8}
</style>
</head>
<body>
<main>
  <h1>CraftPanel guides</h1>
  <p>Standalone, print-ready copies of the complete guide. No external assets are required: open the file, then print or save it as a PDF.</p>
  <div class="cards">
    <a class="card" href="craftpanel-guide.ar.html" lang="ar" dir="rtl">
      <strong>الدليل الشامل بالعربي</strong>
      <span>النسخة العربية الكاملة — التثبيت، الـ Blueprint، الميزات، PRO، الأوامر والنشر.</span>
    </a>
    <a class="card" href="craftpanel-guide.en.html" lang="en" dir="ltr">
      <strong>Complete guide in English</strong>
      <span>The full English manual — installation, blueprints, features, PRO, commands and deployment.</span>
    </a>
  </div>
  <small>Generated from <code>docs/ar/README.md</code> and <code>docs/en/README.md</code> by <code>php docs/build.php</code>.</small>
</main>
</body>
</html>
HTML;

file_put_contents($outputDir.'/index.html', $index);
echo "✔ index: {$outputDir}/index.html\n";

exit($failed ? 1 : 0);
