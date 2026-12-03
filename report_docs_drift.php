<?php
declare(strict_types=1);
/*
 * This file is part of the CitOmni framework.
 * Low overhead, high performance, ready for anything.
 *
 * For more information, visit https://github.com/citomni
 *
 * Copyright (c) 2012-present Lars Grove Mortensen
 * SPDX-License-Identifier: MIT
 *
 * For full copyright, trademark, and license information,
 * please see the LICENSE file distributed with this source code.
 */

/**
 * report_docs_drift.php: Drift report for the documents of citomni/docs.
 *
 * Lists the drift signals of section 9 of the documentation contract, so that a verification pass
 * starts from the spots that may have drifted. It reads the repositories that the documents
 * describe from local checkouts and never changes a file: A signal becomes a finding only when
 * someone has read the document at that spot.
 *
 * Behavior:
 * - Reads every Markdown file that git tracks or would add, or only the files named.
 * - Checks the links of every file. Checks Sources, excerpts, identifiers and rule IDs in every
 *   file except stubs, snapshots and the dated documents in research/, reports/ and decisions/.
 * - Reads a repository owner/repo from the checkout CHECKOUTS/owner/repo, and citomni/docs from the
 *   checkout this script is in. The current state of a repository is the commit that HEAD of its
 *   checkout names, so a stale checkout gives a stale report.
 * - Prints the commit of every checkout it read, one line per signal and per check it could not
 *   make, and the totals.
 * - The same files and checkouts give the same report.
 *
 * Notes:
 * - Requires git on PATH and the tokenizer extension.
 * - Links outside github.com/citomni are not checked; the totals count them.
 * - An identifier is checked only when it is fully qualified in the CitOmni namespace.
 * - Rule IDs are checked in a document that defines them as paragraphs starting with the ID in
 *   bold, against the case names in the files that its Verified by names.
 *
 * Usage:
 *   php report_docs_drift.php CHECKOUTS                 Report on every document.
 *   php report_docs_drift.php CHECKOUTS FILE.md ...     Report on the named files only.
 */

/** First line of a stub left where a document was moved or removed. */
const STUB_MARKER = '<!-- stub -->';

/** Folders of dated documents, which change only by dated corrections; only their links are checked. */
const DATED_FOLDERS = ['research/', 'reports/', 'decisions/'];

/** Pattern of a rule ID, such as B11 or R7. */
const RULE_ID = '[A-Z]{1,3}[0-9]+';

/** Device that takes the error output of git, which the report does not use. */
const NULL_DEVICE = \PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';


// ----------------------------------------------------------------
// Entry point
// ----------------------------------------------------------------

/**
 * Report the drift signals of the documents, or of the files named.
 *
 * Behavior:
 * - Prints the checkouts it read, with the commit of each; then the signals and the checks it
 *   could not make, if any, one per line as path:line: kind: message; then one totals line.
 * - A named file that is not a Markdown file of this checkout is a usage error.
 *
 * @param  list<string>  $args  Command line arguments after the script name.
 * @return int  Exit code: 0 when every check was made and none gave a signal; 1 otherwise; 2 on a
 *              usage error.
 * @throws \RuntimeException  When git cannot be started or cannot list the files.
 */
function main(array $args): int {
	$checkouts = $args[0] ?? '';
	if ($checkouts === '' || \str_starts_with($checkouts, '-') || !\is_dir($checkouts)) {
		\fwrite(\STDERR, 'Usage: php report_docs_drift.php CHECKOUTS [FILE.md ...]' . \PHP_EOL
			. 'CHECKOUTS is the directory that holds each repository as owner/repo.' . \PHP_EOL);
		return 2;
	}

	$ctx = [
		'docs'      => \str_replace('\\', '/', __DIR__),
		'checkouts' => \rtrim(\str_replace('\\', '/', $checkouts), '/'),
		'heads'     => [],
		'psr4'      => null,
		'external'  => 0,
	];

	// -- 1. Choose the files --------------------------------------------
	$paths = [];
	if (\count($args) > 1) {
		foreach (\array_slice($args, 1) as $arg) {
			$path = documentPath($arg, $ctx['docs']);
			if ($path === null) {
				\fwrite(\STDERR, 'Not a Markdown file of ' . $ctx['docs'] . ': ' . $arg . \PHP_EOL);
				return 2;
			}
			$paths[] = $path;
		}
	} else {
		foreach (listFiles($ctx['docs']) as $path) {
			if (\strcasecmp(\pathinfo($path, \PATHINFO_EXTENSION), 'md') === 0 && \is_file($ctx['docs'] . '/' . $path)) {
				$paths[] = $path;
			}
		}
	}
	$paths = \array_values(\array_unique($paths));
	\usort($paths, 'comparePaths');

	// -- 2. Check them --------------------------------------------------
	$lines = [];
	$signals = 0;
	$unchecked = 0;
	foreach ($paths as $path) {
		$content = \str_replace("\r\n", "\n", readText($ctx['docs'] . '/' . $path));
		$findings = checkDocument($path, $content, $ctx);
		\usort($findings, static fn(array $a, array $b): int => [$a['line'], $a['kind'], $a['message']] <=> [$b['line'], $b['kind'], $b['message']]);
		foreach ($findings as $finding) {
			$lines[] = $path . ':' . $finding['line'] . ': ' . $finding['kind'] . ': ' . $finding['message'];
			if ($finding['kind'] === 'unchecked') {
				$unchecked++;
			} else {
				$signals++;
			}
		}
	}

	// -- 3. Report ------------------------------------------------------
	$heads = $ctx['heads'];
	\ksort($heads);
	$out = "== checkouts\n";
	foreach ($heads as $repo => $head) {
		$out .= $repo . ($head === null ? ' has no checkout' : ' at ' . \substr($head, 0, 7)) . "\n";
	}
	if ($lines !== []) {
		$out .= "\n== signals\n" . \implode("\n", $lines) . "\n";
	}
	$out .= "\n== total\n" . \count($paths) . ' ' . (\count($paths) === 1 ? 'file' : 'files') . ': '
		. $signals . ' ' . ($signals === 1 ? 'signal' : 'signals') . ', ' . $unchecked . ' unchecked, '
		. $ctx['external'] . ' external ' . ($ctx['external'] === 1 ? 'link' : 'links') . " not checked\n";
	\fwrite(\STDOUT, $out);

	closeCatFiles();
	return $signals === 0 && $unchecked === 0 ? 0 : 1;
}

/**
 * Run every check that applies to one document.
 *
 * @param  string  $path  Path of the document relative to the docs root.
 * @param  string  $content  Content with LF line endings.
 * @param  array<string,mixed>  $ctx  Run context; see main().
 * @return list<array{line:int,kind:string,message:string}>  Signals, and checks it could not make
 *                                                           with the kind unchecked.
 */
function checkDocument(string $path, string $content, array &$ctx): array {
	$findings = checkLinks($path, $content, $ctx);
	if (isStub($content) || isDated($path)) {
		return $findings;
	}

	$metadata = parseMetadata($content);
	if (\strcasecmp($metadata['authority'] ?? '', 'Snapshot') === 0) {
		return $findings;
	}
	return \array_merge(
		$findings,
		checkSources($metadata, $ctx),
		checkExcerpts($content, $ctx),
		checkIdentifiers($content, $ctx),
		checkRuleIds($content, $metadata, $ctx)
	);
}


// ----------------------------------------------------------------
// Links
// ----------------------------------------------------------------

