# Usage guide

## Creating a project

```bash
yii-installer new <directory> [options]
```

The directory is created when it does not exist. An existing directory is used only when it is empty; otherwise the
command stops before it writes anything.

| Option                                 | Meaning                                                                                                       |
| -------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| `--layer=<package>:<name>`, `-l <...>` | Layer of a package of layers to add, for example `yii2-framework/starter-runtime:nginx`. One per package.     |
| `--name=<vendor/name>`                 | Composer package name of the project. Default: `app/<directory name>`.                                        |
| `--path-repository=<path>`             | Directory of a local package, added as a Composer path repository. Repeat as needed. For template developers. |
| `--composer=<path>`                    | Composer executable to run. Default: the Composer bundled with the installer.                                 |
| `--php=<path>`                         | PHP executable that runs scaffold and the migrations. Default: the PHP that runs the installer.               |
| `--ignore-platform-req=<req>`          | Platform requirement Composer ignores, passed to `composer install` and `update`. Repeat as needed.           |
| `--no-check`                           | Do not check the requirements of the machine, nor the tools of a layer.                                       |
| `--no-install`                         | Write `composer.json` and `.gitignore` and stop.                                                              |
| `--no-migrate`                         | Install the project and do not apply the database migrations.                                                 |
| `--no-open`                            | Do not open the application in the browser when the server starts.                                            |
| `--no-serve`                           | Do not start the development server when the installation ends.                                               |

## Layers

A layer is a variant of the base application that a package of layers declares in its `scaffold.json`. The installer
knows the packages, not their layers: it reads the layers, their summaries and the tools they need from each package
once Composer has installed it.

| Package                           | Axis     |
| --------------------------------- | -------- |
| `yii2-framework/starter-frontend` | Frontend |
| `yii2-framework/starter-runtime`  | Runtime  |

A project takes at most one layer of each package. `vendor/bin/scaffold add <package> --layer=<name> --yes` adds it: it
allows the package, records the layer in `extra.scaffold.layer`, writes the layer's files and adds what the layer
requires to `composer.json`; the following `composer update` installs that.

## Answering questions instead of passing options

In a terminal, `new` asks for what the command line does not give:

- the directory, when there is none; an empty answer is asked again;
- the Composer package name, when there is no `--name`; the default is the one derived from the directory;
- after the first Composer run, one question per package of layers the command line does not name with `--layer`: which
  of its layers to add, each shown with its summary, or `none`.

```bash
yii-installer new
```

A package with one layer offers it already chosen; a package with several offers `none`. When the machine lacks a tool
the chosen layer needs, such as `npm` or `docker`, the installer names it and asks again, with `none` offered.

On Linux and macOS the questions are boxed prompts: type the directory and the name, and choose a layer with the arrow
keys. On Windows they are plain questions answered by typing a line: the name of a layer, or `none`.

Nothing is asked for a value you pass, with `--no-interaction` (`-n`), or when the command does not run in a terminal,
as in a script or a CI job. There the directory is required, the name takes its default, and only the layers given with
`--layer` are added.

A terminal that shows colours also gets the "Yii 22.0" banner at the top of `new` and `check`; `--no-ansi` leaves it
out.

## What "none" does

The first Composer run installs every package the installer may ask about, because their layers are read from the
installed packages. A package answered with `none` is then taken out of `composer.json`, and the `composer update` that
follows removes it: `php-forge/scaffold` ignores a package that is not allowed, and nothing would list it, so it would
stay in the project unused. Answer `none` for every package and the project has the starter only, as with
`--no-interaction`.

A run without questions requires only the packages named with `--layer`, so without them it runs Composer once.

## What the command prints

In a terminal on Linux or macOS each step is one line: an indicator and the last line the step printed while it runs,
then a mark.

```text
  ✔ Checking the requirements
Created app/shop in "shop".
  ✔ Installing the application with Composer
  ✔ Adding the layer bootstrap
  ✔ Updating the dependencies with Composer
  ✔ Setting permissions and the cookie validation key
  ✔ Applying the database migrations
The application is ready.
  cd shop
  php yii serve
```

Without a runtime layer the command ends, in a terminal, by starting the application with `php yii serve`, which prints
its address; stop it with Ctrl+C and start it again with the same command from the project. It also opens the
application in your default browser, unless you pass `--no-open`, the session is remote (SSH) or a Linux machine has no
graphical session. Nothing is started with `--no-serve`, `--no-migrate` or `--no-interaction`, outside a terminal, or by
the binary on a machine without PHP.

A layer that writes a Docker Compose file (`compose.yaml`, or another name Compose reads) into the project changes the
last lines: the command prints how to start the containers and starts nothing.

```text
The application is ready.
  cd shop
  docker compose up --detach
Docker Compose runs it as compose.yaml describes; the installer does not start it.
```

What Composer, scaffold, npm and the migrations print is shown only for a step that fails, in full, after its `✘`. Pass
`-v` to see everything as it happens. Outside a terminal, as in a script or a CI job, and on Windows, every step prints
its own output under its title, as with `-v`.

