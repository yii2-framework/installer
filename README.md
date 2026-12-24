<!-- markdownlint-disable MD041 -->
<p align="center">
    <picture>
        <source media="(prefers-color-scheme: dark)" srcset="https://www.yiiframework.com/image/design/logo/yii3_full_for_dark.svg">
        <source media="(prefers-color-scheme: light)" srcset="https://www.yiiframework.com/image/design/logo/yii3_full_for_light.svg">
        <img src="https://www.yiiframework.com/image/design/logo/yii3_full_for_light.svg" alt="Yii Framework" width="80%">
    </picture>
    <h1 align="center">Installer</h1>
    <br>
</p>
<!-- markdownlint-enable MD041 -->

<p align="center">
    <a href="https://github.com/yii2-framework/installer/actions/workflows/build.yml" target="_blank">
        <img src="https://img.shields.io/github/actions/workflow/status/yii2-framework/installer/build.yml?style=for-the-badge&label=PHPUnit&logo=github" alt="PHPUnit">
    </a>
    <a href="https://codecov.io/github/yii2-framework/installer" target="_blank">
        <img src="https://img.shields.io/codecov/c/github/yii2-framework/installer.svg?style=for-the-badge&logo=codecov&logoColor=white&label=Coverage" alt="Coverage">
    </a>
    <a href="https://dashboard.stryker-mutator.io/reports/github.com/yii2-framework/installer/main" target="_blank">
        <img src="https://img.shields.io/endpoint?style=for-the-badge&url=https%3A%2F%2Fbadge-api.stryker-mutator.io%2Fgithub.com%2Fyii2-framework%2Finstaller%2Fmain" alt="Mutation Testing">
    </a>
    <a href="https://github.com/yii2-framework/installer/actions/workflows/static.yml" target="_blank">
        <img src="https://img.shields.io/github/actions/workflow/status/yii2-framework/installer/static.yml?style=for-the-badge&label=PHPStan&logo=github" alt="PHPStan">
    </a>
</p>

<p align="center">
    <strong>Creates a Yii 22 application from <code>yii2-framework/starter</code> and the layers you choose</strong><br>
    <em>One command writes the project, installs it with Composer and applies the migrations</em>
</p>

<p align="center">
    <img src="https://raw.githubusercontent.com/yii2-framework/installer/main/docs/images/yii-installer-new.gif" alt="yii-installer new asks for the directory and the package name, installs the starter and its packages of layers, asks one question per group of layers, keeps the recommended Bootstrap and nginx layers, checks the soap and yaml extensions picks Visual Studio Code and keeps the agent skills, applies the migrations, starts the application with Docker Compose and shows its home page in the browser" width="80%">
</p>

## How it works

`yii-installer new` writes the two files a project starts from, a root `composer.json` that requires nothing yet and a
`.gitignore`, and then runs the same commands you would type, with the Composer it bundles and the PHP that runs it. It
first checks that the machine has what the installer itself needs; `yii-installer check` runs that check alone.

1. `composer require yii2-framework/starter`, which downloads [`yii2-framework/starter`][starter] and lets the
   [`php-forge/scaffold`][scaffold] plugin, which the starter requires, copy the files of the starter into the project.
