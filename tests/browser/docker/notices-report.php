<?php
/**
 * @package   panopticon
 * @copyright Copyright (c)2023-2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   https://www.gnu.org/licenses/agpl-3.0.txt GNU Affero General Public License, version 3 or later
 *
 * Turns /e2e-log/notices.jsonl (written by e2e-prepend.php) into a Markdown report, inside the php container.
 *
 * Usage: php notices-report.php [log] [report]
 *
 * Notices are grouped by level, message and location, then classified by path:
 *
 *   OURS     raised in the application's own code (src/, ViewTemplates/, cli/, ...: not vendor/).
 *   CALLED   raised in vendor/ (AWF, Joomla\*, Symfony ...) with our code in the stack: probably something we called
 *            wrongly, or a deprecated API we still use. Analyse these second.
 *   EXTERNAL no application code in the stack.
 *
 * Request URIs which belong to the probe are ignored.
 */

$logFile = $argv[1] ?? '/e2e-log/notices.jsonl';
$report  = $argv[2] ?? '/e2e-log/notices-report.md';
$root    = '/var/www/html/';

$isOurs = static fn(string $path): bool => str_starts_with($path, $root)
	&& !str_starts_with($path, $root . 'vendor/')
	&& !str_contains($path, 'e2e-probe')
	&& !str_starts_with($path, $root . 'tmp/');

$groups = [];
$total  = 0;

foreach (is_file($logFile) ? file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line)
{
	$entry = json_decode($line, true);

	if (!is_array($entry) || str_contains($entry['uri'] ?? '', 'e2e-probe'))
	{
		continue;
	}

	$total++;

	$file  = str_replace($root, '', $entry['file']);
	$class = $isOurs($entry['file']) ? 'OURS' : (array_filter($entry['trace'] ?? [], $isOurs) ? 'CALLED' : 'EXTERNAL');
	$key   = implode('|', [$class, $entry['level'], $entry['message'], $file, $entry['line']]);

	$groups[$key] ??= [
		'class' => $class, 'level' => $entry['level'], 'message' => $entry['message'], 'file' => $file,
		'line'  => $entry['line'], 'count' => 0, 'uris' => [], 'ourFrame' => null,
	];

	$groups[$key]['count']++;
	$groups[$key]['uris'][$entry['uri']] = true;
	$groups[$key]['ourFrame'] ??= current(array_filter($entry['trace'] ?? [], $isOurs)) ?: null;
}

$order = ['OURS' => 0, 'CALLED' => 1, 'EXTERNAL' => 2];

uasort($groups, static fn($a, $b) => [$order[$a['class']], $b['count']] <=> [$order[$b['class']], $a['count']]);

$out   = ['# PHP notices, warnings and deprecations seen during the browser test run', ''];
$out[] = sprintf('%d notice(s), %d distinct.', $total, count($groups));
$out[] = '';

foreach (['OURS' => 'Raised in our code', 'CALLED' => 'Raised in vendor/, with our code in the stack', 'EXTERNAL' => 'External (no application code involved)'] as $class => $title)
{
	$subset = array_filter($groups, static fn($g) => $g['class'] === $class);

	$out[] = sprintf('## %s (%d)', $title, count($subset));
	$out[] = '';

	foreach ($subset as $g)
	{
		$out[] = sprintf('- **%s** x%d `%s:%d`', $g['level'], $g['count'], $g['file'], $g['line']);
		$out[] = '  ' . str_replace("\n", ' ', $g['message']);

		if ($g['ourFrame'])
		{
			$out[] = '  our frame: `' . str_replace($root, '', $g['ourFrame']) . '`';
		}

		$out[] = '  seen on: ' . implode('; ', array_slice(array_keys($g['uris']), 0, 3)) . (count($g['uris']) > 3 ? '; ...' : '');
	}

	$out[] = '';
}

file_put_contents($report, implode("\n", $out));

$counts = array_count_values(array_column($groups, 'class'));

printf(
	"PHP notices: %d total, %d distinct (ours %d, called-from-ours %d, external %d).\n",
	$total, count($groups), $counts['OURS'] ?? 0, $counts['CALLED'] ?? 0, $counts['EXTERNAL'] ?? 0
);
