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
 * generate_docs_indices.php: Index generator for the README files of citomni/docs.
 *
 * Keeps every index in step with the documents, so that no document is missing from the index of
 * its folder or from the root README. An index lives between the AUTO-INDEX markers of a
 * README.md. The text around the markers is written by hand, and the generator never changes it.
 *
 * Behavior:
 * - Manages the root README.md, the README.md of every folder that holds documents, and every
 *   other README.md that already has the markers. A folder README that is missing is created.
 * - A document is a Markdown file that git tracks or would add, other than a README.md, the root
 *   files in ROOT_POINTERS, and stubs.
 * - A stub starts with the line in STUB_MARKER. It is left where a document was moved or removed,
 *   and it is not indexed.
 * - A link to a document shows its first level-1 heading, or its file name when it has none.
 * - The same tree gives the same bytes, so a second run changes nothing.
 *
 * Notes:
 * - Requires git on PATH. Files that git ignores never reach an index.
 *
 * Usage:
 *   php generate_docs_indices.php            Write every index that is out of date.
 *   php generate_docs_indices.php --check    Write nothing; exit 1 when an index is out of date.
 */

/** Line that opens a generated index. */
const INDEX_BEGIN = '<!-- AUTO-INDEX:BEGIN -->';

/** Line that closes a generated index. */
const INDEX_END = '<!-- AUTO-INDEX:END -->';

/** First line of a stub left where a document was moved or removed. */
const STUB_MARKER = '<!-- stub -->';

/** Root files that only point elsewhere and are not documents. */
const ROOT_POINTERS = ['CONVENTIONS.md', 'TRADEMARKS.md'];


// ----------------------------------------------------------------
// Entry point
// ----------------------------------------------------------------

/**
 * Bring every index up to date, or report the ones that are not.
 *
 * The check mode lets a commit or a CI job fail when someone added, moved or retitled a document
 * without running the generator.
 *
 * Behavior:
 * - Without arguments: Writes every index that is out of date and names each file it wrote.
 * - With --check: Writes nothing, names every index that is out of date and returns 1 when there
 *   is one.
 * - With any other argument: Writes nothing, prints the usage and returns 2.
 * - A README that differs from the generated content only in CRLF line endings counts as up to
 *   date.
 *
 * @param  list<string>  $args  Command line arguments after the script name.
 * @return int  Exit code: 0 when every index is, or now is, up to date; 1 when --check finds one out
 *              of date; 2 on a usage error.
 * @throws \RuntimeException  When git cannot list the files, a README has unbalanced markers, the
 *                            root README.md is missing, or a file cannot be read or written.
 */
function main(array $args): int {
	$check = false;
	foreach ($args as $arg) {
		if ($arg !== '--check') {
			\fwrite(\STDERR, 'Usage: php generate_docs_indices.php [--check]' . \PHP_EOL);
			return 2;
		}
		$check = true;
	}

	$root = __DIR__;
	$stale = [];
	foreach (buildIndexFiles($root) as $path => $content) {
		$file = $root . '/' . $path;
		$current = \is_file($file) ? \str_replace("\r\n", "\n", readText($file)) : null;
		if ($current === $content) {
			continue;
		}
		$stale[] = $path;
		if (!$check) {
			writeText($file, $content);
		}
	}

	if ($stale === []) {
		\fwrite(\STDOUT, 'Indices are up to date.' . \PHP_EOL);
		return 0;
	}

	foreach ($stale as $path) {
		\fwrite($check ? \STDERR : \STDOUT, ($check ? 'Out of date: ' : 'Updated: ') . $path . \PHP_EOL);
	}
	return $check ? 1 : 0;
}


// ----------------------------------------------------------------
// Indices
// ----------------------------------------------------------------

/**
 * Build the full content of every README.md whose index the generator manages.
 *
 * @param  string  $root  Absolute path of the repository root.
 * @return array<string,string>  README path relative to $root => content with LF line endings, in
 *                               path order.
 * @throws \RuntimeException  When git cannot list the files, a README has unbalanced markers, the
 *                            root README.md is missing, or a file cannot be read.
 */