/**
 * Check every link of a document that the report can resolve.
 *
 * Behavior:
 * - A relative link must name a file or folder of this checkout, and its anchor a heading of the
 *   Markdown file it names.
 * - A link to github.com/citomni must name a repository, ref, path, line range and anchor that its
 *   checkout has.
 * - Other links that start with a scheme are counted as external and not checked.
 * - Links inside code spans and code blocks are no links.
 *
 * @param  string  $path  Path of the document relative to the docs root.
 * @param  string  $content  Content with LF line endings.
 * @param  array<string,mixed>  $ctx  Run context; see main().
 * @return list<array{line:int,kind:string,message:string}>
 */
function checkLinks(string $path, string $content, array &$ctx): array {
	$findings = [];
	$masked = maskCode($content);
	$targets = [];
	if (\preg_match_all('/\[(?:[^\]\\\\]|\\\\.)*\]\(([^)\s]+)(?:\s+"[^"]*")?\)/', $masked, $matches, \PREG_OFFSET_CAPTURE) > 0) {
		foreach ($matches[1] as [$target, $offset]) {
			$targets[] = [$target, lineOf($masked, $offset)];
		}
	}
	if (\preg_match_all('/^ {0,3}\[[^\]]+\]:\s*(\S+)/m', $masked, $matches, \PREG_OFFSET_CAPTURE) > 0) {
		foreach ($matches[1] as [$target, $offset]) {
			$targets[] = [$target, lineOf($masked, $offset)];
		}
	}

	foreach ($targets as [$target, $line]) {
		if (\str_starts_with($target, 'https://github.com/citomni/')) {
			$problem = checkGithubLink($target, $ctx);
		} elseif (\preg_match('/^[a-z][a-z0-9+.-]*:/i', $target) === 1) {
			$ctx['external']++;
			continue;
		} else {
			$problem = checkRelativeLink($target, $path, $ctx['docs']);
		}
		if ($problem !== null) {
			$findings[] = ['line' => $line, 'kind' => $problem[0], 'message' => $target . ' ' . $problem[1]];
		}
	}
	return $findings;
}

/**
 * Check a link to a file or folder of the docs checkout.
 *
 * @param  string  $target  Link target as written.
 * @param  string  $from  Path of the linking document relative to the docs root.
 * @param  string  $docs  Absolute path of the docs root.
 * @return array{0:string,1:string}|null  Kind and message, or null when the link resolves.
 */
function checkRelativeLink(string $target, string $from, string $docs): ?array {
	[$file, $anchor] = \array_pad(\explode('#', $target, 2), 2, null);
	$file = \rawurldecode($file);
	$resolved = $file === '' ? $from : normalizePath(\dirname($from) . '/' . $file);
	if ($resolved === null) {
		return ['link', 'leaves the repository'];
	}
	$absolute = $docs . '/' . $resolved;
	if ($resolved !== '' && !\file_exists($absolute)) {
		return ['link', 'names ' . $resolved . ', which does not exist'];
	}
	if ($anchor === null || $anchor === '') {
		return null;
	}
	$markdown = \is_dir($absolute) ? \ltrim($resolved . '/README.md', '/') : $resolved;
	if (!\is_file($docs . '/' . $markdown) || \strcasecmp(\pathinfo($markdown, \PATHINFO_EXTENSION), 'md') !== 0) {
		return null;
	}
	if (!isset(headingAnchors(\str_replace("\r\n", "\n", readText($docs . '/' . $markdown)))[$anchor])) {
		return ['link', 'names the anchor #' . $anchor . ', which ' . $markdown . ' does not have'];
	}
	return null;
}

/**
 * Check a link to github.com/citomni against the checkout of its repository.
 *
 * Behavior:
 * - A repository link needs the checkout, and an anchor other than readme a heading of its
 *   README.md at HEAD.
 * - A blob or tree link resolves its ref in the checkout: a commit, or a branch or tag name. A
 *   blob link must name a file and a tree link a folder.
 * - A line anchor, L12 or L12-L30, must lie within the file; any other anchor must be a heading
 *   of the Markdown file. An anchor on a folder is not checked.
 * - A query string, such as ?plain=1, is ignored.
 * - A commit link needs the commit. Other pages, such as issues and releases, count as external.
 *
 * @param  string  $url  Link target.
 * @param  array<string,mixed>  $ctx  Run context; see main().
 * @return array{0:string,1:string}|null  Kind and message, or null when the link resolves.
 */
function checkGithubLink(string $url, array &$ctx): ?array {
	$pattern = '~^https://github\.com/citomni/([A-Za-z0-9._-]+)(?:/(blob|tree)/([^/#?]+)(?:/([^#?]*))?|/commit/([0-9a-f]{7,40})|(/[^#?]*))?/?(?:\?[^#]*)?(?:#(.*))?$~';
	if (\preg_match($pattern, $url, $m) !== 1) {
		$ctx['external']++;
		return null;
	}
	$repo = 'citomni/' . $m[1];
	$kind = $m[2] ?? '';
	$ref = $m[3] ?? '';
	$path = \rawurldecode(\rtrim($m[4] ?? '', '/'));
	$commit = $m[5] ?? '';
	$other = $m[6] ?? '';
	$anchor = $m[7] ?? '';
	if ($other !== '' && $other !== '/') {
		$ctx['external']++;
		return null;
	}

	$dir = checkoutDir($repo, $ctx);
	if ($dir === null) {
		return ['unchecked', 'needs a checkout of ' . $repo];
	}
	if ($commit !== '') {
		return resolveCommit($dir, $commit) === null ? ['link', 'names a commit that ' . $repo . ' does not have'] : null;
	}
	if ($kind === '') {
		// GitHub shows the README on the repository page, under the fixed anchor readme.
		if ($anchor === '' || $anchor === 'readme') {
			return null;
		}
		[$kind, $ref, $path] = ['blob', 'HEAD', 'README.md'];
	}

	$sha = resolveCommit($dir, $ref);
	if ($sha === null) {
		return ['link', 'names the ref ' . $ref . ', which ' . $repo . ' does not have'];
	}
	$object = $path === '' ? ['type' => 'tree', 'content' => ''] : catFile($dir, $sha . ':' . $path);
	if ($object === null) {
		return ['link', 'names ' . $path . ', which ' . $repo . ' does not have at ' . \substr($sha, 0, 7)];
	}
	if ($kind === 'blob' && $object['type'] === 'tree') {
		return ['link', 'links the folder ' . $path . ' with blob/ instead of tree/'];
	}
	if ($kind === 'tree' && $object['type'] === 'blob') {
		return ['link', 'links the file ' . $path . ' with tree/ instead of blob/'];
	}
	if ($anchor === '' || $object['type'] === 'tree') {
		return null;
	}

	if (\preg_match('/^L(\d+)(?:-L(\d+))?$/', $anchor, $lines) === 1 && \strcasecmp(\pathinfo($path, \PATHINFO_EXTENSION), 'md') !== 0) {
		$first = (int)$lines[1];
		$last = (int)($lines[2] ?? $first);
		$count = \count(fileLines($object['content']));
		if ($first < 1 || $first > $last || $last > $count) {
			return ['link', 'names lines ' . $first . '-' . $last . ', but ' . $path . ' has ' . $count . ' at ' . \substr($sha, 0, 7)];
		}
		return null;
	}
	if (!isset(headingAnchors(\str_replace("\r\n", "\n", $object['content']))[$anchor])) {
		return ['link', 'names the anchor #' . $anchor . ', which ' . $path . ' does not have at ' . \substr($sha, 0, 7)];
	}
	return null;
}


// ----------------------------------------------------------------
// Sources
// ----------------------------------------------------------------

