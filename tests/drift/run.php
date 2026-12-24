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

namespace CitOmni\Docs\Tests\Drift;

/*
 * Isolated suite for report_docs_drift.php: every kind of drift signal in section 9 of the
 * documentation contract, the checks the script reports as not made, the documents it checks
 * only for links, and its exit codes.
 *
 * The suite builds two git checkouts in a run directory under the system temp directory: an
 * invented repository, citomni/alpha, and a docs checkout with a copy of the script and the
 * fixture documents. Each case runs the copy as its own process. The run directory is removed
 * at the end.
 *
 * Usage:
 *   php tests/drift/run.php
 *
 * Notes:
 * - Requires git on PATH. The fixture commits set their own author, and switch off signing,
 *   line ending conversion and hooks, so the git config of the machine does not change them.
 */

if (\PHP_SAPI !== 'cli') {
	throw new \RuntimeException('CLI only.');
}

\set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
	throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});

/** Prefix of every directory this suite creates; nothing else is ever removed. */
const RUN_DIR_PREFIX = 'citomni_docs_drift_';

/** A commit id that no fixture checkout has. */
const UNKNOWN_COMMIT = '1111111111111111111111111111111111111111';

/** Lines of src/Thing.php in the second commit of citomni/alpha. */
const THING_LINES = 19;


/**
 * CheckFailed: A failed expectation, reported as FAIL with its message.
 */
class CheckFailed extends \RuntimeException {
}

$passed = 0;
$failed = 0;


// ----------------------------------------------------------------
// Case runner
// ----------------------------------------------------------------

/**
 * Run one case and report it.
 *
 * Behavior:
 * - A PASS line with the case name on stdout when the case returns.
 * - A FAIL line with the case name and the reason on stderr when a check fails or anything
 *   else is thrown. The suite goes on with the next case either way.
 *
 * @param  string  $name  Case name, shown in the report.
 * @param  \Closure  $case  The case.
 * @return void
 */
function test(string $name, \Closure $case): void {
	global $passed, $failed;
	try {
		$case();
		++$passed;
		\fwrite(\STDOUT, "PASS {$name}\n");
	} catch (\Throwable $e) {
		++$failed;
		$reason = $e instanceof CheckFailed ? $e->getMessage() : $e::class . ': ' . $e->getMessage() . ' at ' . \basename($e->getFile()) . ':' . $e->getLine();
		\fwrite(\STDERR, "FAIL {$name} - " . \trim((string)\preg_replace('/\s*\R\s*/', ' | ', $reason)) . "\n");
	}
}

/**
 * Print the totals and end the suite.
 *
 * Behavior:
 * - Exit code 0 when no case failed, 1 otherwise.
 *
 * @return never
 */
function done(): never {
	global $passed, $failed;
	\fwrite(\STDOUT, "{$passed} passed, {$failed} failed\n");
	exit($failed === 0 ? 0 : 1);
}

/**
 * Fail the current case unless the condition holds.
 *
 * @param  bool  $condition  Condition that must hold.
 * @param  string  $message  Reason reported when it does not.
 * @return void
 * @throws \CitOmni\Docs\Tests\Drift\CheckFailed  When the condition is false.
 */
function check(bool $condition, string $message): void {
	if (!$condition) {
		throw new CheckFailed($message);
	}
}

/**
 * Fail the current case unless two lists hold the same lines, in any order.
 *
 * @param  list<string>  $expected  Lines that must be there.
 * @param  list<string>  $actual  Lines that are there.
 * @return void
 * @throws \CitOmni\Docs\Tests\Drift\CheckFailed  When a line is missing, unexpected or repeated.
 */
function checkLines(array $expected, array $actual): void {
	$wanted = \array_count_values($expected);
	$found = \array_count_values($actual);
	$missing = [];
	$unexpected = [];
	foreach ($wanted as $line => $count) {
		\array_push($missing, ...\array_fill(0, \max(0, $count - ($found[$line] ?? 0)), (string)$line));
	}
	foreach ($found as $line => $count) {
		\array_push($unexpected, ...\array_fill(0, \max(0, $count - ($wanted[$line] ?? 0)), (string)$line));
	}
	check($missing === [] && $unexpected === [], \count($actual) . ' of ' . \count($expected) . ' lines. Missing: '
		. ($missing === [] ? 'none' : \implode(' | ', $missing)) . '. Unexpected: ' . ($unexpected === [] ? 'none' : \implode(' | ', $unexpected)) . '.');
}


// ----------------------------------------------------------------
// Processes and files
// ----------------------------------------------------------------