function buildIndexFiles(string $root): array {

	// -- 1. Read the documents and find the READMEs -------------------
	$documents = [];
	$readmes = [];
	foreach (listFiles($root) as $path) {
		$file = $root . '/' . $path;
		if (\strcasecmp(\pathinfo($path, \PATHINFO_EXTENSION), 'md') !== 0 || !\is_file($file)) {
			continue;
		}
		if (\basename($path) === 'README.md') {
			$readmes[] = $path;
			continue;
		}
		if (\in_array($path, ROOT_POINTERS, true)) {
			continue;
		}
		$content = \str_replace("\r\n", "\n", readText($file));
		if (!isStub($content)) {
			$documents[$path] = documentTitle($content, $path);
		}
	}
	\uksort($documents, 'comparePaths');

	// -- 2. Find the folders that hold documents -----------------------
	$folders = [];
	foreach (\array_keys($documents) as $path) {
		for ($dir = \dirname($path); $dir !== '.'; $dir = \dirname($dir)) {
			$folders[$dir] = true;
		}
	}

	// -- 3. Choose the READMEs to manage --------------------------------
	$managed = ['README.md' => true];
	foreach (\array_keys($folders) as $folder) {
		$managed[$folder . '/README.md'] = true;
	}
	foreach ($readmes as $readme) {
		if (\str_contains(readText($root . '/' . $readme), INDEX_BEGIN)) {
			$managed[$readme] = true;
		}
	}

	// -- 4. Build their content ------------------------------------------
	$out = [];
	foreach (\array_keys($managed) as $readme) {
		$folder = \dirname($readme);
		$block = $folder === '.' ? rootIndex($documents) : folderIndex($folder, $documents, $folders);
		$file = $root . '/' . $readme;
		if (\is_file($file)) {
			$out[$readme] = withIndex(\str_replace("\r\n", "\n", readText($file)), $block, $readme);
		} elseif ($folder === '.') {
			throw new \RuntimeException('README.md is missing. The root README is written by hand.');
		} else {
			$out[$readme] = newFolderReadme($folder, $block);
		}
	}
	\uksort($out, 'comparePaths');
	return $out;
}

/**
 * Build the index of the root README: Documents in the root first, then one section per top-level folder.
 *
 * @param  array<string,string>  $documents  Document path => link text, in path order.
 * @return string  Block from INDEX_BEGIN to INDEX_END.
 */
function rootIndex(array $documents): string {
	$rootItems = [];
	$groups = [];
	foreach ($documents as $path => $title) {
		$slash = \strpos($path, '/');
		if ($slash === false) {
			$rootItems[] = '- [' . $title . '](./' . $path . ')';
		} else {
			$groups[\substr($path, 0, $slash)][] = '- [' . $title . '](./' . $path . ')';
		}
	}
	\uksort($groups, 'comparePaths');

	$lines = [];
	if ($rootItems !== []) {
		\array_push($lines, ...$rootItems);
		$lines[] = '';
	}
	foreach ($groups as $folder => $items) {
		$lines[] = '### [' . $folder . '](./' . $folder . '/README.md)';
		$lines[] = '';
		\array_push($lines, ...$items);
		$lines[] = '';
	}
	return indexBlock($lines);
}

/**
 * Build the index of a folder README: The folder's own documents, then its subfolders that hold documents.
 *
 * @param  string  $folder  Folder path relative to the repository root.
 * @param  array<string,string>  $documents  Document path => link text, in path order.
 * @param  array<string,true>  $folders  Every folder that holds documents, directly or below it.
 * @return string  Block from INDEX_BEGIN to INDEX_END.
 */
function folderIndex(string $folder, array $documents, array $folders): string {
	$lines = [];
	foreach ($documents as $path => $title) {
		if (\dirname($path) === $folder) {
			$lines[] = '- [' . $title . '](./' . \basename($path) . ')';
		}
	}

	$subfolders = [];
	foreach (\array_keys($folders) as $candidate) {
		if (\dirname($candidate) === $folder) {
			$subfolders[] = $candidate;
		}
	}
	\usort($subfolders, 'comparePaths');
	foreach ($subfolders as $subfolder) {
		$name = \basename($subfolder);
		$lines[] = '- [' . $name . '/](./' . $name . '/README.md)';
	}

	if ($lines !== []) {
		$lines[] = '';
	}
	return indexBlock($lines);
}

/**
 * Wrap index lines in the markers and the Index heading.
 *
 * @param  list<string>  $lines  Index lines, each section ending in an empty line; empty when there
 *                               is nothing to index.
 * @return string  Block from INDEX_BEGIN to INDEX_END, without a final line break.
 */
function indexBlock(array $lines): string {
	if ($lines === []) {
		$lines = ['No documents yet.', ''];
	}
	return \implode("\n", [INDEX_BEGIN, '', '## Index', '', ...$lines, INDEX_END]);
}

