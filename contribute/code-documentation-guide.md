# CitOmni Code Documentation Guide

This guide defines how CitOmni code is documented in PHPDoc and inline comments. It applies to framework packages, providers and applications that follow the [CitOmni Coding & Documentation Conventions](./CONVENTIONS.md).

Code documentation has two readers: Someone who changes the code, and someone who relies on it without reading the body. Either may be new to the code base, and either may be an AI session that sees nothing but the file. Every rule below serves one goal: Documentation that is true when it is written and stays true without separate maintenance.

## Document metadata

* **Authority:** Binding
* **Sources:** `citomni/demo-app`: `src/README.md`, `src/Http/Controller/ArticleController.php`; `citomni/demo-provider`: `src/README.md`, `src/Support/LocalTime.php`, `src/Boot/Registry.php`, `tests/notices/run.php`; `citomni/docs`: `contribute/CONVENTIONS.md`, `contribute/documentation-contract.md`
* **Verified:** `citomni/demo-app@fe77f35` (2026-12-30); `citomni/demo-provider@181a8d1` (2026-12-30); `citomni/docs@0d35651` (2026-12-30)
* **Audience:** Everyone who writes or reviews PHPDoc and inline comments in CitOmni code

---

## Standards

PHP-FIG's [PSR-5](https://github.com/php-fig/fig-standards/blob/master/proposed/phpdoc.md) (PHPDoc) and [PSR-19](https://github.com/php-fig/fig-standards/blob/master/proposed/phpdoc-tags.md) (PHPDoc tags) are drafts, not accepted standards. CitOmni follows their syntax for DocBlocks and tags.

Types use the PHPStan/Psalm syntax, because the PSR-5 type grammar has no array shapes (`array{id:int, title:string}`) and no `list<...>`.

Neither draft says what to document. This guide does.

## Principles

### Document what the element's own code makes true

Test every statement with one question: Can a diff that does not touch this element make the statement false? If it can, do one of three things:

- **Remove it** when it repeats something derivable from code or owned elsewhere, such as routes, cfg keys, collaborators or callers.
- **Rewrite it as a requirement.** "Route it only where every client may see drafts" stays true whatever the route files say. A route that breaks it is the bug.
- **Point to the owner** with `@see` instead of copying the owner's behavior.

A stable contract may be referenced; another element's current state may not. A framework base class's documented hook and a callee's documented exception are contracts. A route path, a cfg value, a template, or the reasons another class currently returns are state.

### The owner documents

Every fact has one home:

- Routes live in route files.
- The meaning of a cfg key lives in the file or Registry baseline that defines it.
- Framework behavior lives in the framework's PHPDoc.
- Patterns and teaching live in READMEs and in these docs.

When a fact is missing at its home, add it there instead of repeating it in every caller. The [CitOmni Documentation Contract](./documentation-contract.md) applies this principle to every layer of documentation, from PHPDoc to citomni/docs.

### Contract in PHPDoc, rationale inline

PHPDoc states what a caller can rely on. An inline comment explains why a specific line looks the way it does.

Test: A refactor that keeps the behavior must not require a PHPDoc change, except where it renames an element that the PHPDoc refers to. If it does, the PHPDoc described implementation.

### Plain text

Write PHPDoc as plain text, without backticks.

Tools may render descriptions as Markdown, so avoid paired `*` and text that looks like HTML, such as `<select multiple>`, which a renderer swallows. Typography follows the conventions: ASCII punctuation and `->` for arrows.

## Class PHPDoc

A class PHPDoc tells a developer what to know before adding or changing a member.

```php
/**
 * <ClassName>: <Role: what it is and which layer, one line.>
 *
 * <Purpose and scope: why it exists and what it deliberately leaves to others. Prose.>
 *
 * Rules:
 * - <Requirement every present and future member must meet.>
 *
 * Typical usage: <only when correct use spans several members in a required order>
 *   <short example>
 */
```

- **Summary:** The summary line is the role. There is no separate Role section.
- **Description:** Purpose and scope. Why the class exists, and what it deliberately leaves to other layers. It names no individual members.
- **Rules:** Requirements for every present and future member, written as requirements. A member that breaks a rule has a bug; the rule does not go stale.
- **Typical usage:** Only when correct use spans several members in a required order, such as a `configure()` that must precede use, or a begin/commit pair. Instantiation (`new X($this->app)`) belongs to the base class and the layer conventions. A single method call belongs to that method's PHPDoc.