/**
 * Check the Sources and Verified fields of a document against the checkouts.
 *
 * Behavior:
 * - Every repository in Sources needs an entry in Verified, and every entry in Verified a
 *   repository in Sources.
 * - A path that HEAD of its checkout does not have is a signal; so is a path that changed after
 *   the Verified commit, with the number of commits that changed it and the newest of them.
 * - The paths of a repository whose entry says Not verified since are not checked, since there
 *   is no commit to compare with; the report lists them as not checked. An entry without a
 *   repository applies to every repository in Sources.
 * - A Sources entry that names a class is checked as the file that PSR-4 maps it to, which must
 *   belong to the repository of the entry.
 *
 * @param  array<string,mixed>  $metadata  Result of parseMetadata().
 * @param  array<string,mixed>  $ctx  Run context; see main().
 * @return list<array{line:int,kind:string,message:string}>
 */
function checkSources(array $metadata, array &$ctx): array {
	$findings = [];
	if ($metadata['sources'] === []) {
		return $findings;
	}
	$sourcesLine = $metadata['lines']['sources'];
	if (!isset($metadata['lines']['verified'])) {
		return [['line' => $sourcesLine, 'kind' => 'source', 'message' => 'Sources has no Verified field']];
	}
	$verifiedLine = $metadata['lines']['verified'];
	foreach (\array_keys($metadata['verified'] + $metadata['notVerified']) as $repo) {
		if ($repo !== '' && !isset($metadata['sources'][$repo])) {
			$findings[] = ['line' => $verifiedLine, 'kind' => 'source', 'message' => 'Verified names ' . $repo . ', which Sources does not list'];
		}
	}

	foreach ($metadata['sources'] as $repo => $paths) {
		$verified = $metadata['verified'][$repo] ?? null;
		if ($verified === null) {
			$since = $metadata['notVerified'][$repo] ?? $metadata['notVerified'][''] ?? null;
			$findings[] = $since === null
				? ['line' => $verifiedLine, 'kind' => 'source', 'message' => $repo . ' is in Sources but has no entry in Verified']
				: ['line' => $verifiedLine, 'kind' => 'unchecked', 'message' => 'Sources of ' . $repo . ' are not verified since ' . $since];
			continue;
		}
		$dir = checkoutDir($repo, $ctx);
		if ($dir === null) {
			$findings[] = ['line' => $sourcesLine, 'kind' => 'unchecked', 'message' => 'Sources of ' . $repo . ' need a checkout of it'];
			continue;
		}
		$from = resolveCommit($dir, $verified);
		if ($from === null) {
			$findings[] = ['line' => $verifiedLine, 'kind' => 'unchecked', 'message' => 'the checkout of ' . $repo . ' does not have the Verified commit ' . $verified . '; fetch it'];
			continue;
		}
		$head = $ctx['heads'][$repo];
		$changes = changesBetween($dir, $from, $head);
		foreach ($paths as $source) {
			$file = $source;
			if (\str_contains($source, '\\')) {
				$mapped = classPath(\ltrim($source, '\\'), $ctx);
				if ($mapped === null) {
					$findings[] = ['line' => $sourcesLine, 'kind' => 'unchecked', 'message' => $repo . ': ' . $source . ' is in a namespace that no checkout maps'];
					continue;
				}
				if ($mapped['repo'] !== $repo) {
					$findings[] = ['line' => $sourcesLine, 'kind' => 'source', 'message' => $repo . ': ' . $source . ' belongs to ' . $mapped['repo']];
					continue;
				}
				$file = $mapped['path'];
			}
			$object = catFile($dir, $head . ':' . \rtrim($file, '/'));
			if ($object === null) {
				$findings[] = ['line' => $sourcesLine, 'kind' => 'source', 'message' => $repo . ': ' . $source . ' does not exist at ' . \substr($head, 0, 7)];
				continue;
			}
			$folder = $object['type'] === 'tree';
			$hits = [];
			foreach ($changes as [$commit, $files]) {
				foreach ($files as $changed) {
					if ($changed === \rtrim($file, '/') || ($folder && \str_starts_with($changed, \rtrim($file, '/') . '/'))) {
						$hits[] = $commit;
						break;
					}
				}
			}
			if ($hits !== []) {
				$findings[] = ['line' => $sourcesLine, 'kind' => 'source', 'message' => $repo . ': ' . $source . ' changed since ' . \substr($from, 0, 7)
					. ' (' . \count($hits) . ' ' . (\count($hits) === 1 ? 'commit' : 'commits') . ', newest ' . \substr($hits[0], 0, 7) . ')'];
			}
		}
	}
	return $findings;
}


// ----------------------------------------------------------------
// Excerpts
// ----------------------------------------------------------------

/**
 * Check every code block that a document cites as an excerpt.
 *
 * A code block is an excerpt when the paragraph right before it ends with a colon and links a
 * file on github.com/citomni: the link right after the word From, or else the last link with a
 * line anchor. A From link without a line anchor cites the whole file, without its comments when
 * the paragraph says so.
 *
 * Behavior:
 * - An excerpt must cite a commit, not a branch.
 * - The excerpt must match the cited lines at the cited commit, ignoring the indentation that a
 *   list adds; a one-line excerpt may be indented differently.
 * - At HEAD of the checkout the file must still contain the excerpt, at any lines.
 * - Without its comments means that the code lines, without comments and blank lines, match.
 *
 * @param  string  $content  Content with LF line endings.
 * @param  array<string,mixed>  $ctx  Run context; see main().
 * @return list<array{line:int,kind:string,message:string}>
 */
function checkExcerpts(string $content, array &$ctx): array {
	$findings = [];
	foreach (codeBlocks($content) as $block) {
		$cite = excerptCitation($block['before']);
		if ($cite === null) {
			continue;
		}
		$line = $block['line'];
		$label = $cite['repo'] . ':' . $cite['path'] . ($cite['first'] === null ? '' : '#L' . $cite['first'] . ($cite['last'] !== $cite['first'] ? '-L' . $cite['last'] : ''));
		if (\preg_match('/^[0-9a-f]{40}$/', $cite['ref']) !== 1) {
			$findings[] = ['line' => $line, 'kind' => 'excerpt', 'message' => 'cites ' . $label . ' on ' . $cite['ref'] . ', not on a commit'];
			continue;
		}
		$dir = checkoutDir($cite['repo'], $ctx);
		if ($dir === null) {
			$findings[] = ['line' => $line, 'kind' => 'unchecked', 'message' => 'the excerpt of ' . $label . ' needs a checkout of ' . $cite['repo']];
			continue;
		}
		$pinned = catFile($dir, $cite['ref'] . ':' . $cite['path']);
		if ($pinned === null) {
			$findings[] = ['line' => $line, 'kind' => 'unchecked', 'message' => 'the checkout of ' . $cite['repo'] . ' does not have ' . $cite['path'] . ' at ' . \substr($cite['ref'], 0, 7) . '; fetch it'];
			continue;
		}
		$short = \substr($cite['ref'], 0, 7);
		if (!excerptMatches($block['lines'], $pinned['content'], $cite, true)) {
			$findings[] = ['line' => $line, 'kind' => 'excerpt', 'message' => 'does not match ' . $label . ' at ' . $short];
			continue;
		}
		$head = $ctx['heads'][$cite['repo']];
		$current = catFile($dir, $head . ':' . $cite['path']);
		if ($current === null) {
			$findings[] = ['line' => $line, 'kind' => 'excerpt', 'message' => $cite['repo'] . ':' . $cite['path'] . ' no longer exists at ' . \substr($head, 0, 7)];
		} elseif (!excerptMatches($block['lines'], $current['content'], $cite, false)) {
			$findings[] = ['line' => $line, 'kind' => 'excerpt', 'message' => 'the excerpt of ' . $label . ' at ' . $short . ' no longer matches ' . $cite['path'] . ' at ' . \substr($head, 0, 7)];
		}
	}
	return $findings;
}

