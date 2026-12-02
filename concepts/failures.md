# Failures

[From Dispatch to Output](./dispatch-to-output.md) follows the outcomes that the code expects. This document covers what happens when an action cannot be completed as intended, from a refusal that belongs to the domain to a PHP process that stops, and which part of CitOmni handles each case. A failure can happen at any point, and what happened before it cannot always be undone. The rules for each kind of file are in the guides; this document explains how they fit together.

## Document metadata

* **Authority:** Guidance
* **Sources:** `citomni/demo-app`: `src/README.md`, `src/Exception/README.md`, `src/Operation/README.md`, `src/Operation/PublishArticle.php`, `src/Operation/SendContactMessage.php`, `src/Repository/README.md`, `src/Http/Controller/README.md`, `src/Http/Controller/ArticleController.php`, `src/Cli/Command/README.md`, `src/Cli/Command/PublishArticleCommand.php`, `src/JobRunner/README.md`; `citomni/http`: `src/Service/ErrorHandler.php`, `src/Service/Response.php`, `README.md`; `citomni/cli`: `src/Service/ErrorHandler.php`, `README.md`; `citomni/infrastructure`: `src/Service/Db.php`, `src/Exception/DbQueryException.php`; `citomni/jobrunner`: `src/Operation/ExecuteRunningJob.php`, `README.md`, `docs/execution-ownership.md`; `citomni/docs`: `concepts/dispatch-to-output.md`, `concepts/runtime-modes.md`
* **Verified:** `citomni/demo-app@6f4cefa` (2026-12-02); `citomni/http@ed9377c` (2026-12-02); `citomni/cli@704fde7` (2026-12-02); `citomni/infrastructure@07dbbc4` (2026-12-02); `citomni/jobrunner@e90cc50` (2026-12-02); `citomni/docs@e7f7be4` (2026-12-02)

---

## Outcomes, failures and fatal errors

CitOmni separates three things that all look like "it did not work" to the person who asked:

- **An expected outcome** is an answer that the contract of the called code foresees: A draft that is too short to publish, a sender who is rate limited, a form field that breaks a rule. The Operation returns it as a status or, where a public contract needs it, throws a documented domain exception, and the adapter turns it into a message, a status code or an exit code. The code has behaved as intended, even though the action was refused.
- **A failure** interrupts the intended execution: Invalid input from calling code, a configuration error, a database that cannot be reached. Unless code has a documented way to handle it, it propagates to the execution boundary, normally the error handler of the mode.
- **A fatal error** stops PHP itself, for example when memory runs out. No code can catch it; the error handler reports it from a shutdown function.

PHP's catchable errors, such as a `\TypeError`, take the same path as exceptions: Both are `\Throwable`, and both reach the error handler unless code catches them.

The line between an expected outcome and a failure follows the contract of the called code. Rejected untrusted input is normally an expected outcome, while input that breaks a method's contract is a bug in the caller, and the method throws `\InvalidArgumentException`. `PublishArticle` in `citomni/demo-app` shows both: Its adapters answer an article id below 1 from a user with a 404 page or a usage error, and the Operation throws when code passes it one.

## Fail fast

Code catches a failure only when it has something better to do: A documented fallback for a failure it can recover from, or a translation that its public contract defines. Everything else bubbles up unchanged. A failure that is caught and hidden leaves the caller with a result that is not true, and with work that may be half done. Bubbling unchanged also keeps what callers rely on: The exception's type, code, previous exception and classifiers such as `DbQueryException::isDuplicateEntry()`. Apart from the narrow best-effort cases that the layer guides name, a broad catch belongs at a deliberate execution boundary, such as a worker loop or JobRunner's, where a failure becomes the outcome of one item or one job.

