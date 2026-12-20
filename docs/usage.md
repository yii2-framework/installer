# Usage guide

## Creating a project

```bash
yii-installer new <directory> [options]
```

The directory is created when it does not exist. An existing directory is used only when it is empty; otherwise the
command stops before it writes anything.

| Option                                 | Meaning                                                                                                               |
| -------------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| `--layer=<package>:<name>`, `-l <...>` | Layer of a package of layers to add, for example `yii2-framework/starter-runtime:nginx`. Repeat it for another layer. |
| `--name=<vendor/name>`                 | Composer package name of the project. Default: `app/<directory name>`.                                                |
| `--path-repository=<path>`             | Directory of a local package, added as a Composer path repository. Repeat as needed. For template developers.         |
| `--composer=<path>`                    | Composer executable to run. Default: the Composer bundled with the installer.                                         |
| `--php=<path>`                         | PHP executable that runs scaffold and the migrations. Default: the PHP that runs the installer.                       |
| `--ignore-platform-req=<req>`          | Platform requirement Composer ignores, passed to every `composer require` and `update`. Repeat as needed.             |
| `--no-check`                           | Do not check what the installer needs from the machine, nor the tools of a layer.                                     |
| `--no-install`                         | Write `composer.json` and `.gitignore` and stop.                                                                      |
| `--no-migrate`                         | Install the project and do not apply the database migrations.                                                         |
| `--no-open`                            | Do not open the application in the browser when it [starts](#starting-the-application).                               |
| `--no-serve`                           | Do not [start](#starting-the-application) the application, neither with `php yii serve` nor with Docker Compose.      |
| `--start-timeout=<seconds>`            | Seconds Docker Compose waits for the containers to [start](#starting-the-application). Default: `120`.                |

## Layers

A layer is a variant of the base application that a package of layers declares in its `scaffold.json`. The installer
knows neither the packages nor their layers: once Composer has installed `yii2-framework/starter`, it reads the packages
of layers from the starter's `layers.json`, in the order the file lists them, and once Composer has installed those, it
reads the layers, their summaries, their groups, the tools they need and the recommended ones from each package. Today
the starter lists:

| Package                           | Axis     |
| --------------------------------- | -------- |
| `yii2-framework/starter-frontend` | Frontend |
| `yii2-framework/starter-runtime`  | Runtime  |

A package can put its layers in groups, one per choice: `yii2-framework/starter-runtime` has `runtime` (the server),
`extensions` (PHP extensions for its image), `debug` (Xdebug on every request), `ide` (`vscode` or `phpstorm`) and `ai`
(`skills`, the agent skills of Yii and of the installed packages). A project takes at most one layer of each group, or
any number of a group that takes several, such as `extensions`; the layers of a package without groups, such as
`yii2-framework/starter-frontend`, form one group. `vendor/bin/scaffold add <package> --layer=<name> --yes`, with one
`--layer` per layer of the package, adds them: it allows the package, records the layers in `extra.scaffold.layer`,
writes their files and adds what they require to `composer.json`; the following `composer update` installs that.

## Answering questions instead of passing options

In a terminal, `new` asks for what the command line does not give:

- the directory, when there is none; an empty answer is asked again;
- the Composer package name, when there is no `--name`; the default is the one derived from the directory;
- once the packages of layers are installed, one question per group of each package the command line does not name with
  `--layer`, in the order the package declares them: which of its layers to add, each shown with its summary, or `none`.
  The question is titled with the name of the group (`Runtime`, `Extensions`, `IDE`, `AI`), or, for a package without
  groups, with the last word of the package name (`Frontend`); the summary of the group, when the package gives one, is
  the hint under it. Once answered, the question shows only the chosen names. A group that takes several layers is asked
  with checkboxes, and checking none is an answer. A group whose layers need a layer of another group, as the
  `extensions`, `debug` and `ide` groups need a `runtime`, is not asked when that group got none; the `ai` group needs
  none, so it is asked even then.

```bash
yii-installer new
```

The layers that the package marks with `"recommended": true` in its `scaffold.json` are offered already chosen; a group
that recommends none offers `none`, or no layer checked. When the machine lacks a tool a chosen layer needs, such as
`npm` or `docker`, the installer names it and asks again, with `none` offered.

On Linux and macOS the questions are boxed prompts: type the directory and the name, choose a layer with the arrow keys,
and check the layers of a group that takes several with the space bar. On Windows they are plain questions answered by
typing a line: the name of a layer, or `none`; for a group that takes several, the names separated by commas.

Nothing is asked for a value you pass, with `--no-interaction` (`-n`), or when the command does not run in a terminal,
as in a script or a CI job. There the directory is required, the name takes its default, and only the layers given with
`--layer` are added: only their packages are required, in the order of `layers.json`.

A package named with `--layer` is not asked about, in a terminal either: each of its groups that no value names takes
its recommended layers, or none, so `--layer=yii2-framework/starter-runtime:yaml` also adds `nginx` and `skills`.

A `--layer` value must have the form `<package>:<name>`; that is checked before anything is written. Whether the starter
lists the package is checked against its `layers.json` once the starter is installed, and whether the package declares
the layer, and whether two values name layers of one group that takes one layer, once the package is installed; each
error stops the command there, and the last names the group.

A terminal that shows colours also gets the line "Yii 22.0" at the top of `new` and `check`; `--no-ansi` leaves it out.
In a terminal at least 49 columns wide and 9 rows high a coin with "Yii" on one face and "22" on the other turns first,
for less than a second; an output that is not a terminal, such as a file or a pipe, never gets the turn.

## What "none" does

The second Composer run installs every package the installer may ask about, because their layers are read from the
installed packages. A package answered with `none` is then taken out of `composer.json`, and the `composer update` that
follows removes it: `php-forge/scaffold` ignores a package that is not allowed, and nothing would list it, so it would
stay in the project unused. A package of groups leaves only when no group got a layer. Answer `none` for every package
and the project requires the starter only, as with `--no-interaction`.

A run without questions requires only the packages named with `--layer`, so without them it runs Composer once.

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

What Composer, scaffold, npm and the migrations print is shown only for a step that fails, in full, after its `✘`. Pass
`-v` to see everything as it happens. Outside a terminal, as in a script or a CI job, and on Windows, every step prints
its own output under what it does, as with `-v`, and the same mark once it is done.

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
   that another one depends on with `condition: service_healthy`, which a layer of your own may declare, so such a start
   can take longer than the timeout. It is one more step line, which shows what Docker prints while it builds; a first
   build took 1 to 2 minutes on the machine this was written on.
2. `docker compose ps --format json` tells which port Docker published. When the containers publish exactly one TCP
   port, its address is printed and opened; with none, or several, the installer says how to list them and opens
   nothing. A port changed with a setting of the layer, such as `APP_PORT`, is the one printed.
3. The installer returns, and the containers keep running.

```text
  ✔ Database migrations applied
  ✔ Started with Docker Compose                  6 s

  Ready in 41 s

    Open   http://127.0.0.1:8080
    Stop   docker compose down
    In     shop/
```

With none, or several, the `Ports` row names `docker compose ps` instead of `Open`.

![The home page of a project created with the bootstrap, nginx, soap, yaml, vscode and skills layers, served at http://127.0.0.1:8080 by the containers the installer started](images/05-runtime.png)

The migrations run before the start, with the PHP that runs the installer, on the SQLite database in `runtime/`; the
containers mount the project and use the same file. The layers run PHP as the user and group `1000`: when `id -u` or
`id -g` prints another number, write both into a `.env` file next to `compose.yaml`, as the
[runtime guide](https://github.com/yii2-framework/starter-runtime/blob/main/docs/installation.md#3-start-the-application)
describes, and start it again.

The FrankenPHP layers count as started once the health check of their image passes, and Docker first runs it 30 seconds
after the start, so their step takes at least that long. The other layers declare no health check and count as started
once their containers run.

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

## Examples

A project served by nginx, with the `soap` and `yaml` extensions in its image, Xdebug on every request, Visual Studio
Code set to listen to it and the agent skills, the recommended layer of the `ai` group, which no value names:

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

A project served by nginx with Docker Compose, with Bootstrap 6 and the recommended agent skills, from a script:

```bash
yii-installer new shop -n \
    --layer=yii2-framework/starter-frontend:bootstrap \
    --layer=yii2-framework/starter-runtime:nginx
cd shop
docker compose up --detach
```

A project you want to configure before the first migration:

```bash
yii-installer new shop --no-migrate
cd shop
# edit config/params.php and config/db.php
php yii migrate
```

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

On PHP 8.6, until every requirement of Yii 22.0 allows it:

```bash
yii-installer new shop --ignore-platform-req=php
```

A RoadRunner project on a host PHP without the `sockets` extension, which only the container needs:

```bash
yii-installer new shop -n --layer=yii2-framework/starter-runtime:road-runner --ignore-platform-req=ext-sockets
```

## Exit codes

| Code  | Meaning                                                                                                                                                                                                                                                                                                                                                    |
| ----- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `0`   | Every requested step succeeded. The exit code of `php yii serve`, when the command [starts](#starting-the-application) it, does not change it.                                                                                                                                                                                                             |
| `1`   | The directory, a `--layer` value, the name or `--start-timeout` is not valid, a requirement is not met, the starter does not list a given package or its `layers.json` cannot be read, a package does not declare the given layer or its manifest cannot be read, two given layers belong to a group that takes one, a tool is missing, or a write failed. |
| `75`  | The project is installed, but Docker Compose could not [start](#starting-the-application) it; the output says how to start it by hand. A step that passes on the exit code of another program, such as a `--composer` wrapper, can end with `75` too: the output names the step that failed.                                                               |
| `127` | A step could not be started; check `--composer` and `--php` when you pass them.                                                                                                                                                                                                                                                                            |
| other | The exit code of the step that failed. Its command is named in the output; `2` from Composer means its requirements could not be resolved.                                                                                                                                                                                                                 |

When a step fails the files written so far are left in place, so you can fix the cause and run the remaining commands in
the project directory.

## Adding a layer later

The installer only creates projects. To add a layer to an existing one, use Composer and scaffold as the guide of its
package describes:
[`yii2-framework/starter-frontend`](https://github.com/yii2-framework/starter-frontend/blob/main/docs/installation.md)
and
[`yii2-framework/starter-runtime`](https://github.com/yii2-framework/starter-runtime/blob/main/docs/installation.md).

[Back to documentation](../README.md#documentation)