/**
 * Find the file that the paragraph before a code block cites as its source.
 *
 * @param  string  $paragraph  Paragraph right before the code block, or '' when there is none.
 * @return array{repo:string,ref:string,path:string,first:int|null,last:int|null,withoutComments:bool}|null
 *         Null when the paragraph cites no source.
 */
function excerptCitation(string $paragraph): ?array {
	if (!\str_ends_with(\rtrim($paragraph), ':')) {
		return null;
	}
	$link = '\]\((https://github\.com/citomni/([A-Za-z0-9._-]+)/blob/([^/#)]+)/([^#)\s]+)(?:#L(\d+)(?:-L(\d+))?)?)\)';
	$from = \preg_match('~(?:^|\s)From \[(?:[^\]\\\\]|\\\\.)*' . $link . '~', $paragraph, $m) === 1 ? $m : null;
	if ($from === null) {
		if (\preg_match_all('~' . $link . '~', $paragraph, $all, \PREG_SET_ORDER) < 1) {
			return null;
		}
		$withLines = \array_values(\array_filter($all, static fn(array $one): bool => ($one[5] ?? '') !== ''));
		if ($withLines === []) {
			return null;
		}
		$from = $withLines[\count($withLines) - 1];
	}
	$first = ($from[5] ?? '') === '' ? null : (int)$from[5];
	return [
		'repo'            => 'citomni/' . $from[2],
		'ref'             => $from[3],
		'path'            => \rawurldecode($from[4]),
		'first'           => $first,
		'last'            => $first === null ? null : (int)(($from[6] ?? '') === '' ? $first : $from[6]),
		'withoutComments' => $first === null && \str_contains($paragraph, 'without its comments'),
	];
}

/**
 * Tell whether a code block matches a file as its citation says.
 *
 * @param  list<string>  $block  Lines of the code block, without its fences and list indentation.
 * @param  string  $file  Content of the cited file.
 * @param  array{repo:string,ref:string,path:string,first:int|null,last:int|null,withoutComments:bool}  $cite  Result of excerptCitation().
 * @param  bool  $atCitedLines  True to compare with the cited lines only; false to accept the
 *                              lines anywhere in the file.
 * @return bool
 */
function excerptMatches(array $block, string $file, array $cite, bool $atCitedLines): bool {
	$lines = fileLines(\str_replace("\r\n", "\n", $file));
	if ($cite['first'] === null) {
		if ($cite['withoutComments']) {
			return codeLines(\implode("\n", $block)) === codeLines(\implode("\n", $lines));
		}
		return $block === $lines;
	}

	$single = \count($block) === 1;
	$wanted = $single ? [\trim($block[0])] : $block;
	$length = \count($wanted);
	if ($atCitedLines) {
		$slice = \array_slice($lines, $cite['first'] - 1, $cite['last'] - $cite['first'] + 1);
		return ($single ? \array_map('trim', $slice) : $slice) === $wanted;
	}
	$compare = $single ? \array_map('trim', $lines) : $lines;
	for ($i = 0, $max = \count($compare) - $length; $i <= $max; $i++) {
		if (\array_slice($compare, $i, $length) === $wanted) {
			return true;
		}
	}
	return false;
}

/**
 * Reduce PHP code to its code lines: Comments and blank lines removed, trailing spaces trimmed.
 *
 * @param  string  $code  PHP source, with or without the open tag.
 * @return list<string>
 */
function codeLines(string $code): array {
	$stripped = '';
	foreach (\token_get_all($code) as $token) {
		if (\is_array($token) && ($token[0] === \T_COMMENT || $token[0] === \T_DOC_COMMENT)) {
			continue;
		}
		$stripped .= \is_array($token) ? $token[1] : $token;
	}
	$lines = [];
	foreach (\explode("\n", $stripped) as $line) {
		$line = \rtrim($line);
		if ($line !== '') {
			$lines[] = $line;
		}
	}
	return $lines;
}


// ----------------------------------------------------------------
// Identifiers
// ----------------------------------------------------------------

/**
 * Check the fully qualified CitOmni names in a document against the checkouts.
 *
 * Behavior:
 * - A class name must map, through the PSR-4 roots in the composer.json of the checkouts, to a
 *   file at HEAD. A namespace, written with a trailing backslash, must map to a folder.
 * - A member written after :: must be declared in that file: a method, a constant, an enum case
 *   or a property. When it is not and the class extends a class, implements an interface or uses
 *   a trait, the member may be inherited, and the check is reported as not made.
 * - A name that a code block of the document declares, with its namespace, is skipped; so is a
 *   name that a namespace statement holds.
 * - A namespace that no checkout maps is reported as a check not made.
 *
 * @param  string  $content  Content with LF line endings.
 * @param  array<string,mixed>  $ctx  Run context; see main().
 * @return list<array{line:int,kind:string,message:string}>
 */
function checkIdentifiers(string $content, array &$ctx): array {
	$findings = [];
	$declared = declaredNames($content);
	$text = \preg_replace('~\]\([^)]*\)~', '](', $content) ?? $content;
	$pattern = '~(?<![\w\\\\])\\\\?(CitOmni\\\\(?:[A-Za-z_][A-Za-z0-9_]*\\\\)*[A-Za-z_][A-Za-z0-9_]*\\\\?)(?:::(\$?[A-Za-z_][A-Za-z0-9_]*))?~';
	if (\preg_match_all($pattern, $text, $matches, \PREG_SET_ORDER | \PREG_OFFSET_CAPTURE) < 1) {
		return $findings;
	}
	$seen = [];
	foreach ($matches as $match) {
		$name = $match[1][0];
		$member = $match[2][0] ?? '';
		$offset = $match[0][1];
		$line = lineOf($text, $offset);
		$lineStart = \strrpos(\substr($text, 0, $offset), "\n");
		$prefix = \substr($text, $lineStart === false ? 0 : $lineStart + 1, $offset - ($lineStart === false ? 0 : $lineStart + 1));
		if (\preg_match('/\bnamespace\s+$/', $prefix) === 1) {
			continue;
		}
		$key = $name . '::' . $member;
		if (isset($seen[$key])) {
			continue;
		}
		$seen[$key] = true;
		$problem = checkIdentifier($name, $member, $declared, $ctx);
		if ($problem !== null) {
			$findings[] = ['line' => $line, 'kind' => $problem[0], 'message' => $problem[1]];
		}
	}
	return $findings;
}

/**
 * Check one fully qualified name, and its member when it has one.
 *
 * @param  string  $name  Name without a leading backslash; a trailing backslash marks a namespace.
 * @param  string  $member  Member after ::, with $ for a property, or '' for none.
 * @param  array<string,true>  $declared  Names that the document declares itself.
 * @param  array<string,mixed>  $ctx  Run context; see main().
 * @return array{0:string,1:string}|null  Kind and message, or null when the name resolves.
 */
