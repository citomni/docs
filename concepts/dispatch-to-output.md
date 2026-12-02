# From Dispatch to Output

[Runtime Modes](./runtime-modes.md#4-entry-points-and-boot-sequences) ends where each kernel hands the request or the command to its dispatcher: The router in HTTP mode, the runner in CLI mode. This document follows what happens from there until the response is sent or the process exits. It explains the role of the adapter that receives the dispatch, the role of the domain code that the adapter calls, and how an outcome becomes output. Publishing an article in [citomni/demo-app](https://github.com/citomni/demo-app) runs through both modes as the example.

## Document metadata

* **Authority:** Guidance
* **Sources:** `citomni/demo-app`: `src/README.md`, `src/Http/Controller/ArticleController.php`, `src/Http/Controller/README.md`, `src/Cli/Command/PublishArticleCommand.php`, `src/Cli/Command/README.md`, `src/Operation/PublishArticle.php`, `src/Operation/README.md`, `src/Policy/PublishingPolicy.php`, `src/Policy/README.md`, `src/Repository/ArticleRepository.php`, `src/JobRunner/README.md`, `config/citomni_http_routes.dev.php`, `config/citomni_cli_commands.php`, `templates/public/drafts.html`, `tests/articles/database.php`; `citomni/http`: `src/Kernel.php`, `src/Service/Router.php`, `src/Service/Response.php`, `src/Service/TemplateEngine.php`, `src/Service/ErrorHandler.php`, `README.md`; `citomni/cli`: `src/Kernel.php`, `src/Service/Runner.php`, `src/Service/ErrorHandler.php`, `README.md`; `citomni/kernel`: `src/Controller/BaseController.php`, `src/Command/BaseCommand.php`, `src/Operation/BaseOperation.php`; `citomni/jobrunner`: `src/Operation/ExecuteRunningJob.php`, `README.md`; `citomni/docs`: `concepts/runtime-modes.md`
* **Verified:** `citomni/demo-app@a51242f` (2026-11-29); `citomni/http@ed9377c` (2026-11-29); `citomni/cli@b6b7017` (2026-11-29); `citomni/kernel@22824cd` (2026-11-29); `citomni/jobrunner@e90cc50` (2026-11-29); `citomni/docs@7023af0` (2026-11-29)

---

## Where application code takes over

In HTTP mode, the router answers what it can without the application: 404 for a path without a route and 405 for a method that the route does not allow, both through the error handler, and 204 for an `OPTIONS` request to a route. For any other request it creates the Controller with the `App` and the route's template settings, and calls the action with the placeholder captures as string arguments; a controller class or action that does not exist ends in a 500 instead. Creating the Controller runs its `init()` when it declares one, so setup and guards that every action needs, such as the access check of a member or admin Controller, run before any action. The rules are in [Routing](https://github.com/citomni/http#routing) in the `citomni/http` README.

In CLI mode, the runner looks up the command name. An unknown name gets a message on stderr and exit code 2. An invalid registration, such as one that names a missing class or a class that does not extend `BaseCommand`, throws instead, because it is a configuration error, not a user input error. Otherwise the runner creates the Command with the `App`, the command's name and description, and the options of its registration; as in a Controller, creating it runs its `init()` when it declares one. `BaseCommand::run()` then parses the command line against the Command's `signature()`, answers `--help` and usage errors itself, and only after that calls `execute()`. See [Writing a command](https://github.com/citomni/cli#writing-a-command) in the `citomni/cli` README.

From here on, the request or the command belongs to an adapter: A Controller or a Command.

## Adapters translate, Operations decide

An adapter owns one transport. It turns transport input into domain input, calls the domain layer, and turns the result into transport output: Status codes, pages, redirects and flash messages in HTTP; lines, JSON and exit codes in CLI. The guides for [Controllers](https://github.com/citomni/demo-app/blob/main/src/Http/Controller/README.md) and [Commands](https://github.com/citomni/demo-app/blob/main/src/Cli/Command/README.md) say what each kind may do.

The domain layer knows no transport. An [Operation](https://github.com/citomni/demo-app/blob/main/src/Operation/README.md) owns the decision of what happens in one domain action and reports the outcome as data, normally a domain-shaped array, with a status when the outcome can vary. It leaves the transport to its adapter and the SQL to Repositories. Simple persistence needs no Operation: The adapter calls the Repository directly, and [ADR 0004](../decisions/0004-operation-when-it-earns-it.md) records why.

The split gives each decision one home. The same Operation can serve a form, a JSON route, a command and a job, so the domain rules they share have one implementation, and it can be tested without a request or a terminal. Each adapter still reports an outcome the way its callers need it: A browser gets a page or a redirect, and a script gets an exit code.

## One action, two adapters

`citomni/demo-app` publishes an article from two adapters: [`ArticleController::publish()`](https://github.com/citomni/demo-app/blob/a51242ff4222aea5a3c9ae77a84cb88dcd6c0ac7/src/Http/Controller/ArticleController.php#L208-L259), which the form on the drafts page posts to, and [`PublishArticleCommand`](https://github.com/citomni/demo-app/blob/a51242ff4222aea5a3c9ae77a84cb88dcd6c0ac7/src/Cli/Command/PublishArticleCommand.php), registered as `article:publish`. The drafts page and the publish route exist only in dev, because the example has no access control. Both adapters call the same Operation. From [`src/Operation/PublishArticle.php`](https://github.com/citomni/demo-app/blob/a51242ff4222aea5a3c9ae77a84cb88dcd6c0ac7/src/Operation/PublishArticle.php#L72-L95) in `citomni/demo-app@a51242f`, tested by [`tests/articles/database.php`](https://github.com/citomni/demo-app/blob/a51242ff4222aea5a3c9ae77a84cb88dcd6c0ac7/tests/articles/database.php):

```php
	public function execute(int $articleId): array {
		if ($articleId < 1) {
			throw new \InvalidArgumentException('Article id must be >= 1.');
		}

		$articles = new ArticleRepository($this->app);
		$article = $articles->findById($articleId);

		if ($article === null) {
			return $this->result(self::RESULT_NOT_FOUND, $articleId);
		}

		$reasons = (new PublishingPolicy($this->app))->refusalReasons($article);

		if ($reasons !== []) {
			return $this->result(self::RESULT_REFUSED, $articleId, $reasons);
		}

		if (!$articles->markPublished($articleId)) {
			return $this->result(self::RESULT_REFUSED, $articleId, [self::REASON_STATE_CHANGED]);
		}

		return $this->result(self::RESULT_PUBLISHED, $articleId);
	}
```

The Operation coordinates the action rather than doing every part of it. [`PublishingPolicy`](https://github.com/citomni/demo-app/blob/a51242ff4222aea5a3c9ae77a84cb88dcd6c0ac7/src/Policy/PublishingPolicy.php) holds the publishing rules and returns the reasons a draft cannot be published. [`ArticleRepository`](https://github.com/citomni/demo-app/blob/a51242ff4222aea5a3c9ae77a84cb88dcd6c0ac7/src/Repository/ArticleRepository.php) owns the read and the guarded write, through the `db` service. The Operation owns the decision flow that connects them. Each class is there because this action needs its role, and an action that needs fewer roles has fewer classes; [Where a class goes](https://github.com/citomni/demo-app/blob/main/src/README.md#where-a-class-goes) lists the home of each role. The separate Policy pays off at once: [`ArticleController::drafts()`](https://github.com/citomni/demo-app/blob/a51242ff4222aea5a3c9ae77a84cb88dcd6c0ac7/src/Http/Controller/ArticleController.php#L177-L205) asks it why each draft cannot be published, so the rule that explains a refusal is the rule that enforces it.

Every outcome comes back in one shape, `status`, `article_id` and `reasons`, so an adapter needs no knowledge of how the decision was made. Outcomes that belong to the domain are statuses, refusals included: A draft that is too short, or a draft that a concurrent call published first. A caller error, an id below 1, throws instead, and a database failure bubbles up to the error handler.

The adapters differ in everything around that call, and each difference comes from the transport:

- **Input.** The Controller receives the captured id as a string and converts it; the Command receives an integer from its signature. Both refuse an id below 1 before they call, the Controller with a 404 page and the Command with exit code `USAGE`, because for their callers that is a wrong address or a wrong command line.
- **Transport checks.** Only the Controller verifies a CSRF token, because forged cross-site requests come through browsers. A rejected token ends in an error message and a redirect, and the Operation never runs. The check stops forged requests; it does not decide who may publish.

Each status then becomes output of the adapter's own kind:

| Status | HTTP | CLI |
|---|---|---|
| `published` | Success message, 303 redirect to the drafts page | Success line, exit code `SUCCESS` |
| `not_found` | Error message, 303 redirect to the drafts page | Error line, exit code `FAILURE` |
| `refused` | Warning message, 303 redirect to the drafts page | Error line with the reasons, exit code `FAILURE` |

The Operation decides what happened, and the adapter decides how to say it. `not_found` is no 404 here: The form gets a redirect for every status, so that reloading the page does not post it again, and the message says what happened. With `--json`, the Command prints one JSON document instead of the line, and its exit code still tells a script whether the article was published.

## How a response or a process ends

Unless something fails, an HTTP action ends in one of two ways. The response methods that complete a response, such as `redirect()`, `json()`, `jsonProblem()`, `text()` and `download()`, and the error handler's `httpError()` send their output and end the request; they are typed `never`, so no code after them runs. `tplEngine->render()` writes a page and returns, and the action, the router and the kernel then finish normally. The [Output](https://github.com/citomni/demo-app/blob/main/src/Http/Controller/README.md#output) rules of the Controller guide list them, and [Response](https://github.com/citomni/http#response) in the `citomni/http` README describes each method.

A Command's `execute()` returns its exit code, and the CLI kernel ends the process with it. Payloads go to stdout and diagnostics to stderr: [Output and exit codes](https://github.com/citomni/cli#output-and-exit-codes) in the `citomni/cli` README.

## Jobs

Work that would hold an HTTP request too long can be handed to the optional package [citomni/jobrunner](https://github.com/citomni/jobrunner). An adapter starts a job with one of the package's Operations, `StartJob` for token/push or `EnqueueTrustedJob` for trusted/pull, and answers without waiting for it. The job runs in a fresh CLI process, where JobRunner calls the handler registered for the job type. The handler is the job's adapter: It reads the payload, reports progress, honors cancellation and delegates the work, usually to an Operation, as a Controller would. JobRunner stores the array that the handler returns as the result of a succeeded job, and an adapter reads the job's status, progress and result with `GetJobStatus`.

How to choose a mode and write a handler: [`src/JobRunner/`](https://github.com/citomni/demo-app/blob/main/src/JobRunner/README.md) in the `citomni/demo-app` guide tree. How the package runs jobs: [Execution modes](https://github.com/citomni/jobrunner#execution-modes) and [Shared execution lifecycle](https://github.com/citomni/jobrunner#shared-execution-lifecycle) in the `citomni/jobrunner` README.

## When something fails

This document follows the outcomes that the code expects. An explicit `httpError()`, an exception that no adapter catches and a fatal error end in the mode's error handler, which logs them; the request or the process then ends. See [Error handling and diagnostics](https://github.com/citomni/http#error-handling-and-diagnostics) in the `citomni/http` README and [Error handling](https://github.com/citomni/cli#error-handling) in the `citomni/cli` README. Jobs differ: JobRunner catches an exception that a job handler throws, marks the job failed and stores the error for `GetJobStatus`. Which failures an adapter may catch is in the Failures section of the [Controller](https://github.com/citomni/demo-app/blob/main/src/Http/Controller/README.md#failures) and [Command](https://github.com/citomni/demo-app/blob/main/src/Cli/Command/README.md#failures) guides.

---

## Related documents

- [Runtime Modes](./runtime-modes.md): Boot and dispatch in both modes.
- [The article example](https://github.com/citomni/demo-app#the-article-example) in `citomni/demo-app`: Every file of the feature used here.
- [Where a class goes](https://github.com/citomni/demo-app/blob/main/src/README.md#where-a-class-goes) in the `citomni/demo-app` guide tree: The layers below the adapters.
- [ADR 0004: An Operation only when it earns its existence](../decisions/0004-operation-when-it-earns-it.md)