/**
 * Create a fresh, uniquely named directory under the system temp dir.
 *
 * @return string  Its path, with a basename that starts with RUN_DIR_PREFIX.
 */
function makeRunDir(): string {
	$dir = \sys_get_temp_dir() . \DIRECTORY_SEPARATOR . RUN_DIR_PREFIX . \bin2hex(\random_bytes(6));
	\mkdir($dir, 0700);
	return $dir;
}

/**
 * Remove a directory created by makeRunDir(), with everything in it.
 *
 * Behavior:
 * - Leaves alone a path whose basename does not start with RUN_DIR_PREFIX, and a path that is
 *   not a directory.
 *
 * @param  string  $dir  Path returned by makeRunDir().
 * @return void
 */
function removeRunDir(string $dir): void {
	if (!\str_starts_with(\basename($dir), RUN_DIR_PREFIX) || !\is_dir($dir)) {
		return;
	}

	$items = new \RecursiveIteratorIterator(
		new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
		\RecursiveIteratorIterator::CHILD_FIRST,
	);
	foreach ($items as $item) {
		if ($item->isDir() && !$item->isLink()) {
			\rmdir($item->getPathname());
			continue;
		}
		if (!$item->isLink()) {
			// git writes its objects read-only, and Windows does not delete a read-only file.
			\chmod($item->getPathname(), 0666);
		}
		\unlink($item->getPathname());
	}
	\rmdir($dir);
}

/**
 * Run a program without a shell and collect what it printed.
 *
 * @param  list<string>  $command  Program and arguments.
 * @param  string  $cwd  Working directory.
 * @param  string  $errFile  File that takes standard error, so that a full pipe cannot block the
 *                           program while its standard output is read.
 * @return array{code:int,out:string,err:string}  Exit code, standard output with LF line endings,
 *         and standard error.
 * @throws \RuntimeException  When the program cannot be started.
 */
function runCommand(array $command, string $cwd, string $errFile): array {
	$process = \proc_open($command, [1 => ['pipe', 'w'], 2 => ['file', $errFile, 'w']], $pipes, $cwd);
	if (!\is_resource($process)) {
		throw new \RuntimeException('Cannot start ' . $command[0]);
	}
	$out = (string)\stream_get_contents($pipes[1]);
	\fclose($pipes[1]);
	$code = \proc_close($process);
	return ['code' => $code, 'out' => \str_replace("\r\n", "\n", $out), 'err' => (string)\file_get_contents($errFile)];
}

/**
 * Run git in a checkout with the settings of the fixture.
 *
 * @param  array{run:string}  $fx  Fixture, of which only the run directory is used.
 * @param  string  $dir  Checkout.
 * @param  string  ...$args  Arguments after the git options.
 * @return string  Standard output.
 * @throws \RuntimeException  When git cannot be started or exits with an error.
 */
function git(array $fx, string $dir, string ...$args): string {
	$result = runCommand(\array_merge([
		'git',
		'-c', 'user.name=CitOmni Tests',
		'-c', 'user.email=tests@citomni.invalid',
		'-c', 'commit.gpgsign=false',
		'-c', 'core.autocrlf=false',
		'-c', 'core.safecrlf=false',
		'-c', 'core.hooksPath=' . $fx['run'] . '/no-hooks',
		'-c', 'gc.auto=0',
		'-c', 'init.defaultBranch=main',
		'-C', $dir,
	], $args), $fx['run'], $fx['run'] . '/git-stderr.txt');
	if ($result['code'] !== 0) {
		throw new \RuntimeException('git ' . \implode(' ', $args) . ' failed in ' . $dir . ': ' . \trim($result['err']));
	}
	return $result['out'];
}

/**
 * Write files below a directory, creating the folders they need.
 *
 * @param  string  $root  Directory the paths are relative to.
 * @param  array<string,string>  $files  Path => content.
 * @return void
 */
function writeFiles(string $root, array $files): void {
	foreach ($files as $path => $content) {
		$file = $root . '/' . $path;
		if (!\is_dir(\dirname($file))) {
			\mkdir(\dirname($file), 0777, true);
		}
		\file_put_contents($file, $content);
	}
}

/**
 * Commit every change of a checkout.
 *
 * @param  array{run:string}  $fx  Fixture, of which only the run directory is used.
 * @param  string  $dir  Checkout.
 * @param  string  $message  Commit message.
 * @return string  Full id of the new commit.
 */
function commitAll(array $fx, string $dir, string $message): string {
	git($fx, $dir, 'add', '-A');
	git($fx, $dir, 'commit', '-q', '--no-verify', '-m', $message);
	return \trim(git($fx, $dir, 'rev-parse', 'HEAD'));
}