function checkIdentifier(string $name, string $member, array $declared, array &$ctx): ?array {
	$written = '\\' . $name . ($member === '' ? '' : '::' . $member);
	if (\str_ends_with($name, '\\')) {
		$namespace = \rtrim($name, '\\');
		if (isset($declared[$namespace]) || \substr_count($namespace, '\\') < 1) {
			return null;
		}
		$root = psr4Root($namespace . '\\', $ctx);
		if ($root === null) {
			return ['unchecked', $written . ' is in a namespace that no checkout maps'];
		}
		$folder = \rtrim($root['dir'] . \str_replace('\\', '/', \substr($namespace . '\\', \strlen($root['prefix']))), '/');
		$object = $folder === '' ? ['type' => 'tree'] : catFile($root['checkout'], $ctx['heads'][$root['repo']] . ':' . $folder);
		return $object !== null && $object['type'] === 'tree' ? null : ['identifier', $written . ' is no folder of ' . $root['repo'] . ' at ' . \substr($ctx['heads'][$root['repo']], 0, 7)];
	}
	if (isset($declared[$name])) {
		return null;
	}

	$file = classFile($name, $ctx);
	if ($file === null) {
		$root = psr4Root($name, $ctx);
		if ($root === null) {
			return ['unchecked', $written . ' is in a namespace that no checkout maps'];
		}
		return ['identifier', '\\' . $name . ' does not exist in ' . $root['repo'] . ' at ' . \substr($ctx['heads'][$root['repo']], 0, 7)];
	}
	if ($member === '' || $member === 'class') {
		return null;
	}

	$code = \implode("\n", codeLines($file['content']));
	$quoted = \preg_quote(\ltrim($member, '$'), '/');
	$declares = \str_starts_with($member, '$')
		? \preg_match('/\$' . $quoted . '\b/', $code) === 1
		: \preg_match('/\bfunction\s+&?\s*' . $quoted . '\s*\(/i', $code) === 1
			|| \preg_match('/\bconst\s+(?:[\w\\\\|?]+\s+)?' . $quoted . '\s*=/', $code) === 1
			|| \preg_match('/\bcase\s+' . $quoted . '\b/', $code) === 1;
	if ($declares) {
		return null;
	}
	// A trait is used inside the class body, so its use statement is indented; an import is not.
	if (\preg_match('/\b(?:class|interface|enum)\s+\w+[^{]*\b(?:extends|implements)\b|^[ \t]+use\s+[\w\\\\, ]+[;{]/m', $code) === 1) {
		return ['unchecked', $written . ' is not declared in ' . $file['path'] . ' of ' . $file['repo'] . ' and may be inherited'];
	}
	return ['identifier', $written . ' is not declared in ' . $file['path'] . ' of ' . $file['repo'] . ' at ' . \substr($file['head'], 0, 7)];
}

/**
 * Collect the class names that the code blocks of a document declare, excerpts left out.
 *
 * An excerpt shows code of a repository, so the names it declares belong to that repository and
 * are checked like any other name.
 *
 * @param  string  $content  Content with LF line endings.
 * @return array<string,true>  Fully qualified names without a leading backslash, and the namespaces
 *                             the blocks declare.
 */
function declaredNames(string $content): array {
	$names = [];
	foreach (codeBlocks($content) as $block) {
		if (excerptCitation($block['before']) !== null) {
			continue;
		}
		$namespace = '';
		foreach ($block['lines'] as $line) {
			if (\preg_match('/^\s*namespace\s+([\w\\\\]+)\s*;/', $line, $m) === 1) {
				$namespace = \trim($m[1], '\\');
				$names[$namespace] = true;
			} elseif (\preg_match('/^\s*(?:(?:abstract|final|readonly)\s+)*(?:class|interface|trait|enum)\s+(\w+)/', $line, $m) === 1 && $namespace !== '') {
				$names[$namespace . '\\' . $m[1]] = true;
			}
		}
	}
	return $names;
}


// ----------------------------------------------------------------
// Rule IDs
// ----------------------------------------------------------------

/**
 * Check the rule IDs of a document against the files that its Verified by names.
 *
 * Behavior:
 * - A document that defines IDs needs a Verified by field.
 * - Every ID that the document defines needs a case named after it in a file that Verified by
 *   names, unless a sentence of the document says that the ID is verified by review.
 * - Every ID that such a file names in a case must be defined by the document.
 * - A case is named after an ID when a string literal starts with the ID and a colon.
 *
 * @param  string  $content  Content with LF line endings.
 * @param  array<string,mixed>  $metadata  Result of parseMetadata().
 * @param  array<string,mixed>  $ctx  Run context; see main().
 * @return list<array{line:int,kind:string,message:string}>
 */
function checkRuleIds(string $content, array $metadata, array &$ctx): array {
	$defined = [];
	$masked = maskCode($content);
	if (\preg_match_all('/^\*\*(' . RULE_ID . ')\.\*\*/m', $masked, $matches, \PREG_OFFSET_CAPTURE) > 0) {
		foreach ($matches[1] as [$id, $offset]) {
			$defined[$id] ??= lineOf($masked, $offset);
		}
	}
	if ($defined === []) {
		return [];
	}
	$firstLine = \min($defined);
	if ($metadata['verifiedBy'] === []) {
		return [['line' => $firstLine, 'kind' => 'rule-id', 'message' => 'the document defines rule IDs but has no Verified by field']];
	}

	$findings = [];
	$named = [];
	$files = [];
	$complete = true;
	$line = $metadata['lines']['verifiedBy'];
	foreach ($metadata['verifiedBy'] as [$path, $repo]) {
		$dir = checkoutDir($repo, $ctx);
		if ($dir === null) {
			// The missing file may hold the cases of any ID, so no ID can be reported as without one.
			$findings[] = ['line' => $line, 'kind' => 'unchecked', 'message' => 'Verified by names ' . $repo . ': ' . $path . ', which needs a checkout of ' . $repo];
			$complete = false;
			continue;
		}
		$object = catFile($dir, $ctx['heads'][$repo] . ':' . $path);
		if ($object === null || $object['type'] !== 'blob') {
			$findings[] = ['line' => $line, 'kind' => 'rule-id', 'message' => 'Verified by names ' . $repo . ': ' . $path . ', which does not exist at ' . \substr($ctx['heads'][$repo], 0, 7)];
			continue;
		}
		$files[] = $repo . ': ' . $path;
		if (\preg_match_all('/[\'"](' . RULE_ID . '):\s/', $object['content'], $cases) > 0) {
			foreach ($cases[1] as $id) {
				$named[$id][$repo . ': ' . $path] = true;
			}
		}
	}
	if ($complete && $files !== []) {
		$review = reviewIds(maskFences($content));
		foreach ($defined as $id => $definedAt) {
			if (!isset($named[$id]) && !isset($review[$id])) {
				$findings[] = ['line' => $definedAt, 'kind' => 'rule-id', 'message' => $id . ' has no case in ' . \implode(', ', $files) . ' and is not verified by review'];
			}
		}
	}
	foreach ($named as $id => $where) {
		if (!isset($defined[$id])) {
			$findings[] = ['line' => $line, 'kind' => 'rule-id', 'message' => \implode(', ', \array_keys($where)) . ' names ' . $id . ', which the document does not define'];
		}
	}
	return $findings;
}

/**
 * Collect the IDs that sentences saying "verified by review" name, ranges such as B18-B22 included.
 *
 * @param  string  $text  Document content with its fenced code blocks masked.
 * @return array<string,true>
 */
function reviewIds(string $text): array {
	$ids = [];
	$flat = \preg_replace('/\s+/', ' ', \str_replace('`', '', $text)) ?? $text;
	foreach (\preg_split('/(?<=[.!?])\s+(?=[A-Z*])/', $flat) ?: [] as $sentence) {
		if (\stripos($sentence, 'verified by review') === false) {
			continue;
		}
		if (\preg_match_all('/\b(' . RULE_ID . ')(?:-(' . RULE_ID . '))?\b/', $sentence, $matches, \PREG_SET_ORDER) < 1) {
			continue;
		}
		foreach ($matches as $match) {
			$ids[$match[1]] = true;
			if (($match[2] ?? '') !== '' && \preg_match('/^([A-Z]+)(\d+)$/', $match[1], $a) === 1 && \preg_match('/^([A-Z]+)(\d+)$/', $match[2], $b) === 1 && $a[1] === $b[1]) {
				for ($n = (int)$a[2]; $n <= (int)$b[2]; $n++) {
					$ids[$a[1] . $n] = true;
				}
			}
		}
	}
	return $ids;
}


