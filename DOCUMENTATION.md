# Nosial Code Compiler

Nosial Code Compiler (ncc) is a program written in PHP that assists with the process of compiling PHP projects into
self-contained packages, ncc designed to replace composer as a package manager while offering additional runtime
capabilities to improve the development process of php projects.

## Table of contents

<!-- TOC -->
* [Nosial Code Compiler](#nosial-code-compiler)
    * [Table of contents](#table-of-contents)
    * [Introduction](#introduction)
    * [ncc packages](#ncc-packages)
        * [Difference between ncc and phar archives](#difference-between-ncc-and-phar-archives)
        * [Package Naming Convention](#package-naming-convention)
        * [Binary Structure](#binary-structure)
            * [A0 - Start Package](#a0---start-package)
            * [A1 - Package Version](#a1---package-version)
            * [A2 - Header](#a2---header)
            * [A3 - Assembly Information](#a3---assembly-information)
            * [A4 - Execution Units](#a4---execution-units)
            * [A5 - Components](#a5---components)
            * [A6 - Resources](#a6---resources)
            * [A7 - Signatures](#a7---signatures)
            * [Compression](#compression)
        * [Reading compiled ncc packages](#reading-compiled-ncc-packages)
        * [Filesystem Permissions](#filesystem-permissions)
    * [Building ncc](#building-ncc)
        * [Producing a phar build](#producing-a-phar-build)
        * [Producing a regular build](#producing-a-regular-build)
        * [Preparing dependencies](#preparing-dependencies)
    * [Installing ncc](#installing-ncc)
    * [Runtime Environment](#runtime-environment)
        * [Modes](#modes)
        * [Stream wrapper and autoloading](#stream-wrapper-and-autoloading)
        * [Importing packages](#importing-packages)
            * [Signature](#signature)
            * [Behavior](#behavior)
            * [Version selection](#version-selection)
            * [Examples](#examples)
    * [Build Types](#build-types)
        * [ncc](#ncc)
        * [php](#php)
        * [phar](#phar)
        * [frankenphp](#frankenphp)
    * [Project Configuration](#project-configuration)
        * [Project Conversion](#project-conversion)
            * [Composer compatibility](#composer-compatibility)
        * [Creating a project from scratch](#creating-a-project-from-scratch)
        * [Macro Variables](#macro-variables)
        * [Project Structure (root)](#project-structure-root)
            * [PHP extensions (pie)](#php-extensions-pie)
        * [PackageSource Object](#packagesource-object)
        * [RepositoryConfiguration Object](#repositoryconfiguration-object)
        * [Assembly Object](#assembly-object)
        * [ExecutionUnit Object](#executionunit-object)
        * [BuildConfiguration Object](#buildconfiguration-object)
    * [Building Projects](#building-projects)
        * [Other project commands](#other-project-commands)
    * [Signing Packages](#signing-packages)
        * [Signing keys](#signing-keys)
        * [Signing a package](#signing-a-package)
        * [Signing in CI and Docker](#signing-in-ci-and-docker)
        * [Trusted keys](#trusted-keys)
    * [Repository Manager](#repository-manager)
        * [Adding a repository](#adding-a-repository)
        * [Deleting a repository](#deleting-a-repository)
        * [Listing repositories](#listing-repositories)
    * [Package Manager](#package-manager)
        * [Remote Package Format](#remote-package-format)
        * [Installing a package](#installing-a-package)
            * [Launchers](#launchers)
            * [Optimized installations](#optimized-installations)
            * [Signature verification](#signature-verification)
        * [Uninstalling a package](#uninstalling-a-package)
        * [Updating packages](#updating-packages)
        * [Removing old package versions](#removing-old-package-versions)
        * [Listing installed packages](#listing-installed-packages)
<!-- TOC -->

## Introduction

`ncc` is both a runtime extension for php and a command-line tool, upon installing ncc the `ncc` runtime environment
is made available to your PHP environment simply by using the `require 'ncc';` statement, additional global functions are
provided to allow you to import packages from ncc's package manager or directly from a ncc package file.

## ncc packages

ncc provides its own package format that can only be parsed by ncc, php does not support ncc packages natively but ncc
projects has the ability to produce a self-contained statically built phar output if needed. This part of the
documentation will explain what a ncc package is, how the internal structures work and how it's intended to be used and
it's differences between a standard php `phar` archive file.


### Difference between ncc and phar archives

ncc package files are designed to be compiled based off a ncc project configuration, a ncc project configuration dictates
properties and options of how a php project should be compiled just like how composer `composer.json` files operatate.
The major difference is how the files are read in-memory, to avoid execessive memory usage or unnecessary CPU cycles being
wasted in parsing the package, ncc packages are lazily-loaded which means only parts of the files are read initially and
everything else that's needed afterward are accessed when needed.

Unlike phar files, phar files are loaded entirely into memory which causes a very noticable delay when atttempting to
execute or include a phar file into the PHP during runtime. By eliminating the "zip" arcihve structure and simply compressing
the package contents if necessary. We access contents of the package during runtime only when needed to reduce the need to
parse the entire package, especially for cases where a project may be big and complex.


### Package Naming Convention

Package names serve as a unique identifier for packages within ncc's package manager and runtime environment, in ncc
they follow a reverse domain name notation similar to Java package naming conventions. This format helps ensure
uniqueness and clarity in package identification. A package name consists of multiple segments separated by dots (`.`),
where each segment represents a level in the namespace hierarchy. For example:

- `com.example.library`: A package named "library" under the "example" domain owned by "com".
- `org.opensource.project.module`: A package named "module" under the "project" owned by "opensource" under the "org"

For compatibility with existing packages such as composer packages, ncc converts hyphenated package names into dot
notation by replacing hyphens (`-`) with underscores (`_`). This allows for seamless integration of packages from other
ecosystems while adhering to ncc's naming conventions. For example:

- `monolog/monolog` becomes `com.monolog.monolog`
- `league/oauth2-client` becomes `com.league.oauth2_client`

### Binary Structure

The ncc package structure is a simple yet effective rules of basic structure of a binary package, essentially a ncc
package consits of multiple sections seperated by clear terminators. In this part of the documentation we're going to
refer to most of the parts of the internal package structure in a hex representation for simplicity 

Package structures are sperated by the hex value `A*`"starting from 0 until `9`, if `9` is to be exceeded, the next
letter in the alphabet is used, currently in this implementation we have not gone as far as that to have to use another
differance in it's hex values.

 - `A0` - Start Package
 - `A1` - Package Version
 - `A2` - Header
 - `A3` - Assembly Information
 - `A4` - Execution Units
 - `A5` - Components
 - `A6` - Resources
 - `A7` - Signatures (optional, follows the end of the package)

Each section contains ends in a termination byte which is `E0 E0` or `E1` for soft termination, the diffence between
the two is normal termination (`EO EO`) means the entire section is ended, which is one of the `A*` sections above,
`E1` means part of that data section is terminated, which indicates additional entries of the same section exists, this
only applies to sections such as "Execution Units", "Components" or "Resources" where more than one data entry may exist.

An ncc package's entry will always begin with `A0` followed by `4E 43 43 50 4B 47` which essentially becomes "NCCPKG"
in ASCII characters and a full terminator (`E0 E0`), this section is immediately followed by `A1` which is the package
structure version to indicate
if this is a differnet version of the package structure that the package reader must account for, the ASCII string
followed by the `A1` byte is a 4-character string indicating the version number of the package structure starting from
version `1000`, future iterations will increment this ASCII number to represnet that the package includes in-compatible
changes with the previous version.

If an ncc package is embedded into another file type while retaining the exact bytes of the ncc package structure, the
package reader will be able to locate the `A0` section and read the package normally as long as the bytes are not altered
or corrupted. This is useful in cases where a ncc package may be embedded in an executable package or even a regular php
file where __halt_compiler()__ is used to embed the ncc package at the end of the php file.

#### A0 - Start Package

The `A0` section marks the beginning of the ncc package. It contains a fixed ASCII signature that identifies the file
as a ncc package. This dictates the start of the package structure. The following bytes represent the signature,

![a0](assets/a0.png "[A0][4E 43 43 50 48 47]")

When the package reader encounters the `A0` byte (`\xA0`), it reads the next 6 bytes and verifies that they match the
ASCII string "NCCPKG" (`4E 43 43 50 4B 47`), followed by a full terminator (`E0 E0`). If the signature does not match,
the reader will throw an error indicating that the file is not a valid ncc package.


#### A1 - Package Version

The `A1` section contains the package structure version number as a 4-character ASCII string. This version number is
separate from the project version and specifically identifies which version of the binary package format is being used.

**Binary Structure:**

![a1](assets/a1.png "[A1][31 30 30 30]")

**Parsing:**
When the package reader encounters the `A1` byte (`\xA1`), it reads the next 4 bytes as an ASCII string representing
the version number, followed by a full terminator (`E0 E0`). The version starts at `1000`. This allows ncc to support future package format changes while
maintaining backwards compatibility or providing clear error messages when encountering incompatible formats.

#### A2 - Header

The `A2` section contains the package header, which stores metadata and configuration information about the package. The
header is serialized using MessagePack format for efficient binary encoding. This part of the package is never compressed
even if the package contents are compressed so that the reader can always access the header information and determine if
the rest of the package is compressed.

**Binary Structure:**

![a2](assets/a2.png "[A2][SIZE][E1][MSGPACK_DATA][E0 E0]")


**Parsing:**
1. The reader encounters the `A2` byte (`\xA2`)
2. Reads the size prefix (an 8-byte unsigned integer in little-endian byte order)
3. Expects a soft terminator (`E1` / `\xE1`)
4. Reads the MessagePack-encoded header data
5. Expects a full terminator (`E0 E0` / `\xE0\xE0`) to end the section

**Header Contents:**
The header contains:
- **flags**: Array of package flags/features
- **build_number**: Unique 8-byte identifier for this build
- **statically_linked**: Boolean indicating if dependencies are embedded
- **entry_point**: Name of the main execution unit to run
- **web_entry_point**: Entry point for web/HTTP requests
- **pre_install**: Execution unit(s) to run before installation
- **post_install**: Execution unit(s) to run after installation
- **defined_constants**: Key-value pairs of constants to define at runtime
- **dependency_references**: Array of package dependencies
- **update_source**: Source location for package updates
- **repositories**: Array of repository configurations
- **autoloader**: Class-to-file mapping for PHP autoloading
- **autoload_files**: `ncc://` paths of files executed whenever the package is imported (like Composer's
  `autoload.files`), in execution order; only present when the package has any
- **compressed**: Boolean indicating if package contents are compressed

#### A3 - Assembly Information

The `A3` section contains assembly metadata that identifies and describes the package. Like the header, it's serialized
using MessagePack format.

**Binary Structure:**

![a3](assets/a3.png "[A3][SIZE][E1][MSGPACK_DATA][E0 E0]")

**Parsing:**
1. The reader encounters the `A3` byte (`\xA3`)
2. Reads the size prefix
3. Expects a soft terminator (`E1`)
4. Reads the MessagePack-encoded assembly data
5. Expects a full terminator (`E0 E0`) to end the section

**Assembly Contents:**
The assembly section contains:
- **name**: The human-readable name of the project
- **package**: The unique package identifier (e.g., `com.example.library`)
- **version**: The semantic version number (e.g., `1.0.0`)
- **url**: Project website URL (optional)
- **license**: License identifier (e.g., `MIT`, `GPL-3.0`)
- **description**: Project description text
- **author**: Author name and contact information
- **organization**: Organization or company name
- **product**: Product name if part of a larger product line
- **copyright**: Copyright notice
- **trademark**: Trademark information

#### A4 - Execution Units

The `A4` section contains zero or more execution units. Execution units are executable components like CLI commands,
scripts, or binaries that can be invoked by name. This section supports multiple entries.

**Binary Structure:**

![a4](assets/a4.png "[A4][NAME][E1][SIZE][E1][MSGPACK_DATA][E0 E0]...[NAME][E1][SIZE][E1][MSGPACK_DATA][E0 E0]")

**Parsing:**
1. The reader encounters the `A4` byte (`\xA4`)
2. For each execution unit:
   - Reads the name string until soft terminator (`E1`)
   - Reads the size prefix
   - Expects a soft terminator (`E1`)
   - Stores the offset and size as a reference (lazy loading)
   - Skips the data and expects terminator (`E0 E0`)
3. Continues until reaching the next section marker or end of package

**Execution Unit Contents:**
Each execution unit contains:
- **name**: Unique identifier for this execution unit
- **type**: Type of executable (`php`, `web` or `system`)
- **mode**: Execution mode (`auto`, `tty` or `pty`)
- **entry**: Entry point path or command to execute
- **working_directory**: Working directory for execution
- **arguments**: Default arguments to pass
- **environment**: Environment variables to set
- **required_files**: Files that must exist for execution
- **timeout**: Maximum execution time in seconds

Execution units are lazily loaded - the reader only stores their location and size during initial parsing, and the full
data is read and deserialized from MessagePack only when specifically requested.

#### A5 - Components

The `A5` section contains the PHP source code files that make up the package. Components are the actual executable code
that gets loaded at runtime. This section supports multiple entries.

**Binary Structure:**

![a5](assets/a5.png "[A5][PATH][E1][SIZE][E1][DATA][E0 E0]...[PATH][E1][SIZE][E1][DATA][E0 E0]")

**Parsing:**
1. The reader encounters the `A5` byte (`\xA5`)
2. For each component:
   - Reads the path/name string until soft terminator (`E1`)
   - Reads the size prefix
   - Expects a soft terminator (`E1`)
   - Stores the offset and size as a reference
   - Skips the actual data and expects terminator (`E0 E0`)
3. Continues until reaching the next section marker or end of package

**Component Details:**
Components are PHP source files stored with their relative path within the package structure. The path typically follows
the package namespace structure. For example, a component for `\Library\Utils\Helper` would be stored with a
path like `com.example.library/Utils/Helper.php`.

The actual file contents may be compressed if the header's `compressed` flag is set. Components are lazily loaded to
minimize memory usage - the full file content is only read when the component is actually required by the application.

#### A6 - Resources

The `A6` section contains non-code resources like configuration files, templates, images, or any other binary data
needed by the package. This is the final section before package termination.

**Binary Structure:**

![a6](assets/a6.png "[A6][PATH][E1][SIZE][E1][DATA][E0 E0]...[PATH][E1][SIZE][E1][DATA][E0 E0]")


**Parsing:**
1. The reader encounters the `A6` byte (`\xA6`)
2. For each resource:
   - Reads the resource path string until soft terminator (`E1`)
   - Reads the size prefix
   - Expects a soft terminator (`E1`)
   - Stores the offset and size as a reference
   - Skips the data and expects terminator (`E0 E0`)
3. Continues until reaching end-of-section marker (`E0 E0`)
4. After all resources, a final terminator marks the end of the package

**Resource Details:**
Resources can be any type of file - text files, binary files, images, etc. They are stored with their full path as it
should appear when extracted or accessed. Like components, resources may be compressed if the header flag indicates
compression is enabled.

Resources are also lazily loaded for efficiency. The package reader maintains an index of resource locations and only
reads the actual data when the resource is requested by the application.

#### A7 - Signatures

The `A7` section is an optional signature trailer placed directly after the final terminator (`E0 E0`) of the package.
Everything from `A0` up to and including that final terminator is the package body, which is what signatures cover, the
trailer itself is never part of the signed data. Because the trailer follows the end of the package, versions of ncc
that do not know about signatures stop reading at the final terminator and read signed packages normally.

**Binary Structure:**

```
[A7][SIZE][E1][DATA][E0 E0]
```

`SIZE` is a little-endian 64-bit unsigned integer (the same size prefix used by the other sections) and `DATA` is a
msgpack encoded map:

| Key          | Type   | Description                                        |
|--------------|--------|----------------------------------------------------|
| `version`    | int    | The format version of the signature block, `1`     |
| `signatures` | array  | A list of signatures, see below                    |

Each signature is a map with the following keys:

| Key          | Type   | Description                                                                                 |
|--------------|--------|---------------------------------------------------------------------------------------------|
| `type`       | string | `organization` or `author`, the identity the signature is made on behalf of                 |
| `signer`     | string | The organization or author name, must equal the corresponding field of the package assembly |
| `alg`        | string | The signature algorithm, `ed25519`                                                          |
| `public_key` | binary | The 32-byte Ed25519 public key of the signer                                                |
| `digest_alg` | string | The digest algorithm, `sha512`                                                              |
| `digest`     | binary | The digest of the package body                                                              |
| `signed_at`  | int    | Unix timestamp of when the signature was made (asserted by the signer, informational)       |
| `signature`  | binary | The 64-byte Ed25519 signature                                                               |

The signed message is the ASCII string `NCC-PACKAGE-SIGNATURE-V1` followed by a null byte and the msgpack encoding of
the array `[type, signer, public_key, digest_alg, digest, signed_at]`. Including the signer and the public key in the
signed message prevents a signature from being relabelled as another identity.

A package may carry several signatures, eg; one by its author and one by its organization. Since each signature only
covers the package body, adding or replacing a signature never invalidates the others. The key ID of a public key is the
first 16 bytes of its SHA-256 hash in hexadecimal, it is displayed as a fingerprint in groups of four characters.

#### Compression

ncc packages support optional compression of the package contents (components and resources) to reduce file size, by
default this is enabled unless explicitly disabled by the build configuration. Compression is applied using the `gzdeflate` algorithm.

Note that only the contents of the package is compressed, the header and assembly sections are never compressed to
ensure that the package reader can always access the necessary metadata to interpret the package structure.

When reading a compressed package, the package reader will automatically decompress the contents on-the-fly when they
are accessed, ensuring seamless access to package files without requiring manual decompression steps.

### Reading compiled ncc packages

ncc provides a class called `\ncc\Classes\PackageReader` which can be constructed using the file path of a pre-compiled
ncc package, upon creating the object the class would have already initialized all the references to all the contents
within the package without needing to load the entirty of the package into memory, when certain parts of the package is
accessed, it is read and optionally decompressed using the active file stream on the fly.

This class makes all the content and properties of a package acessisable but none of the contents can be altered without
re-compiling the package, additionally the class provides a `extract(string $outputDirectory)` method which allows the
contents of the package to be extracted to a local directory with an autoloader pre-generated so that the extracted
package can immediately work out the box.

 > Reading compiled ncc packages is not natively supported by php, requiring ncc to read & access ncc packages.


### Filesystem Permissions

ncc has to store data in order to operate correctly, for example upon installation the installer will include default 
repositories to be made availbale out of the box, the repositories are often necessary for most if not all packages to
be installed correctly, as such ncc requires the ability to write this information to the filesystem, but among other
pieces of data that ncc needs to store this is how ncc decides where to store this data; there are two permission scopes
ncc can operate in, these are

 - User Scope
 - System Scope

A user scope is where ncc will store data in the current user's home directory, this is the default behavior of ncc, this
ensures that ncc can operate without requiring elevated permissions, this is ideal for most use-cases where ncc is being used in a
development environment or in scenarios where multiple users may be using the same system but do not have access to each other's data.

A system scope is where ncc will store data in a system-wide location, this often requires elevated permissions to write to these
locations, but everyone else can access the data stored in these locations, this is ideal for scenarios where ncc is being used in a
server environment or in scenarios where multiple users need to share the same ncc data.

These scopes are used to determine where data is written/read from, for instance, when running ncc under a normal user ncc will have
both the user and system scope accessiable but only the user scope can be written to, when using ncc as a system user (such as running
ncc with `sudo`), only the system scope is made accessiable, not the user scope. The idea is that when a user installs makes a change
under the system scope, the data would become available for every user on the system, and vice versa for user scopes where that data
is only available to that user.

Currently only the Package Manager, Authentication Manager and Repository Manager makes use of these permission scopes.

## Building ncc

The build process for ncc is streamlined using the provided [Makefile](Makefile) which automates the compilation and
packaging of ncc into a distributable phar archive. The Makefile is also responsible for generating the dependencies
located within source code files, this part of the documentation will explain how the Makefile works and how to use it
for building or contributing to ncc.

First when cloning the ncc repository, make sure to initialize the git submodules by running the following command:

```sh
git submodule update --init --recursive
```

Or to update the submodules to the latest version:

```sh
git submodule update --remote --force
```

The build process requires the following PHP extensions to be installed and enabled in your PHP environment:

 - PHP curl extension
 - PHP mbstring extension
 - PHP json
 - PHP zip extension
 - PHP msgpack extension
 - PHP tokenizer extension
 - PHP Phar extension
 - PHP ctype extension

The Makefile generally uses commonly available tools on most unix-like systems, other than that no further special
tools are required to build ncc, to build ncc simply run the following command in the root directory of the repository:

### Producing a phar build

To produce a phar build of ncc, simply run the following command:

```sh
make target/ncc.phar
```

This target will run through most of the steps of the build process to produce a clean build of ncc, the resulting
phar archive will be located at `target/ncc.phar` alongside with another file `target/install.sh` which is a simple
installation script that can be used to install ncc onto the system only requiring the `ncc.phar` file being in the
same directory as the installation script.


### Producing a regular build

Producing a regular build of ncc is the process of producing a working build of ncc as a set of php files without
packaging it into a phar archive, this is useful for testing/development purposes where a working build of ncc is needed.

To produce a regular build of ncc, simply run the following command:

```sh
make target
```

This process also generates an autoloader, to require ncc in this build mode, you would use the following statement:

```php
<?php
    require 'target/build/ncc.php';
```


### Preparing dependencies

While the build process automatically prepares dependencies when building the phar archive, you may also prepare the
dependencies manually by running the following command:

```sh
make clean dependencies
```

This process simply copies all of the required PHP dependencies from the `dependencies/` directory where the git
submodules are located to the `src/ncc/Libraries/` while refactoring the namespaces to match the ncc internal structure
as to not conflict with any other packages that may be using the same dependencies during the runtime.

[pie](https://github.com/php/pie), which ncc uses to install PHP extensions, is bundled the same way. pie itself is the
`dependencies/pie` submodule and each of its dependencies is a submodule in `dependencies/` (named `<vendor>-<package>`,
eg; `dependencies/symfony-console`) pinned to the commit recorded in pie's `composer.lock`. `symfony/process`,
`composer/semver`, `symfony/deprecation-contracts` and `symfony/polyfill-ctype` reuse ncc's own submodules. The
`PIE_PACKAGES` list in the `Makefile` maps each package to its submodule. They are exported with `git archive` (so
each repository's `export-ignore` rules leave out tests and documentation), renamed into `ncc\Libraries\pie\*` and
given their own autoloader, which ncc only loads when a PHP extension is installed. To upgrade pie, check out the new
tag in `dependencies/pie`, check out the commits from its updated `composer.lock` in each dependency's submodule, and
update `PIE_PACKAGES` and the submodules for any packages that were added or removed. The build exports each submodule
at the commit staged for it in ncc's index, so `git add` the updated submodules before building.


## Installing ncc

ncc can be installed using the provided installation script located at `target/install.sh` which is produced during
the phar build process, to install ncc simply ensure that the script and the `ncc.phar` file are in the same
and the script has executable permissions, then simply run the script with elevated permissions to install ncc in
the current system

Once the installation is complete, ncc can be accessed globally using the `ncc` command in the terminal, or within the
php environment using the `require 'ncc';` statement.

## Runtime Environment

ncc operates in two primary modes: Command-Line Interface (CLI) and Runtime. The CLI mode is intended for building,
installing and managing packages and is accessed by executing the built phar archive with the `--ncc-cli` argument.
When `require 'ncc';` is used in a PHP script, ncc initializes as a Runtime that exposes APIs to the running PHP process.

### Modes

- CLI: Use the phar build and the `--ncc-cli` flag to access commands for building, installing and managing packages.
- Runtime: Use `require 'ncc';` to enable runtime features such as autoloading, the `ncc://` stream wrapper and the `import` helper.

### Stream wrapper and autoloading

When initialized, the runtime registers the `ncc://` stream wrapper. Any package imported into the runtime becomes
accessible through that wrapper (for example, `ncc://com.example.package/`). Importing a package also registers its
autoloader so classes inside the package can be used via normal PHP `use`/`class` constructs. Package contents are
accessed lazily — file data is read only when required — which keeps memory usage low.

### Importing packages

Importing a package is done via the global helper `import`, which calls `\ncc\Runtime::import`. The import API is
flexible and designed to cover common use cases while enforcing package integrity.

#### Signature

  - `import(string $package)`: the global helper, always imports the latest installed version
  - `\ncc\Runtime::import(string|PackageReader $package, string $version = 'latest')`
  - `$package`: a path to a package file, a package name, or a `\ncc\Classes\PackageReader`
  - `$version`: optional; used only when resolving through the Package Manager, so a specific version can only be
    imported through `\ncc\Runtime::import`

#### Behavior

- If `$package` is a path to a pre-compiled ncc file on disk (for example, `build/com.example.foo.ncc`), ncc opens that
  file directly with a `PackageReader`.
- If `$package` is a package name (for example, `com.example.foo`), ncc resolves it via the Package Manager and opens
  the selected installed package, looking in the user scope first and then in the system scope.
- Importing a package also causes its declared dependencies to be imported. Missing dependencies will trigger an
  exception unless the package is statically built (dependencies embedded).
- Multiple versions of a package can be installed side-by-side, but only one version may be imported into the runtime.
  Once imported, a package remains loaded for the life of the process.

#### Version selection

- Passing a specific version (for example, `1.0.0`) instructs the Package Manager to locate that exact or a satisfying version.
- Passing `latest` selects the newest available version.
- The `$version` parameter applies only to package-manager imports, not to local file imports.

#### Examples

```php
<?php
require 'ncc';
import('com.example.foo');                         // Resolve and import the latest installed version
\ncc\Runtime::import('com.example.foo', '1.0.0');  // Import a specific version
import('build/com.example.foo.ncc');               // Import directly from a local package file
```

## Build Types

ncc supports multiple build types with's codebase architecture designed to be extensible for future build types. The
default build type is `ncc`, which produces standard ncc packages. Additional build types can be implemented as
plugins that extend the build system.

By default, the following options can be used in the build configuration's `options` property:

 - `static` (boolean): If set to true, all dependencies will be embedded into the package during the build process,
                       resulting in a self-contained package that does not require external dependencies at runtime.

### ncc

The `ncc` build type produces standard ncc packages as described in the [ncc package format](#ncc-packages). This
build type is the default and is used when no specific build type is specified in the project configuration.

This build configuration supports the following options:

 - `compression` (boolean): If set to true, the package contents (components and resources) will be compressed
                            using the `gzdeflate` algorithm to reduce file size. Default is true.
 - `compression_level` (integer): Specifies the compression level (0-9) to use when compressing package contents.
                                  Higher levels result in better compression but slightly slower build times.
                                  Default is 9.

### php

The `php` build type is a similar approach to what the `phar` build type would do, but instead of producing a phar
archive, it produces a .php file that contains executable php code as the header of the file followed by the raw bytes
of a ncc package, this allows the produced file to be executed directly by the php interpreter while still being a valid
ncc package that can be read by ncc's package reader. However, reading or using this file requires ncc to be installed.

The `php` build extends the `ncc` build so it inherits all the options from the `ncc` build type.


### phar

The `phar` build type produces a self-contained PHP Archive (phar) file that can be executed directly by the PHP
interpreter. This build type is useful for distributing built projects as a standard phar archive that can be
understood by PHP.

 > Note: To create a truly self-contained phar build of a project that doesn't require ncc to be installed, consider
         using the `static` option in the build configuration to embed all dependencies into the phar archive.

The following options are supported in the `phar` build configuration:

 - `compression` (boolean): If set to true, the phar contents will be compressed using
                            the `Phar::GZ` compression algorithm to reduce file size. Default is true.
 - `compression_level` (integer): Specifies the compression level (0-9) to use when compressing phar contents.
                                  Higher levels result in better compression but slightly slower build times.
                                  Default is 9.
 - `skip_execution`: Skips the inclusion of the self-executable logic in the phar file, resulting in a standard phar
                     archive that cannot be executed directly by PHP. Default is false but can be imported as a standard
                     phar archive.


### frankenphp

The `frankenphp` build type produces a standalone native executable that contains the PHP interpreter, the
[FrankenPHP](https://frankenphp.dev) application server (Caddy), the ncc runtime and the compiled package. The resulting
binary does not require PHP or ncc to be installed on the target system and can run the project both as a command-line
application and as a web application.

The build is performed by [static-php-cli](https://github.com/crazywhalecc/static-php-cli) (spc), which is downloaded
on demand. spc then downloads the PHP and FrankenPHP sources and compiles them, neither FrankenPHP nor spc are
distributed with ncc and Docker is not required. The project is first compiled into a regular ncc package which is then
embedded into the binary alongside the ncc runtime of the ncc installation used to build it.

 > Note: The first build can take a long time since PHP, its libraries and FrankenPHP are compiled from source, the
         downloaded sources are cached in the working directory (see the `work_dir` option) so subsequent builds are
         faster. The build environment requires a C toolchain, spc's `doctor` command is executed before every full
         build to verify the environment, enable the `auto_fix` option to let spc install what's missing. This build
         type is only supported on Linux and macOS, and the binary is built for the platform it's built on.

Builds are incremental: the application is only embedded when FrankenPHP is linked, so when the working directory
already contains a PHP build made from the same PHP version, extensions, libraries, libc, FrankenPHP version and spc
binary, ncc skips spc's doctor, download and build steps and only relinks FrankenPHP with the new application, which
takes seconds instead of minutes. Changing any of these inputs (or a different project rebuilding PHP in the same
working directory) results in a full build, as does a relink that fails. The state of the last full build is stored
in `ncc_build_state.dat` in the working directory, deleting it forces a full build.

 > Note: The working directory is shared by all projects by default and builds using it wait for each other. Since
         the working directory holds a single PHP build, projects that use different extensions or PHP versions rebuild
         PHP every time they are built after each other, give them their own `work_dir` to keep both incremental.

The `frankenphp` build extends the `ncc` build so it inherits all the options from the `ncc` build type. The project
must define an `entry_point` and/or a `web_entry_point`, and if the project has dependencies the `static` option must
be enabled since the binary cannot access packages installed on the system.

The binary is executed using FrankenPHP's commands:

```shell
# Executes the package's entry_point, the arguments are passed to the entry point
./my-app php-cli main.php [arguments...]

# Serves the package's web_entry_point (or the entry_point if no web_entry_point is defined)
./my-app php-server --listen :8080
./my-app php-server --domain example.com   # Enables HTTPS with an automatic certificate
```

The web entry point is executed the same way it would be when deployed as the `index.php` of a web server, so web
applications built with [DynamicalWeb](https://github.com/nosial/DynamicalWeb) using the `web` template can be built
with this build type without any modifications, for example:

```yaml
build_configurations:
  - name: native
    output: target/native/${ASSEMBLY.NAME}
    type: frankenphp
    options:
      static: true
      extensions: [apcu, mbstring, opcache, openssl, session, sockets, yaml]
      web_configuration: { ... } # The same web_configuration used by the web_release build configuration
```

 > Note: When the binary is executed, FrankenPHP extracts the embedded application into a temporary directory; if the
         current working directory contains a file named `main.php` it's executed instead of the embedded one.
         WebSocket routes of DynamicalWeb are not supported since FrankenPHP doesn't support WebSockets.

The following options are supported in the `frankenphp` build configuration:

 - `php_version` (string): The PHP version to build, either in `major.minor` format (eg; `8.4`, any patch release
                          of it is accepted and the one downloaded first is kept) or as an exact version (eg; `8.4.27`).
                          Default is `8.4.27`.
 - `extensions` (string|array): The PHP extensions to build into the binary, as an array or a comma separated
                                string. `ctype`, `msgpack`, `phar` and `zlib` are always included since the ncc runtime
                                requires them. Defaults to a common set of extensions (`apcu`, `bcmath`, `curl`, `dom`,
                                `fileinfo`, `filter`, `iconv`, `mbstring`, `opcache`, `openssl`, `pcntl`, `pdo`,
                                `pdo_sqlite`, `posix`, `session`, `simplexml`, `sockets`, `sodium`, `tokenizer`, `xml`,
                                `xmlreader`, `xmlwriter` and `zip`).
 - `libraries` (string|array): Additional libraries to build, passed to spc's `--with-libs` option.
 - `libc` (string): `musl` or `glibc`, the C library to link against on Linux. Default is `musl` which produces a fully
                    static binary.
 - `php_ini` (key-value): php.ini directives to embed into the binary, these are applied when running `php-server`.
 - `php_ini_path` (string): The directory the binary looks for a `php.ini` file in. Default is `/etc/frankenphp`.
 - `php_ini_scan_dir` (string): The directory the binary loads further `.ini` files from. Default is
                                `/etc/frankenphp/php.d`. Unlike spc's defaults (`/usr/local/etc/php`), these are not
                                used by the official PHP Docker images, whose extension `.ini` files a static binary
                                cannot load.
 - `caddyfile` (string): Path to a Caddyfile (relative to the project directory) to embed into the binary. Note that
                         when a Caddyfile is embedded, `php-server` uses it and ignores its command-line flags.
 - `frankenphp_version` (string): The FrankenPHP release to build, eg; `1.9.0`. Defaults to the latest release.
 - `frankenphp_source` (string): Path to a local FrankenPHP source directory to build from instead of downloading it.
 - `xcaddy_modules` (string): Additional Caddy modules to build into the binary, eg;
                              `--with github.com/dunglas/mercure/caddy`.
 - `spc` (string): Path to an existing spc binary, if not set spc is downloaded into the working directory.
 - `work_dir` (string): The working directory used by spc, defaults to `~/ncc/frankenphp` (or the temporary directory
                        when running as root).
 - `auto_fix` (boolean): Lets spc automatically install missing build dependencies. Default is false.
 - `upx` (boolean): Compresses the binary using UPX, Linux only. Default is false.
 - `debug_symbols` (boolean): Keeps debug symbols in the binary. Default is false.
 - `incremental` (boolean): Relinks FrankenPHP with the new application instead of rebuilding PHP when possible, see
                            above. Default is true on Linux and false on macOS.


## Project Configuration

PHP Projects must define a project configuration file that ncc can recognize and use to build the project, the project
configuration file can be used to define everything about the project such as it's metadata, dependency requirements,
build configurations and so forth.


### Project Conversion

to ensure compatibility ncc's command-line comes with a project conversion tool that can be used to generate a ncc
project configuration based off the detected and supported project type, currently only two other project types are
supported for the conversion process:

 - ncc v2 (project.json)
 - composer (composer.json)

Using the `ncc project convert` command while in the current directory of the project will automatically attempt to
detect and locate a project configuration file it can convert. Upon success, you will see a generated `project.yml`
file in the same directory as the detected project configuration file. This generated file should work out the box
unless there were unexpected/malformed properties in your existing project configuration.

#### Composer compatibility

Packages installed from Packagist are converted from their `composer.json` the same way. The conversion maps Composer's
properties as follows:

| Composer                              | ncc                                                                                                                                                                     |
|---------------------------------------|-------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `name` (`vendor/package-name`)        | Package `com.vendor.package_name`, assembly name `package-name`                                                                                                         |
| Package layout                        | The package root is the source path, so files keep the paths Composer installs them with (code reaching `__DIR__ . '/../schema'` works) and non-PHP files are resources |
| `autoload.psr-4`, `psr-0`, `classmap` | Classes anywhere in the packaged files are autoloaded, no mapping is needed                                                                                             |
| `autoload.exclude-from-classmap`      | Excluded components                                                                                                                                                     |
| `archive.exclude`, `export-ignore`    | Excluded components and resources (Packagist downloads already lack these), as are `vendor/` and the build outputs                                                      |
| `autoload.files`                      | `autoload_files` of every build configuration, executed whenever the package is imported (after its dependencies)                                                       |
| `bin`                                 | One `composer_bin` execution unit per bin, named after the bin's file name (like Composer's `vendor/bin`), plus `main` running the first bin as the package entry point |
| `require` / `require-dev`             | Dependencies of the project / of the `debug` build configuration; `php`, `ext-*` and virtual packages such as `composer-runtime-api` are not dependencies               |
| `require` `ext-*`                     | Required PHP extensions                                                                                                                                                 |

ncc provides the runtime environment Composer tools expect:

 - When a PHP execution unit runs, `$argv`, `$argc` and `$_SERVER['argv']` hold the script path and its arguments, and
   `$GLOBALS['_composer_autoload_path']` points to a real autoload file on disk (`<package>.autoload.php` next to the
   installed package, or a per-user temporary file when that directory is not writable). Requiring that file loads ncc
   and imports the package, so it also works in the child PHP processes some tools start, such as PHPUnit's process
   isolation and PHPT tests.
 - A `composer_bin` execution unit exits with `0` unless the script calls `exit()` itself, Composer's bin proxies ignore
   the script's return value too.
 - `Composer\InstalledVersions` is available for packages that query installed packages and versions; it reports the
   imported and installed ncc packages and is only used when no real Composer installation provides the class.
 - System-wide installations register one launcher per Composer bin (eg; `phpunit`, or `phpcs` and `phpcbf`), other
   packages get a single launcher named after their assembly (see [Launchers](#launchers)).

> Note: Code coverage of code imported from an ncc package is reported for `ncc://` paths, which do not match the
> `<source>` directories of a PHPUnit configuration.

### Creating a project from scratch

You can generate a basic project boilerplate with a configuration file provided by using the command `ncc project create`
which will generate a directory for your project.

 - `--name`: The name of the project, for example `MyLibrary`
 - `--package`: The standard package name for the project, for example `com.example.foo`
 - `--path`: Optional. The root directory of your project (not the source directory), otherwise it will default to the
             current working directory.

Once the command is executed, a directory will be created under the value of `--name` (if `--path` was not used) and
within that directory you will see a `src/` directory and a `project.yml` file which would look like this:

```yml
source: src
default_build: release
assembly:
  name: MyLibrary
  package: com.example.foo
  version: 1.0.0
build_configurations:
  -
    name: debug
    output: 'target/debug/${ASSEMBLY.PACKAGE}.ncc'
    type: ncc
    definitions:
      NCC_DEBUG: true
  -
    name: release
    output: 'target/release/${ASSEMBLY.PACKAGE}.ncc'
    type: ncc
```

### Macro Variables

ncc supports the use of macro variables in certain string properties within the project configuration file. These
macros allow for dynamic value substitution based on the project's assembly metadata. The following macros are supported:

| Macro                            | Description                                               |
|----------------------------------|-----------------------------------------------------------|
| `${d}`                           | Day of the month, 2 digits with leading zeros (01–31)     |
| `${D}`                           | Short textual day of the week (Mon–Sun)                   |
| `${j}`                           | Day of the month without leading zeros (1–31)             |
| `${l}`                           | Full textual day of the week (Sunday–Saturday)            |
| `${N}`                           | ISO 8601 numeric day of week (1 = Monday … 7 = Sunday)    |
| `${S}`                           | English ordinal suffix for day (`st`, `nd`, `rd`, `th`)   |
| `${w}`                           | Numeric day of week (0 = Sunday … 6 = Saturday)           |
| `${z}`                           | Day of the year (starting from 0)                         |
| `${W}`                           | ISO 8601 week number of year                              |
| `${F}`                           | Full month name (January–December)                        |
| `${m}`                           | Month with leading zeros (01–12)                          |
| `${M}`                           | Short month name (Jan–Dec)                                |
| `${n}`                           | Month without leading zeros (1–12)                        |
| `${t}`                           | Number of days in the given month (28–31)                 |
| `${L}`                           | Leap year flag (1 = leap year, 0 = otherwise)             |
| `${o}`                           | ISO week-numbering year (may differ from `${Y}`)          |
| `${Y}`                           | Full numeric year (4+ digits)                             |
| `${y}`                           | Two-digit year                                            |
| `${a}`                           | Ante/post meridiem lowercase (`am`/`pm`)                  |
| `${A}`                           | Ante/post meridiem uppercase (`AM`/`PM`)                  |
| `${B}`                           | Swatch Internet time (000–999)                            |
| `${g}`                           | 12-hour format without leading zeros (1–12)               |
| `${G}`                           | 24-hour format without leading zeros (0–23)               |
| `${h}`                           | 12-hour format with leading zeros (01–12)                 |
| `${H}`                           | 24-hour format with leading zeros (00–23)                 |
| `${i}`                           | Minutes with leading zeros (00–59)                        |
| `${s}`                           | Seconds with leading zeros (00–59)                        |
| `${c}`                           | ISO 8601 datetime (e.g., 2004-02-12T15:19:21)             |
| `${r}`                           | RFC 2822 formatted date (e.g., Thu, 21 Dec 2000 16:01:07) |
| `${u}`                           | Unix timestamp (seconds since Jan 1 1970)                 |
| `${CWD}`                         | Current working directory                                 |
| `${PID}`                         | Process ID                                                |
| `${UID}`                         | User ID                                                   |
| `${GID}`                         | Group ID                                                  |
| `${HOME}`                        | User home path                                            |
| `${PROJECT_PATH}`                | Project root path                                         |
| `${DEFAULT_BUILD_CONFIGURATION}` | Default build configuration name                          |
| `${SOURCE_PATH}`                 | Source directory path                                     |
| `${ASSEMBLY.NAME}`               | Assembly name                                             |
| `${ASSEMBLY.PACKAGE}`            | Assembly package identifier                               |
| `${ASSEMBLY.VERSION}`            | Assembly version                                          |
| `${ASSEMBLY.URL}`                | Assembly URL                                              |
| `${ASSEMBLY.LICENSE}`            | Assembly license                                          |
| `${ASSEMBLY.DESCRIPTION}`        | Assembly description                                      |
| `${ASSEMBLY.AUTHOR}`             | Assembly author                                           |
| `${ASSEMBLY.ORGANIZATION}`       | Assembly organization                                     |
| `${ASSEMBLY.PRODUCT}`            | Assembly product                                          |
| `${ASSEMBLY.COPYRIGHT}`          | Assembly copyright                                        |
| `${ASSEMBLY.TRADEMARK}`          | Assembly trademark                                        |
| `${COMPILE_TIMESTAMP}`           | Compilation timestamp                                     |
| `${NCC_BUILD_VERSION}`           | ncc build version identifier                              |
| `${BUILD_OUTPUT_PATH}`           | Build output path                                         |


### Project Structure (root)

The base of the project configuration structure implements the following properties

| Property Name          | Property Type                                          | Description                                                                                                                                                                                    | Required |
|------------------------|--------------------------------------------------------|------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|----------|
| `source`               | `string`                                               | The relative path of the source directory, defaults to `src`                                                                                                                                   | No       |
| `default_build`        | `string`                                               | The default build configuration to use, defaults to `release`                                                                                                                                  | No       |
| `entry_point`          | `string`                                               | The main CLI execution entrypoint for the package, this value would be the name of the execution unit                                                                                          | No       |
| `web_entry_point`      | `string`                                               | The main web execution entrypoint for the package, this value would be the name of the execution unit                                                                                          | No       |
| `update_source`        | `PackageSource(string)[]`                              | The update source for the package                                                                                                                                                              | No       |
| `pre_compile`          | `string`, `string[]`                                   | One or more execution units to execute in the pre-compile stage                                                                                                                                | No       |
| `post_compile`         | `string`, `string[]`                                   | One or more execution units to execute in the post-compile stage                                                                                                                               | No       |
| `pre_install`          | `string`, `string[]`                                   | One or more execution units for the pre-installation stage (recorded in the package, not executed by the current version of ncc)                                                               | No       |
| `post_install`         | `string`, `string[]`                                   | One or more execution units for the post-installation stage (recorded in the package, not executed by the current version of ncc)                                                              | No       |
| `repository`           | `RepositoryConfiguration`, `RepositoryConfiguration[]` | One or more repositories that this package will need in order to operate correctly                                                                                                             | No       |
| `assembly`             | `Assembly`                                             | Assembly information, basically metadata about the package                                                                                                                                     | **Yes**  |
| `extensions`           | `string[]`                                             | PHP extensions the package requires at runtime (eg; `curl`), checked when the package is installed                                                                                             | No       |
| `dependencies`         | `string[]`                                             | An array of key-value dependencies such as `com.symfony.console` => `symfony/console=version@packagist` where the key is the package name and the value is the remote source of the dependency | No       |
| `execution_units`      | `ExecutionUnit[]`                                      | An array of execution units defined in the project                                                                                                                                             | No       |
| `build_configurations` | `BuildConfiguration[]`                                 | An array of build executions for ncc to use when compiling the project, at least one must be defined                                                                                           | **Yes**  |

For dependencies, each dependency must be defined using the package name as the key and the remote source as the value, for example:

```yml
dependencies:
  'com.symfony.console': 'symfony/console=^5.0@packagist'
  'com.guzzlehttp.guzzle': 'guzzlehttp/guzzle=^7.0@packagist'
```

This would define two dependencies for the project, the first dependency is `com.symfony.console` which comes from the remote source
`symfony/console` with a version constraint of `^5.0`

#### PHP extensions (pie)

PHP extensions can be declared as dependencies using a `pie` type repository, ncc installs them during package
installation using [pie](https://github.com/php/pie) (PHP Installer for Extensions), which is bundled with ncc. The
`pie` repository (Packagist) is configured by the installer and is built in when it isn't configured:

```yml
dependencies:
  'ext.xdebug': 'xdebug/xdebug=3.4.0@pie'
  'ext.apcu': 'apcu/apcu@pie'
```

The source is the extension's pie package name as published on [Packagist](https://packagist.org/extensions), not the
extension name, and the version is optional (the latest compatible version is installed when omitted). Extensions that
are already installed in a satisfying version are skipped (checked using the extension name from the package's
metadata, eg; `mongodb/mongodb-extension` provides `mongodb`), `--reinstall` rebuilds them and `--skip-extensions` skips
them entirely. ncc runs pie's resolve, build tools, system dependencies and install steps itself, reporting through its
own progress bar. Building an extension requires `phpize`, `make` and a C compiler, and installing it into the system PHP
usually requires root; when not running as root from an interactive terminal ncc authenticates with `sudo` (as found by
pie, using whatever authentication sudo is configured for) once before building, and if sudo can't keep that
authentication the progress bar is turned off so sudo can prompt during the build. Extensions can also come from a private Composer repository by adding it as a `pie` type repository,
eg; `ncc repo add --name private-ext --type pie --host repo.example.com` and `vendor/ext@private-ext` (this also adds the
repository to pie's `pie.json` for that PHP installation). Statically linked packages still install their extensions,
since extensions can't be embedded. Extensions bundled with PHP itself (`php/*` in pie) cannot be installed this way;
install them with your system's package manager and list them under `extensions` instead.

### PackageSource Object

The package source object is basically a syntax that defines where a package can be obtained from a remote source, for
example `symfony/console=1.0.0@packagist` means the package `console` comes from the provider `symfony` under the
repository `packagist` with the version `1.0.0`

In the project configuration it's defined using tha that syntax as the update source, if you are using a repository that
is not included in ncc by default, you will need to define the repository under the `repository` section where one or more
repository can be defined. During installation these repositories are added unless the `--skip-repositories` option is
in the command-line utility

### RepositoryConfiguration Object

The repository configuration object is used to define a repository configuration to add to the ncc's repository manager
when the package is installed, these repositories are only added if a repository with the smae name does not already
exist.

| Property Name | Property Type | Description                                                                    | Required |
|---------------|---------------|--------------------------------------------------------------------------------|----------|
| `name`        | `string`      | The unique name of the repository                                              | Yes      |
| `type`        | `string`      | The repository type, must be one of `github`, `gitlab`, `gitea` or `packagist` | Yes      |
| `host`        | `string`      | The host of the repository such as `api.github.com` or `gitlab.com`            | Yes      |
| `ssl`         | `boolean`     | If SSL is used when communicating with the repository (Default: True)          | No       |


YAML Example:

```yml
repository:
  name: 'github'
  type: 'github'
  host: 'api.github.com'
```

### Assembly Object

The assembly object of a project configuration is used to define metadata information about the package, this is used to
identify what the package is, who maintains it among other information.

| Property Name  | Property Type | Description                                                               | Required |
|----------------|---------------|---------------------------------------------------------------------------|----------|
| `name`         | `string`      | The name of the project (Not the same as the package name), eg; MyLibrary | Yes      |
| `package`      | `string`      | The name of the package, eg; com.example.package                          | Yes      |
| `version`      | `string`      | A standard semver version format, eg; 1.0.0                               | Yes      |
| `url`          | `string`      | The main homepage URL related to the package                              | No       |
| `license`      | `string`      | The license type related to the project, eg; MIT                          | No       |
| `description`  | `string`      | The description of the package                                            | No       |
| `author`       | `string`      | The author(s) of the package                                              | No       |
| `organization` | `string`      | The organization the maintains the package                                | No       |
| `product`      | `string`      | The product the package is part of                                        | No       |
| `copyright`    | `string`      | Copyright for the package                                                 | No       |
| `trademark`    | `string`      | Trademark associated with the package                                     | No       |


YAML Example:

```yml
assembly:
  name: 'MyLibrary'
  package: 'com.example.mylibrary'
  version: '1.0.0'
  url: 'https://example.com/mylibrary'
  license: 'MIT'
  description: 'A sample library for demonstration purposes.'
  author: 'John Doe <johndoe@example.com>'
  organization: 'Example Corp'
  product: 'Example Suite'
  copyright: 'Copyright © 1969-2030 Example Corp. All rights reserved.'
  trademark: 'Example™'
```


### ExecutionUnit Object

The execution unit object is used to define an executable component of the project, these components can be CLI commands,
web scripts or even binary executables that are part of the project.

| Property Name       | Property Type | Description                                                                                                                         | Required |
|---------------------|---------------|-------------------------------------------------------------------------------------------------------------------------------------|----------|
| `name`              | `string`      | The unique name of the execution unit                                                                                               | Yes      |
| `type`              | `string`      | The type of execution unit, must be one of `php`, `web`, or `system`                                                                | Yes      |
| `mode`              | `string`      | The execution mode, must be one of `auto`, `tty`, or `pty`, defualt is `auto`                                                       | No       |
| `entry`             | `string`      | The entry point of the execution unit, eg; `src/cli.php`, in cases for a `system` type this would be the command/program to execute | Yes      |
| `working_directory` | `string`      | The working directory for the execution unit                                                                                        |
| `arguments`         | `string[]`    | An array of default arguments to pass to the execution unit                                                                         | No       |
| `environment`       | `key-value`   | Key-value pairs of environment variables to set when executing the unit                                                             | No       |
| `required_files`    | `string[]`    | An array of files that must exist for the execution unit to run                                                                     | No       |
| `timeout`           | `integer`     | The maximum execution time in seconds, default is no timeout (0)                                                                    | No       |
| `composer_bin`      | `boolean`     | Marks a Composer bin script: the unit is always packaged and exits with `0` unless the script calls `exit()`, default is `false`    | No       |

YAML Example:

```yml
execution_units:
  -
    name: 'cli'
    type: 'php'
    mode: 'tty'
    entry: 'src/cli.php'
    working_directory: 'src'
    arguments:
      - '--verbose'
    environment:
      APP_ENV: 'production'
    required_files:
      - 'src/config.php'
    timeout: 60
```


### BuildConfiguration Object

The build configuration object is used to define a build configuration for ncc to use when compiling the project, the
default build configuration is defined in the `default_build` property of the project configuration. But when building
the package, you can use the `--configuration`, `-c` option to specify which build configuration to use.

| Property Name        | Property Type | Description                                                                                                                                                                                                                                                        | Required |
|----------------------|---------------|--------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|----------|
| `name`               | `string`      | The unique name of the build configuration                                                                                                                                                                                                                         | Yes      |
| `output`             | `string`      | The output path of the compiled package, supports macro variables such as `${ASSEMBLY.PACKAGE}`                                                                                                                                                                    | Yes      |
| `type`               | `string`      | The type of build, the supported types are `ncc`, `phar`, `php` and `frankenphp`                                                                                                                                                                                   | Yes      |
| `definitions`        | `key-value`   | Key-value pairs of definitions to set when the package is imported, these use the builtin `define` method                                                                                                                                                          | No       |
| `include_components` | `string[]`    | An array of component glob patterns to include in the build, matched inside the source path; an entry naming an existing file is always included (even when excluded), one naming a directory outside the source path includes its PHP files from the project path | No       |
| `exclude_components` | `string[]`    | An array of component glob patterns to exclude from the build                                                                                                                                                                                                      | No       |
| `include_resources`  | `string[]`    | An array of resource glob patterns to include in the build                                                                                                                                                                                                         | No       |
| `exclude_resources`  | `string[]`    | An array of resource glob patterns to exclude from the build                                                                                                                                                                                                       | No       |
| `dependencies`       | `string[]`    | An array of key-value dependencies such as `com.symfony.console` => `symfony/console=version@packagist` where the key is the package name and the value is the remote source of the dependency                                                                     | No       |
| `autoload_files`     | `string[]`    | Files relative to the project path that are executed whenever the package is imported, in order, after its dependencies are imported (like Composer's `autoload.files`)                                                                                            | No       |

YAML Example:

```yaml
build_configurations:
  -
    name: 'debug'
    output: 'target/debug/${ASSEMBLY.PACKAGE}.ncc'
    type: 'ncc'
    definitions:
      NCC_DEBUG: true
    include_components:
      - 'src/**/*.php'
    exclude_components:
      - 'src/tests/**'
    include_resources:
      - 'resources/**'
    exclude_resources:
      - 'resources/temp/**'
  -
    name: 'release'
    output: 'target/release/${ASSEMBLY.PACKAGE}.ncc'
    type: 'ncc'
```

## Building Projects

the `ncc build` command is used to build ncc projects into compiled packages, the build process is based entirely off
the build configuration and project configuration defined in the project configuration file. The dependencies defined in
the project configuration file must already be installed when building, see `ncc project install` below.

```sh
ncc build # Builds the project using the default build configuration
ncc build --configuration debug # Builds the project using the 'debug' build configuration
ncc build -c release # Builds the project using the 'release' build configuration
```

If you are missing dependencies you can use the `ncc project install` command to install all the dependencies defined in the
project configuration file before building the project.

### Other project commands

The `ncc project` command provides several other tools for working with a project, run `ncc project --help` for the
full list of options:

 - `ncc project validate`: Validates the project configuration and reports any problems
 - `ncc project install`: Installs every dependency defined in the project configuration
 - `ncc project stubs`: Extracts the project's dependencies into `vendor/` with a `vendor/autoload.php`, so that IDEs
   and development tools can read their source code
 - `ncc project docker-update`: Builds the project and replaces the package installed in the running Docker container
   defined in `docker-compose.yml`, without rebuilding or restarting the container
 - `ncc project --generate=<template>`: Applies a template to an existing project, the available templates are `phpunit`,
   `phpdoc`, `makefile`, `github-ci`, `dockerfile`, `dockerfile-fpm`, `cli`, `web` (a DynamicalWeb web application)
   and `bootstrap-<version>` (a DynamicalWeb web application with a local copy of that version of Bootstrap)


## Signing Packages

Signing a package lets anyone installing it verify that it was published by the organization or author declared in its
assembly and that it was not altered after it was signed. Signatures are stored inside the package (see
[A7 - Signatures](#a7---signatures)), no additional files are distributed with the package.

A signature only proves which key signed a package, anyone can generate a key and declare any organization in their
package's assembly. The link between a key and an identity comes from the [trusted keys](#trusted-keys) of the system
installing the package: once a key is trusted for an identity, packages claiming that identity but signed by another key
are refused, similar to how SSH remembers the keys of known hosts.

Signing and verifying packages requires the PHP extension `sodium`, which is included in most PHP distributions and the
official PHP Docker images.

### Signing keys

Signing keys are managed with the `ncc key` command. A key signs either as the `organization` or the `author` of a
package, and its signer name must equal the `organization` or `author` field of the [assembly](#assembly-object) of
every package it signs.

```sh
ncc key generate --name=nosial --type=organization --signer="Nosial"   # Prompts for a passphrase
ncc key list                                                           # Lists the stored keys and their fingerprints
ncc key export --name=nosial --public                                  # Prints the public key to publish
ncc key export --name=nosial --output=nosial.key                       # Exports the encrypted private key
ncc key import --name=nosial --input=nosial.key                        # Imports an exported key
ncc key delete --name=nosial
```

Keys are stored in the `keys` directory of the user's ncc data directory (or the system data directory when running as
root) with permissions that only allow the owner to read them. The secret key is always encrypted with the key's
passphrase (Argon2id and XSalsa20-Poly1305). The exported form (`ncc-sk1:...`) is the same encrypted key, it can be
backed up, imported on another machine or stored as a CI secret. A lost key or passphrase cannot be recovered.

Publish the public key (or at least its fingerprint) somewhere your users can find it, eg; your project's README, so they
can check the fingerprint they are asked to trust.

### Signing a package

A package can be signed while it is built or afterwards:

```sh
ncc build --configuration=release --sign=nosial               # Signs the package after it is compiled
ncc sign --path=target/release/com.example.foo.ncc --key=nosial   # Signs an existing package
```

The key's identity is checked against the project's assembly before the build starts, so a mismatch fails early.
Signing an already signed package adds a signature, this is how an organization counter-signs a package built and signed
by its author. Signing a package again with the same key replaces that key's signature. Packages built with the `php`
build type and the base package of the `frankenphp` build type are signed as well, the `phar` build type does not
produce an ncc package and cannot be signed.

### Signing in CI and Docker

Automated environments provide the signing key through environment variables instead of key files:

| Variable                     | Description                                                                                |
|------------------------------|--------------------------------------------------------------------------------------------|
| `NCC_SIGNING_KEY`            | The exported key (output of `ncc key export`) or the path to a file containing it          |
| `NCC_SIGNING_KEY_PASSPHRASE` | The passphrase of the key                                                                  |

When `NCC_SIGNING_KEY` is set, `ncc build` signs the package automatically (`--no-sign` disables this) and `ncc sign`
uses it when `--key` is not given. An empty `NCC_SIGNING_KEY`, such as a secret that is not available to pull requests
from forks, builds an unsigned package without failing. Without a terminal the passphrase must be provided through
`NCC_SIGNING_KEY_PASSPHRASE`, ncc never waits for input in non-interactive sessions.

The GitHub workflow generated by `ncc project --generate=github-ci` passes the repository secrets `NCC_SIGNING_KEY` and
`NCC_SIGNING_KEY_PASSPHRASE` to its build jobs, the Dockerfiles generated by `--generate=dockerfile` and
`--generate=dockerfile-fpm` accept them as BuildKit secrets so the key never becomes part of an image layer:

```sh
docker build --secret id=ncc_signing_key,env=NCC_SIGNING_KEY \
             --secret id=ncc_signing_key_passphrase,env=NCC_SIGNING_KEY_PASSPHRASE .
```

### Trusted keys

Keys are normally trusted while installing a package, see [Signature verification](#signature-verification). The
`ncc trust` command manages the trusted keys directly:

```sh
ncc trust list                                                                     # Lists the trusted and revoked keys
ncc trust add --type=organization --signer="Nosial" --public-key=<base64>          # Trusts a key
ncc trust remove --key-id=<fingerprint>                                            # Forgets a key
ncc trust revoke --key-id=<fingerprint>                                            # Refuses packages signed by a key
```

Trusted keys are stored in `trusted_keys.json` in the user's ncc data directory, or the system data directory when
running as root (eg; inside Docker containers), keys trusted in the system data directory are trusted by every user.
ncc also includes built-in keys that are trusted on every installation. Identities are compared case-insensitively when
looking up trusted keys, so a package claiming `nosial` with an unknown key is treated as a key mismatch for `Nosial`
rather than a new signer. A revoked key is refused for every identity and is never offered for trust again.

To pin keys in a Docker image ahead of time, add them in the Dockerfile so they become part of the image:

```dockerfile
RUN ncc trust add --type=organization --signer="Example" --public-key=<base64>
```

Keys trusted at container runtime (eg; by an entrypoint installing packages) are lost when the container is recreated
unless the ncc data directory is stored in a volume.


## Repository Manager

Repository Management in ncc provides a way for ncc to be able to find packages from different sources, by default ncc 
comes  with a set of default repositories that are pre-configured during the installation process, these repositories
are often stored as system repositories so that every user on the system can access them, however users can also add
their own repositories in their user scope if they wish to do so.

 - `packagist`: The packagist repository for retrieving most open-source php packages that are often used in php projects,
   ncc provides composer compatibility to be able to convert composer projects into ncc projects while installing
   packages from packagist and or any other source that supports composer packages.
 - `n64`: A self-hosted git repository from Nosial, the maintainers of ncc, this repository contains packages that are
   specifically built for ncc and are not available on packagist.
 - `github`: The GitHub repository source, this repository allows ncc to retrieve packages directly from GitHub repositories
 - `gitlab`: The GitLab repository source, this repository allows ncc to retrieve packages directly from GitLab repositories
 - `codeberg`: The Codeberg repository source, this repository allows ncc to retrieve packages directly from Codeberg repositories
 - `gitgud`: The GitGud repository source (a GitLab instance), this repository allows ncc to retrieve packages directly from GitGud repositories
 - `pie`: PHP extensions from Packagist, installed using pie (built in even when not configured)

### Adding a repository

Repositories can be added using the command-line interface of ncc, for example to add a GitHub repository you would
use the following command:

```sh
ncc repo add --name github --type github --host api.github.com
```

Currently, ncc only supports the following repository types which is basically an abstract API support layer for different
repository implementations.

- `packagist`: Packagist Repository
- `github`: GitHub Repository
- `gitlab`: GitLab Repository
- `gitea`: Gitea Repository
- `pie`: PHP extensions installed using pie, see [PHP extensions (pie)](#php-extensions-pie)

Additional arguments can be provided:

 - `--ssl`: Enable SSL verification (default: true)
 - `--overwrite`: Overwrite existing repository with the same name

### Deleting a repository

Repositories can be deleted using the command-line interface of ncc, for example to delete a repository you would use
the following command:

```sh
ncc repo del --name github
```

 > Note: Deleting repositories from the system scope requires elevated permissions.

### Listing repositories

Repositories can be listed using the command-line interface of ncc, for example to list all available repositories
you would use the following command:

```sh
ncc repo list
```


## Package Manager

ncc provides a package manager, packages can be installed in a System Scope or User Scope depending on the permissions
of the user running ncc, packages installed in the System Scope are available to all users on the system while packages
installed in the User Scope are only available to that user.

The package manager is only managed via the command-line interface of ncc, once packages are installed they can be imported
into the runtime environment using the `import` method.

### Remote Package Format

Remote packages are identified by ncc using a simple syntax format such as: `organization/package=version@repository`
where

 - `organization`: The name of the organization that maintains the package
 - `package`: The name of the package (Not the same as a package name such as `com.example.bar`)
 - `version`: Optional. The version of the package
 - `repository`: The repository name where the package is hosted

This the same syntax used in an ncc project configuration to define dependencies that a project may require to be built
or imported successfully.

### Installing a package

Packages can be installed either from a local pre-compiled ncc package file or from a remote repository, for example to
install a package from a remote repository you would use the following command:

```sh
ncc install --package="com.example.foo.ncc"
```

Installs the package `com.example.foo.ncc` from local disk if the file exists, when poviding a command such as:

```sh
ncc install --package="organization/package@repository"
```

Would install the latest version of the package `organization/package` from the repository named `repository`.
To install a specific version of a package from a remote repository you would use the following command:

```sh
ncc install --package="organization/package=1.0.0@repository"
```

Would install version `1.0.0` of the package `organization/package` from the repository named `repository`.

ncc is designed to be compatible with composer packages, when installing packages from repositories such as packagist,
or any other repository that contains an ncc project, ncc will automatically convert the composer package into a ncc
project during the installation process and compile it. For example installing a library such as
`symfony/process=latest@packagist` will have ncc retreive the package from the `packagist` repository, automatically
parse the project structure and attempt to use a conversion process only if applicable.


#### Launchers

When ncc runs as the system user (root), installing a package with an entry point registers a launcher script in the
first writable directory of `~/.local/bin`, `/usr/local/bin`, `/usr/bin` and `/bin`. The launcher is named after the
package's assembly, or after each bin for packages converted from Composer, and runs:

```sh
exec ncc exec --package="com.example.foo" [--unit="name"] --args "$@"
```

Everything after `--args` (or a bare `--`) is passed to the executed package untouched and never parsed by ncc, so
`phpunit --version` reaches PHPUnit rather than ncc. Launchers that exist but are not managed by ncc are left alone
unless `--force-symlink` is used, `--no-symlink` skips them, and uninstalling the package removes them.

#### Optimized installations

By default the classes of an imported package are loaded through the `ncc://` stream wrapper. OPcache never caches
files included through a stream wrapper, so under long-running SAPIs such as php-fpm every class of every imported
package is compiled again on each request. Installing a package with `--optimized` (or `-O`) additionally extracts the
package's components and resources to a directory next to the installed package:

```sh
ncc install --package="com.example.foo.ncc" --optimized
```

Importing the package works exactly the same way (`import('com.example.foo')`, `ncc://` paths and the `Runtime` API are
unchanged), when an optimized installation is available the autoloader loads the package's classes from the extracted
files instead, which OPcache can cache. This is recommended for php-fpm deployments such as Docker images.

 - The optimized installation is only used while it matches the installed package (a marker file containing the SHA-1
   of the package is checked on import), otherwise the package is loaded through `ncc://` as usual
 - Reinstalling the package without `--optimized` or uninstalling it removes the optimized installation
 - Inside autoloaded classes of an optimized package, `__FILE__` and `__DIR__` are real filesystem paths rather than
   `ncc://` paths, resources are extracted alongside the source files so reading files relative to `__DIR__` still
   works, explicit `ncc://` paths keep working through the stream wrapper
 - Setting the environment variable `NCC_DISABLE_OPTIMIZED` makes ncc ignore optimized installations
 - The extracted files are uncompressed, so an optimized installation uses more disk space
 - Packages that bundle a `.phar` archive (such as Composer tools whose bin loads a `.phar` shipped next to it) are
   always installed as an optimized installation, even without `--optimized`, because PHP can only open phar archives
   from the filesystem and not through `ncc://`. When such a package has no optimized installation (it was installed by
   an older version of ncc or is executed directly from a package file) it is extracted on import to a per-user
   temporary directory (`ncc-extract-<uid>` in the system temporary directory) and reused while the package is unchanged


#### Signature verification

Every package is verified before anything from it is acted upon (its repositories, dependencies or pre-install units).
Signing is not enforced yet, unsigned packages are installed with a warning, but future versions of ncc will refuse to
install unsigned packages.

| Result                                        | Behavior                                                                            |
|-----------------------------------------------|-------------------------------------------------------------------------------------|
| Signed with a trusted key                     | Installed, the signer and fingerprint are printed                                   |
| Not signed                                    | Installed with a deprecation warning                                                |
| Signed with a key that is not trusted yet     | You are asked whether to trust the key, see below                                   |
| Modified after signing, or a broken signature | Refused                                                                             |
| Signer does not match the assembly            | Refused                                                                             |
| Signed with a revoked key                     | Refused                                                                             |
| Signer is trusted with a different key        | Refused, the package may have been tampered with or the publisher changed their key |
| Cannot be verified (no `sodium` extension)    | Installed with a warning                                                            |

When a package is signed by a key that is not trusted yet, ncc shows the signer and the key's fingerprint and asks
whether to trust it: `y` trusts the key and remembers it for that signer, `n` (the default) installs the package
without trusting the key, `a` aborts the installation. Only trust a key whose fingerprint you can confirm, eg; from the
publisher's README. If a package carries several signatures and one of them is trusted, the others are not prompted for.

 - `--trust` trusts such keys automatically, the same as answering `y` (setting `NCC_TRUST=1` does the same, which is
   useful for Docker entrypoints)
 - `--skip-signature-check` installs packages that would be refused (not recommended)
 - In non-interactive sessions (no terminal, or `--yes`) there is no prompt, the package is installed without trusting
   the key unless `--trust` is used. `--yes` never trusts keys by itself
 - `--trust` never overrides a refusal, it only answers the question of whether to trust a key that is not trusted yet
 - The same options apply to `ncc project install`
 - Packages built from source while installing (eg; from packagist) are unsigned

When a project built from source declares `pre_compile` or `post_compile` execution units, those are commands from a
third party that would run on your machine. ncc lists them and asks before running them. In non-interactive sessions
(no terminal, or `--yes`) the installation is refused unless `--allow-hooks` is used. Prebuilt `.ncc` packages never
run these units when they are installed.


### Uninstalling a package

The `ncc uninstall` command has several different functions built into it, for example you can uninstall a specific
version of a package using:

```sh
ncc uninstall --package="com.example.package" --version="1.0.0"
```

or to uninstall all versions of a package, you omit the `--version` argument as such:

```sh
ncc uninstall --package="com.example.package"
```

To uninstall all packages that are installed, you can use the `--all` command as such:

```sh
ncc uninstall --all
```

Note that when uninstalling packages, you are only uninstalling packages you have write-access to, to uninstall packages
from the system you need to run ncc with elevated permissions so that the ncc has write-access to the system scope.


### Updating packages

The `ncc update` command checks the update source of every installed package (the `update_source` of its project) and
installs the latest version of each package that has a newer version available:

```sh
ncc update
```

The packages that will be updated are listed with their current and new version and the update has to be confirmed,
`--yes` (or `-y`) skips the confirmation. Packages without an update source are not checked, and only the packages you
have write-access to are updated (run ncc with elevated permissions to update system packages).

 - Updates are installed the same way as `ncc install` installs them, including their dependencies, launchers and
   signature verification. `--trust`, `--skip-signature-check`, `--allow-hooks`, `--build-source` and `--<repository>-auth=<entry>`
   work the same as they do for `ncc install`
 - A package installed with `--optimized` is updated to an optimized installation
 - The previous versions stay installed, use `ncc autoremove` to uninstall them


### Removing old package versions

The `ncc autoremove` command uninstalls the old versions of installed packages, keeping the latest version of each
package:

```sh
ncc autoremove
```

The versions that will be uninstalled are listed and the removal has to be confirmed, `--yes` (or `-y`) skips the
confirmation. An old version that another installed package depends on (because the latest version does not satisfy the
dependency's version constraint) is kept, and the reason is shown. Like `ncc uninstall`, only the packages you have
write-access to are uninstalled. Uninstalling an old version keeps the launchers of the package, they run the latest
installed version.


### Listing installed packages

You can list all the packages that are installed and currently available to ncc using the `ncc list` or `ncc ls` command,
this will display packages both installed in the user-scope and system-scope
