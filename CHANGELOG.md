# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [3.1.17] - Ongoing

This is an ongoing update



## [3.1.16] - 2026-12-06

This update introduce regular security updates

### Added
 - Added the `--allow-hooks` option to `ncc install`, `ncc update` and `ncc project install`. Building a project from
   a remote source runs its pre-compile and post-compile execution units, which are arbitrary commands from a third
   party; ncc now lists them and asks for confirmation first. Non-interactive sessions and `--yes` refuse them unless
   `--allow-hooks` is given

### Changed
 - Package metadata printed by `ncc inspect` and `ncc install` (assembly properties, entry points, update source,
   repository host) and signer descriptions have control characters, including ANSI escape sequences, removed so a
   package cannot rewrite the terminal
 - Credentials and query strings are removed from URLs shown in download progress and error messages
 - Requests to GitHub, GitLab, Gitea and Packagist time out after 30 seconds without connecting or receiving data,
   instead of hanging indefinitely

### Fixed
 - Tar archive extraction refuses entries with absolute, drive-letter or `..` paths that would be written outside the
   destination directory, and no longer applies setuid, setgid or sticky bits from the archive
 - Package downloads only follow HTTP and HTTPS redirects, no longer save a 4xx/5xx error page as the package and abort
   stalled transfers
 - GitLab tag archive lookups no longer follow redirects, which resent the `Private-Token` header to any host the
   redirect pointed to



## [3.1.15] - 2026-11-18

This update introduces a small fix