## Checking the machine

`new` checks the machine before it writes anything, and stops when something is missing. Run the same check on its own
with `check`, which lists every requirement:

```bash
yii-installer check [directory] [--ignore-platform-req=<req>]
```

| Requirement                                                                                                        | Checked when                         |
| ------------------------------------------------------------------------------------------------------------------ | ------------------------------------ |
| PHP 8.3 or higher.                                                                                                 | The bundled Composer runs.           |
| The extensions `ctype`, `dom`, `filter`, `iconv`, `intl`, `mbstring`, `openssl`, `pdo`, `pdo_sqlite`, `tokenizer`. | The bundled Composer runs.           |
| The `zip` extension, or `unzip` or `7z` on the path.                                                               | The bundled Composer runs.           |
| A directory that can be created or written.                                                                        | A directory is given.                |
| The executables a layer needs (`requires-tools` of its manifest), such as `npm` or `docker`.                       | `new` adds the layer, after install. |

`check` cannot know the tools of a layer: they are declared by the package of layers, which is not installed yet. `new`
checks them when a layer is chosen or given.

A PHP version that some dependency does not allow yet is reported as a warning and does not stop the installation. A
requirement passed to `--ignore-platform-req` is not checked, in any form Composer accepts: `ext-intl`, `ext-*`, or
`php+` to ignore only the upper bound of the PHP version.

`check` always checks the PHP that runs the installer. Three options of `new`, which `check` does not have, change what
`new` checks: with `--composer` the PHP checks are left out, because that Composer checks its own PHP; `--no-install`
checks nothing; and `--no-check` skips the check, the tools of the layers included.

## Bundled Composer

The installer carries Composer as a library and starts itself again to run it, so the machine needs no `composer`
executable. Composer reads its usual configuration: `COMPOSER_HOME`, `auth.json`, the cache and the `COMPOSER_*`
environment variables. Pass `--composer` to run another Composer, for example one a wrapper script configures.

## What the command writes

- `composer.json`: requires `yii2-framework/starter`, `php-forge/scaffold` and the packages of layers the installer asks
  about or `--layer` names; lists only the starter as an allowed scaffold provider; allows the Composer plugins the
  starter needs; and carries the Yii scripts that set permissions and generate the cookie validation key. After the
  questions, the packages answered with `none` are taken out of it, and `scaffold add` adds each chosen layer.
- `.gitignore`: ignores `vendor/`, and the content of `runtime/` and `public/assets/`.

Everything else comes from the providers when Composer installs them and when a layer is added. Commit
`scaffold-lock.json` with the project.

## Local packages

Template developers can create a project from their checkouts of the packages instead of the released ones:

```bash
yii-installer new shop \
    --path-repository=../starter \
    --path-repository=../starter-frontend \
    --path-repository=../starter-runtime
```

Each directory becomes a Composer path repository of the project, listed before Packagist, with Composer's default
behaviour: `vendor/<package>` is a symbolic link to the checkout, so a change to the checkout reaches the project on the
next `vendor/bin/scaffold sync` or Composer run. A relative path is taken from the directory the installer runs in. A
checkout on a branch other than its default one is installed under the version of the branch it comes from, as Composer
guesses it.

The project itself is always a new directory; `php-forge/scaffold` writes only inside it and never through the links.

## Examples

A project with the Bootstrap 6 layer and its own package name:

```bash
yii-installer new shop --layer=yii2-framework/starter-frontend:bootstrap --name=acme/shop
```

A project served by nginx with Docker Compose, with Bootstrap 6, from a script:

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
composer install
vendor/bin/scaffold add yii2-framework/starter-frontend --layer=bootstrap --yes
composer update
composer run-script post-create-project-cmd
php yii migrate
```

On PHP 8.6, until every requirement of Yii 22.0 allows it:

```bash
yii-installer new shop --ignore-platform-req=php
```

## Exit codes

| Code  | Meaning                                                                                                                                                                                               |
| ----- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `0`   | Every requested step succeeded.                                                                                                                                                                       |
| `1`   | The directory, a `--layer` value or the name is not valid, a requirement is not met, a package does not declare the given layer or its manifest cannot be read, a tool is missing, or a write failed. |
| `127` | A step could not be started; check `--composer` and `--php` when you pass them.                                                                                                                       |
| other | The exit code of the step that failed. Its command is named in the output.                                                                                                                            |

When a step fails the files written so far are left in place, so you can fix the cause and run the remaining commands in
the project directory.

## Adding a layer later

The installer only creates projects. To add a layer to an existing one, use Composer and scaffold as the guide of its
package describes:
[`yii2-framework/starter-frontend`](https://github.com/yii2-framework/starter-frontend/blob/main/docs/installation.md)
and
[`yii2-framework/starter-runtime`](https://github.com/yii2-framework/starter-runtime/blob/main/docs/installation.md).

[Back to documentation](../README.md#documentation)