// ----------------------------------------------------------------
// Markdown
// ----------------------------------------------------------------

/**
 * Read the metadata block of a document: the list under its "Document metadata" heading.
 *
 * @param  string  $content  Content with LF line endings.
 * @return array{authority:string|null,sources:array<string,list<string>>,verified:array<string,string>,notVerified:array<string,string>,verifiedBy:list<array{0:string,1:string}>,lines:array<string,int>}
 *         Sources maps a repository to its paths. Verified maps a repository to its commit as
 *         written; notVerified maps it to the date of its Not verified since entry, with '' for an
 *         entry that names no repository. Lines maps each field that is present to its line.
 */
function parseMetadata(string $content): array {
	$result = ['authority' => null, 'sources' => [], 'verified' => [], 'notVerified' => [], 'verifiedBy' => [], 'lines' => []];
	$lines = \explode("\n", $content);
	$inside = false;
	foreach ($lines as $index => $line) {
		if (\preg_match('/^#{1,6}\s/', $line) === 1) {
			if ($inside) {
				break;
			}
			$inside = \preg_match('/^#{2,6}\s+Document metadata\s*$/i', $line) === 1;
			continue;
		}
		if (!$inside) {
			continue;
		}
		if (\trim($line) === '---') {
			break;
		}
		if (\preg_match('/^\s*[*-]\s+\*\*([^*:]+):\*\*\s*(.*)$/', $line, $m) !== 1) {
			continue;
		}
		$field = \strtolower(\trim($m[1]));
		$value = \trim($m[2]);
		$number = $index + 1;
		if ($field === 'authority') {
			$result['authority'] = \trim($value, ' `');
			$result['lines']['authority'] = $number;
		} elseif ($field === 'sources') {
			$result['lines']['sources'] = $number;
			foreach (\explode(';', $value) as $group) {
				if (\preg_match('/^\s*`([^`]+\/[^`]+)`\s*:\s*(.*)$/', $group, $g) === 1 && \preg_match_all('/`([^`]+)`/', $g[2], $paths) > 0) {
					$result['sources'][$g[1]] = \array_values(\array_unique(\array_merge($result['sources'][$g[1]] ?? [], $paths[1])));
				}
			}
		} elseif ($field === 'verified') {
			$result['lines']['verified'] = $number;
			foreach (\explode(';', \str_replace('`', '', $value)) as $entry) {
				if (\preg_match('/^\s*([\w.-]+\/[\w.-]+)@([0-9a-f]{7,40})\b/', $entry, $e) === 1) {
					$result['verified'][$e[1]] = $e[2];
				} elseif (\preg_match('/^\s*(?:([\w.-]+\/[\w.-]+)\s*:?\s*)?Not verified since\s+(\S+)/i', $entry, $e) === 1) {
					$result['notVerified'][$e[1]] = \rtrim($e[2], '.,');
				}
			}
		} elseif ($field === 'verified by') {
			$result['lines']['verifiedBy'] = $number;
			if (\preg_match_all('/`([^`]+)`\s+in\s+`([^`]+\/[^`]+)`/', $value, $entries, \PREG_SET_ORDER) > 0) {
				foreach ($entries as $entry) {
					$result['verifiedBy'][] = [$entry[1], $entry[2]];
				}
			}
		}
	}
	return $result;
}

/**
 * List the fenced code blocks of a document with the paragraph right before each.
 *
 * @param  string  $content  Content with LF line endings.
 * @return list<array{line:int,lines:list<string>,before:string}>  Line of the opening fence, the
 *         lines between the fences without the indentation of the fence, and the paragraph that
 *         ends right before the fence, possibly with blank lines between them, or ''.
 */
function codeBlocks(string $content): array {
	$blocks = [];
	$lines = \explode("\n", $content);
	$count = \count($lines);
	for ($i = 0; $i < $count; $i++) {
		if (\preg_match('/^( *)(`{3,}|~{3,})/', $lines[$i], $open) !== 1) {
			continue;
		}
		$indent = \strlen($open[1]);
		$fence = $open[2];
		$body = [];
		$j = $i + 1;
		for (; $j < $count; $j++) {
			if (\preg_match('/^ *' . \preg_quote($fence[0], '/') . '{' . \strlen($fence) . ',}\s*$/', $lines[$j]) === 1) {
				break;
			}
			$body[] = \strspn($lines[$j], ' ') >= $indent ? \substr($lines[$j], $indent) : \ltrim($lines[$j], ' ');
		}

		$k = $i - 1;
		while ($k >= 0 && \trim($lines[$k]) === '') {
			$k--;
		}
		$paragraph = [];
		while ($k >= 0 && \trim($lines[$k]) !== '' && \preg_match('/^ *(`{3,}|~{3,})/', $lines[$k]) !== 1) {
			\array_unshift($paragraph, \trim($lines[$k]));
			$k--;
		}
		$blocks[] = ['line' => $i + 1, 'lines' => $body, 'before' => \implode(' ', $paragraph)];
		$i = $j;
	}
	return $blocks;
}

/**
 * Blank out fenced code blocks and code spans, keeping every offset and line.
 *
 * @param  string  $content  Content with LF line endings.
 * @return string  Same length as $content.
 */
function maskCode(string $content): string {
	$out = [];
	$fence = null;
	foreach (\explode("\n", $content) as $line) {
		if ($fence === null && \preg_match('/^ *(`{3,}|~{3,})/', $line, $m) === 1) {
			$fence = $m[1];
			$out[] = \str_repeat(' ', \strlen($line));
			continue;
		}
		if ($fence !== null) {
			if (\preg_match('/^ *' . \preg_quote($fence[0], '/') . '{' . \strlen($fence) . ',}\s*$/', $line) === 1) {
				$fence = null;
			}
			$out[] = \str_repeat(' ', \strlen($line));
			continue;
		}
		$out[] = \preg_replace_callback('/(`+)(?:(?!\1).)+?\1/', static fn(array $m): string => \str_repeat(' ', \strlen($m[0])), $line) ?? $line;
	}
	return \implode("\n", $out);
}

/**
 * Collect the anchors that GitHub gives the headings of a Markdown file, and its explicit anchors.
 *
 * @param  string  $markdown  Content with LF line endings.
 * @return array<string,true>
 */
function headingAnchors(string $markdown): array {
	$anchors = [];
	$seen = [];
	foreach (\explode("\n", maskFences($markdown)) as $line) {
		if (\preg_match('/^ {0,3}#{1,6}\s+(.*?)\s*#*\s*$/', $line, $m) !== 1) {
			continue;
		}
		$text = \preg_replace('/\[([^\]]*)\]\([^)]*\)/', '$1', $m[1]) ?? $m[1];
		$lower = \function_exists('mb_strtolower') ? \mb_strtolower($text, 'UTF-8') : \strtolower($text);
		$slug = \str_replace(' ', '-', \preg_replace('/[^\p{L}\p{N}_\- ]/u', '', $lower) ?? '');
		$n = $seen[$slug] ?? 0;
		$seen[$slug] = $n + 1;
		$anchors[$n === 0 ? $slug : $slug . '-' . $n] = true;
	}
	if (\preg_match_all('/<a\s+(?:name|id)="([^"]+)"/', $markdown, $explicit) > 0) {
		foreach ($explicit[1] as $anchor) {
			$anchors[$anchor] = true;
		}
	}
	return $anchors;
}

