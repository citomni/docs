# Drift suite

Isolated checks for `report_docs_drift.php` in the root of citomni/docs: every kind of drift signal in [section 9](../../contribute/documentation-contract.md#9-drift-signals) of the documentation contract, the checks the script reports as not made, the documents it checks only for links, and its exit codes. Needs git on PATH; no database, no environment variables.

```
php tests/drift/run.php
```

Expected: `14 passed, 0 failed`

## How it works

The suite builds two git checkouts in a run directory under the system temp directory, `citomni_docs_drift_<random>`, and removes it at the end:

- `checkouts/citomni/alpha`, an invented repository with two commits. The second commit moves one method of `src/Thing.php`, changes another and deletes `src/Gone.php`.
- `docs`, with a copy of the script and the fixture documents, also with two commits. The second commit changes `clean.md` and writes `drift.md`, which cite the first.

Each case runs the copy as its own process, with `checkouts` as the checkouts directory, and checks what the report says about one or more documents. The copy reads citomni/docs from its own checkout, as the script does in the real repository. The fixture commits set their own author, and switch off signing, line ending conversion and hooks, so the git config of the machine does not change them.

## Cases

| Case | Covers |
|---|---|
| git builds the fixture checkouts | git on PATH |
| A document whose links, Sources, excerpts, names and rule IDs hold gives no signal and exit code 0 | Relative links and anchors; GitHub links to a repository, a heading, lines with a query string, a folder and a commit; a file, a folder and a class in Sources, unchanged since Verified; an excerpt that has moved; a whole file without its comments; a method, constant, property, enum case, `::class` and namespace; a sketch that declares its own names; a rule ID with a case and one verified by review; the count of external links |
| A dead relative or GitHub link is a link signal, and a link in a code span is no link | A missing file or anchor, a path out of the repository; on GitHub a missing path, ref, commit, line range or anchor, `blob/` for a folder and `tree/` for a file |
| A Sources path that changed since its Verified commit or is gone is a source signal, and citomni/docs is read from the checkout of the script | A changed file, folder and class, a deleted file, a citomni/docs path; a class in a namespace that no checkout maps |
| Metadata without a Verified entry, field or Sources repository is a source signal, and Not verified since is not checked | Each mismatch between Sources and Verified; Not verified since for one repository |
| An excerpt that differs from its lines, no longer matches HEAD, lost its file or cites a branch is an excerpt signal, and a moved one is none | The cited commit, HEAD, a deleted file, a branch; a commit the checkout does not have |
| A missing class, member or namespace folder is an identifier signal, and a member that may be inherited is not checked | A deleted class, a missing method and property, a missing namespace folder, a name in an excerpt; a member of a class that extends another; a namespace that no checkout maps |
| A rule ID without a case or review, a case without its ID and a missing Verified by file are rule-id signals | Cases named after IDs, a range of IDs verified by review written in code spans, an ID in a code block that defines nothing |
| Checks that need a missing checkout are reported as not checked, with exit code 1 | Links, Sources, an excerpt and Verified by of a repository without a checkout |
| Dated documents, snapshots and stubs get only their links checked | A document in `reports/`, Authority Snapshot, the stub marker |
| A decision record gets every check, without a metadata block | A deleted class named in a document in `decisions/` |
| A signal line names the document, the line and the kind, and the report names the commit of each checkout it read | The line format, the order of documents, the sections of the report |
| Without file arguments every Markdown file is reported, and the same checkouts give the same report | The files git lists, the totals, a second run |
| A missing or invalid argument prints the usage or the reason and exits with code 2 | No argument, an option, a missing directory, a file that is not Markdown or not there; an absolute path |

## Not covered

- GitHub itself: the suite never reaches the network. The script derives the anchor of a plain heading as GitHub does; a heading with HTML or emphasis can get another anchor on GitHub.
- The real documents: the fixture is invented. `php report_docs_drift.php <checkouts>` on the real checkouts shows whether the patterns still fit the documents.
- The null device on Windows, which takes the error output of git, runs only on Windows.

`php tests/run.php` runs every suite of the repository.