/**
 * Run the copy of the script in the fixture docs checkout.
 *
 * @param  array{run:string,docs:string}  $fx  Fixture.
 * @param  list<string>  $args  Command line arguments after the script name.
 * @return array{code:int,out:string,err:string}
 */
function runScript(array $fx, array $args): array {
	return runCommand(\array_merge([\PHP_BINARY, $fx['docs'] . '/report_docs_drift.php'], $args), $fx['docs'], $fx['run'] . '/stderr.txt');
}

/**
 * Report on documents of the fixture, with the fixture checkouts; the same files run only once.
 *
 * @param  array{run:string,docs:string,checkouts:string}  $fx  Fixture.
 * @param  string  ...$files  Document paths relative to the docs checkout; none for all.
 * @return array{code:int,out:string,err:string}
 */
function report(array $fx, string ...$files): array {
	static $reports = [];
	return $reports[\implode("\n", $files)] ??= runScript($fx, \array_merge([$fx['checkouts']], $files));
}

/**
 * Return what the report says about one document, without the document and the line.
 *
 * @param  array{code:int,out:string,err:string}  $report  Result of report().
 * @param  string  $path  Document path as the report prints it.
 * @param  string  $kind  Only lines of this kind, or '' for every kind.
 * @return list<string>  Lines as kind: message.
 */
function messages(array $report, string $path, string $kind = ''): array {
	$found = [];
	foreach (\explode("\n", $report['out']) as $line) {
		if (\preg_match('/^' . \preg_quote($path, '/') . ':\d+: (.+)$/', $line, $m) === 1 && ($kind === '' || \str_starts_with($m[1], $kind . ': '))) {
			$found[] = $m[1];
		}
	}
	return $found;
}

/**
 * Return the last line of a report: its totals.
 *
 * @param  array{code:int,out:string,err:string}  $report  Result of report().
 * @return string
 */
function totals(array $report): string {
	$lines = \explode("\n", \rtrim($report['out']));
	return $lines[\count($lines) - 1];
}

/**
 * Return the first seven characters of a commit id, as the report prints it.
 *
 * @param  string  $sha  Full commit id.
 * @return string
 */
function short(string $sha): string {
	return \substr($sha, 0, 7);
}


// ----------------------------------------------------------------
// Fixture
// ----------------------------------------------------------------

/**
 * Build the fixture: citomni/alpha with two commits, and a docs checkout with a copy of the
 * script and the documents, with two commits.
 *
 * Behavior:
 * - The second commit of citomni/alpha changes src/Thing.php, which moves run() and changes
 *   stop(), and deletes src/Gone.php.
 * - The second commit of the docs checkout writes clean.md and drift.md, which cite the first
 *   commit of the docs checkout, and so changes clean.md after it.
 *
 * @param  string  $run  Run directory from makeRunDir().
 * @return array{run:string,checkouts:string,docs:string,a1:string,a2:string,d1:string,d2:string}
 *         Directories, and the commits of citomni/alpha (a1, a2) and of the docs checkout (d1, d2).
 */
function buildFixture(string $run): array {
	$fx = ['run' => $run, 'checkouts' => $run . '/checkouts', 'docs' => $run . '/docs'];
	$alpha = $fx['checkouts'] . '/citomni/alpha';
	\mkdir($run . '/no-hooks');
	\mkdir($alpha, 0777, true);
	\mkdir($fx['docs']);

	git($fx, $alpha, 'init', '-q');
	writeFiles($alpha, alphaFiles());
	writeFiles($alpha, ['src/Thing.php' => thingFirst()]);
	$fx['a1'] = commitAll($fx, $alpha, 'First');
	writeFiles($alpha, ['src/Thing.php' => thingSecond()]);
	\unlink($alpha . '/src/Gone.php');
	$fx['a2'] = commitAll($fx, $alpha, 'Second');

	git($fx, $fx['docs'], 'init', '-q');
	\copy(\dirname(__DIR__, 2) . '/report_docs_drift.php', $fx['docs'] . '/report_docs_drift.php');
	$vars = ['@A1@' => $fx['a1'], '@A1S@' => short($fx['a1']), '@A2S@' => short($fx['a2']), '@UNKNOWN@' => UNKNOWN_COMMIT];
	writeFiles($fx['docs'], \array_map(static fn(string $content): string => \strtr($content, $vars), docsFirst()));
	$fx['d1'] = commitAll($fx, $fx['docs'], 'First');
	$vars['@D1S@'] = short($fx['d1']);
	writeFiles($fx['docs'], \array_map(static fn(string $content): string => \strtr($content, $vars), docsSecond()));
	$fx['d2'] = commitAll($fx, $fx['docs'], 'Second');
	return $fx;
}