### Fixed
- The `frankenphp` build type built PHP with spc's default configuration paths (`/usr/local/etc/php` and its `conf.d`),
  the paths of the official PHP Docker images, so building in such an image (including ncc's own) failed spc's
  sanity check: the binary loaded the image's extension `.ini` files and warned that it cannot load them. Binaries
  look in `/etc/frankenphp` and `/etc/frankenphp/php.d` instead, configurable with the new `php_ini_path` and
  `php_ini_scan_dir` options



## [3.1.14] - 2026-11-18

This update focuses on running Composer packages and tools such as PHPUnit through ncc, and adds the `ncc update`
and `ncc autoremove` commands

### Added
 - Added the `ncc update` command, it checks the update source of every installed package and installs the latest
   version of the packages that have a newer one, after listing them and asking for confirmation (`--yes` skips it).
   Previous versions stay installed
 - Added the `ncc autoremove` command, it uninstalls old versions of installed packages, keeping the latest version and
   the versions other installed packages depend on, after listing them and asking for confirmation (`--yes` skips it)
 - Added the `autoload_files` build configuration property and package header entry: the files are executed whenever
   the package is imported (after its dependencies). The Composer converter fills it from `autoload.files`, so global
   functions such as PHPUnit's `assertTrue()` and polyfills are available
 - Added the `composer_bin` execution unit property. Composer bins are always packaged and exit with `0` unless the
   script calls `exit()`, like Composer's bin proxies
 - PHP execution units get `$argv`, `$argc` and `$GLOBALS['_composer_autoload_path']`. The latter points to an autoload
   file on disk that loads ncc and imports the package, so it also works in child PHP processes (PHPUnit's process
   isolation and PHPT tests). Installed executable packages get it as `<package>.autoload.php`
 - Added a `Composer\InstalledVersions` fallback backed by ncc, used only when no real Composer installation provides it
 - `ncc exec` accepts a bare `--` as an alternative to `--args`
 - The `frankenphp` build type builds incrementally: when PHP was already built in the working directory with the same
   PHP version, extensions, libraries, libc and spc binary, only FrankenPHP is relinked instead of running spc's
   doctor, download and PHP build again. It falls back to a full build if the relink fails. The new `incremental`
   option disables it (enabled by default on Linux, opt-in on macOS)
 - The class map of installed packages is stored in their cache file, so statically linking a dependency no longer
   tokenizes all of its components on every build. Packages installed by older versions of ncc get it on first use
   when their cache file is writable

### Changed
 - Arguments after `--args` (or `--`) are no longer parsed by ncc. Previously, eg; `phpunit --version` or `phpunit -h`
   run through an ncc launcher were handled as ncc's own options, and other arguments could select a different command
 - Composer conversion:
   - The assembly is named after the package instead of the vendor (`sebastian/diff` is `diff`, it was `sebastian`)
   - An execution unit is created for every `bin` instead of only the first one, and each bin gets its own launcher
     named after it (uninstalling removes all of them)
   - The package root is the source path (it was the first autoload root, eg; `src`), so code that reaches files of
     its package relative to `__DIR__` works and non-PHP files such as PHPUnit's XML schemas are packaged
   - `vendor/`, the build outputs, `archive.exclude` and `export-ignore` paths are excluded from the package
   - Dependency versions are no longer resolved twice
   - Development dependencies that can't be found on Packagist (eg; `yaml/yaml-test-suite`) are only logged at debug
     level instead of showing an error and a warning
 - Building:
   - Included components naming an existing file or directory outside the source path are included from the project
     path (previously they were silently ignored), and included components naming an existing file are included even
     when an exclusion pattern matches them
   - Files outside the source path are stored under their path relative to the project path instead of their file
     name, which could collide, and their classes are added to the autoloader
   - The autoloader only maps classes of packaged components, previously classes of excluded files in the source path
     were mapped to files missing from the package
   - Statically linked dependencies are loaded through their package cache
   - The `frankenphp` build type only downloads the PHP and FrankenPHP sources when the cached sources don't match the
     requested versions, previously the PHP source was downloaded on every build
   - Builds sharing a `frankenphp` working directory wait for each other instead of overwriting each other's files
 - Installing:
   - Unsigned packages built from source during the installation (including converted Composer packages) are
     installed without a warning, since a locally compiled package can't carry the author's signature. Prebuilt
     unsigned packages still show the deprecation warning
   - The installation status (resolving, installing, dependencies, verified signatures) is shown as the message of a
     single progress bar instead of a line for every step, and log warnings and errors no longer break the bar's line
 - The progress bar moves smoothly: terminals that support it draw eighth blocks (8 steps per character), while the
   Linux text console, non-UTF-8 locales and the legacy Windows console draw a connected line (`━╸─`). The remaining
   part of the bar is dimmed when colors are enabled
 - The package cache version is now 5, older cache files are regenerated

### Fixed
 - The `addIncludedComponent`, `addExcludedComponent`, `addIncludedResource` and `addExcludedResource` methods of build
   configurations never added anything, so the include and exclude patterns added by the Composer converter (including
   `exclude-from-classmap`) had no effect
 - Uninstalling an old version of a package removed its launchers while a newer version was still installed, launchers
   are now only removed with the last installed version
 - Composer bin scripts outside the source path (such as `phpunit`) could not find their `vendor/autoload.php`, PHPUnit
   failed with "You need to set up the project dependencies using Composer"
 - PHPUnit's XML configuration migration failed because its `schema/` directory was not packaged
 - Packages bundling a `.phar` archive (Composer tools such as PHPStan, whose bin loads a `.phar` next to it) failed
   with "unable to open phar for reading", because PHP can only open phar archives from the filesystem. Such packages
   are now always installed as an optimized installation; packages without one (installed by an older version of ncc
   or executed from a package file) are extracted to a per-user temporary directory when imported
 - Projects whose source path is `.` or contains a symbolic link stored every component under its file name
 - The fallback class parser of the `ncc` build type reset the namespace after the first class of a file with a
   non-bracketed namespace, so the following classes were mapped without their namespace (the parser is now shared
   with the `phar` build type, which was not affected)
 - Duplicate source resources were counted twice when calculating the build number
 - The `frankenphp` build type re-downloads a cached spc binary that doesn't work (eg; an interrupted download) and
   aborts stalled downloads instead of hanging
 - `ncc project install` reported every dependency that didn't fail as installed, even when it already was, and didn't
   count transitive dependencies. It now lists the packages that were actually installed and how many dependencies
   were already installed
 - `ncc update` printed an error, a warning and a stack trace for every source it tried of a package whose repository
   could not be queried. Repository clients no longer log errors they throw, `AbstractRepository::getAll()` logs
   unavailable sources at verbose level without the stack trace and resolves the latest release only once, and
   `ncc update` ends with a summary of the packages it checked, the packages it could not check (with the reason),
   the packages it updated and the packages that failed to update (with the reason)
 - The installer registered the `n64` and `codeberg` repositories as `github` repositories, but both are Gitea/Forgejo
   instances, so every request to them failed with 404 Not Found. They are now registered as `gitea` repositories,
   existing installations can fix them with `ncc repo add --overwrite --name n64 --type gitea --host git.n64.cc` and
   `ncc repo add --overwrite --name codeberg --type gitea --host codeberg.org`
 - Packages converted from Composer had no update source, so `ncc update` never checked them. The Composer converter
   now sets `<vendor>/<name>@packagist` as the update source, and packages built from a remote source whose project
   doesn't declare an update source get the source they were installed from (without the version). Packages that are
   already installed get it when they're reinstalled
 - Gitea repositories crashed with a `TypeError` when resolving a project's git source, because the repository's
   `zipball_url` (which the Gitea API doesn't return) was used instead of its `clone_url`
 - Exceeding a repository's API rate limit was reported as "403 Forbidden, insufficient scope" by GitHub repositories
   and as a generic HTTP error by the others. Repository clients now detect rate limits (HTTP 429, or 403 with
   GitHub's rate limit headers or message) and report them, including when the limit resets and, for unauthenticated
   requests, how to authenticate for a higher limit


## [3.1.13] - 2026-11-02

This update introduces several new features and improvements, and most importantly, it introduces package signing

### Added
 - Added the `--optimized` (`-O`) option to `ncc install` which also extracts the installed package to a directory next
   to it, when the package is imported the autoloader loads its classes from those files so they can be cached by
   OPcache (files included through `ncc://` are never cached by OPcache, so under php-fpm every class was compiled on
   every request), importing the package works the same way and falls back to `ncc://` if the optimized installation
   is missing or outdated, `NCC_DISABLE_OPTIMIZED` disables the use of optimized installations
 - The ncc Docker images include the `apcu` extension, and the fpm image preloads the ncc phar using `phar.cache_list`
 - Added package signing: packages can be signed with Ed25519 keys on behalf of the organization or author declared in
   their assembly, signatures are stored in an optional trailer (`A7`) after the end of the package so packages remain
   readable by older versions of ncc, and a package can carry several signatures (eg; author and organization)
 - Added the `ncc key` command to generate, list, export, import and delete passphrase-encrypted signing keys
 - Added the `ncc sign` command and the `--sign`/`--no-sign` options of `ncc build`, `ncc build` signs packages
   automatically when `NCC_SIGNING_KEY` (and `NCC_SIGNING_KEY_PASSPHRASE`) is set
 - Added the `ncc trust` command to list, add, remove and revoke the keys trusted to sign packages
 - `ncc install` and `ncc project install` verify package signatures before installing: unsigned packages are installed
   with a deprecation warning (future versions of ncc will refuse them), packages signed by a key that is not trusted
   yet prompt to trust the key (`--trust` or `NCC_TRUST=1` trusts it without prompting, non-interactive sessions install
   without trusting it), and packages that were modified after signing or are signed by a different key than the one
   trusted for their signer are refused unless `--skip-signature-check` is used
 - `ncc inspect` shows the signatures of a package and their verification status
 - The generated GitHub workflow passes the `NCC_SIGNING_KEY` and `NCC_SIGNING_KEY_PASSPHRASE` secrets to its build
   jobs, and the generated Dockerfiles accept them as optional BuildKit secrets

### Changed
 - Importing a package that is already imported by name no longer touches the filesystem
 - Importing a package from a file path now uses the package metadata cache (APCu and `.cache` files)
 - Executables compiled with the `php` build type read their package once instead of twice on startup
 - The package lock is cached in APCu (keyed by the lock file's stat fingerprint) and indexed by package name, so it
   is no longer decoded on every request under php-fpm and version lookups no longer scan every installed package
 - The ncc version and build are read from a generated `version.php` which can be cached by OPcache

### Fixed
 - Fixed APCu caching file contents of a package without regard to the package file, after a package was reinstalled
   in place (e.g. by `ncc install` from the command line, which cannot clear the APCu cache of php-fpm) the contents of
   the previous package could be served for up to an hour
 - Fixed a fatal error when an APCu error occurred while logging was disabled (`NCC_DISABLE_LOGGING`)
 - APCu is no longer used when it's loaded but disabled (`apc.enabled=0`)
 - Fixed the user-level package, repository and authentication managers being probed again on every call when the
   user location is unusable (e.g. php-fpm workers whose `HOME` is not writable), and `import()` failing with an
   exception when the home directory could not be resolved (e.g. php-fpm with `clear_env`)
 - Fixed `Runtime::getPackagePath()` crashing when running as root and the package is not installed
 - Fixed install options being lost when they were parsed a second time, `ncc project install --reinstall` and
   dependency installations treated any enabled option as `--skip-repositories`
 - Fixed `--force-symlink` being ignored by `ncc install`
 - Fixed `PackageManager::install()` always skipping the already-installed check and emitting a warning when the
   `no-symlink` option was not given
 - Uninstalling a package now also removes its `.cache` file
 - Extracting a package refuses entries whose paths would escape the output directory
 - Fixed relative file paths not being detected by the command-line interface when ncc runs as a phar (e.g.
   `ncc install foo.ncc` was treated as a remote package source), the phar extension resolves relative paths passed
   to `is_file()`/`file_exists()` against the phar archive, all path arguments (`install`, `inspect`, `extract`,
   `project create`, `project convert` and `project stubs`) are now resolved against the current working directory
 - Fixed `ncc extract --output` and `ncc project stubs --output` failing when the output directory did not exist yet
 - Removed leftover debug code from the `install` command that wrote to `/tmp/ncc_debug.log` on every run
 - Fixed `StreamWrapper` not recognising directories inside packages, `is_dir()` and `file_exists()` now work on
   directories, the package root (`ncc://package.name/`) is reported as a directory, `readdir()`/`scandir()` no
   longer append a trailing slash to directory names (which caused `RecursiveDirectoryIterator` to skip
   subdirectories) and `opendir()` now fails for files and paths that do not exist
 - Fixed `Runtime::import()` crashing when given a `PackageReader` instance, and made it register defined constants,
   statically linked dependencies and dependencies the same way as importing by name or path
 - Fixed a PHP warning and deprecation when a build configuration does not specify a `type`
 - Unknown authentication types now throw an `InvalidArgumentException` instead of a `ValueError`
 - Fixed `PackageReader` reading one byte past the end of a package whose last section is a collection (execution
   units, components or resources), the end offset of the package is now exact so exported packages no longer include
   a stray byte of any data that follows the package

### Changed
 - Migrated `phpunit.xml` to the PHPUnit 13 configuration schema
 - The package metadata cache format version is now 4 (it stores the package's signatures), existing `.cache` files
   are rebuilt automatically




## [3.1.12] - 2026-10-31

This update is a regular maintenance update.

### Changed
 - Updated all required dependencies to their updated versions
 - Updated the GitHub CI workflow templates to use `actions/checkout@v7`, `actions/upload-artifact@v7`,
   `actions/download-artifact@v8` and `softprops/action-gh-release@v3` (all of which run on Node 24 and require
   Actions Runner 2.327.1 or later), and PHPUnit `13.4` instead of `11.3`



## [3.1.11] - 2026-10-22

This update introduces runtime performance improvements and bug fixes, introduces mandatory security updates for
`CVE-2026-109618` and `CVE-2026-109619`. 

### Added
 - Added the `frankenphp` build type which compiles a project into a standalone native executable powered by
   FrankenPHP, the binary embeds the PHP interpreter, the ncc runtime and the compiled package and can run the
   project's `entry_point` (`php-cli main.php`) and `web_entry_point` (`php-server`), the binary is built using
   static-php-cli which is downloaded on demand

### Changed
 - Improved autoloader performance by precomputing a lowercase class map for case-insensitive lookups instead of
   scanning every mapped class on each miss
 - Package cache validation now checks a stat-based file fingerprint (inode, size, mtime, ctime) first and only falls
   back to computing the SHA-1 of the package file when the fingerprint does not match, this applies to both the APCu
   and the on-disk cache
 - Bumped the package cache format version to `3`, existing `.cache` files are ignored until the package is reinstalled
 - Package cache files are now generated from the installed package file rather than the source file
 - `StreamWrapper` now looks up the requested package directly instead of rebuilding the list of imported packages on
   every stream operation
 - `StreamWrapper` now caches the decompressed size of resources in compressed packages to avoid decompressing the
   same resource twice when stat'ing and then reading it
 - `StreamWrapper` now reuses the data decompressed while stat'ing a resource in a compressed package when the same
   resource is opened next (e.g. `file_exists()` followed by `require`), instead of decompressing it again
 - `LogLib2` now checks the log level before creating an event, so filtered out log calls no longer capture a full
   backtrace, this greatly reduces the overhead of debug/verbose logging in ncc and `fslib` when those levels are
   not enabled
 - APCu content cache keys are only computed when APCu is available, and the package file path hash is computed once
   per `PackageReader`
 - `PackageReader` now reads entry names in a single call instead of byte by byte, and scans for the package signature
   in 64KB chunks instead of 126 byte chunks
 - Updated the dependencies `LogLib2` (1.0.7), `Symfony/Process` (8.1.9), `Symfony/Yaml` (8.1.9), `Composer/Semver`
   (3.5.1) and `random_compat` (9.99.100)
 - ncc now requires PHP 8.4.1 or later (required by `Symfony/Process` and `Symfony/Yaml` 8), the installer refuses to
   install ncc on older versions of PHP
 - The installer warns when the installed version of PHP has known security vulnerabilities
 - The Docker images can be rebuilt manually from GitHub Actions and always pull the latest PHP base image

### Fixed
 - Fixed a misplaced parenthesis in `Runtime::getSystemAuthenticationManager()` which caused the write access check
   to be performed on an invalid path
 - Fixed `PackageReader` reading size prefixes in machine byte order while `PackageWriter` writes them in
   little-endian, which would break reading packages on big-endian systems
 - Fixed `PackageReader` looping indefinitely when reading an entry name from a truncated or corrupted package, a
   `RuntimeException` is now thrown instead



## [3.1.10] - 2026-07-21

This update introduces critical bug fixes related to compilation

### Fixed
 - Added exception handling for the ApcuCache layer if for whatever reason the APCU is available but APCU operations
   fail during runtime
 - Added stage to refresh files after running pre compilation stages



## [3.1.9] - 2026-07-16

This update introduces bug fixes related to compilation stages

### Fixed
 - Corrected execution unit handling to use arrays and improved error handling for missing units.
 - Corrected build command to use `build` method and added exception handling for `OperationException`.
 - Corrected `DockerUpdate.php` to use `build` method instead of `compile`.
 - Corrected execution unit runner to handle missing required files and improve error handling.
 - Corrected `InstallCommand.php` to use `build` method instead of `compile`.



## [3.1.8] - 2026-07-16

Refactored validation logic for `pre_compile`, `post_compile`, `pre_install`, and `post_install` properties to support
single strings or arrays of strings.



## [3.1.7] - 2026-07-14

This update introduces a minor bug fix to the APCU cache layer


## [3.1.6] - 2026-07-14

This update introduces a new apcu cache layer, updated dependencies and a bug fix

### Added
 - Added APCU Cache layer, this can be disabled with `NCC_DISABLE_APCU`, when the `apcu` extension is available for usage,
   ncc can cache important runtime information to the apcu to improve runtime speed especially in web environments.

### Changed
 - Updated dependencies `deprecation-contracts`, `fslib`, `LogLib2` and `semver`

### Fixed
 - Fixed issue where `project stubs` would not generate stubs for child-dependencies, now the command will resolve 
   transitive dependencies



## [3.1.5] - 2026-07-13

This update introduces some minor improvements and changes to the project

### Changed
 - WebTemplate now includes `WEBSOCKET` as one of the acceptable request methods in the `index.phtml` template
   as a websocket demo has already been introduced

### Fixed
 - postCompile() now calls getPostCompile() instead of getPostInstall()
 - getPostCompile() now returns $this->postCompile instead of $this->preCompile
 - getReleases() now catches OperationException (including 403) instead of propagating it, and returns an empty array.
   The downstream callers already handle this correctly



## [3.1.4] - 2026-05-30

This update introduces some minor improvements and changes to the project

### Changed
 - Update Bootstrap template to place 404.phtml and 500.phtml in WebApplication directory
 - Refactor template paths and add WebSocket handling in index.phtml.tpl
 - Refactor error template paths to use WebApplication directory
 - Refactor GitHub CI templates to use `ghcr.io/nosial/ncc:latest` as the base image and remove unnecessary dependency
   installations

### Removed
 - Removed the installation of the APCU extension from the Web template as DynamicalWeb's image already includes it


## [3.1.3] - 2026-05-28

This update introduces some minor improvements and changes to the project

### Changed
 - Updated index.phtml in the web template to include a websocket connection handler
 - Changed default initial version to 1.0.0 for new projects

### Fixed
 - Fixed issue where ncc would not import the latest package correctly if multiple versions of the same package is installed

### Removed
 - Removed deprecated use of sections in the web templates



## [3.1.2] - 2026-05-27

This update introduces changes to the template generate

### Changed
 - Changed all Dockerfile templates to use a base pre-built image for better performance and reliability, this simplifies
   the generated Dockerfile and reduces the number of files needed to be generated for the Docker templates.

### Added
 - Added a new `docker-fpm`/`dockerfile-fpm` template for generating Dockerfiles for PHP-FPM based projects

### Removed
 - Removed nginx, supervisord and docker-entrypoint templates as they are no longer needed with the new Dockerfile templates
   and already covered by the base images


## [3.1.1] - 2026-05-26

This update introduces a minor fix

### Fixed
 - Removed deprecated used of `curl_close`



## [3.1.0] - 2026-05-26

This update introduces support for php 8.5, making the minimum required version becoming php 8.2


## [3.0.13] - 2026-05-25

### Fixed

 - Fixed issue where .ncc files would not be resolved correctly using the `ncc install` command

## [3.0.12] - 2026-05-25

This update introduces a new build template for web development using DynamicalWeb

### Added
 - Added a new dynamic template option to `--generate` where template repositories may now include a `template.yml` file
   in the root of their distributed templates that can be used to apply to a DynamicalWeb template using 
   `ncc project --generate=nosial/liquid-elegance=1.0.0.berry-light-horizontal@github` to apply a template from a
   repository to the existing project.

### Changed
 - The `ncc project create` command now supports the `--generate` parameter that works the same as `ncc project --generate`
   but applied during project creation.
 - PackageSource now supports a new property called 'variant' which allows for a variant to be defined for instance
   `<organization>/<repository>:<variant>=<version>@<source>` which can be used to define different variants
   of the same package.

### Removed
 - Removed the bootstrap integrity check from the Bootstrap template



## [3.0.11] - 2026-02-23

This update introduces a performance improvement

### Changed
 - Add PackageCacheData class for caching parsed NCC package metadata



## [3.0.10] - 2026-02-19

This update introduces a bug fix

### Fixed
 - Fixed issue where ncc would fail to install packages from remote repositories such as Github when the rate limit
   is exceeded, this should usually fall back to using `git` to get around the rate limit but the resolution of the
   git repository uses the API. This is now fixed by assuming the git repository URL if all else fails



## [3.0.9] - 2025-02-15

This update introduces new build features and runtime API methods

### Changed
 - The package Header now includes a new `options` property which contains the options defined in the build
   configuration for the package, this can be omitted by using `include_options` with `false` as an option
   for the target build configuration.

### Added
 - Added method `getImportedPackage(string $packageName): ?PackageReader` to `\ncc\Runtime` class to allow for
   retrieving imported packages during runtime, this only works if the package is already imported.
 - Added method `getImportedPackageOptions(string $packageName): array` to `\ncc\Runtime` class to retreive the options
   that was defined in the build configuration during compilation for the imported package.



## [3.0.8] - 2026-02-13

This Update introduces general bug fixes and improvements

### Fixed
 - Fixed issue where `ncc install -p=<package>` would not work because the `-p` flag wasn't being checked.
 - Fixed MakefileGenerator to use the correct flags when using `rm` for the cleanup step
 - Fixed usage of --skip-dependencies in `ncc install` command, this flag is now properly checked and will skip
   installing dependencies when used.



## [3.0.7] - 2026-02-08

This update introduces a minor bug fix

### Fixed
 - Fixed path resolving issue where when pointing to paths without the real path existing, ncc would fail to resolve the path.


## [3.0.6] - 2026-01-23

This update introduces critical bug fixes and changes

### Added
 - Added new global option `--simplified`, `-s` which enables simplified output mode for commands that support it,
   this mode reduces the amount of output generated by ncc to only essential information, useful for scripting and
   automation or integration with other tools.
 - Added a new project & build configuration property called 'extensions' which defines the required PHP extensions
   needed for the project to run, during installation ncc will check if the extensions are installed and enabled. This
   check can be skipped by using the `--skip-extensions` option when installing the project.

### Changed
 - Updated dependency `fslib`
 - Updated dependency `Process`
 - Updated dependency `deprecation-contracts`
 - Updated Template IO calls to use builtin `file_get_contents` for compatibility with Phar builds

### Fixed
 - Fixed various IO related issues with file operations


## [3.0.5] - 2026-01-17

This update introduces regular bug fixes, a new command and some major changes related to IO operations for better
safety.

### Added
 - Added new command `ncc project docker-update` which updates a running Docker container with the latest compiled
   package, useful for live-testing changes without rebuilding or restarting the container. (Experimental)
 - Added dependency `fslib`

### Changed
 - Replaced builtin IO operations to use `fslib` instead
 - Updated dependency `depreaction-contracts`
 - Updated dependency `loglib2`
 - Updated dependency `optslib`
 - Updated dependency `Process`

### Removed
 - Removed builtin `IO` class in favor for `fslib` to handle filesystem operations.
 - Removed builtin `IOException`
 - Removed unused dependency `PHP-Parser`



## [3.0.4] - 2025-01-08

This update introduces new templates and improvements

### Added
 - Added web template, generate it using `ncc project --generate=web`
 - Added command-line template, generate it using `ncc project --generate=cli`

### Changed
 - Dockerfiles now checks for the build configuration `web_release`, otherwise it falls back to the default build
   configuration.
 - Refactored the ApplyTemplate command to handle exceptions in a better way.



## [3.0.3] - 2026-01-07

This update introduces new fixes and changes

### Added
 - Added support to register symlinks of executable packages if installing under a system scope, this step can be
   skipped by using `--no-symlink`, if a symlink already exists it can be overwritten using `--force-symlink`, ncc keeps
   track of the symlinks it registers so it doesn't overwrite any existing symlinks unless `--force-symlink` is used.
 - Added new command `ncc project stubs` which generates a `vendor` and `autoload.php` stubs for the project to allow
   IDEs to index the dependencies of the project for better code completion and static analysis. This is designed to
   work simiarly to how Composer generates its autoload files.
 - Added docker template, generate it using `ncc project --generate=docker`
 - Added optional `NCC_DISABLE_LOGGING` for php's defined constants or as a environment variable to disable all logging
   in ncc, this is useful for production/debuging environments where ncc logging events are not desired.

### Changed
 - Updated `\ncc\Classes\IO::writeFile()` to create the parent directory if it does not exist when writing a file
 - Refactored CLI help menus

### Fixed
 - Fixed issue in CI where dependencies are not installed before building the project, additionally fixed issue where
   the `-y` argument is missing causing dependencies to not be installed
 - Fixed issue where ncc's runtime would fail when it can't create the home user directory, in such cases for example
   when running under `www-data`, ncc would instead fail silently and depend on the system's scope instead.

### Removed
 - Removed the shebang from the Makefile ncc.phar target



## [3.0.2] - 2026-01-05

This update introduces minor bug fixes and improvements

### Changed
 - ncc now supports installing packages using `ncc --install=<package-name>` which will install the package the same way
   as `ncc install --package=<package-name>` does.

### Fixed
 - Fixed issue where `--reinstall` is not respected when installing local packages using `ncc install --local=<path-to-package>`



## [3.0.1] - 2026-01-05

### Added
 - Added template support for projects
 - Added `phpunit` template, generate it using `ncc project --generate=phpunit`
 - Added `phpdoc` template, generate it using `ncc project --generate=phpdoc`
 - Added `makefile` template, generate it using `ncc project --generate=makefile`
 - Added `github-ci` template, generate it using `ncc project --generate=github-ci`

### Changed
 - Made the parameter `$recusrive` in \ncc\Classes\IO::rm optional, by default it's set to true

### Fixed
 - Fixed project detection to not convert ncc project formats and instead just attempt to compile them



## [3.0.0] - 2026-01-02

This update introduces a complete new rewrite of the Nosial Code Compiler with a different focus and better
maintainability of the project

### Added
 - Added the ability to build ncc in a self-contained php archive (phar)
 - Added legacy project conversion tool to convert ncc 1.* & 2.* projects to ncc 3.* format
 - Added the ability to compile `php` packages, where ncc is embedded into a file with a executable php header
 - Added the ability to compile `phar` packages

### Changed
 - Changed the ncc package structure, ncc v3+ Will no longer be compatible with ncc 1.* & 2.* package structure versions
   the project must be rebuilt
 - Refactored the CLI entirely
 - Changed the project structure format
 - Changed the project structure file format from JSON to YAML
 - Refactored Makefile to handle a more clean approach into handling dependencies and avoiding conflicts, the Makefile can
   now build the dependencies that ncc would require from the git submodules of the repository. 
 - Streamlined the command-line interface to be more simple, with commands to manage/operate different parts of ncc instead
   commands having many sub-commands instead. For instance instead of `ncc project build` it's instead `ncc build`, instead
   of `ncc package list` it's simply just `ncc list`, see the command-line help menu for more information, older commands
   and arguments will no longer work with ncc 3.0+

### Removed
 - Removed build requirements such as `phpab` and `phive`, the project can now be independently built using `pal`
   (PHP Autoloader)
 - Removed "runners" and other build tools for every other language except for PHP, for running code/commands that isn't
   PHP related, execution units has been refactored allow executing both PHP and SYSTEM commands/actions
 - Removed the internal logging in favor for `LogLib2` which can now independently be built with the project
 - Removed gitea repository `nocturn9x` git.nocturn9x.space because it's no longer maintained
 - Removed gitea repository `martinvlba` git.martinvlba.eu because it's no longer maintained
 - Removed gitea repository `kuny` git.it-kuny.ch because it's no longer maintained



## [2.1.8] - 2025-03-17

This update introduces a temporary fix

### Fixed
 - (Temporary) removed the ability to delete cache files because it's deleting important files that are needed.



## [2.1.7] - 2025-03-17

This update introduces a quality of life improvement

### Changed
 - Refactor variable names for consistency and clarity in ShutdownHandler and PackageWriter classes
 - Improve error handling in ShutdownHandler by logging warnings for cleanup failures

### Fixed
 - Fixed issue in ArchiveExctractor where close() may be called on a already closed resource


## [2.1.6] - 2024-10-29

This update introduces critical bug fixes

### Fixed
 - Validate package instance before checking execution policy



## [2.1.5] - 2024-10-14

This update introduces a critical bug fix



## [2.1.4] - 2024-10-13

This update introduces minor bug fixes & improvements

### Added
 - Added new constant `%DEFAULT_BUILD_CONFIGURATION%` which points to the project's default build configuration
 - Added new dynamic constant `%BUILD_OUTPUT_PATH%` which can be used as `%BUILD_OUTPUT_PATH%:release` to show the
   output path of a specific build configuration
 - Refactor CI templates to support dynamic build targets
 - Added template `phpexe` & `phpgz` for generating executable binaries and compressed executables for the project

### Changed
 - Refactor phpmake template to support dynamic build targets

### Fixed
 - ncc will now correctly handle package execution where the main unit is not defined in the package instead of
   throwing an exception.
 - Executable Compiler will now correctly create a directory if it does not exist when compiling a package using gcc



## [2.1.3] - 2024-09-27

This update introduces bug fixes

### Fixed
 - Null-pointer fix


## [2.1.2] - 2024-09-27

This update introduces bug fixes

### Added
 - Add getter methods for installation lifecycle steps
 - Added pre-install & post-install execution unit handling

### Changed
 - Updated DocStrings in PackageManager

### Fixed
 - Fixed incorrect enum usage in RepositoryMenu


## [2.1.1] - 2024-09-24

This update introduces a couple of new features and quality of life improvements

### Added
 - Added new PHP template `phpunit` for generating PhpUnit tests for the project
 - Added new PHP template `phpmake` for generating a Makefile for the project
 - Added new PHP template `phplib_full` That combines `phplib`, `phpmake` and `phpunit` templates
 - Added new PHP template `phpcli_full` That combines `phpcli`, `phplib`, `phpmake` and `phpunit` templates
 - Added new PHP template `phpci_github` that generates a Github CI workflow for the project

### Changed
 - The template `phpcli` no longer includes a Makefile, instead use `phpmake` to generate a Makefile for the project

### Fixed
 - Fixed incorrect enum usage with a logging method call.


## [2.1.0] - 2024-09-20

This update introduces a refactored code-base, code quality improvements, and better exception handling.

### Added
 - Added Test unit tests/ncc/Objects/Package/ComponentTest.php
 - Added Test unit tests/ncc/Utilities/ResolverTest.php
 - Added Test unit tests/ncc/Utilities/SecurityTest.php
 - Added Test unit tests/ncc/Utilities/ValidateTest.php
 - Add support for runtime constants

### Changed
 - Convert Versions constants to enum cases
 - Update Scopes to enum and adjust scope checks
 - Convert Runners class to enum with string cases
 - Convert RegexPatterns constants to enum cases
 - Convert ProjectTemplates constants to enum cases
 - Convert PackageStructureVersions constants to enum cases
 - Convert PackageStructure constants to enum cases
 - Convert PackageDirectory constants to enum cases
 - Convert LogLevel constants to enum cases
 - Convert FileDescriptor constants to enum cases
 - Convert ExceptionCodes constants to enum cases
 - Convert ConsoleColors constants to enum cases
 - Convert CompilerExtensions constants to enum cases
 - Convert RepositoryType constants to enum cases
 - Convert RepositoryResultType constants to enum cases
 - Convert ProjectType constants to enum cases
 - Convert HttpRequestType constants to enum cases
 - Convert ComposerStabilityTypes constants to enum cases
 - Convert ComposerPackageTypes constants to enum cases
 - Convert ComponentDataType constants to enum cases
 - Convert BuildOutputType constants to enum cases
 - Convert AuthenticationType constants to enum cases
 - Convert RuntimeConstants constants to enum cases
 - Convert InstallConstants constants to enum cases
 - Convert DateTimeConstants constants to enum cases
 - Convert BuildConstants constants to enum cases
 - Convert AssemblyConstants constants to enum cases
 - Convert ProjectOptions constants to enum cases
 - Convert InstallPackageOptions constants to enum cases
 - Convert InitializeProjectOptions constants to enum cases
 - Convert ComponentDecodeOptions constants to enum cases
 - Convert BuildConfigurationValues constants to enum cases
 - Convert BuildConfigurationOptions constants to enum cases
 - Convert CompressionOptions constants to enum cases
 - Convert PackageFlags constants to enum cases
 - Convert NccBuildFlags constants to enum cases
 - Convert ComponentFlags constants to enum cases
 - Refactor flag handling to use PackageFlags enum directly
 - Refactor checkLogLevel to correctly utilize LogLevel cases
 - Refactor code to improve readability in Resolver.php
 - Update PHP include paths in project configuration
 - Refactor logging level checks to use LogLevel enum directly
 - Refactor log level parsing with enum method
 - Refactor log level checking to enum method
 - Updated Symfony/Filesystem from version 6.3.1 to 7.1.2
 - Refactor ProjectType handling
 - Validate and enforce repository type enum usage
 - Updated Composer/Semver to 3.4.3
 - Rename 'semver' directory to 'Semver' in composer package
 - Refactor project constants handling in NccCompiler
 - Updated Symfony/Yaml to version 7.1.4
 - Updated Symfony/Uid to version 7.1.4
 - Updated Symfony/Process to version 7.1.3
 - Updated Symfony/polyfill-ctype to version 1.31.0
 - Updated Symfony/polyfill-mbstring to version 1.31.0
 - Updated Symfony/polyfill-uuid to version 1.31.0
 - Updated nikic/PhpParser to version 5.2.0

### Fixed
 - Fixed Division by zero in PackageManager
 - Fixed runner argument passing for ExecCommand

### Removed
 - Removed EncoderType enum file, unused.
 - Removed PackageStandardVersions.php
 - Removed ConstantReferences.php
 - Removed HttpStatusCodes.php
 - Removed CompilerExtensionDefaultVersions.php
 - Removed RemoteSourceType
 - Removed DependencySourceType
 - Removed BuiltinRemoteSourceType
 - Removed RuntimeImportOptions
 - Remove ComponentFileExtensions enum
 - Remove unused import and redundant scope validation method



## [2.0.3] - 2023-10-17

This update includes enhanced support for PHP statements in AST traversal, a friendly CLI Progress Bar, and fixes
related to package version searching, ncc's extension registration, and error handling in PackageManagerMenu.
The changes improve the system's efficiency, error resilience, and user experience.

### Added
 - Implemented support in the AST traversal for the PHP statements `include`, `include_once`, `require`, and
   `require_once`. These statements are transformed into function calls. With this change, ncc can correctly handle and 
   import files from system packages or direct binary package files.
 - Added new `ConsoleProgressBar` class for UI improvement, imrpoved the CLI Progress Bar inspired by
   [pacman](https://wiki.archlinux.org/title/pacman)

### Fixed
 - When finding package versions in the package lock, ncc will try to find a satisfying version rather than the exact
   version, this is to prevent[CHANGELOG.md](CHANGELOG.md) errors when the package lock contains a version that is not available in the repository.
 - Fixed issue when registering ncc's extension, when using the INSTALLER, the installation path used in the process
  appears to be incorrect, added a optional parameter to the `registerExtension` method to allow the installer to pass
  the correct installation path.
 - Add error handling for unspecified package in PackageManagerMenu



## [2.0.2] - 2023-10-13

In this new update, the software introduces a feature for importing static packages without extra dependencies and
supports pulling static versions of packages from repositories. Changes include enhanced security through an updated
fetchPackage method along with improvements in dependency imports and extension registration logic for Debian packages.
Finally, bugs related to unnecessary bundling of some build artifacts and mime type errors in ncc-package.xml have
been fixed.

### Added
 - Added support for importing static packages from the system, allowing you to install static packages onto your
   system and import them without importing additional dependencies that isn't already included in the package.
 - Added the ability to pull static versions of packages from repositories where package names ending with `-static.ncc`
   or `_static.ncc` can be pulled if you use the `--prefer-static` or `--static` option when using the `package install`
   command. Otherwise, the normal package will be installed, avoiding static versions.

### Changed
 - Updated fetchPackage method to include authentication
 - Update dependencies import in \ncc\Classes > Runtime > importFromPackage()
 - Refactor ncc extension registration logic, this also allows for debian packages to install the ncc extension
   automatically.

### Fixed
 - Fixed issue where some build artifacts are being bundled with package builds such as `output_path` and `static`
   where they should not be included in the package.
 - Corrected mistakes in `ncc-package.xml` mime type


## [2.0.1] - 2023-10-11

Added a new feature in `ProjectManager.php` that allows automatic installation of a project's dependencies. The 
`installDependencies` function eases the task of separately installing each dependency. Now, both public and private 
dependencies can be installed collectively using the 'install' command added in `ProjectMenu.php`. This functionality 
is further documented in `DOCUMENTATION.md`

### Added
 - Add functionality to install project dependencies with the new `project install` command in `ProjectMenu.php`

### Fixed
 - Correct exception message for configuration property in `\ncc\Objects\ProjectConfiguration\Build > BuildConfiguration > fromArray()`



## [2.0.0] - 2023-10-10

This update introduces major changes in the codebase, including the removal of Win32 support, and the addition of new
features. This is the Mk II of ncc, and it is a major update, so please read the changelog carefully.


### Known issues
 - `require` and `include` statements are not supported; when running a program directly, this feature will be added in
   a future update. Using these statements will result in files not being found.

### Added
 - `LICENSE.md` & `license.md` are now detected as license files in  `\ncc\Classes\ComposerExtension > ComposerSourceBuiltin > convertProject()`
 - Added new exception `PathNotFoundException` and implemented it in replacement for `DirectoryNotFoundException` and
   `FileNotFoundException` in `\ncc\Exceptions`
 - Added a new interface class `BytecodeObjectInterface` which will be used to implement object types for compiled assets
 - Added new exception `GitException` in `\ncc\Exceptions` to replace all git related exceptions
 - Added new exception `PackageException` in `\ncc\Exceptions` to replace all package related exceptions
 - Added new exception `OperationException` in `\ncc\Exceptions` to replace all generic related exceptions
 - Added a new interface class `SerializableObjectInterface` to implement serializable objects, `BytecodeObjectInterface`
   extends this interface to allow for serialization of compiled assets
 - Added a new interface class `ValidatableObjectInterface` to implement validatable objects, this method will throw a
   `ConfigurationException` if the object is not valid or a `NotSupportedException` if the object contains methods that
   are not supported by the current version of ncc or project.
 - Added a new interface class `TemplateInterface` to implement template classes
 - Added new template PhpCliTemplate `phpcli`
 - Added new template PhpLibraryTemplate `phplib`
 - Added the ability to clean arrays in `\ncc\Utilities > Functions > cleanArray()`
 - Added the ability to compile executable binaries for php using `gcc`
 - Added support for Gitea repositories
 - Added support for Packagist repositories
 - Added a new default gitea repository `nocturn9x` git.nocturn9x.space
 - Added a new default gitea repository `martinvlba` git.martinvlba.eu
 - Added a new default gitea repository `kuny` git.it-kuny.ch
 - Added dependency `composer/semver` version 3.4.0 for composer version comparison compatibility
 - Added new class `\ncc\Classes > ArchiveExtractor` to extract multiple archive types

### Fixed
 - Fixed MITM attack vector in `\ncc\Classes > HttpClient > prepareCurl()`
 - Fixed all @throw tags in the project to use the correct exception class
 - Fixed hash comparisons to use `hash_equals` implementations to combat against Timing Attacks

### Changed
 - Corrected code-smell and code style issues in `\ncc\Classes > HttpClient`
 - Corrected code-smell and code style issues in `\ncc\Classes > BashExtension > BashRunner` 
 - Corrected code-smell and code style issues in `\ncc\Classes > ComposerExtension > ComposerSourceBuiltin`
 - Corrected code-smell and code style issues in `\ncc\Classes > GithubExtension > GithubService`
 - Corrected code-smell and code style issues in `\ncc\Classes > GitlabExtension > GitlabService`
 - Corrected code-smell and code style issues in `\ncc\Classes > NccExtension > ConstantCompiler`
 - Renamed `Abstracts` namespace to `Enums`
 - Updated class type to "final class" in `\ncc\Enums\Options > BuildConfigurationValues`
 - Updated class type to "final class" in `\ncc\Enums\Options > InitializeProjectOptions`
 - Updated class type to "final class" in `\ncc\Enums\Options > InstallPackageOptions`
 - Updated class type to "final class" in `\ncc\Enums\SpecialConstants > AssemblyConstants`
 - Updated class type to "final class" in `\ncc\Enums\SpecialConstants > BuildConstants`
 - Updated class type to "final class" in `\ncc\Enums\SpecialConstants > DateTimeConstants`
 - Updated class type to "final class" in `\ncc\Enums\SpecialConstants > InstallConstants`
 - Updated class type to "final class" in `\ncc\Enums\SpecialConstants > RuntimeConstants`
 - Updated class type to "final class" in `\ncc\Enums > AuthenticationType`
 - Updated class type to "final class" in `\ncc\Enums > CompilerExtensionDefaultVersions`
 - Updated class type to "final class" in `\ncc\Enums > CompilerExtensions`
 - Updated class type to "final class" in `\ncc\Enums > CompilerExtensionSupportedVersions`
 - Updated class type to "final class" in `\ncc\Enums > ComponentDataType`
 - Updated class type to "final class" in `\ncc\Enums > ComponentFileExtensions`
 - Updated class type to "final class" in `\ncc\Enums > ComposerPackageTypes`
 - Updated class type to "final class" in `\ncc\Enums > ComposerStabilityTypes`
 - Updated class type to "final class" in `\ncc\Enums > EncoderType`
 - Updated class type to "final class" in `\ncc\Enums > ExceptionCodes`
 - Updated class type to "final class" in `\ncc\Enums > HttpRequestType`
 - Updated class type to "final class" in `\ncc\Enums > HttpStatusCodes`
 - Updated class type to "final class" in `\ncc\Enums > LogLevel`
 - Updated class type to "final class" in `\ncc\Enums > NccBuildFlags`
 - Updated class type to "final class" in `\ncc\Enums > PackageStandardVersions`
 - Updated class type to "final class" in `\ncc\Enums > PackageStructureVersions`
 - Updated class type to "final class" in `\ncc\Enums > ProjectType`
 - Updated class type to "final class" in `\ncc\Enums > RegexPattern`
 - Updated class type to "final class" in `\ncc\Enums > RemoteSourceType`
 - Updated class type to "final class" in `\ncc\Enums > Runners`
 - Updated class type to "final class" in `\ncc\Enums > Scopes`
 - Updated class type to "final class" in `\ncc\Enums > Versions`
 - Corrected code-smell and code style issues in `src/installer/hash_check.php`
 - Corrected code-smell and code style issues in `\ncc\Managers > ProjectManager`
 - Corrected code-smell and code style issues in `\ncc\Objects\NccVersionInformation > Component`
 - Corrected code-smell and code style issues in `\ncc\Objects\Package > Component`
 - Corrected code-smell and code style issues in `\ncc\Managers > ConfigurationManager`
 - Corrected code-smell and code style issues in `\ncc\Managers > CredentialManager`
 - Refactored `\ncc\Utilities > PathFinder` to remove all Win32 references
 - Corrected code-smell and code style issues in `\ncc\Objects > ExecutionPointers`
 - Corrected code-smell and code style issues in `\ncc\Managers > ExecutionPointerManager`
 - Corrected code-smell and code style issues in `\ncc\Utilities > Functions`
 - Corrected code-smell and code style issues in `\ncc\Managers > PackageManager`
 - Corrected code-smell and code style issues in `\ncc\Utilities > IO`
 - Corrected code-smell and code style issues in `\ncc > ncc`
 - Corrected code-smell and code style issues in `\ncc\CLI > Main`
 - Corrected code-smell and code style issues in `\ncc\Objects > Package`
 - Corrected code-smell and code style issues in `\ncc\Classes\NccExtension > PackageCompiler`
 - Corrected code-smell and code style issues in `\ncc\CLI > PackageManagerMenu`
 - Corrected code-smell and code style issues in `\ncc\Classes\PhpExtension > PhpCompiler`
 - Corrected code-smell and code style issues in `\ncc\Classes\PhpExtension > PhpInstaller`
 - Corrected code-smell and code style issues in `\ncc\Classes\PhpExtension > PhpRunner`
 - Corrected code-smell and code style issues in `\ncc\Objects > ProjectConfiguraiton`
 - Corrected code-smell and code style issues in `\ncc\Managers > ProjectManager`
 - Corrected code-smell and code style issues in `\ncc\Classes\Extensions\PythonExtension > Python2Runner`
 - Corrected code-smell and code style issues in `\ncc\Classes\Extensions\PythonExtension > Python3Runner`
 - Corrected code-smell and code style issues in `\ncc\Classes\Extensions\PythonExtension > PythonRunner`
 - Corrected code-smell and code style issues in `\ncc\Interfaces > RunnerInterface`
 - Implemented interface `BytecodeObjectInterface` into `\ncc\Objects > Package`
 - Implemented interface `BytecodeObjectInterface` into `\ncc\Objects > Vault`
 - Corrected code-smell and code style issues in `\ncc\Objects > Vault`
 - Implemented interface `BytecodeObjectInterface` into `\ncc\Objects > ProjectConfiguration`
 - Implemented interface `BytecodeObjectInterface` into `\ncc\Objects > ExecutionPointers`
 - Implemented interface `BytecodeObjectInterface` into `\ncc\Objects > DefinedRemoteSource`
 - Implemented interface `BytecodeObjectInterface` into `\ncc\Objects\Vault > Entry`
 - Corrected code-smell and code style issues in `\ncc\Objects\Vault\Password > AccessToken`
 - Corrected code-smell and code style issues in `\ncc\Objects\Vault\Password > UsernamePassword`
 - Extended `PasswordInterface` with `BytecodeObjectInterface`
 - Implemented interface `BytecodeObjectInterface` into `\ncc\Objects\SymlinkDictionary > SymlinkEntry`
 - Implemented interface `BytecodeObjectInterface` into `\ncc\Objects\ProjectConfiguration > UpdateSource`
 - Implemented interface `BytecodeObjectInterface` into `\ncc\Objects\ProjectConfiguration > Project`
 - Implemented interface `BytecodeObjectInterface` into `\ncc\Objects\ProjectConfiguration > Installer`
 - Implemented interface `BytecodeObjectInterface` into `\ncc\Objects\ProjectConfiguration > ExecutionPolicy`
 - Implemented interface `BytecodeObjectInterface` into `\ncc\Objects\ProjectConfiguration > Dependecy`
 - Implemented interface `BytecodeObjectInterface` into `\ncc\Objects\ProjectConfiguration > Compiler`
 - Implemented interface `BytecodeObjectInterface` into `\ncc\Objects\ProjectConfiguration > Build`
 - Implemented interface `BytecodeObjectInterface` into `\ncc\Objects\ProjectConfiguration > Assembly`
 - Implemented interface `BytecodeObjectInterface` into `\ncc\Objects\ProjectConfiguration\UpdateSource > Repository`
 - Implemented interface `BytecodeObjectInterface` into `\ncc\Objects\ProjectConfiguration\ExecutionPolicy > Execute`
 - Implemented interface `BytecodeObjectInterface` into `\ncc\Objects\ProjectConfiguration\ExecutionPolicy > ExitHandle`
 - Implemented interface `BytecodeObjectInterface` into `\ncc\Objects\ProjectConfiguration\ExecutionPolicy > ExitHandlers`
 - Implemented interface `BytecodeObjectInterface` into `\ncc\Objects\ProjectConfiguration\Build > BuildConfiguration`
 - Updated `\ncc\Classes > GitClient > cloneRepository()` to throw `GitException` instead of `GitCloneException`
 - Updated `\ncc\Classes > GitClient > checkout()` to throw `GitException` instead of `GitCheckoutException`
 - Corrected code-smell and code style issues in `\ncc\Objects > PackageLock`
 - Corrected code-smell and code style issues in `\ncc\Classes\PhpExtension > PhpRuntime`
 - Updated class `\ncc\Objects\ProjectConfiguration > Dependency` to use method calls rather than direct property access
 - Updated class `\ncc\Objects\ProjectConfiguration\Build > BuildConfiguration` to use method calls rather than direct
   property access
 - Updated class `\ncc\Objects\ProjectConfiguration\ExecutionPolicy > Execute` to use method calls rather than direct
   property access
 - Changed all uppercase occurrences of `NCC` to `ncc` in the entire project
 - Corrected code-smell and code style issues in `\ncc\Utilities > Base64`
 - Corrected code-smell and code style issues in `\ncc\Utilities > Console`
 - Updated class `\ncc\Objects\ProjectConfiguration\ExecutionPolicy > ExitHandle` to use method calls rather than direct
   property access
 - Updated class `\ncc\Objects\ProjectConfiguration\ExecutionPolicy > ExitHandlers` to use method calls rather than 
   direct property access
 - Updated class `\ncc\Objects\ProjectConfiguration\UpdateSource > Repository` to use method calls rather than direct
   property access
 - Updated class `\ncc\Objects\ProjectConfiguration > Assembly` to use method calls rather than direct property access
 - Updated class `\ncc\Objects\ProjectConfiguration > Build` to use method calls rather than direct property access
 - Updated class `\ncc\Objects\ProjectConfiguration > Compiler` to use method calls rather than direct property access
 - Updated class `\ncc\Objects\ProjectConfiguration > ExecutionPolicy` to use method calls rather than direct property access
 - Updated class `\ncc\Objects\ProjectConfiguration > Installer` to use method calls rather than direct property access
 - Updated class `\ncc\Objects\ProjectConfiguration > Project` to use method calls rather than direct property access
 - Updated class `\ncc\Objects\ProjectConfiguration > UpdateSource` to use method calls rather than direct property access
 - Updated class `\ncc\Objects\ComposerJson > Author` to use method calls rather than direct property access and
   implemented `SerializableObjectInterface`
 - Updated class `\ncc\Objects\ComposerJson > Autoloader` to use method calls rather than direct property access and
   implemented `SerializableObjectInterface`
 - Updated class `\ncc\Objects\ComposerJson > Funding` to use method calls rather than direct property access and
   implemented `SerializableObjectInterface`
 - Updated class `\ncc\Objects\ComposerJson > NamespacePointer` to use method calls rather than direct property access
   and implemented `SerializableObjectInterface`
 - Updated class `\ncc\Objects\ComposerJson > PackageLink` to use method calls rather than direct property access and
   implemented `SerializableObjectInterface`
 - Updated class `\ncc\Objects\ComposerJson > Suggestion` to use method calls rather than direct property access and
   implemented `SerializableObjectInterface`
 - Updated class `\ncc\Objects\ComposerJson > Support` to use method calls rather than direct property access and
   implemented `SerializableObjectInterface`
 - Updated class `\ncc\Objects\ExecutionPointers > ExecutionPointer` to use method calls rather than direct property
   access and implemented `BytecodeObjectInterface`
 - Updated class `\ncc\Objects\NccVersionInformation > Component` to use method calls rather than direct property access
   and implemented `SerializableObjectInterface`
 - Updated class `\ncc\Objects\Package > Component` to use method calls rather than direct property access and
   implemented `BytecodeObjectInterface`
 - Updated class `\ncc\Objects\Package > ExecutionUnit` to use method calls rather than direct property access and
   implemented `BytecodeObjectInterface`
 - Updated class `\ncc\Objects\Package > Header` to use method calls rather than direct property access and implemented
   `BytecodeObjectInterface`
 - Updated class `\ncc\Objects\Package > Installer` to use method calls rather than direct property access and implemented
   `BytecodeObjectInterface`
 - Updated class `\ncc\Objects\Package > MagicBytes` to use method calls rather than direct property access and implemented
   `SerializableObjectInterface`
 - Updated class `\ncc\Objects\Package > Resource` to use method calls rather than direct property access and implemented
   `BytecodeObjectInterface`
 -  Updated class `\ncc\Objects\PackageLock > DependencyEntry` to use method calls rather than direct property access
    and implemented `BytecodeObjectInterface`
 - Updated class `\ncc\Objects\PackageLock > PackageEntry` to use method calls rather than direct property access
   and implemented `BytecodeObjectInterface`
 - Updated class `\ncc\Objects\PackageLock > VersionEntry` to use method calls rather than direct property access
   and implemented `BytecodeObjectInterface`
 - Updated class `\ncc\Objects\SymlinkDictionary > SymlinkEntry` to use method calls rather than direct property access
 - Updated class `\ncc\Objects\Vault\Password > AccessToken` to use method calls rather than direct property access
 - Updated class `\ncc\Objects > CliHelpSection` to use method calls rather than direct property access
 - Updated class `\ncc\Objects > ComposerJson` to use method calls rather than direct property access
 - Updated class `\ncc\Objects > ComposerLock` to use method calls rather than direct property access
 - Updated class `\ncc\Objects > DefinedRemoteSource` to use method calls rather than direct property access
 - Updated class `\ncc\Objects > HttpRequest` to use method calls rather than direct property access and implemented
   `SerializableObjectInterface`
 - Updated class `\ncc\Objects > HttpResponse` to use method calls rather than direct property access and implemented
   `SerializableObjectInterface`
 - Corrected code-smell and code style issues in `\ncc\Objects > HttpResponseCache`
 - Corrected code-smell and code style issues in `\ncc\Objects > InstallationPaths`
 - Updated class `\ncc\Objects > NccVersionInformation` to use method calls rather than direct property access and implemented
   `SerializableObjectInterface`
 - Updated class `\ncc\Objects > Package` to use method calls rather than direct property access and implemented
   `SerializableObjectInterface`
 - Updated class `\ncc\Objects > PackageLock` to use method calls rather than direct property access and implemented
   `BytecodeObjectInterface`
 - Updated class `\ncc\Objects > ProjectConfiguration` to use method calls rather than direct property access
 - Updated class `\ncc\Objects > ProjectDetectionResults` to use method calls rather than direct property access
 - Updated class `\ncc\Objects > RemotePackageInput` to use method calls rather than direct property access
 - Updated class `\ncc\Objects > RepositoryQueryResults` to use method calls rather than direct property access
 - Updated class `\ncc\Objects > Vault` to use method calls rather than direct property access
 - `\ncc\Objects\ProjectConfiguration > Compiler`: Added Public Constructor to automatically determine the minimum and
   maximum supported compiler version for the selected extension
 - `\ncc\Objects\ProjectConfiguration > Compiler > fromArray()` throws an ConfigurationException if the property `extension` is null
 - `\ncc\Objects\ProjectConfiguration > Compiler > fromArray()` throws an NotSupportedException if the `extension` uses an
   unsupported compiler extension
 - `\ncc\Objects\ProjectConfiguration > Compiler > validate()` No longer accepts `$throw_exception` and throws an 
   `ConfigurationException` or `NotSupportedException` if the validation fails, otherwise it returns `True`.
 - `\ncc\Objects\ProjectConfiguration > Project > fromArray()` Throws an `ConfigurationException` if the property `compiler` 
   is missing in the project configuration
 - `\ncc\Objects > ProjectConfiguration > fromArray()` Throws an `ConfigurationException` if the property 'project' is
   missing in the root configuration
 - `\ncc\Objects\ProjectConfiguration > Project > __construct()` now requires the parameter `$compiler`
 - `\ncc\Objects\ProjectConfiguration > Dependency > __construct()` now requires the parameters `$name`, `$source_type`,
   `$source` and `$version`
 - `\ncc\Objects\ProjectConfiguration > Dependency > fromArray()` Throws an `ConfigurationException` if the property
   `name` is missing in the dependency configuration
 - Also updated a bunch of objects in a similar fashion to the ones above, (BuildConfiguration, Execute, ExitHandle, 
   ExitHandler, Repository, Assembly, Build, Dependency, ExecutionPolicy, Installer, Project, UpdateSource) I'm not
   going to list them all here, but you can find them in the commit history.
 - Implemented a template engine and refactored the CLI menu for the Project Manager and added a new `template` command
 - Refactored the entire package structure to ncc package structure 2.0 for memory efficiency and performance
 - Refactored execution unit system to use a new execution pointer system
 - Refactored `PhpRunner` to use the new execution pointer system
 - Refactored `BashRunner` to use the new execution pointer system
 - Refactored `LuaRunner` to use the new execution pointer system
 - Refactored `PerlRunner` to use the new execution pointer system
 - Refactored `PythonRunner` to use the new execution pointer system
 - Refactored `\ncc\Objects > RemoteRepository`
 - Refactored the repository system
 - Refactored Github's repository interface
 - Refactored Gitlab's repository interface
 - Refactored SourcesMenu in the CLI to use the new repository system
 - Updated dependency `nikic/php-parser` to version 4.17.1
 - Added a simple security measure in `\ncc\Objects\Value > Entry > unlock()` to delay returns randomly when the password
   is incorrect
 - Refactored the CLI menu system to use a return exit code system
 - Updated the installer to remove unused components and installation steps
 - Updated dependency `Symfony/Filesystem` to 6.3.1
 - Updated dependency `Symfony/polyfill-ctype` to 1.28.0
 - Enforced credential storage security by applying `600` permissions to the storage file so that only the owner can
   read/write to the file, this will require root to do anything with the credential file. A password will still be
   needed to decrypt entries in the file if any entries are encrypted.
 - Updated dependency `Symfony/polyfill-mbstring` to 1.28.0
 - Updated dependency `Symfony/polyfill-uuid` to 1.28.0
 - Updated dependency `Symfony/Process` to 6.3.4
 - Updated dependency `Symfony/Uid` to 6.3.0
 - Updated dependency `Symfony/Yaml` to 6.3.3
 - Refactored ZiProto


### Removed
 - Removed `FileNotFoundException` and `DirectoryNotFoundException` from `\ncc\Exceptions`
 - Removed the use of `InvalidScopeException` across the project
 - Removed references of Win32 from the project as Windows is not going supported
 - Removed unused exception `FileNotFoundException` in `\ncc\CLI > HelpMenu`
 - Removed unused class `\ncc\Objects > SymlinkDictionary`
 - Removed unused exception `GitCloneException` in `\ncc\Exceptions` in favor of `GitException`
 - Removed unused exception `GitCheckoutException` in `\ncc\Exceptions` in favor of `GitException`
 - Removed unused exception `GithubServiceException` in `\ncc\Exceptions` in favor of `GitException`
 - Removed unused exception `GitTagsException` in `\ncc\Exceptions` in favor of `GitException`
 - Removed unused exception `GitlabServiceException` in `\ncc\Exceptions` in favor of `GitException`
 - Removed unused exception `UnsupportedArchiveException` in `\ncc\Exceptions` in favor of `ArchiveException`
 - Removed unused exception `NotImplementedException` in `\ncc\Exceptions` in favor of `NotSupportedException`
 - Removed unused exception `UnsupportedCompilerExtensionException` in `\ncc\Exceptions` in favor of `NotSupportedException`
 - Removed unused exception `UnsupportedExtensionVersionException` in `\ncc\Exceptions` (not used)
 - Removed unused exception `UnsupportedComponentTypeException` in `\ncc\Exceptions` in favor of `NotSupportedException`
 - Removed unused exception `UnsupportedPackageException` in `\ncc\Exceptions` (not used)
 - Removed unused exception `UnsupportedRemoteTypeSource` in `\ncc\Exceptions` (not used)
 - Removed unused exception `UnsupportedProjectTypeException` in `\ncc\Exceptions` (not used)
 - Removed unused exception `InvalidProjectConfigurationException` in `\ncc\Exceptions` in favor of `ConfigurationException`
 - Removed unused exception `InvalidScopeException` in `\ncc\Exceptions` in favor of `InvalidArgumentException` (standard php)
 - Removed unused exception `InvalidCredentialsEntryException` in `\ncc\Exceptions` (not used)
 - Removed unused exception `ComponentNotFoundException` in `\ncc\Exceptions` in favor of `ConfigurationException`
 - Removed unused exception `InvalidPackageNameException` in `\ncc\Exceptions` (not used)
 - Removed unused exception `InvalidVersionNumberException` in `\ncc\Exceptions` (not used)
 - Removed unused exception `InvalidProjectException` in `\ncc\Exceptions` in favor of `ConfigurationException`
 - Removed unused exception `InvalidProjectNameException` in `\ncc\Exceptions` in favor of `ConfigurationException`
 - Removed unused exception `BuildConfigurationNotFoundException` in `\ncc\Exceptions` in favor of `ConfigurationException`
 - Removed unused exception `InvalidBuildConfigurationException` in `\ncc\Exceptions` (not used)
 - Removed unused exception `InvalidPropertyValue` in `\ncc\Exceptions` in favor of `ConfigurationException`
 - Removed unused exception `InvalidVersionConfiguration` in `\ncc\Exceptions` (not used)
 - Removed unused exception `InvalidDependencyConfiguraiton` in `\ncc\Exceptions` (not used)
 - Removed unused exception `ProjectConfigurationNotFoundException` in `\ncc\Exceptions` in favor of `ConfigurationException`
 - Removed unused exception `UndefinedExecutionPolicyExpection` in `\ncc\Exceptions` in favor of `ConfigurationException`
 - Removed unused exception `InvalidExecutionPolicyName` in `\ncc\Exceptions` (not used)
 - Removed unused exception `AccessDeniedException` in `\ncc\Exceptions` in favor of `AuthenticationException`
 - Removed unused exception `HttpException` in `\ncc\Exceptions` in favor of `NetworkException`
 - Removed unused exception `ComposerDisabledException` in `\ncc\Exceptions` in favor of `ComposerException`
 - Removed unused exception `ComposerNotAvailable` in `\ncc\Exceptions` in favor of `ComposerException`
 - Removed unused exception `InternalComposerNotAvailable` in `\ncc\Exceptions` in favor of `ComposerException`
 - Removed unused exception `PackagePreperationFailedException` in `\ncc\Exceptions` in favor of `PackageException`
 - Removed unused exception `PackageParsingException` in `\ncc\Exceptions` in favor of `PackageException`
 - Removed unused exception `MissingDependencyException` in `\ncc\Exceptions` (not used)
 - Removed unused exception `PackageAlreadyInstalledException` in `\ncc\Exceptions` in favor of `PackageException`
 - Removed unused exception `PackageFetchException` in `\ncc\Exceptions` in favor of `PackageException`
 - Removed unused exception `PackageNotFoundException` in `\ncc\Exceptions` in favor of `PackageException`
 - Removed unused exception `ConstantReadonlyException` in `\ncc\Exceptions` in favor of `IntegrityException` & `\InvalidArgumentException`
 - Removed unused exception `InvalidConstantName` in `\ncc\Exceptions` in favor for `IntegrityException`
 - Removed unused exception `ComponentDecodeException` in `\ncc\Exceptions` in favor for `IntegrityException`
 - Removed unused exception `ResourceChecksumException` in `\ncc\Exceptions` in favor for `IntegrityException`
 - Removed unused exception `AutoloadGeneratorException` in `\ncc\Exceptions` in favor for `IOException`
 - Removed unused exception `SymlinkException` in `\ncc\Exceptions` in favor for `IOException`
 - Removed unused exception `PackageLockException` in `\ncc\Exceptions` in favor for `IOException`
 - Removed unused exception `UnitsNotFoundException` in `\ncc\Exceptions` (not used)
 - Removed unused exception `NoAvailableUnitsException` in `\ncc\Exceptions` in favor for `OperationException`
 - Removed unused exception `InstallationException` in `\ncc\Exceptions` in favor for `OperationException`
 - Removed all unused exceptions from the project, reduced the number of exceptions in total.
 - Removed unused `scope` property from `\ncc\Objects\ProjectConfiguration > Build`
 - Removed unused `\ncc\Objects > NccUpdateInformation`
 - Removed unused `\ncc\Objects > PhpConfiguration`
 - Removed parameter `$throw_exception` from `\ncc\Objects\ProjectConfiguration > Project > validate()`
 - Removed dependency `theseer\Autoload` in favor of ncc's own autoloader (screw you Arne Blankerts)
 - Removed runners `Python2` & `Python3` in favor of `Python`
 - Removed `\ncc\Classes\NccExtension > Runner` in favor of the new Execution Unit system
 - Removed `\ncc\Managers > ExecutionPointerManager` in favor of the new Execution Unit system
 - Removed checksum properties from Component & Resource since they are unused



## [1.0.3] - 2023-08-16

### Changed
 - Refactored `\ncc\Objects > PackageLock`
 - Updated `defuse\php-encryption` to version 2.4.0
 - Updated `\ncc\Classes > GitClient > cloneRepositor()` to clone submodules recursively by default
 - Updated `\ncc\Classes > GitClient > checkout()` to update submoudles.
 - Updated build system for Gitlab

### Fixed
 - Fixed issue in `\ncc\Managers > ExecutionPointerManager > executeUnit()` where if ttyMode is enabled in a non-tty
   environment, the process will throw an exception
   "/etc/ncc/ThirdParty/Symfony/Process/Process.php:1019 Error: TTY mode requires /dev/tty to be read/writable.", now
   ncc will display a warning if TTY mode cannot be enabled



## [1.0.2] - 2023-06-29

### Fixed
 - Fixed issue where error states are not properly handled in `ExecutionPointerManager` issue [#44](https://git.n64.cc/nosial/ncc/-/issues/44)
 - Updated \ncc\Managers > ExecutionPointerManager > executeUnit to set processes to run forever if a timeout is not set/null

### Changed
 - Updated `Symfony\Filesystem` to version 6.2.5
 - Updated `Symfony\polyfill-ctype` to version 1.27.0
 - Updated `Symfony\polyfill-mbstring` to version 1.27.0
 - Updated `Symfony\polyfill-uuid` to version 1.27.0
 - Updated `Symfony\Process` to version 6.2.5
 - Updated `Symfony\Uid` to version 6.2.5
 - Updated `Symfony\Yaml` to version 6.2.5
 - Updated `\ncc\Managers > PackageManager` to display more logging messages

### Added
 - Dockerfile for building a docker image of ncc



## [1.0.1] - 2023-02-07

### Added
 - Added file downloads progress
 - Added pass-through arguments to `composer` command, all arguments beginning with `--composer-` will be passed to the 
   `composer` command, for example `--composer-dev` will be passed as `--dev` to the `composer` command

### Fixed
 - Bug fix where resources are not decoded correctly when installing packages [#31](https://git.n64.cc/nosial/ncc/-/issues/42)
 - Fixed issue where dependency conflicts are thrown even when `--reinstall` is used
 - Properly implemented `composer.enable_internal_composer` so that warnings regarding improper configuration values are not thrown
 - Minor improvements to the CLI interface including fixing `--version`

### Changed
 - File downloads now cache the URL as a pointer to the file reducing the number of times the same file is downloaded



## [1.0.0] - 2022-01-29

### Added
 - Initial release of ncc