/**
 * Blank out fenced code blocks, keeping code spans, so that a heading in a block is no heading.
 *
 * @param  string  $markdown  Content with LF line endings.
 * @return string
 */
function maskFences(string $markdown): string {
	$out = [];
	$fence = null;
	foreach (\explode("\n", $markdown) as $line) {
		if ($fence === null && \preg_match('/^ *(`{3,}|~{3,})/', $line, $m) === 1) {
			$fence = $m[1];
			$out[] = '';
			continue;
		}
		if ($fence !== null && \preg_match('/^ *' . \preg_quote($fence[0], '/') . '{' . \strlen($fence) . ',}\s*$/', $line) === 1) {
			$fence = null;
			$out[] = '';
			continue;
		}
		$out[] = $fence === null ? $line : '';
	}
	return \implode("\n", $out);
}

/**
 * Tell whether a Markdown file is a stub.
 *
 * @param  string  $content  Content with LF line endings.
 * @return bool  True when the first line is STUB_MARKER.
 */
function isStub(string $content): bool {
	return \trim(\explode("\n", $content, 2)[0]) === STUB_MARKER;
}

/**
 * Tell whether a document is dated, so that it changes only by dated corrections.
 *
 * @param  string  $path  Path relative to the docs root.
 * @return bool
 */
function isDated(string $path): bool {
	foreach (DATED_FOLDERS as $folder) {
		if (\str_starts_with($path, $folder)) {
			return true;
		}
	}
	return false;
}


// ----------------------------------------------------------------
// Checkouts
// ----------------------------------------------------------------

/**
 * Return the checkout of a repository, and record its HEAD commit for the report.
 *
 * @param  string  $repo  Repository as owner/repo.
 * @param  array<string,mixed>  $ctx  Run context; see main().
 * @return string|null  Absolute path of the checkout, or null when there is none.
 */
function checkoutDir(string $repo, array &$ctx): ?string {
	$dir = $repo === 'citomni/docs' ? $ctx['docs'] : $ctx['checkouts'] . '/' . $repo;
	if (!\array_key_exists($repo, $ctx['heads'])) {
		// .git is a file in a worktree or a submodule. Without it, git would answer for a parent
		// repository or not at all.
		$ctx['heads'][$repo] = \file_exists($dir . '/.git') ? resolveCommit($dir, 'HEAD') : null;
	}
	return $ctx['heads'][$repo] === null ? null : $dir;
}

/**
 * Find the PSR-4 root that maps a name, with the longest matching prefix.
 *
 * Behavior:
 * - Reads autoload and autoload-dev of composer.json at HEAD of every checkout of the citomni
 *   organization, once per run.
 *
 * @param  string  $name  Class or namespace name without a leading backslash.
 * @param  array<string,mixed>  $ctx  Run context; see main().
 * @return array{prefix:string,dir:string,repo:string,checkout:string}|null
 */
function psr4Root(string $name, array &$ctx): ?array {
	if ($ctx['psr4'] === null) {
		$ctx['psr4'] = [];
		$owner = $ctx['checkouts'] . '/citomni';
		$names = \is_dir($owner) ? (\scandir($owner) ?: []) : [];
		\sort($names);
		foreach ($names as $entry) {
			if ($entry === '.' || $entry === '..' || !\is_dir($owner . '/' . $entry)) {
				continue;
			}
			$repo = 'citomni/' . $entry;
			$dir = checkoutDir($repo, $ctx);
			$composer = $dir === null ? null : catFile($dir, $ctx['heads'][$repo] . ':composer.json');
			$data = $composer === null ? null : \json_decode($composer['content'], true);
			if (!\is_array($data)) {
				continue;
			}
			foreach (['autoload', 'autoload-dev'] as $section) {
				foreach ($data[$section]['psr-4'] ?? [] as $prefix => $paths) {
					foreach ((array)$paths as $path) {
						$ctx['psr4'][] = ['prefix' => (string)$prefix, 'dir' => $path === '' ? '' : \rtrim((string)$path, '/') . '/', 'repo' => $repo, 'checkout' => $dir];
					}
				}
			}
		}
		\usort($ctx['psr4'], static fn(array $a, array $b): int => \strlen($b['prefix']) <=> \strlen($a['prefix']) ?: \strcmp($a['repo'], $b['repo']));
	}
	foreach ($ctx['psr4'] as $root) {
		if ($root['prefix'] !== '' && \str_starts_with($name, $root['prefix'])) {
			return $root;
		}
	}
	return null;
}

/**
 * Map a class to the repository and path that PSR-4 gives it, whether or not the file exists.
 *
 * @param  string  $class  Fully qualified class name without a leading backslash.
 * @param  array<string,mixed>  $ctx  Run context; see main().
 * @return array{repo:string,path:string,checkout:string}|null  Null when no checkout maps the
 *         namespace of the class.
 */
function classPath(string $class, array &$ctx): ?array {
	$root = psr4Root($class, $ctx);
	if ($root === null) {
		return null;
	}
	return [
		'repo'     => $root['repo'],
		'path'     => $root['dir'] . \str_replace('\\', '/', \substr($class, \strlen($root['prefix']))) . '.php',
		'checkout' => $root['checkout'],
	];
}

/**
 * Find the file of a class at HEAD of its checkout.
 *
 * @param  string  $class  Fully qualified class name without a leading backslash.
 * @param  array<string,mixed>  $ctx  Run context; see main().
 * @return array{repo:string,path:string,head:string,content:string}|null  Null when no PSR-4 root
 *         maps the class to an existing file.
 */
function classFile(string $class, array &$ctx): ?array {
	$mapped = classPath($class, $ctx);
	if ($mapped === null) {
		return null;
	}
	$head = $ctx['heads'][$mapped['repo']];
	$object = catFile($mapped['checkout'], $head . ':' . $mapped['path']);
	if ($object === null || $object['type'] !== 'blob') {
		return null;
	}
	return ['repo' => $mapped['repo'], 'path' => $mapped['path'], 'head' => $head, 'content' => $object['content']];
}


// ----------------------------------------------------------------
// Git
// ----------------------------------------------------------------

/**
 * Resolve a commit, branch or tag name to the full commit id.
 *
 * @param  string  $dir  Checkout.
 * @param  string  $ref  Commit id, possibly abbreviated, or a branch or tag name.
 * @return string|null  Full commit id, or null when the checkout does not have it.
 */
function resolveCommit(string $dir, string $ref): ?string {
	$object = catFile($dir, $ref . '^{commit}');
	if ($object === null && \preg_match('/^[\w.\/-]+$/', $ref) === 1 && $ref !== 'HEAD') {
		// A branch that was never checked out locally exists only as a remote-tracking branch.
		$object = catFile($dir, 'origin/' . $ref . '^{commit}');
	}
	return $object === null ? null : $object['sha'];
}

/**
 * List the commits after one commit up to another, with the files each changed.
 *
 * @param  string  $dir  Checkout.
 * @param  string  $from  Commit that is excluded.
 * @param  string  $to  Commit that is included.
 * @return list<array{0:string,1:list<string>}>  Newest first: commit id and changed paths.
 * @throws \RuntimeException  When git cannot be started or exits with an error.
 */
