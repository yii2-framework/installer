# Usage guide

## Creating a project

```bash
yii-installer new <directory> [options]
```

The directory is created when it does not exist. An existing directory is used only when it is empty; otherwise the
command stops before it writes anything.

| Option                                 | Meaning                                                                                                                                                                                     |
| -------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `--layer=<package>:<name>`, `-l <...>` | Layer of a package of layers to add, for example `yii2-framework/starter-runtime:nginx`. Repeat it for another layer. `<package>:none` [declines](#without-questions) the recommended ones. |
| `--name=<vendor/name>`                 | Composer package name of the project. Default: `app/<directory name>`.                                                                                                                      |
| `--path-repository=<path>`             | Directory of a local package, added as a Composer path repository. Repeat as needed. For template developers.                                                                               |
| `--composer=<path>`                    | Composer executable to run. Default: the Composer bundled with the installer.                                                                                                               |
| `--php=<path>`                         | PHP executable that runs scaffold and the migrations. Default: the PHP that runs the installer.                                                                                             |
| `--ignore-platform-req=<req>`          | Platform requirement Composer ignores, passed to every `composer require` and `update`. Repeat as needed.                                                                                   |
| `--no-check`                           | Do not check what the installer needs from the machine, nor the tools of a layer.                                                                                                           |
| `--no-install`                         | Write `composer.json` and `.gitignore` and stop.                                                                                                                                            |
| `--no-migrate`                         | Do not apply the database migrations, nor run the script that comes [after them](#after-the-migrations).                                                                                    |
| `--no-open`                            | Do not open the application in the browser when it [starts](#starting-the-application).                                                                                                     |
| `--no-serve`                           | Do not [start](#starting-the-application) the application, neither with `php yii serve` nor with Docker Compose.                                                                            |
| `--start-timeout=<seconds>`            | Seconds Docker Compose waits for the containers to [start](#starting-the-application). Default: `120`.                                                                                      |

## Layers

A layer is a variant of the base application that a package of layers declares in its `scaffold.json`. The installer
knows neither the packages nor their layers: once Composer has installed `yii2-framework/starter`, it reads the packages
of layers from the starter's `layers.json`, in the order the file lists them, and once Composer has installed those, it
reads the layers, their summaries, their groups, the tools they need and the recommended ones from each package. Today
the starter lists:

| Package                             | Axis     |
| ----------------------------------- | -------- |
| `yii2-framework/starter-frontend`   | Frontend |
| `yii2-framework/starter-runtime`    | Runtime  |
| `yii2-framework/starter-extensions` | Features |

A package can put its layers in groups, one per choice: `yii2-framework/starter-runtime` has `runtime` (the server),
`extensions` (PHP extensions for its image), `debug` (Xdebug on every request), `ide` (`vscode` or `phpstorm`) and `ai`
(`skills`, the agent skills of Yii and of the installed packages); `yii2-framework/starter-extensions` has `features`
(Yii extensions installed and configured in the application: `debug`, the debugger, and `user`, the user accounts). A
project takes at most one layer of each group, or any number of a group that takes several, such as `extensions`; the
layers of a package without groups, such as `yii2-framework/starter-frontend`, form one group.
`vendor/bin/scaffold add <package> --layer=<name> --yes`, with one `--layer` per layer of the package, adds them: it
allows the package, records the layers in `extra.scaffold.layer`, writes their files and adds what they require to
`composer.json`; the following `composer update` installs that.

## Answering questions instead of passing options

In a terminal, `new` asks for what the command line does not give:

- the directory, when there is none; an empty answer is asked again;
- the Composer package name, when there is no `--name`; the default is the one derived from the directory;
- once the packages of layers are installed, one question per group of each package the command line does not name with
  `--layer`, in the order the package declares them: which of its layers to add, each shown with its summary, or `none`.
  The question is titled with the name of the group (`Runtime`, `Extensions`, `IDE`, `AI`, `Features`), or, for a
  package without groups, with the last word of the package name (`Frontend`); the summary of the group, when the
  package gives one, is the hint under it. Once answered, the question shows only the chosen names. A group that takes
  several layers is asked with checkboxes, and checking none is an answer. A group whose layers need a layer of another
  group, as the `extensions`, `debug` and `ide` groups need a `runtime`, is not asked when that group got none; the `ai`
  group needs none, so it is asked even then.

```bash
yii-installer new
```

The layers that the package marks with `"recommended": true` in its `scaffold.json` are offered already chosen; a group
that recommends none offers `none`, or no layer checked. When the machine lacks a tool a chosen layer needs, such as
`npm` or `docker`, the installer names it and asks again, with `none` offered.

On Linux and macOS the questions are boxed prompts: type the directory and the name, choose a layer with the arrow keys,
and check the layers of a group that takes several with the space bar. On Windows they are plain questions answered by
typing a line: the name of a layer, or `none`; for a group that takes several, the names separated by commas.

### Without questions

Nothing is asked for a value you pass, with `--no-interaction` (`-n`), or when the command does not run in a terminal,
as in a script or a CI job. There the directory is required, the name takes its default, and the layers are the ones a
person gets who accepts every choice offered: the recommended layers of every package the starter lists. With the
packages of today those are `bootstrap`, `nginx`, `skills` and `debug`.

`--layer` changes that choice for the package it names, which is not asked about in a terminal either:

| Value                          | Effect                                                                                    |
| ------------------------------ | ----------------------------------------------------------------------------------------- |
| A layer of a one-layer group   | Replaces the recommended layer of the group: `apache` instead of `nginx`.                 |
| A layer of a multi-layer group | Is added to the recommended layers of the group: `user` comes with `debug`.               |
| `none`                         | Declines the recommended layers of the package. The package leaves when no layer is left. |

A group that no value names takes its recommended layers, or none, so `--layer=yii2-framework/starter-runtime:yaml` also
adds `nginx` and `skills`. With `none` it takes nothing, so `none` and a layer together decline the other groups. This
adds the agent skills without a server:

```bash
yii-installer new shop -n \
    --layer=yii2-framework/starter-runtime:none \
    --layer=yii2-framework/starter-runtime:skills
```

A package with a single group, as `yii2-framework/starter-frontend` and `yii2-framework/starter-extensions` have, cannot
be declined and named at once: the command stops with an error. Choose `user` without `debug` in a terminal, where the
question lets you clear it. A layer cannot be called `none`, because the value always declines.

A recommended layer whose tool the machine lacks, such as `docker` for `nginx` or `npm` for `bootstrap`, stops the
command with exit code `1`. When no value names the package, the output tells how to decline it.

A `--layer` value must have the form `<package>:<name>`; that is checked before anything is written. Whether the starter
lists the package is checked against its `layers.json` once the starter is installed, and whether the package declares
the layer, whether two values name layers of one group that takes one layer, and whether `none` contradicts another
value, once the package is installed; each error stops the command there.

A terminal that shows colours also gets the line "Yii 22.0" at the top of `new` and `check`; `--no-ansi` leaves it out.
In a terminal at least 49 columns wide and 9 rows high a coin with "Yii" on one face and "22" on the other turns first,
for less than a second; an output that is not a terminal, such as a file or a pipe, never gets the turn.

## What "none" does

The second Composer run installs every package the installer may ask about, because their layers are read from the
installed packages. A package answered with `none` is then taken out of `composer.json`, and the `composer update` that
follows removes it: `php-forge/scaffold` ignores a package that is not allowed, and nothing would list it, so it would
stay in the project unused. A package of groups leaves only when no group got a layer. Answer `none` for every package
and the project requires the starter only. The same happens to a package that `--layer=<package>:none` declines.

The starter has no views: without a layer of `yii2-framework/starter-frontend` every page answers with an error until
you write them.

## What the command prints

In a terminal on Linux or macOS each step is one line: an indicator, what the step does and the last line it printed
while it runs, then a mark and what it did. A step that took a second or more ends its line with its duration in whole
seconds. One line names every layer added, in the order they were added. The closing lines give the time since the start
and what to do with the application.

```text
  ✔ Requirements checked
  ✔ Application installed                        2 s
  ✔ Layer packages installed                     1 s
  ✔ Layers added   bootstrap
  ✔ Dependencies updated                         3 s
  ✔ Permissions and cookie validation key set
  ✔ Database migrations applied

  Ready in 8 s

    Open   http://localhost:8080
    Stop   Ctrl+C
    In     shop/
```

There the command [starts the application](#starting-the-application). When it does not, the closing lines name the
command that starts it instead of `Open` and `Stop`:

```text
  Ready in 8 s

    Start  php yii serve
    In     shop/
```

What Composer, scaffold, npm and the migrations print is shown only for a step that fails, in full, after its `✘`; the
script that runs [after the migrations](#after-the-migrations) always shows what it prints. Pass `-v` to see everything
as it happens. Outside a terminal, as in a script or a CI job, and on Windows, every step prints its own output under
what it does, as with `-v`, and the same mark once it is done.

When Composer cannot resolve the requirements (exit code 2), its message is followed by advice. A PHP version or an
extension that this PHP does not meet is named, as Composer names it, with the option that ignores it:

```text
  ✘ Updating the dependencies with Composer
...
    - yii2-extensions/road-runner 0.5.0 requires ext-sockets * -> it is missing from your system. ...
...
"composer update --no-interaction" failed with exit code 2.
This PHP does not meet what a package requires: ext-sockets.
Install it, or, if the application runs elsewhere, such as in Docker, run the installer again in an empty directory with --ignore-platform-req=ext-sockets.
```

The installer never ignores a requirement by itself. A runtime layer runs the application in a container, so a host PHP
that lacks an extension only the container needs, such as `ext-sockets` for `road-runner`, can be passed over with
`--ignore-platform-req`.

### After the migrations

A layer can add a Composer script named `post-migrate-cmd` to the `composer.json` of the project, for work that needs
the tables: the `user` layer creates the administrator role and the first account. When the project defines it, the
installer runs `composer run-script --no-interaction post-migrate-cmd` once the migrations are applied. It does not know
what the script does, and runs nothing and prints nothing when there is none.

What the script prints is always shown in full, also in a terminal where the other steps are one line, because it may be
told only once, such as a generated password. It is a block of its own, with every line indented, and it starts with the
command as Composer names it. In a script or a CI job it reaches the log too, the error output included.

```text
  ✔ Database migrations applied
  Running the post-migration script

    > @php yii account/create-admin-role administrator
    Created the role 'administrator'.
    ...
    > @php yii account/create-admin admin admin@example.com administrator
    Created account 1. Its password is shown only once:
      Username: admin
      Password: ...

  ✔ Post-migration script run
```

A script that fails stops the command with its exit code, before the application starts. `--no-migrate` skips the script
together with the migrations: run `composer run-script post-migrate-cmd` yourself after `php yii migrate`. The commands
`--no-install` prints do not name it, because whether a layer adds it is known only once the layer is installed;
`composer run-script --list` tells whether the project has it.

## Starting the application

In a terminal, `new` ends by starting the application, in one of two ways, and opens it in your default browser unless
you pass `--no-open`, the session is remote (SSH) or a Linux machine has no graphical session. Nothing is started with
`--no-serve`, `--no-migrate` or `--no-interaction`, or outside a terminal; the closing lines then say how to start it.

Without a runtime layer the command runs `php yii serve`, which prints its address and keeps the terminal; stop it with
Ctrl+C and start it again with the same command from the project. The binary on a machine without PHP does not run it:
its closing lines name the command and, in a `Needs` row, the PHP version the starter requires. The exit code of the
server is not the one of the command: it does not tell a server that could not start from one stopped by a signal, and a
server that cannot start, for example because another process holds the address, says so itself.

A layer that writes a Docker Compose file into the project (`compose.yaml`, or another name Compose reads), as every
layer of `yii2-framework/starter-runtime` does, is started with Docker Compose instead, and the machine needs nothing
more than `docker`:

1. `docker compose up --detach --wait --wait-timeout <seconds>` builds the image of the layer when it is missing, starts
   the containers in the background and returns once they run, or once they are healthy where a health check is
   declared. It fails when that takes longer than the seconds of `--start-timeout`, `120` by default. Compose counts
   them once it has started the containers: the build is not included, and neither is the time it waits for a service
   that another one depends on with `condition: service_healthy`, which a layer may declare, so such a start can take
   longer than the timeout. It is one more step line, which shows what Docker prints while it builds; a first build took
   1 to 2 minutes on the machine this was written on.
2. `docker compose ps --format json` tells which port Docker published. When the containers publish exactly one TCP
   port, its address is printed and opened; with none, or several, the installer says how to list them and opens
   nothing. A port published only on the loopback addresses, `127.0.0.1`, `::1` or both, as the runtime layers do, is
   opened as `localhost`. A port changed with a setting of the layer, such as `APP_PORT`, is the one printed.
3. The installer returns, and the containers keep running.

```text
  ✔ Database migrations applied
  ✔ Started with Docker Compose                  6 s

  Ready in 41 s

    Open   http://localhost:8080
    Stop   docker compose down
    In     shop/
```

With none, or several, the `Ports` row names `docker compose ps` instead of `Open`.

![The home page of a project created with the bootstrap, nginx, soap, yaml, vscode and skills layers, served at http://localhost:8080 by the containers the installer started](images/05-runtime.png)

The migrations run before the start, with the PHP that runs the installer, on the SQLite database in `runtime/`; the
containers mount the project and use the same file. The layers run PHP as the user and group `1000`: when `id -u` or
`id -g` prints another number, write both into a `.env` file next to `compose.yaml`, as the
[runtime guide](https://github.com/yii2-framework/starter-runtime/blob/main/docs/installation.md#3-start-the-application)
describes, and start it again.

The step ends once Compose reports every container running, or healthy when the Compose file or the image declares a
health check, so how long it takes depends on the layer. The installer sets only the limit, with `--start-timeout`.

When the start fails the project stays installed, nothing Docker created is removed, and the command exits with `75`:
what Docker printed is shown, then how to start it by hand.

```text
  ✘ Starting the application with Docker Compose
Error response from daemon: ... failed to bind host port 0.0.0.0:8080/tcp: address already in use
Docker Compose could not start it (exit code 1), but the project is installed.
Start it with "docker compose up --detach" once the cause is fixed.

  Ready in 38 s

    Start  docker compose up --detach
    In     shop/
```

That covers a port already in use, a Docker daemon that does not answer, an image that does not build, and containers
that do not run, or are not healthy, within the seconds of `--start-timeout` after their start. Without `docker` on the
`PATH` the layer is not added, unless you pass `--no-check`; then the start reports `"docker" could not be run`.

A layer whose health check needs longer, or a slow machine, can be given more time:

```bash
yii-installer new shop --start-timeout=300
```

## Checking the machine

`new` checks what the installer itself needs before it writes anything, and stops when something is missing. Run the
same check on its own with `check`, which lists every requirement:

```bash
yii-installer check [directory]
```

| Requirement                                                                                  | Checked when                         |
| -------------------------------------------------------------------------------------------- | ------------------------------------ |
| The `zip` extension, or `unzip` or `7z` on the path, for the bundled Composer.               | The bundled Composer runs.           |
| A directory that can be created or written.                                                  | A directory is given.                |
| The executables a layer needs (`requires-tools` of its manifest), such as `npm` or `docker`. | `new` adds the layer, after install. |

The installer keeps no list of PHP versions or extensions: each package declares the ones it needs in the `require` of
its `composer.json`, and Composer checks them against the PHP that runs it while it installs the package. A missing one
stops that Composer step, with Composer's own message and the [advice](#what-the-command-prints) that names
`--ignore-platform-req`.

`check` cannot know the tools of a layer: they are declared by the package of layers, which is not installed yet. `new`
checks them when a layer is chosen or given. With `--composer`, `new` leaves out the archive tools, because that
Composer runs on its own PHP; `--no-install` checks nothing; and `--no-check` skips the check, the tools of the layers
included.

## Bundled Composer

The installer carries Composer as a library and starts itself again to run it, so the machine needs no `composer`
executable. Composer reads its usual configuration: `COMPOSER_HOME`, `auth.json`, the cache and the `COMPOSER_*`
environment variables. Pass `--composer` to run another Composer, for example one a wrapper script configures.

## What the command writes

- `composer.json`: requires nothing; lists only the starter as an allowed scaffold provider; allows `php-forge/scaffold`
  and the Composer plugin of Yii; and carries the Yii scripts that set permissions and generate the cookie validation
  key. `minimum-stability` is `dev` with `prefer-stable`, so Composer installs a stable release where one exists and a
  development version otherwise. Then `composer require` adds the starter and the packages of layers, each without a
  version: Composer writes the constraint of the version it picked, for example `^0.1.0@dev` for a package whose only
  version is its `main` branch, and `^0.1` once `0.1.0` is released. After the questions, the packages answered with
  `none` are taken out of it, and `scaffold add` adds each chosen layer and what it requires.
- `.gitignore`: ignores `vendor/`, and the content of `runtime/` and `public/assets/`.

Everything else comes from the providers when Composer installs them and when a layer is added. Commit
`scaffold-lock.json` with the project.

## Local packages

Template developers can create a project from their checkouts of the packages instead of the released ones:

```bash
yii-installer new shop --path-repository=../starter-frontend
```

Each directory becomes a Composer path repository of the project, listed before Packagist, and the other packages still
come from Packagist. A path repository keeps Composer's default behaviour: `vendor/<package>` is a symbolic link to the
checkout, so a change to the checkout reaches the project on the next `vendor/bin/scaffold sync` or Composer run. A
relative path is taken from the directory the installer runs in. A checkout on a branch other than its default one is
installed under the version of the branch it comes from, as Composer guesses it.

The project itself is always a new directory; `php-forge/scaffold` writes only inside it and never through the links.

## Upgrading an application

`upgrade` moves an existing Yii 2.0 application to Yii 22:

```bash
yii-installer upgrade [directory] [options]
```

The directory is the current one by default. The installer runs the steps, and
[`yii2-extensions/leap`](https://github.com/yii2-extensions/leap) holds the knowledge: the rewrites, the packages with
their constraints and the autoload rules all come from it.

| Option                        | Meaning                                                                                                    |
| ----------------------------- | ---------------------------------------------------------------------------------------------------------- |
| `--target=<version>`          | Yii version to upgrade to. Default: `22.0`.                                                                |
| `--yes`                       | Apply the upgrade without asking. Without a terminal, or with `-n`, nothing is applied unless it is given. |
| `--allow-dirty`               | Upgrade an application that has uncommitted changes. It must be in a git repository all the same.          |
| `--overwrite-config`          | Replace `rector.php` and `phpstan-leap.neon` when they exist.                                              |
| `--no-rector`                 | Do not rewrite the sources.                                                                                |
| `--no-composer`               | Do not raise the Composer packages nor add autoload rules.                                                 |
| `--path-repository=<path>`    | Directory of a local package, added as a Composer path repository. Repeat as needed.                       |
| `--ignore-platform-req=<req>` | Platform requirement Composer ignores. Repeat as needed.                                                   |

Nothing is written unless the directory has a `composer.json` that requires `yiisoft/yii2`, PHP is 8.3 or higher, and
the application is committed to a git repository without other changes, because git is the way to undo the upgrade.
Then:

1. `composer require --dev yii2-extensions/leap` installs the tools. They run from `vendor/bin`, or from the directory
   that the `bin-dir` or `vendor-dir` setting of the application gives; the commands in the output name it.
2. `vendor/bin/leap init` writes `rector.php` and `phpstan-leap.neon`. A file that exists is kept, and the output names
   it: Rector and PHPStan run with the configuration of the application.
3. `vendor/bin/leap check` tells what the application needs, and the command groups the findings by what happens to
   them:
   - `To fix before the upgrade`: what leap marks as blocking, such as a PHP or a database server that is too old. It
     stops the command before any source changes.
   - `Fixed by the upgrade`: the packages and autoload rules that the next steps change. They are counted, and `-v`
     lists them. With `--no-composer` they stay for you.
   - `Left for you`: everything else, failures first. A database server that cannot be reached is here, as a version
     that could not be checked, and the command goes on.
4. A dry run of Rector lists the files it would rewrite; `-v` shows the changes too. A file that Rector cannot process,
   such as one with a syntax error, stops the command with exit code `1` before any source changes, and the output names
   each one with its error. Fix the file, or add it to `withSkip()` in `rector.php`, commit and run the command again.
   When the rewrite of the next step cannot process a file, the command stops with the same exit code and list, before
   Composer raises anything. Rector writes each file as it goes, so others may be rewritten already: review them with
   `git diff`, fix the file, commit and run the command again.
5. In a terminal the command asks before it rewrites them, and "no" is the answer offered. When no file needs a rewrite
   it goes on without asking. Without `--yes`, a run that cannot ask stops here with exit code `0`: commit the changes
   so far and run the same command with `--yes`.
6. Composer raises Yii and its extensions in one update, and the autoload rules that Yii 22 needs are added to
   `composer.json`.
7. The check runs again, and PHPStan looks for code that no rewrite covers.

The closing lines tell what changed and what is left:

```text
    Left to review: 1
    - controllers/LegacyController.php:6 Reference to yii\base\InvalidParamException (use
      import): deprecated since Yii 2.0.14 in favor of yii\base\InvalidArgumentException and
      removed in Yii 22.0.

  Review needed: 1 finding and 2 NPM packages left; upgraded in 14 s

    Files  1 rewritten
    Raised yiisoft/yii2:22.0.x-dev, yiisoft/yii2-bootstrap5:22.x-dev,
           yiisoft/yii2-symfonymailer:22.x-dev, yiisoft/yii2-debug:22.x-dev,
           yiisoft/yii2-faker:22.x-dev, yiisoft/yii2-gii:22.x-dev
    Rules  app\
    NPM    npm install "bootstrap@^5.3.2" "jquery@~3.6.4"
    Alias  point @npm to node_modules of the application, in every configuration file that
           defines the alias (web, console and tests in the basic template); the check reads
           only the console one
    Option yiisoft/yii2-jquery:^1.0@dev
    Check  vendor/bin/leap check 22.0
    Next   run the tests of the application and review "git diff"
```

When leap or PHPStan ends the last step without a report, the upgrade is applied but not checked. The command shows the
error and what the other tool found, says that the last checks did not complete, names both commands in the `Check` row
and ends with the exit code of the tool that failed, or `1` when that tool gave none.

The commands to run by hand need no PHP on the machine when the installer is the binary: they start with its path and
the argument that runs a PHP script with the PHP it contains, as in
`/usr/local/bin/yii-installer __php vendor/bin/leap check 22.0`.

`Review needed`, in yellow, goes with exit code `78`. When neither a finding nor an NPM package is left the line is
`Upgraded in 14 s`, in green, and the exit code is `0`. In a terminal, long lines wrap to its width; elsewhere each one
stays whole.

The checks that need the console configuration read `config/console.php`. An application without that file, such as one
from the advanced template, is upgraded all the same: the command says that those checks did not run, and
`vendor/bin/leap check 22.0 --config=<file>` runs them with the file you name.

The command does not do the following:

- It does not run npm nor edit the configuration files. Run the command of the `NPM` row in the application, and point
  the `@npm` alias to `node_modules` as the `Alias` row says, in the configuration of the tests too; pages fail while
  the packages are missing.
- It does not install the packages of the `Option` row, which only some applications need.
- It does not run the tests of the application, its migrations or a server, and checks only the databases of the console
  configuration.
- It does not add or change scaffold layers.

## Examples

A project served by nginx, with the `soap` and `yaml` extensions in its image, Xdebug on every request, Visual Studio
Code set to listen to it; `bootstrap`, `skills` and `debug` come too, as the recommended layers no value replaces:

```bash
yii-installer new shop -n \
    --layer=yii2-framework/starter-runtime:nginx \
    --layer=yii2-framework/starter-runtime:soap \
    --layer=yii2-framework/starter-runtime:yaml \
    --layer=yii2-framework/starter-runtime:xdebug-request \
    --layer=yii2-framework/starter-runtime:vscode
```

A project with the Bootstrap 6 layer and its own package name:

```bash
yii-installer new shop --layer=yii2-framework/starter-frontend:bootstrap --name=acme/shop
```

A project with every recommended layer, from a script: Bootstrap 6, nginx with Docker Compose, the agent skills and the
debugger:

```bash
yii-installer new shop -n
cd shop
docker compose up --detach
```

The same on a machine without Docker, with user accounts, and served by PHP:

```bash
yii-installer new shop -n \
    --layer=yii2-framework/starter-runtime:none \
    --layer=yii2-framework/starter-extensions:user
cd shop
php yii serve
```

A project you want to configure before the first migration:

```bash
yii-installer new shop --no-migrate
cd shop
# edit config/params.php and config/db.php
php yii migrate
```

Then run `composer run-script post-migrate-cmd` when a layer [added that script](#after-the-migrations).

Only the project files, to install later or on another machine:

```bash
yii-installer new shop --no-install --layer=yii2-framework/starter-frontend:bootstrap
cd shop
composer require yii2-framework/starter
composer require yii2-framework/starter-frontend
vendor/bin/scaffold add yii2-framework/starter-frontend --layer=bootstrap --yes
composer update
composer run-script post-create-project-cmd
php yii migrate
```

With `--no-install` nothing is downloaded, so the recommended layers are not known yet: the commands it prints add only
the layers you name. A layer may also add a script to run [after the migrations](#after-the-migrations).

On PHP 8.6, until every requirement of Yii 22.0 allows it:

```bash
yii-installer new shop --ignore-platform-req=php
```

A RoadRunner project on a host PHP without the `sockets` extension, which only the container needs:

```bash
yii-installer new shop -n --layer=yii2-framework/starter-runtime:road-runner --ignore-platform-req=ext-sockets
```

## Exit codes

| Code  | Meaning                                                                                                                                                                                                                                                                                                                                                                                                    |
| ----- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `0`   | Every requested step succeeded. The exit code of `php yii serve`, when the command [starts](#starting-the-application) it, does not change it.                                                                                                                                                                                                                                                             |
| `1`   | The directory, a `--layer` value, the name or `--start-timeout` is not valid, a requirement is not met, the starter does not list a given package or its `layers.json` cannot be read, a package does not declare the given layer or its manifest cannot be read, two given layers belong to a group that takes one, `none` is given with a layer of the only group, a tool is missing, or a write failed. |
| `75`  | The project is installed, but Docker Compose could not [start](#starting-the-application) it; the output says how to start it by hand. A step that passes on the exit code of another program, such as a `--composer` wrapper, can end with `75` too: the output names the step that failed.                                                                                                               |
| `127` | A step could not be started; check `--composer` and `--php` when you pass them.                                                                                                                                                                                                                                                                                                                            |
| other | The exit code of the step that failed. Its command is named in the output; `2` from Composer means its requirements could not be resolved.                                                                                                                                                                                                                                                                 |

These are the codes of `new`. `upgrade` has its own:

| Code  | Meaning                                                                                                                     |
| ----- | --------------------------------------------------------------------------------------------------------------------------- |
| `0`   | The application is upgraded and nothing is left, or the run stopped before applying anything because nobody confirmed it.   |
| `1`   | The application cannot be upgraded, a file could not be written, a tool printed no report, or a step failed with this code. |
| `78`  | The upgrade was applied and needs a review: a check fails, PHPStan has findings, or NPM packages are missing.               |
| `127` | A step could not be started.                                                                                                |
| other | The exit code of the step that failed. Its command is named in the output.                                                  |

When a step fails the files written so far are left in place, so you can fix the cause and run the remaining commands in
the project directory.

## Adding a layer later

The installer adds layers only when it creates a project. To add a layer to an existing one, use Composer and scaffold
as the guide of its package describes:
[`yii2-framework/starter-frontend`](https://github.com/yii2-framework/starter-frontend/blob/main/docs/installation.md)
and
[`yii2-framework/starter-runtime`](https://github.com/yii2-framework/starter-runtime/blob/main/docs/installation.md).

[Back to documentation](../README.md#documentation)