The rules are under [Failures](https://github.com/citomni/demo-app/blob/main/src/README.md#failures) in the `citomni/demo-app` guide tree and in each layer guide, and the [Exception guide](https://github.com/citomni/demo-app/blob/main/src/Exception/README.md) says when a failure gets an exception class of its own.

## What the error handler does

Each mode installs its error handler during boot, as a service of the `App`. A failure before that, while the `App` is constructed, cannot rely on a CitOmni handler; see [Entry points and boot sequences](./runtime-modes.md#4-entry-points-and-boot-sequences) in Runtime Modes. The handler owns the report of a failure that reaches it: An error id, a log record and an answer to the client or the terminal. Code below it therefore need not log a failure before letting it bubble. Reporting is best effort; a full disk can still lose the record.

In HTTP mode, the handler replaces the buffered output with an error response that carries the error id: An error page, or JSON when the client asks for it. It can do so only while the headers are unsent. Once they are sent, for example because a download has started to stream, the status and headers stand, and the handler only appends the error id as an HTML comment when the response under way is HTML. For an uncaught exception, the status comes from cfg, not from the exception's code, and the exception's message and trace reach the client only when developer detail is on, which takes effect only in `dev`; `httpError()` supplies its own status and client text. Which non-fatal PHP errors, such as warnings, are logged or rendered is set in cfg. See [Error handling and diagnostics](https://github.com/citomni/http#error-handling-and-diagnostics) in the `citomni/http` README.

In CLI mode, the handler prints the failure to stderr with the error id and logs it. An uncaught exception ends the process with exit code 1. After a fatal error, the handler's shutdown function returns without calling `exit()`, so that shutdown functions registered after it still run, and PHP ends the process with status 255, unless one of them calls `exit()` with another status. See [Error handling](https://github.com/citomni/cli#error-handling) in the `citomni/cli` README.

Neither handler retries anything. Whether a failure can be recovered is decided by the code, before the failure reaches the handler.

## Work that is already done

A failure does not undo what happened before it. When several writes of a workflow must succeed or fail together, the Operation runs them in one `db->transaction()`. It commits when the callback returns and attempts a rollback when the callback or the commit throws. After a successful rollback, the original exception propagates unchanged; a failed rollback is reported as a `DbQueryException` that keeps the original as its previous exception. Db commits whatever the callback returns, so a refusal returned from the callback rolls nothing back; in the [transaction example](https://github.com/citomni/demo-app/blob/main/src/Operation/README.md#transaction-example) of the Operation guide, the callback refuses only when nothing has been written.

Mail, outbound HTTP and other side effects run outside the transaction, normally after the commit, and nothing rolls them back. The same holds for HTTP output that has been sent and for the finished steps of a job. An error response therefore does not mean that nothing changed, and repeating a whole action is not necessarily safe: It can do the saved part twice. The [Operation guide](https://github.com/citomni/demo-app/blob/main/src/Operation/README.md#persistence-and-transactions) allows a retry only when the task requires it and it is safe: The whole transaction, rerun after a deadlock.

## Long-running processes and jobs

A command that works through many items does so in one process, and an exception that reaches the CLI error handler ends that process; CitOmni does not restart it. A worker that must survive a failed item therefore catches the failures it can recover from inside its loop.

[citomni/jobrunner](https://github.com/citomni/jobrunner) draws that boundary for its jobs. It catches any `\Throwable` that a job handler throws and attempts to record the job as `failed`, with the error's class and message and, for its own exceptions, a reason code; an adapter reads them with `GetJobStatus`. The recording can fail too, for example while the database that broke the job is still unreachable, and a worker that dies from a fatal error or is killed records nothing, so a job can be left without a terminal status. Each job runs in a fresh PHP process, so a failed job does not affect the process that started it, and the `job:work` supervisor of trusted/pull mode continues with later jobs. JobRunner retries nothing; [Why automatic retry is absent](https://github.com/citomni/jobrunner/blob/main/docs/execution-ownership.md#67-why-automatic-retry-is-absent) explains why. A handler that sees a cancellation request stops by returning, because a throw marks the job failed even then. See [Shared execution lifecycle](https://github.com/citomni/jobrunner#shared-execution-lifecycle) in the `citomni/jobrunner` README and the [handler rules](https://github.com/citomni/demo-app/blob/main/src/JobRunner/README.md#rules) in the `citomni/demo-app` guide tree.

## Secrets in failure output

Failure output travels further than the code that produced it: Into log files, onto terminals and into a job's stored state. The HTTP handler scrubs the context that it logs, bounds traces and logs trace arguments only as types unless `log.trace_args` is on, but it logs an exception's message as it is. The CLI handler logs the command line unredacted, and its compact output still shows the exception message. JobRunner stores the message of a failed job and logs it. Scrubbing and the developer-detail setting are a defense in depth, not permission to hand secrets to the handler: Passwords and tokens belong in no exception message, no `httpError()` context and no job payload, and personal details stay out of exception messages and error context as well. A command prefers to read a secret interactively; the [Command guide](https://github.com/citomni/demo-app/blob/main/src/Cli/Command/README.md#failures) says what to do when one arrives as an option. See [Logging and render policy](https://github.com/citomni/http#logging-and-render-policy) in the `citomni/http` README and [Logs and sensitive values](https://github.com/citomni/cli#logs-and-sensitive-values) in the `citomni/cli` README.

---

## Related documents

- [From Dispatch to Output](./dispatch-to-output.md): The expected outcomes and how adapters present them.
- [Runtime Modes](./runtime-modes.md): Where each mode installs its error handler.
- [Failures](https://github.com/citomni/demo-app/blob/main/src/README.md#failures) in the `citomni/demo-app` guide tree: The rules that apply to every layer.
- [JobRunner execution ownership](https://github.com/citomni/jobrunner/blob/main/docs/execution-ownership.md): The crash windows of a job and why JobRunner does not retry.