function changesBetween(string $dir, string $from, string $to): array {
	static $cache = [];
	$key = $dir . "\0" . $from . "\0" . $to;
	if (isset($cache[$key])) {
		return $cache[$key];
	}
	$out = runGit($dir, ['log', '--no-renames', '--name-only', '--format=@%H', $from . '..' . $to]);
	if ($out === null) {
		throw new \RuntimeException('git log failed in ' . $dir);
	}
	$commits = [];
	foreach (\explode("\n", $out) as $line) {
		if (\str_starts_with($line, '@')) {
			$commits[] = [\substr($line, 1), []];
		} elseif ($line !== '' && $commits !== []) {
			$commits[\count($commits) - 1][1][] = $line;
		}
	}
	return $cache[$key] = $commits;
}

/**
 * Read an object of a checkout through one git cat-file process per checkout.
 *
 * @param  string  $dir  Checkout.
 * @param  string  $spec  Object name, such as HEAD^{commit} or a commit id, a colon and a path.
 * @return array{sha:string,type:string,content:string}|null  Null when the checkout has no such
 *         object.
 * @throws \RuntimeException  When git cannot be started or stops answering.
 */
function catFile(string $dir, string $spec): ?array {
	static $cache = [];
	$key = $dir . "\0" . $spec;
	if (\array_key_exists($key, $cache)) {
		return $cache[$key];
	}
	$processes = &catFileProcesses();
	if (!isset($processes[$dir])) {
		$process = \proc_open(['git', '-C', $dir, 'cat-file', '--batch'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', NULL_DEVICE, 'w']], $pipes, null, null, ['binary_pipes' => true]);
		if (!\is_resource($process)) {
			throw new \RuntimeException('Cannot start git.');
		}
		$processes[$dir] = [$process, $pipes[0], $pipes[1]];
	}
	[, $in, $out] = $processes[$dir];
	\fwrite($in, $spec . "\n");
	\fflush($in);
	$header = \fgets($out);
	if ($header === false) {
		throw new \RuntimeException('git cat-file stopped answering in ' . $dir);
	}
	$header = \rtrim($header, "\n");
	$parts = \explode(' ', $header);
	if (\count($parts) !== 3 || \preg_match('/^[0-9a-f]{40,64}$/', $parts[0]) !== 1) {
		return $cache[$key] = null;
	}
	$size = (int)$parts[2];
	$content = '';
	while (\strlen($content) < $size) {
		$chunk = \fread($out, $size - \strlen($content));
		if ($chunk === false || $chunk === '') {
			throw new \RuntimeException('git cat-file stopped answering in ' . $dir);
		}
		$content .= $chunk;
	}
	\fread($out, 1);
	return $cache[$key] = ['sha' => $parts[0], 'type' => $parts[1], 'content' => $content];
}

/**
 * Hold the git cat-file processes, one per checkout.
 *
 * @return array<string,array{0:resource,1:resource,2:resource}>  Checkout => process, its input and
 *         its output.
 */
function &catFileProcesses(): array {
	static $processes = [];
	return $processes;
}

/**
 * End every git cat-file process.
 *
 * @return void
 */
function closeCatFiles(): void {
	$processes = &catFileProcesses();
	foreach ($processes as [$process, $in, $out]) {
		\fclose($in);
		\fclose($out);
		\proc_close($process);
	}
	$processes = [];
}

/**
 * Run one git command in a checkout and return its output.
 *
 * @param  string  $dir  Checkout.
 * @param  list<string>  $args  Arguments after git -C dir.
 * @return string|null  Standard output, or null when git exits with an error.
 * @throws \RuntimeException  When git cannot be started.
 */
function runGit(string $dir, array $args): ?string {
	$process = \proc_open(\array_merge(['git', '-C', $dir], $args), [1 => ['pipe', 'w'], 2 => ['file', NULL_DEVICE, 'w']], $pipes, null, null, ['binary_pipes' => true]);
	if (!\is_resource($process)) {
		throw new \RuntimeException('Cannot start git.');
	}
	$out = (string)\stream_get_contents($pipes[1]);
	\fclose($pipes[1]);
	return \proc_close($process) === 0 ? $out : null;
}

/**
 * List the files that git tracks or would add, relative to $root.
 *
 * @param  string  $root  Absolute path of the repository root.
 * @return list<string>  Paths with forward slashes, in the order git lists them.
 * @throws \RuntimeException  When git cannot be started or exits with an error.
 */
function listFiles(string $root): array {
	// --others with --exclude-standard adds new files that are not ignored, so a new document is
	// checked before it is staged.
	$out = runGit($root, ['ls-files', '-z', '--cached', '--others', '--exclude-standard']);
	if ($out === null) {
		throw new \RuntimeException('git ls-files failed in ' . $root);
	}
	return \array_values(\array_filter(\explode("\0", $out), static fn(string $path): bool => $path !== ''));
}


// ----------------------------------------------------------------
// Text and paths
// ----------------------------------------------------------------

/**
 * Split file content into lines, without an empty line after a final newline.
 *
 * @param  string  $content  Content with LF line endings.
 * @return list<string>
 */
function fileLines(string $content): array {
	if ($content === '') {
		return [];
	}
	$lines = \explode("\n", $content);
	if (\end($lines) === '') {
		\array_pop($lines);
	}
	return $lines;
}

/**
 * Return the 1-based line of a byte offset.
 *
 * @param  string  $text  Text the offset points into.
 * @param  int  $offset  Byte offset.
 * @return int
 */
function lineOf(string $text, int $offset): int {
	return \substr_count($text, "\n", 0, $offset) + 1;
}

/**
 * Resolve . and .. in a relative path, without leaving its root.
 *
 * @param  string  $path  Relative path with forward slashes.
 * @return string|null  Normalized path, '' for the root itself, or null when the path leaves the
 *                      root.
 */
function normalizePath(string $path): ?string {
	$parts = [];
	foreach (\explode('/', $path) as $part) {
		if ($part === '' || $part === '.') {
			continue;
		}
		if ($part === '..') {
			if ($parts === []) {
				return null;
			}
			\array_pop($parts);
			continue;
		}
		$parts[] = $part;
	}
	return \implode('/', $parts);
}

/**
 * Turn a command line argument into the path of a Markdown file of the docs checkout.
 *
 * @param  string  $arg  Path as given, relative to the working directory or the docs root.
 * @param  string  $docs  Absolute path of the docs root.
 * @return string|null  Path relative to the docs root, or null when the argument names no Markdown
 *                      file of the checkout.
 */
function documentPath(string $arg, string $docs): ?string {
	foreach ([$arg, $docs . '/' . $arg] as $candidate) {
		$real = \realpath($candidate);
		if ($real === false || !\is_file($real) || \strcasecmp(\pathinfo($real, \PATHINFO_EXTENSION), 'md') !== 0) {
			continue;
		}
		$real = \str_replace('\\', '/', $real);
		$root = \str_replace('\\', '/', (string)\realpath($docs));
		if (\str_starts_with($real, $root . '/')) {
			return \substr($real, \strlen($root) + 1);
		}
	}
	return null;
}

/**
 * Order two paths naturally and case-insensitively.
 *
 * @param  string  $a  First path.
 * @param  string  $b  Second path.
 * @return int  Negative, zero or positive, as a comparison callback returns.
 */
function comparePaths(string $a, string $b): int {
	// strcmp() breaks ties, so the order never depends on the order of the input.
	return \strnatcasecmp($a, $b) ?: \strcmp($a, $b);
}

/**
 * Read a whole file.
 *
 * @param  string  $file  Absolute path of the file.
 * @return string
 * @throws \RuntimeException  When the file cannot be read.
 */
function readText(string $file): string {
	$content = \file_get_contents($file);
	if ($content === false) {
		throw new \RuntimeException('Cannot read ' . $file);
	}
	return $content;
}


exit(main(\array_slice($argv, 1)));