Test for a class-level statement: Would a member added tomorrow be covered by it? If the statement is only true because of what the current members happen to do, it belongs on those members.

Leave out:

- Summaries of member behavior, such as "every action except X does Y".
- Lists of collaborators, members, routes or cfg keys.
- Facts readable from the declaration just below, such as `final` or the base class.
- General layer rules, such as "no SQL here". The guides of the layers own them, and copies drift.

From [`src/Http/Controller/ArticleController.php`](https://github.com/citomni/demo-app/blob/fe77f351e015effd49c4d9815aba71dfc84b95a9/src/Http/Controller/ArticleController.php#L26-L35) in `citomni/demo-app@fe77f35`:

```php
/**
 * ArticleController: HTTP adapter for articles.
 *
 * Gives clients and editors HTTP access to articles. It decides how a result is answered,
 * never whether an action may happen; domain decisions belong to Policies and Operations.
 *
 * Rules:
 * - Read through ArticleRepository; change state only through Operations.
 * - Never let a draft reach a client that may not see drafts. Answer as for a missing article.
 */
```

## Method PHPDoc

A method PHPDoc tells a caller what it can rely on beyond the signature.

```php
/**
 * <One-line summary, imperative.>
 *
 * <Purpose and context. Prose. Mandatory when the method changes state, has more than two
 * outcomes or coordinates several domain collaborators; optional otherwise.>
 *
 * Behavior: <optional when the summary and tags already say everything>
 * - <Outcome or guarantee the caller can rely on>
 *     - <Detail or alternative; 1), 2) only when order matters>
 * - <Precedence/ordering rules>
 * - <Side effects>
 *
 * Notes: <only for caveats, performance, determinism or environment assumptions not evident from the method itself>
 * - <Caveat>
 *
 * Typical usage: <only for public methods that code calls directly; never on dispatch targets>
 *   <Short code example>
 *
 * @param  type  $name  <Description, only when it adds to the type.>
 * @return type  <Description, only when it adds to the type.>
 * @throws \Fully\Qualified\Exception  <When and why; one per contractual exception that can escape.>
 * @see \Fully\Qualified\Element::member()  <Why to look there; only instead of copying its behavior.>
 */
```

### Sections

- **Summary:** Imperative, one line, no formatting. No routes or other facts owned elsewhere.
- **Description:** Purpose and context in prose. It does not repeat Behavior. Mandatory when the method does at least one of the following; optional otherwise:
    - changes state,
    - has more than two outcomes,
    - coordinates several domain collaborators. Repositories, Policies, Operations and Services with domain logic count. Transport services such as `response`, `tplEngine` or `flash` do not.
- **Behavior:** Observable outcomes and guarantees: Status codes and shapes, side effects, state transitions, ordering and concurrency. Not the steps the body takes. Optional when the summary and tags already say everything. Failures that the global error handler owns, such as a database error, are not outcomes: Behavior leaves them out, as `@throws` does, unless the method guarantees what such a failure leaves behind, such as a rollback.
- **Notes:** Caveats, performance, determinism and environment assumptions that are not evident from the method itself.
- **Typical usage:** Only for public methods that code calls directly. Never on dispatch targets: Controller actions, Command `execute()` and job handlers are called by the Router, the Runner or the JobRunner.

A section that has nothing to say is left out. A method PHPDoc does not repeat the class's Rules.

### Tags

- **`@param`** for every parameter. Describe only what the type does not say: Range, format, unit or shape.
- **`@return`** always, including `void` and `never`, except on constructors and destructors. Describe only what the type does not say. Give arrays a shape.
- **`@throws`** for every exception that is part of the contract and can escape:
    - precondition violations,
    - documented failures,
    - exceptions from callees that the method does not guard and that stem from its own input or cfg reads.

  Infrastructure failures that the global error handler owns, such as `\JsonException` from encoding or database errors, are not listed.
- **`@see`** with an FQSEN when the PHPDoc would otherwise copy another element's behavior. Prefer it over prose that names another file. An `@see` goes stale on a rename like any other reference, so update it with the rename.
- **Order:** `@param`, `@return`, `@throws`, `@see`. Extra spaces for alignment are allowed.

### Examples

A small method needs only the summary and its tags. From [`ArticleController::index()`](https://github.com/citomni/demo-app/blob/fe77f351e015effd49c4d9815aba71dfc84b95a9/src/Http/Controller/ArticleController.php#L56-L60) in `citomni/demo-app@fe77f35`:

```php
	/**
	 * Render the newest published articles.
	 *
	 * @return void
	 */
```

A method whose contract depends on a callee points to it instead of copying it. From [`ArticleController::show()`](https://github.com/citomni/demo-app/blob/fe77f351e015effd49c4d9815aba71dfc84b95a9/src/Http/Controller/ArticleController.php#L96-L106) in `citomni/demo-app@fe77f35`:

```php
	/**
	 * Render one published article with its reading time.
	 *
	 * Behavior:
	 * - 404 through httpError() when no published article has the id.
	 *
	 * @param  string  $id  Article id as captured by the route.
	 * @return void
	 * @throws \InvalidArgumentException  When Words::readingMinutes() rejects articles.words_per_minute.
	 * @see \App\Util\Words::readingMinutes()  How reading_minutes is computed.
	 */
```

A method that changes state and has several outcomes gets a description and a full Behavior section. From [`ArticleController::publish()`](https://github.com/citomni/demo-app/blob/fe77f351e015effd49c4d9815aba71dfc84b95a9/src/Http/Controller/ArticleController.php#L209-L231) in `citomni/demo-app@fe77f35`:

```php
	/**
	 * Publish one draft and report the outcome through a flash message and a redirect.
	 *
	 * The decision belongs to PublishArticle. This action validates the request and translates
	 * the Operation's status for the browser, using Post/Redirect/Get so that a reload does not
	 * post again.
	 *
	 * Behavior:
	 * - 404 through httpError() when the id is no positive int.
	 * - Every other path ends in a 303 redirect to /drafts.html with exactly one flash message:
	 *     - Error when the CSRF token is rejected. Nothing is published.
	 *     - Success when the draft was published.
	 *     - Error when the article does not exist.
	 *     - Warning when PublishArticle refuses. The message does not name the reasons.
	 *
	 * Notes:
	 * - Publishes without access control. Route it only where every client may publish.
	 *
	 * @param  string  $id  Article id as captured by the route.
	 * @return never
	 * @see \App\Operation\PublishArticle::execute()  The statuses behind the flash messages.
	 * @see \CitOmni\Http\Util\PositiveInt::parse()  What counts as a positive int.
	 */
```

### Constructors

Constructors follow the method rules, with three differences:

- **No `@return`.** PHP forbids a return type on `__construct()`, and the caller gets the object from `new`, not from the constructor. The same goes for `__destruct()`.
- **Own properties are not state changes.** Setting the object's own properties does not make the description mandatory, so most constructors need only the summary and the tags.
- **No Typical usage.** How a class is instantiated belongs to the layer conventions.

Every parameter still gets `@param`, promoted ones included, also when the constructor only stores its parameters. `@throws` follows the method rules. From [`LocalTime::__construct()`](https://github.com/citomni/demo-provider/blob/181a8d1ab6146553f221c821cfff36fa46addf39/src/Support/LocalTime.php#L43-L50) in `citomni/demo-provider@181a8d1`, tested by [`tests/notices/run.php`](https://github.com/citomni/demo-provider/blob/181a8d1ab6146553f221c821cfff36fa46addf39/tests/notices/run.php):

```php
	/**
	 * Read the app's timezone.
	 *
	 * @param  App  $app  App whose cfg may hold locale.timezone.
	 * @throws \DateInvalidTimeZoneException  When cfg locale.timezone is not a valid timezone.
	 * @see \CitOmni\Kernel\Runtime::configure()  Gives PHP its timezone from the same key.
	 */
	public function __construct(App $app) {
```

## Constants, enum cases and properties

Every constant, enum case and declared property gets a one-line PHPDoc. It states what the value means, not where it is used. From [`ArticleController`](https://github.com/citomni/demo-app/blob/fe77f351e015effd49c4d9815aba71dfc84b95a9/src/Http/Controller/ArticleController.php#L38-L39) in `citomni/demo-app@fe77f35`:

```php
	/** Maximum number of articles in each list. */
	private const LIST_LIMIT = 20;
```

A list of users goes stale with the next new user. A search finds them.

A promoted constructor property is covered by the constructor's `@param`.

## Cfg baselines

A cfg baseline is the home of its keys' meaning, as [The owner documents](#the-owner-documents) says. Every key that holds a value gets a comment; a key that only groups other keys needs none.

- State what the value controls, its unit when it has one, the accepted values when the type does not make them obvious, and what a special value means, such as `null` or `''`.
- Put the comment at the end of the line, or above the key when it needs more than one line.
- An entry in another package's cfg structure, such as a template variable, gets one comment on what it provides. The keys of that structure belong to their owner.
- An app cfg file documents the keys it defines. When it overrides a package key, it does not repeat the meaning; a comment says why the app deviates, when that is not evident.

From [`src/Boot/Registry.php`](https://github.com/citomni/demo-provider/blob/181a8d1ab6146553f221c821cfff36fa46addf39/src/Boot/Registry.php#L47-L55) in `citomni/demo-provider@181a8d1`:

```php
	/** Cfg baseline for both modes. */
	public const array CFG_COMMON = [
		'demo_provider' => [
			'notices' => [
				'max_visible'   => 3,   // Maximum number of current notices that visitors see at once.
				'max_lead_days' => 90,  // How many days ahead a notice may start.
			],
		],
	];
```

## Lists in PHPDoc

- A label (`Behavior:`, `Notes:`, `Rules:`) is followed directly by its `- ` items.
- Nested items are indented 4 spaces. Use at most two levels.
- `-` marks details, alternatives and sets. `1)`, `2)` mark items only when their order matters, such as steps or precedence. A numbered list reads as a sequence, even when it is not meant as one.
- Indent with spaces inside DocBlock text, not tabs.

## Inline comments

- Explain why at the line: A guard, an ordering rule, a deliberate deviation, or a security or performance choice.
- A comment may state an assumption the code relies on. It must not describe another file's current state. When the assumption breaks, the code is wrong, and the comment points at the bug, as in [`ArticleController::publish()`](https://github.com/citomni/demo-app/blob/fe77f351e015effd49c4d9815aba71dfc84b95a9/src/Http/Controller/ArticleController.php#L256) of `citomni/demo-app@fe77f35`:

  ```php
  // RESULT_REFUSED is the only status left; a new status needs its own branch.
  ```

- Do not repeat what the next line says.

## Section dividers

Dividers mark structure, not length. Use them when code has distinct parts that a reader needs to find:

- Groups of members in a class with different roles, such as the public API and internal helpers, or families of related methods.
- Phases in a method that run in order, such as checking, validating and storing.

A long method that does one linear thing gets no dividers, and neither does a short method without phases. Many branches are not a reason either, because dividers do not make branching easier to follow.

Between groups of members, use a class-level divider indented one tab:

```php
	// ----------------------------------------------------------------
	// Section label
	// ----------------------------------------------------------------
```

Inside a method, number the phases with single-line dividers indented to the surrounding code. The numbers state the order:

```php
		// -- 1. Validate input -----------------------------------------
```

Place an explanation, when needed, as a normal comment directly below the divider.

## Review checklist

- [ ] A statement that a diff elsewhere could make false is a requirement, a reference to a stable contract or an `@see` to its owner. Nothing describes another element's current state.
- [ ] The class PHPDoc states role, purpose and scope, and rules. It has no member summaries, lists or general layer rules.
- [ ] Every method PHPDoc has a summary, and a description where it is mandatory. Behavior, where present, lists outcomes rather than steps.
- [ ] Every parameter has `@param`, promoted ones included. Every method has `@return`, except constructors and destructors. `@throws` covers contractual exceptions, and `@see` replaces copied behavior.
- [ ] Every constant, enum case and declared property has a one-line PHPDoc, except a promoted property, and every value key in a cfg baseline has a comment.
- [ ] Rationale sits inline at the line it explains, and assumptions are stated as assumptions.
- [ ] Dividers mark distinct groups of members or phases, not length.
- [ ] Nested lists use 4 spaces, and numbers mark order only.
- [ ] Text is plain, with ASCII punctuation and without backticks.

## Related documents

- [CitOmni Coding & Documentation Conventions](./CONVENTIONS.md)
- [CitOmni Documentation Contract](./documentation-contract.md)
- [CitOmni Testing Guide](./testing-guide.md)
- [PSR-5: PHPDoc (draft)](https://github.com/php-fig/fig-standards/blob/master/proposed/phpdoc.md)
- [PSR-19: PHPDoc tags (draft)](https://github.com/php-fig/fig-standards/blob/master/proposed/phpdoc-tags.md)