/**
 * Put an index into README content, in place of the existing one or after the text when there is none.
 *
 * @param  string  $content  README content with LF line endings.
 * @param  string  $block  Block from indexBlock().
 * @param  string  $path  README path relative to the repository root, for the error message.
 * @return string  Content ending in exactly one line break.
 * @throws \RuntimeException  When the README has only one of the markers, or INDEX_END before INDEX_BEGIN.
 */
function withIndex(string $content, string $block, string $path): string {
	$begin = \strpos($content, INDEX_BEGIN);
	$end = \strpos($content, INDEX_END);
	if ($begin === false && $end === false) {
		return \rtrim($content, "\n") . "\n\n" . $block . "\n";
	}
	if ($begin === false || $end === false || $end < $begin) {
		throw new \RuntimeException($path . ' has unbalanced AUTO-INDEX markers.');
	}
	$after = \substr($content, $end + \strlen(INDEX_END));
	return \rtrim(\substr($content, 0, $begin) . $block . $after, "\n") . "\n";
}

/**
 * Return the content of a folder README that does not exist yet: A heading, a link home and the index.
 *
 * @param  string  $folder  Folder path relative to the repository root.
 * @param  string  $block  Block from indexBlock().
 * @return string  Content ending in one line break.
 */
function newFolderReadme(string $folder, string $block): string {
	$home = \str_repeat('../', \substr_count($folder, '/') + 1) . 'README.md';
	return '# ' . \basename($folder) . "\n\n" . '- [Back to Docs Home](' . $home . ')' . "\n\n" . $block . "\n";
}


// ----------------------------------------------------------------
// Documents
// ----------------------------------------------------------------

/**
 * Tell whether a Markdown file is a stub.
 *
 * @param  string  $content  File content with LF line endings.
 * @return bool  True when the first line is STUB_MARKER.
 */
function isStub(string $content): bool {
	return \trim(\explode("\n", $content, 2)[0]) === STUB_MARKER;
}

/**
 * Return the link text for a document: Its first level-1 heading, or its file name when it has none.
 *
 * Behavior:
 * - Headings inside fenced code blocks do not count.
 * - Square brackets are escaped, so the text is safe inside a Markdown link.
 *
 * @param  string  $content  Document content with LF line endings.
 * @param  string  $path  Document path relative to the repository root.
 * @return string
 */
function documentTitle(string $content, string $path): string {
	$title = \basename($path, '.md');
	$inFence = false;
	foreach (\explode("\n", $content) as $line) {
		if (\preg_match('/^ {0,3}(```|~~~)/', $line) === 1) {
			$inFence = !$inFence;
			continue;
		}
		if (!$inFence && \preg_match('/^# +(.+?)(?: +#+)? *$/', $line, $match) === 1) {
			$title = $match[1];
			break;
		}
	}
	return \str_replace(['[', ']'], ['\\[', '\\]'], $title);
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


// ----------------------------------------------------------------
// Files
// ----------------------------------------------------------------

/**
 * List the files that git tracks or would add, relative to $root.
 *
 * Behavior:
 * - Files that git ignores are left out.
 * - A tracked file that was deleted from the working tree is still listed; callers check that it
 *   exists.
 *
 * @param  string  $root  Absolute path of the repository root.
 * @return list<string>  Paths with forward slashes, in the order git lists them.
 * @throws \RuntimeException  When git cannot be started or exits with an error.
 */
function listFiles(string $root): array {

	// --others with --exclude-standard adds new files that are not ignored, so a document is
	// indexed before it is staged.
	$process = \proc_open(
		['git', '-C', $root, 'ls-files', '-z', '--cached', '--others', '--exclude-standard'],
		[1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
		$pipes
	);
	if (!\is_resource($process)) {
		throw new \RuntimeException('Cannot start git.');
	}
	$out = (string)\stream_get_contents($pipes[1]);
	$err = (string)\stream_get_contents($pipes[2]);
	\fclose($pipes[1]);
	\fclose($pipes[2]);
	$code = \proc_close($process);
	if ($code !== 0) {
		throw new \RuntimeException('git ls-files exited with ' . $code . ': ' . \trim($err));
	}
	return \array_values(\array_filter(\explode("\0", $out), static fn(string $path): bool => $path !== ''));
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

/**
 * Write a whole file.
 *
 * @param  string  $file  Absolute path of the file.
 * @param  string  $content  Content to write.
 * @return void
 * @throws \RuntimeException  When the file cannot be written.
 */
function writeText(string $file, string $content): void {
	if (\file_put_contents($file, $content) === false) {
		throw new \RuntimeException('Cannot write ' . $file);
	}
}


exit(main(\array_slice($argv, 1)));