/**
 * Return the files of citomni/alpha that both of its commits share, src/Gone.php included.
 *
 * @return array<string,string>  Path => content.
 */
function alphaFiles(): array {
	return [
		'composer.json' => <<<'JSON'
			{
				"name": "citomni/alpha",
				"autoload": {
					"psr-4": {
						"CitOmni\\Alpha\\": "src/"
					}
				}
			}

			JSON,
		'README.md' => <<<'MD'
			# Alpha

			## Install

			Install it.

			## Usage

			Use it.

			MD,
		'src/Child.php' => <<<'PHP'
			<?php
			namespace CitOmni\Alpha;

			class Child extends Thing {
			}

			PHP,
		'src/Gone.php' => <<<'PHP'
			<?php
			namespace CitOmni\Alpha;

			class Gone {
			}

			PHP,
		'src/Kind.php' => <<<'PHP'
			<?php
			namespace CitOmni\Alpha;

			enum Kind {
				case On;
			}

			PHP,
		'src/Stable.php' => <<<'PHP'
			<?php
			namespace CitOmni\Alpha;

			// The same in both commits.
			class Stable {
			}

			PHP,
		'tests/clean/run.php' => <<<'PHP'
			<?php
			check('B1: the first rule holds');

			PHP,
		'tests/ids/run.php' => <<<'PHP'
			<?php
			check('B1: the first rule holds');
			check('B3: a rule that no document defines');

			PHP,
	];
}

/**
 * Return src/Thing.php of the first commit of citomni/alpha: run() at lines 10-12, stop() at 14-16.
 *
 * @return string
 */
function thingFirst(): string {
	return <<<'PHP'
		<?php
		namespace CitOmni\Alpha;

		/** A thing. */
		class Thing {
			public const LIMIT = 3;

			public string $name = '';

			public function run(): int {
				return self::LIMIT;
			}

			public function stop(): void {
				$this->name = '';
			}
		}

		PHP;
}

/**
 * Return src/Thing.php of the second commit: run() moved to lines 12-14, and stop() changed.
 *
 * @return string
 */
function thingSecond(): string {
	return <<<'PHP'
		<?php
		namespace CitOmni\Alpha;

		/** A thing. */
		class Thing {
			public const LIMIT = 3;

			public string $name = '';

			public bool $stopped = false;

			public function run(): int {
				return self::LIMIT;
			}

			public function stop(): void {
				$this->stopped = true;
			}
		}

		PHP;
}

/**
 * Return the documents of the first docs commit.
 *
 * The placeholders @A1@, @A1S@ and @A2S@ stand for the commits of citomni/alpha in full and
 * short form, and @UNKNOWN@ for UNKNOWN_COMMIT.
 *
 * @return array<string,string>  Path => content.
 */