2. `composer require` of the [packages of layers](#layers) that the starter lists in its `layers.json`.
3. One question per group of layers of each package, read from the package's own `scaffold.json`: which layer to add, or
   none, and checkboxes for a group that takes several layers. The layers the package marks as recommended are offered
   already chosen; without questions, as with `--no-interaction`, they are added.
4. `vendor/bin/scaffold add <package> --layer=<name> --yes` for each package with a chosen layer, with one `--layer` per
   layer, which writes the files of the layers and what they require into the project.
5. `composer update`, which installs what the layers require and removes the packages you answered "none" for.
6. `composer run-script post-create-project-cmd`, which sets the permissions of `runtime`, `public/assets` and `yii`,
   and generates the cookie validation key.
7. `php yii migrate --interactive=0`, which creates the tables of the layers that need them.
8. `composer run-script post-migrate-cmd`, only when a layer added that script to the project's `composer.json`; what it
   prints is always shown. The `user` layer creates the first administrator there and prints its password once.
9. In a terminal, the start: `docker compose up --detach --wait --wait-timeout 120` when a layer wrote a Docker Compose
   file into the project (`--start-timeout=<seconds>` changes the wait), otherwise `php yii serve`; then the application
   opens in the browser.

The installer names no version: Composer picks the newest version of each package that is compatible with what is
installed and writes its constraint into `composer.json`. Which PHP version and extensions are needed is declared by
each package and checked by Composer.

The files are yours from that moment. The installer is not a dependency of the project and leaves nothing of its own in
it.

## Quick start

Install the binary for Linux x86-64, which contains PHP and Composer:

```bash
curl -fsSL https://raw.githubusercontent.com/yii2-framework/installer/main/install.sh | sh
```

On another system, download `yii-installer.phar` from the
[latest release](https://github.com/yii2-framework/installer/releases/latest) and run it with PHP 8.3 or higher. The
[installation guide](https://github.com/yii2-framework/installer/blob/main/docs/installation.md) covers both, and
running from a clone.

Create an application:

```bash
yii-installer new my-app
```

Run `new` without arguments in a terminal and it asks for the directory and the package name, installs the starter and
its packages of layers, and then asks which layers of each package to add. Or name the layers with
`--layer=<package>:<name>`:

```bash
yii-installer new my-app --layer=yii2-framework/starter-frontend:bootstrap
```

In a script or a CI job, `--no-interaction` (`-n`) asks nothing and adds the recommended layers, which need `npm` and
`docker` on the machine. `--layer=<package>:none` declines those of a package, such as the ones that need Docker:

```bash
yii-installer new my-app -n --layer=yii2-framework/starter-runtime:none
```

The pages of the application come from a frontend layer: without one, every page answers with an error until you write
the views.

Without a runtime layer, the installer ends in a terminal by starting the application with the PHP built-in server and
prints its address. Start it again later with PHP:

```bash
cd my-app
php yii serve
```

With a runtime layer the installer starts the application with Docker Compose instead, waits until the containers run,
and prints the address Docker published for them; the containers keep running after the installer returns. The wait
after the build lasts up to two minutes; pass `--start-timeout=<seconds>` to change it. When the containers do not
start, the project stays installed, the installer says how to start it and exits with `75`. Stop and start them from the
project:

```bash
cd my-app
docker compose down
docker compose up --detach
```

The starter has no user accounts; the `user` layer adds them. To give its first administrator another username or email
address, pass `--no-migrate`, change the `account/create-admin` command of `post-migrate-cmd` in the project's
`composer.json`, and run `php yii migrate` and `composer run-script post-migrate-cmd` yourself.

Upgrade an application from Yii 2.0 to Yii 22, from its root and with everything committed to git:

```bash
cd my-old-app
yii-installer upgrade
```

It installs [`yii2-extensions/leap`](https://github.com/yii2-extensions/leap) in the application, checks the
environment, asks before it rewrites the sources, raises the Composer packages and lists what is left to do by hand. It
exits with `78` when something is left. The
[usage guide](https://github.com/yii2-framework/installer/blob/main/docs/usage.md#upgrading-an-application) describes
each step.

## Layers

A layer ships only the files that differ from the base application. The starter lists the packages of layers in its
`layers.json`, and each package declares its layers in its `scaffold.json`, with a summary, the tools a layer needs and
the recommended one; the installer reads both from the installed packages, so a new package or layer needs no new
installer. A project takes at most one layer of each group of a package, or several of a group that takes several; the
layers of a package without groups form one group. Today the starter lists:

| Package                                           | Its layers add                                                                                                                | Layers today                                                                                                                                                    | Needs    |
| ------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------- |
| [`yii2-framework/starter-frontend`][frontend]     | Views, styles and scripts.                                                                                                    | `bootstrap`, `inertia-react`, `inertia-vue`                                                                                                                     | `npm`    |
| [`yii2-framework/starter-runtime`][runtime]       | In groups: a web server run with Docker Compose, PHP extensions for its image, Xdebug on every request, an IDE, agent skills. | `apache`, `franken-php`, `franken-php-worker`, `nginx`, `road-runner`; `memcached`, `mongodb`, `soap`, `yaml`; `xdebug-request`; `vscode`, `phpstorm`; `skills` | `docker` |
| [`yii2-framework/starter-extensions`][extensions] | Yii extensions, installed and configured.                                                                                     | `debug`, `user`                                                                                                                                                 |          |

## Documentation

- 📚 [Installation Guide](https://github.com/yii2-framework/installer/blob/main/docs/installation.md)
- 💡 [Usage Guide](https://github.com/yii2-framework/installer/blob/main/docs/usage.md)
- 🧪 [Testing Guide](https://github.com/yii2-framework/installer/blob/main/docs/testing.md)

## AI assistance

AI agents: read the [documentation index](https://yii2-framework.github.io/docs/llms.txt) and fetch the Markdown version
of a page by appending `index.md` to its URL. The
[AI agents guide](https://yii2-framework.github.io/docs/project/ai-agents/) covers skill installation, client setup and
verification.

- 🧭 [`yii2-framework` skill](https://yii2-framework.github.io/docs/guide/skills/yii2-framework/): Yii 22.0 application
  conventions.

The hosted documentation covers Yii 22.0. If it does not match the installed revision or is unavailable, use the
[repository guides](#documentation), the source PHPDoc and the [changelog](CHANGELOG.md).

## Package information

[![PHP](https://img.shields.io/badge/%3E%3D8.3-777BB4.svg?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net/releases/8.3/en.php)
[![Yii 22.0.x](https://img.shields.io/badge/22.0.x-0073AA.svg?style=for-the-badge&logo=yii&logoColor=white)](https://github.com/yiisoft/yii2/tree/22.0)

## Project status

[![PHPStan Level Max](https://img.shields.io/badge/PHPStan-Level%20Max-4F5D95.svg?style=for-the-badge&logo=github&logoColor=white)](https://github.com/yii2-framework/installer/actions/workflows/static.yml)
[![Quality](https://img.shields.io/github/actions/workflow/status/yii2-framework/installer/quality.yml?style=for-the-badge&label=Quality&logo=github)](https://github.com/yii2-framework/installer/actions/workflows/quality.yml)

## Security

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/yii2-framework/installer/badge?style=for-the-badge)](https://scorecard.dev/viewer/?uri=github.com/yii2-framework/installer)
[![Zizmor](https://img.shields.io/github/actions/workflow/status/yii2-framework/installer/security.yml?style=for-the-badge&label=Zizmor&logo=github)](https://github.com/yii2-framework/installer/actions/workflows/security.yml)

## Built with AI

[![Built with Claude Code](https://img.shields.io/badge/Built%20with-Claude%20Code-D97757.svg?style=for-the-badge&logo=claude&logoColor=white)](https://claude.com/claude-code)
[![Built with Codex](https://img.shields.io/badge/Built%20with-Codex-10A37F.svg?style=for-the-badge&logo=openaigym&logoColor=white)](https://openai.com/codex)
[![Reviewed by CodeRabbit](https://img.shields.io/badge/Reviewed%20by-CodeRabbit-FF570A.svg?style=for-the-badge&logo=coderabbit&logoColor=white)](https://www.coderabbit.ai)

## Our social networks

[![Follow on X](https://img.shields.io/badge/-Follow%20on%20X-1DA1F2.svg?style=for-the-badge&logo=x&logoColor=white&labelColor=000000)](https://x.com/Terabytesoftw)
[![Follow on Facebook](https://img.shields.io/badge/-Follow%20on%20Facebook-1877F2.svg?style=for-the-badge&logo=facebook&logoColor=white&labelColor=000000)](https://www.facebook.com/wilmer.arambula.9)
[![Join our Subreddit](https://img.shields.io/badge/-Join%20our%20Subreddit-FF4500.svg?style=for-the-badge&logo=reddit&logoColor=white&labelColor=000000)](https://www.reddit.com/r/Yii2/)
[![Join on Telegram](https://img.shields.io/badge/-Join%20on%20Telegram-26A5E4.svg?style=for-the-badge&logo=telegram&logoColor=white&labelColor=000000)](https://t.me/yii_framework_in_english)

## License

[![License](https://img.shields.io/badge/License-BSD--3--Clause-brightgreen.svg?style=for-the-badge&logo=opensourceinitiative&logoColor=white&labelColor=555555)](LICENSE)

[extensions]: https://github.com/yii2-framework/starter-extensions
[frontend]: https://github.com/yii2-framework/starter-frontend
[runtime]: https://github.com/yii2-framework/starter-runtime
[scaffold]: https://github.com/php-forge/scaffold
[starter]: https://github.com/yii2-framework/starter
