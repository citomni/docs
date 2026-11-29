# Get Started with CitOmni

This guide takes you from an empty directory to a running CitOmni application, and then through one complete feature in the demo app. It shows the path and the order; the package READMEs it links hold the details.

## Document metadata

* **Authority:** Guidance
* **Sources:** `citomni/app-skeleton`: `README.md`; `citomni/cli`: `README.md`; `citomni/infrastructure`: `README.md`; `citomni/kernel`: `README.md`; `citomni/demo-app`: `README.md`
* **Verified:** `citomni/app-skeleton@9a27cea` (2026-11-29); `citomni/cli@b6b7017` (2026-11-29); `citomni/infrastructure@2e853ea` (2026-11-29); `citomni/kernel@6a62a7a` (2026-11-29); `citomni/demo-app@a5e01e0` (2026-11-29)

---

## Requirements

- PHP 8.5+ and Composer.
- The PHP extensions that the packages you install require, as listed in their `composer.json` files.
- A web server for HTTP applications, also in development. PHP's built-in server (`php -S`) is deliberately not supported.
- For the demo app: MySQL 8.0.16+ or MariaDB 10.6+.
- OPcache in production.

## 1. Create the application

```bash
composer create-project citomni/app-skeleton my-app
cd my-app
```

The skeleton is mode-neutral: it has neither HTTP nor CLI yet, and it brings the installer that materializes the scaffold files of each package.

Package scaffold contains placeholders such as `{{APP_NAME}}`, and the installer stops at a placeholder without a value. Before the first install, create `config/citomni_installer.php` with a value for each placeholder. The file belongs to the application and goes in Git. [Configure scaffold placeholders](https://github.com/citomni/app-skeleton#configure-scaffold-placeholders) in the app-skeleton README lists the placeholders, including the stage and production URLs that citomni/http needs when it is installed.

Then materialize the scaffold:

```bash
composer citomni:install -- --environment=dev
```

The first install needs an explicit environment. There is no default, so a stage or production checkout never gets dev files by accident.

## 2. Add HTTP, CLI or both

```bash
composer require citomni/http citomni/cli
composer citomni:install -- --environment=dev
```

Require only the mode you need. Install again with the environment the application was installed with: it creates the scaffold of the new packages and leaves existing files alone.

For HTTP, point the web server's document root at `public/`. The scaffold adds the front controller there, and deny-all `.htaccess` files in the internal folders as defense in depth. For your first route and controller, see [Quick start](https://github.com/citomni/http#quick-start) in the citomni/http README.

For CLI, the scaffold adds `bin/citomni`:

```bash
php bin/citomni list
php bin/citomni app:info
```

`list` prints the available commands, and `app:info` shows the application, its runtime, its configuration and its dispatch maps. [Writing a command](https://github.com/citomni/cli#writing-a-command) in the citomni/cli README shows how to add your own.

HTTP and CLI share the application root, the common configuration, the providers, the common services and the source layers. The adapters stay mode-specific: Controllers under `src/Http/`, Commands under `src/Cli/`.

## 3. Add a provider package

Provider packages add capabilities. citomni/infrastructure, for example, adds database access, logging, mail, translations and related services:

```bash
composer require citomni/infrastructure
```

Then add `\CitOmni\Infrastructure\Boot\Registry::class` to the array in `config/providers.php`, next to the providers that are already there. Each package's README says what else it needs, such as configuration, a schema or secrets; [Installation](https://github.com/citomni/infrastructure#installation) in the citomni/infrastructure README is an example. Install the packages the application uses, and no others.

## 4. Follow one feature through the demo app

citomni/demo-app is a runnable reference application, and its folders hold the guides that say how each kind of file is written. Get it running:

```bash
git clone https://github.com/citomni/demo-app.git
cd demo-app
composer install
composer citomni:install -- --environment=dev
```

Then create its database, import the schemas, set the database password and serve `public/` from a web server, as [Run the demo](https://github.com/citomni/demo-app#run-the-demo) describes.

The article feature is the worked example. Articles are created as drafts and published from the CLI, or from a draft page that exists only in dev, and visitors see the published ones. The feature runs through a Controller, a Command, an Operation, a Policy, a Repository, an enum and a util, with templates, texts, a schema and tests. Publishing shows the layers working together: both adapters call the same Operation, which loads the article through the Repository, asks the Policy for refusal reasons and publishes it, and each adapter turns the result into its own output.

[The article example](https://github.com/citomni/demo-app#the-article-example) lists the files. Read them in this order:

1. The Controller and the Command, to see how HTTP and CLI input becomes a call, and how a result becomes a response or terminal output.
2. The Operation they share, which decides what happens.
3. The Policy and the Repository that the Operation uses.
4. The schema, the templates and the language files.
5. The tests.

Then build your own feature the same way. Before you write a file, read the guides for its path, from the top folder down to the file's folder: [Looking up a guide](https://github.com/citomni/demo-app#looking-up-a-guide). A file in a provider package follows [citomni/demo-provider](https://github.com/citomni/demo-provider) instead; its site notices feature shows the same layers in a package.

## 5. Before you deploy

- A fresh checkout or a new server runs `composer citomni:install -- --environment=<env>` before it serves traffic, because package-managed files such as `public/index.php` are not in Git. `composer citomni:environment -- prod` switches an installation to another environment. [Composer scripts](https://github.com/citomni/app-skeleton#composer-scripts) lists the commands.
- Keep secrets out of Git, in `var/secrets/` or in the deployment's own secret mechanism. Make application code read-only in production and let the application write only where it keeps runtime state. See [Security notes](https://github.com/citomni/app-skeleton#security-notes) and [Runtime state](https://github.com/citomni/app-skeleton#runtime-state).
- Warm the compiled caches for the target environment, and warm or clear them again when providers, configuration, routes, commands or packages change; a cache file is used as it is until then. With OPcache timestamp validation off, the web server keeps serving the old compiled file until OPcache is invalidated. See [Cache operations](https://github.com/citomni/cli#cache-operations).
- Test the combination of packages and versions that you deploy. Optional integrations and PHP extensions have their own requirements.

---

## Related documents

- [What CitOmni is](./README.md#what-citomni-is), with reading paths by role and by task
- [Runtime Modes](./concepts/runtime-modes.md): how each mode boots, and how cfg, services and caches are built
- [Cfg Access](./reference/cfg-access.md): how code reads configuration