function docsFirst(): array {
	return [
		'clean.md' => "# Clean\n\nA draft.\n",
		'ids.md' => <<<'MD'
			# Ids

			## Document metadata

			* **Authority:** Binding
			* **Sources:** `citomni/alpha`: `tests/ids/run.php`
			* **Verified:** `citomni/alpha@@A2S@` (2026-12-01)
			* **Verified by:** `tests/ids/run.php` in `citomni/alpha`; `tests/none/run.php` in `citomni/alpha`

			---

			**B1.** A rule with a case.

			**B2.** A rule without a case.

			**R1.** A rule for the reviewer.

			**R2.** Another rule for the reviewer.

			**R3.** A third rule for the reviewer.

			`R1`-`R3` are verified by review.

			A code block defines no rule:

			```text
			**B9.** Not a rule.
			```

			MD,
		'incomplete.md' => <<<'MD'
			# Incomplete

			## Document metadata

			* **Authority:** Binding
			* **Sources:** `citomni/alpha`: `src/Thing.php`

			---

			**C1.** A rule without Verified by.

			MD,
		'missing.md' => <<<'MD'
			# Missing

			## Document metadata

			* **Authority:** Binding
			* **Sources:** `citomni/beta`: `README.md`
			* **Verified:** `citomni/beta@abcdef0` (2026-11-30)
			* **Verified by:** `tests/run.php` in `citomni/beta`

			---

			See [Beta](https://github.com/citomni/beta#usage).

			**B1.** A rule.

			From [`src/Beta.php`](https://github.com/citomni/beta/blob/0123456789abcdef0123456789abcdef01234567/src/Beta.php#L1) in `citomni/beta@0123456`:

			```php
			<?php
			```

			MD,
		'reports/old.md' => <<<'MD'
			# Old report

			## Document metadata

			* **Authority:** Snapshot
			* **Sources:** `citomni/alpha`: `src/Thing.php`
			* **Verified:** `citomni/alpha@@A1S@` (2026-11-01)

			---

			`\CitOmni\Alpha\Gone` is gone; see [the list](./nope.md).

			**B1.** A rule.

			MD,
		'snapshot.md' => <<<'MD'
			# Snapshot

			## Document metadata

			* **Authority:** Snapshot
			* **Sources:** `citomni/alpha`: `src/Thing.php`
			* **Verified:** `citomni/alpha@@A1S@` (2026-11-01)

			---

			`\CitOmni\Alpha\Gone` is gone; see [the list](./nope.md).

			MD,
		'decisions/0001-things.md' => <<<'MD'
			# ADR 0001: Things

			`\CitOmni\Alpha\Gone` is gone.

			MD,
		'stub.md' => <<<'MD'
			<!-- stub -->
			# Moved

			This document moved to [Clean](./clean.md#nope); `\CitOmni\Alpha\Gone`.

			MD,
		'unverified.md' => <<<'MD'
			# Unverified

			## Document metadata

			* **Authority:** Guidance
			* **Sources:** `citomni/alpha`: `src/Thing.php`; `citomni/gamma`: `README.md`
			* **Verified:** `citomni/alpha`: Not verified since 2026-11-30; `citomni/delta@abcdef0` (2026-11-30)

			---

			Text.

			MD,
	];
}

/**
 * Return the documents of the second docs commit, which cite the first one as @D1S@.
 *
 * @return array<string,string>  Path => content.
 */
function docsSecond(): array {
	return [
		'clean.md' => <<<'MD'
			# Clean

			A document whose every check holds: [Drift](./drift.md), [its links](./drift.md#links), [Names](#names), [Install](https://github.com/citomni/alpha#install), [the README](https://github.com/citomni/alpha#readme), [the first lines](https://github.com/citomni/alpha/blob/main/src/Thing.php?plain=1#L1-L5), [src](https://github.com/citomni/alpha/tree/main/src), [the first commit](https://github.com/citomni/alpha/commit/@A1S@), [the issues](https://github.com/citomni/alpha/issues) and [elsewhere](https://example.com/).

			## Document metadata

			* **Authority:** Binding
			* **Sources:** `citomni/alpha`: `src/Thing.php`, `src/`, `\CitOmni\Alpha\Stable`, `tests/clean/run.php`; `citomni/docs`: `ids.md`
			* **Verified:** `citomni/alpha@@A2S@` (2026-12-01); `citomni/docs@@D1S@` (2026-12-01)
			* **Verified by:** `tests/clean/run.php` in `citomni/alpha`

			---

			## Names

			`\CitOmni\Alpha\Thing`, `\CitOmni\Alpha\Thing::run()`, `\CitOmni\Alpha\Thing::LIMIT`, `\CitOmni\Alpha\Thing::$name`, `\CitOmni\Alpha\Thing::class`, `\CitOmni\Alpha\Kind::On`, the namespace `CitOmni\Alpha\` and the sketch `\CitOmni\Alpha\Sketch\Widget`:

			```php
			namespace CitOmni\Alpha\Sketch;

			class Widget {
			}
			```

			## Rules

			**B1.** The first rule.

			**R1.** A rule for the reviewer. R1 is verified by review.

			## Excerpts

			From [`Thing::run()`](https://github.com/citomni/alpha/blob/@A1@/src/Thing.php#L10-L12) in `citomni/alpha@@A1S@`, which has moved since:

			```php
				public function run(): int {
					return self::LIMIT;
				}
			```

			From [`src/Stable.php`](https://github.com/citomni/alpha/blob/@A1@/src/Stable.php) in `citomni/alpha@@A1S@`, without its comments:

			```php
			<?php
			namespace CitOmni\Alpha;
			class Stable {
			}
			```

			MD,
		'drift.md' => <<<'MD'
			# Drift

			## Document metadata

			* **Authority:** Guidance
			* **Sources:** `citomni/alpha`: `src/Stable.php`, `src/Thing.php`, `src/`, `src/Gone.php`, `\CitOmni\Alpha\Thing`, `\CitOmni\Beta\Thing`; `citomni/docs`: `clean.md`, `ids.md`
			* **Verified:** `citomni/alpha@@A1S@` (2026-11-01); `citomni/docs@@D1S@` (2026-11-01)

			---

			## Links

			[a](./nope.md), [b](./clean.md#nope), [c](../outside.md), [d](https://github.com/citomni/alpha/blob/main/src/Nope.php), [e](https://github.com/citomni/alpha/blob/main/src/Thing.php#L1-L99), [f](https://github.com/citomni/alpha#nope), [g](https://github.com/citomni/alpha/blob/nobranch/README.md), [h](https://github.com/citomni/alpha/commit/0000000), [i](https://github.com/citomni/alpha/blob/main/src), [j](https://github.com/citomni/alpha/tree/main/README.md) and `[k](./nope.md)`, which is code.

			## Names

			`\CitOmni\Alpha\Gone`, `\CitOmni\Alpha\Thing::missing()`, `\CitOmni\Alpha\Thing::$missing`, `\CitOmni\Alpha\Child::run()`, `CitOmni\Alpha\Nope\` and `\CitOmni\Beta\Thing`.

			## Excerpts

			From [`Thing::stop()`](https://github.com/citomni/alpha/blob/@A1@/src/Thing.php#L14-L16) in `citomni/alpha@@A1S@`:

			```php
				public function stop(): void {
					$this->name = '';
				}
			```

			From [`Thing::run()`](https://github.com/citomni/alpha/blob/@A1@/src/Thing.php#L10-L12) in `citomni/alpha@@A1S@`:

			```php
				public function run(): string {
					return self::LIMIT;
				}
			```

			From [`src/Gone.php`](https://github.com/citomni/alpha/blob/@A1@/src/Gone.php) in `citomni/alpha@@A1S@`:

			```php
			<?php
			namespace CitOmni\Alpha;

			class Gone {
			}
			```

			From [`src/Thing.php`](https://github.com/citomni/alpha/blob/main/src/Thing.php#L1-L2) on the main branch:

			```php
			<?php
			namespace CitOmni\Alpha;
			```

			From [`src/Thing.php`](https://github.com/citomni/alpha/blob/@UNKNOWN@/src/Thing.php#L1-L2) at a commit that the checkout does not have:

			```php
			<?php
			namespace CitOmni\Alpha;
			```

			MD,
	];
}


// ----------------------------------------------------------------
// Cases
// ----------------------------------------------------------------

$runDir = makeRunDir();
$fx = [];

test('git builds the fixture checkouts', static function () use ($runDir, &$fx): void {
	$fx = buildFixture($runDir);
});

if ($fx === []) {
	removeRunDir($runDir);
	done();
}

try {
	test('A document whose links, Sources, excerpts, names and rule IDs hold gives no signal and exit code 0', static function () use ($fx): void {
		$report = report($fx, 'clean.md');
		check($report['code'] === 0, 'Exit code ' . $report['code'] . ': ' . $report['out'] . $report['err']);
		check(messages($report, 'clean.md') === [], 'Lines: ' . \implode(' | ', messages($report, 'clean.md')));
		check(totals($report) === '1 file: 0 signals, 0 unchecked, 2 external links not checked', 'Totals: ' . totals($report));
	});

	test('A dead relative or GitHub link is a link signal, and a link in a code span is no link', static function () use ($fx): void {
		$head = short($fx['a2']);
		checkLines([
			'link: ./nope.md names nope.md, which does not exist',
			'link: ./clean.md#nope names the anchor #nope, which clean.md does not have',
			'link: ../outside.md leaves the repository',
			'link: https://github.com/citomni/alpha/blob/main/src/Nope.php names src/Nope.php, which citomni/alpha does not have at ' . $head,
			'link: https://github.com/citomni/alpha/blob/main/src/Thing.php#L1-L99 names lines 1-99, but src/Thing.php has ' . THING_LINES . ' at ' . $head,
			'link: https://github.com/citomni/alpha#nope names the anchor #nope, which README.md does not have at ' . $head,
			'link: https://github.com/citomni/alpha/blob/nobranch/README.md names the ref nobranch, which citomni/alpha does not have',
			'link: https://github.com/citomni/alpha/commit/0000000 names a commit that citomni/alpha does not have',
			'link: https://github.com/citomni/alpha/blob/main/src links the folder src with blob/ instead of tree/',
			'link: https://github.com/citomni/alpha/tree/main/README.md links the file README.md with tree/ instead of blob/',
			'link: https://github.com/citomni/alpha/blob/' . UNKNOWN_COMMIT . '/src/Thing.php#L1-L2 names the ref ' . UNKNOWN_COMMIT . ', which citomni/alpha does not have',
		], messages(report($fx, 'drift.md'), 'drift.md', 'link'));
	});

	test('A Sources path that changed since its Verified commit or is gone is a source signal, and citomni/docs is read from the checkout of the script', static function () use ($fx): void {
		$since = ' changed since ' . short($fx['a1']) . ' (1 commit, newest ' . short($fx['a2']) . ')';
		checkLines([
			'source: citomni/alpha: src/Thing.php' . $since,
			'source: citomni/alpha: src/' . $since,
			'source: citomni/alpha: src/Gone.php does not exist at ' . short($fx['a2']),
			'source: citomni/alpha: \CitOmni\Alpha\Thing' . $since,
			'source: citomni/docs: clean.md changed since ' . short($fx['d1']) . ' (1 commit, newest ' . short($fx['d2']) . ')',
		], messages(report($fx, 'drift.md'), 'drift.md', 'source'));
		$unchecked = messages(report($fx, 'drift.md'), 'drift.md', 'unchecked');
		check(\in_array('unchecked: citomni/alpha: \CitOmni\Beta\Thing is in a namespace that no checkout maps', $unchecked, true), 'Unchecked: ' . \implode(' | ', $unchecked));
	});

	test('Metadata without a Verified entry, field or Sources repository is a source signal, and Not verified since is not checked', static function () use ($fx): void {
		checkLines([
			'source: Verified names citomni/delta, which Sources does not list',
			'unchecked: Sources of citomni/alpha are not verified since 2026-11-30',
			'source: citomni/gamma is in Sources but has no entry in Verified',
		], messages(report($fx, 'unverified.md'), 'unverified.md'));
		checkLines([
			'source: Sources has no Verified field',
			'rule-id: the document defines rule IDs but has no Verified by field',
		], messages(report($fx, 'incomplete.md'), 'incomplete.md'));
	});

	test('An excerpt that differs from its lines, no longer matches HEAD, lost its file or cites a branch is an excerpt signal, and a moved one is none', static function () use ($fx): void {
		$pinned = short($fx['a1']);
		$head = short($fx['a2']);
		checkLines([
			'excerpt: the excerpt of citomni/alpha:src/Thing.php#L14-L16 at ' . $pinned . ' no longer matches src/Thing.php at ' . $head,
			'excerpt: does not match citomni/alpha:src/Thing.php#L10-L12 at ' . $pinned,
			'excerpt: citomni/alpha:src/Gone.php no longer exists at ' . $head,
			'excerpt: cites citomni/alpha:src/Thing.php#L1-L2 on main, not on a commit',
		], messages(report($fx, 'drift.md'), 'drift.md', 'excerpt'));
		$unchecked = messages(report($fx, 'drift.md'), 'drift.md', 'unchecked');
		check(\in_array('unchecked: the checkout of citomni/alpha does not have src/Thing.php at 1111111; fetch it', $unchecked, true), 'Unchecked: ' . \implode(' | ', $unchecked));
	});

	test('A missing class, member or namespace folder is an identifier signal, and a member that may be inherited is not checked', static function () use ($fx): void {
		$head = short($fx['a2']);
		checkLines([
			'identifier: \CitOmni\Alpha\Gone does not exist in citomni/alpha at ' . $head,
			'identifier: \CitOmni\Alpha\Thing::missing is not declared in src/Thing.php of citomni/alpha at ' . $head,
			'identifier: \CitOmni\Alpha\Thing::$missing is not declared in src/Thing.php of citomni/alpha at ' . $head,
			'identifier: \CitOmni\Alpha\Nope\ is no folder of citomni/alpha at ' . $head,
		], messages(report($fx, 'drift.md'), 'drift.md', 'identifier'));
		checkLines([
			'unchecked: citomni/alpha: \CitOmni\Beta\Thing is in a namespace that no checkout maps',
			'unchecked: \CitOmni\Beta\Thing is in a namespace that no checkout maps',
			'unchecked: \CitOmni\Alpha\Child::run is not declared in src/Child.php of citomni/alpha and may be inherited',
			'unchecked: the checkout of citomni/alpha does not have src/Thing.php at 1111111; fetch it',
		], messages(report($fx, 'drift.md'), 'drift.md', 'unchecked'));
	});

	test('A rule ID without a case or review, a case without its ID and a missing Verified by file are rule-id signals', static function () use ($fx): void {
		checkLines([
			'rule-id: Verified by names citomni/alpha: tests/none/run.php, which does not exist at ' . short($fx['a2']),
			'rule-id: B2 has no case in citomni/alpha: tests/ids/run.php and is not verified by review',
			'rule-id: citomni/alpha: tests/ids/run.php names B3, which the document does not define',
		], messages(report($fx, 'ids.md'), 'ids.md'));
	});

	test('Checks that need a missing checkout are reported as not checked, with exit code 1', static function () use ($fx): void {
		$report = report($fx, 'missing.md');
		checkLines([
			'unchecked: https://github.com/citomni/beta#usage needs a checkout of citomni/beta',
			'unchecked: https://github.com/citomni/beta/blob/0123456789abcdef0123456789abcdef01234567/src/Beta.php#L1 needs a checkout of citomni/beta',
			'unchecked: Sources of citomni/beta need a checkout of it',
			'unchecked: the excerpt of citomni/beta:src/Beta.php#L1 needs a checkout of citomni/beta',
			'unchecked: Verified by names citomni/beta: tests/run.php, which needs a checkout of citomni/beta',
		], messages($report, 'missing.md'));
		check($report['code'] === 1, 'Exit code ' . $report['code']);
		check(\str_contains($report['out'], "citomni/beta has no checkout\n"), 'Checkouts: ' . $report['out']);
		check(totals($report) === '1 file: 0 signals, 5 unchecked, 0 external links not checked', 'Totals: ' . totals($report));
	});

	test('Dated documents, snapshots and stubs get only their links checked', static function () use ($fx): void {
		$report = report($fx, 'reports/old.md', 'snapshot.md', 'stub.md');
		checkLines(['link: ./nope.md names reports/nope.md, which does not exist'], messages($report, 'reports/old.md'));
		checkLines(['link: ./nope.md names nope.md, which does not exist'], messages($report, 'snapshot.md'));
		checkLines(['link: ./clean.md#nope names the anchor #nope, which clean.md does not have'], messages($report, 'stub.md'));
	});

	test('A decision record gets every check, without a metadata block', static function () use ($fx): void {
		$report = report($fx, 'decisions/0001-things.md');
		checkLines(['identifier: \CitOmni\Alpha\Gone does not exist in citomni/alpha at ' . short($fx['a2'])], messages($report, 'decisions/0001-things.md'));
	});

	test('A signal line names the document, the line and the kind, and the report names the commit of each checkout it read', static function () use ($fx): void {
		$report = report($fx, 'stub.md', 'drift.md');
		$lines = \explode("\n", $report['out']);
		check(\in_array('stub.md:4: link: ./clean.md#nope names the anchor #nope, which clean.md does not have', $lines, true), 'Output: ' . $report['out']);
		check(\in_array('citomni/alpha at ' . short($fx['a2']), $lines, true) && \in_array('citomni/docs at ' . short($fx['d2']), $lines, true), 'Output: ' . $report['out']);
		check(\array_search('== checkouts', $lines, true) === 0 && \array_search('== signals', $lines, true) < \array_search('== total', $lines, true), 'Sections: ' . $report['out']);
		$drift = \array_search('drift.md:13: link: ./nope.md names nope.md, which does not exist', $lines, true);
		$stub = \array_search('stub.md:4: link: ./clean.md#nope names the anchor #nope, which clean.md does not have', $lines, true);
		check($drift !== false && $stub !== false && $drift < $stub, 'drift.md must come before stub.md: ' . $report['out']);
	});

	test('Without file arguments every Markdown file is reported, and the same checkouts give the same report', static function () use ($fx): void {
		$first = report($fx);
		$second = runScript($fx, [$fx['checkouts']]);
		check($first['code'] === 1, 'Exit code ' . $first['code']);
		check(totals($first) === '10 files: 35 signals, 10 unchecked, 2 external links not checked', 'Totals: ' . totals($first));
		check($first['out'] === $second['out'], "Reports differ:\n" . $first['out'] . "\n---\n" . $second['out']);
	});

	test('A missing or invalid argument prints the usage or the reason and exits with code 2', static function () use ($fx): void {
		foreach ([[], ['--help'], [$fx['run'] . '/nowhere'], [$fx['checkouts'], 'report_docs_drift.php'], [$fx['checkouts'], 'nope.md']] as $args) {
			$result = runScript($fx, $args);
			check($result['code'] === 2, 'Exit code ' . $result['code'] . ' for ' . \implode(' ', $args));
			check($result['out'] === '' && $result['err'] !== '', 'Output for ' . \implode(' ', $args) . ': ' . $result['out'] . $result['err']);
		}
		$absolute = runScript($fx, [$fx['checkouts'], $fx['docs'] . '/clean.md']);
		check($absolute['code'] === 0, 'Exit code ' . $absolute['code'] . ' for an absolute path: ' . $absolute['out'] . $absolute['err']);
	});
} finally {
	removeRunDir($runDir);
}

done();
