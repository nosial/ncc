<?php
    /*
 * Copyright (c) Nosial 2022-2026, all rights reserved.
 *
 *  Permission is hereby granted, free of charge, to any person obtaining a copy of this software and
 *  associated documentation files (the "Software"), to deal in the Software without restriction, including without
 *  limitation the rights to use, copy, modify, merge, publish, distribute, sublicense, and/or sell copies of the
 *  Software, and to permit persons to whom the Software is furnished to do so, subject to the following
 *  conditions:
 *
 *  The above copyright notice and this permission notice shall be included in all copies or substantial portions
 *  of the Software.
 *
 *  THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR IMPLIED,
 *  INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY, FITNESS FOR A PARTICULAR
 *  PURPOSE AND NON-INFRINGEMENT. IN NO EVENT SHALL THE AUTHORS OR COPYRIGHT HOLDERS BE
 *  LIABLE FOR ANY CLAIM, DAMAGES OR OTHER LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR
 *  OTHERWISE, ARISING FROM, OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER
 *  DEALINGS IN THE SOFTWARE.
 *
 */
    namespace ncc;

    use Exception;
    use ncc\Classes\AuthenticationManager;
    use ncc\Classes\ComposerCompat;
    use ncc\Libraries\fslib\IO;
    use ncc\Classes\Logger;
    use ncc\Classes\PackageManager;
    use ncc\Classes\PackageReader;
    use ncc\Classes\PathResolver;
    use ncc\Classes\RepositoryManager;
    use ncc\RepositoryClients\PieRepository;
    use ncc\Classes\StreamWrapper;
    use ncc\Classes\TrustStore;
    use ncc\Exceptions\OperationException;
    use ncc\Libraries\fslib\IOException;
    use ncc\Libraries\semver\Semver;
    use ncc\Objects\PackageLockEntry;
    use ncc\Objects\RepositoryConfiguration;
    use Throwable;

    class Runtime
    {
        private static array $importedPackages = [];
        private static array $importedPackageOptions = [];
        private static array $packageReaderReferences = [];
        private static array $registeredAutoloaders = [];
        private static bool $streamWrapperInitialized = false;
        private static ?PackageManager $userPackageManager = null;
        private static ?PackageManager $systemPackageManager = null;
        private static ?RepositoryManager $userRepositoryManager = null;
        private static ?RepositoryManager $systemRepositoryManager = null;
        private static ?AuthenticationManager $systemAuthenticationManager = null;
        private static ?AuthenticationManager $userAuthenticationManager = null;
        private static ?TrustStore $userTrustStore = null;
        private static ?TrustStore $systemTrustStore = null;
        private static bool $userLocationUnavailable = false;

        /**
         * Imports a package into the runtime, this method supports two ways of importing a method
         *  1. From a file directly
         *  2. From the package manager
         *
         * Importing a file directly does not support the $version parameter, hence it will be ignored.
         * Importing a package from the package manager allows the user of the $version parameter if
         * a specific version of the package is needed. Otherwise, use `latest` to only import the latest
         * version of the installed package.
         *
         * @param string|PackageReader $package The path to the package or the package name
         * @param string $version The version of the package to import if importing from a package manager
         * @throws OperationException Thrown if there is an error during the import process
         */
        public static function import(string|PackageReader $package, string $version='latest'): void
        {
            Logger::getLogger()?->debug(sprintf('Import requested: %s@%s', $package instanceof PackageReader ? $package->getFilePath() : $package, $version));
            self::initializeStreamWrapper();

            if($package instanceof PackageReader)
            {
                Logger::getLogger()?->verbose(sprintf('Importing from PackageReader instance: %s', $package->getAssembly()->getPackage()));
                $packageReader = $package;
            }
            elseif(isset(self::$importedPackages[$package]))
            {
                Logger::getLogger()?->debug(sprintf('Package already imported: %s', $package));
                return;
            }
            else
            {
                try
                {
                    // Resolve relative paths to absolute paths before checking if file exists
                    $resolvedPackage = IO::isAbsolutePath($package) ? $package : IO::resolvePath($package);
                    
                    if(IO::isFile($resolvedPackage))
                    {
                        Logger::getLogger()?->verbose(sprintf('Importing from file: %s', $resolvedPackage));
                        $packageReader = self::importFromFile($resolvedPackage);
                    }
                    else
                    {
                        Logger::getLogger()?->verbose(sprintf('Importing from package manager: %s@%s', $package, $version));
                        $packageReader = self::importFromPackageManager($package, $version);
                    }
                }
                catch(IOException $e)
                {
                    throw new OperationException(sprintf('Fatal error while reading the package %s: %s', $package, $e->getMessage()), $e->getCode(), $e);
                }
            }

            $packageName = $packageReader->getAssembly()->getPackage();

            // Check again with the actual package name (in case a file path was used)
            if(isset(self::$importedPackages[$packageName]))
            {
                Logger::getLogger()?->debug(sprintf('Package already imported (by actual name): %s', $packageName));
                return; // Package already imported, skip
            }
            
            Logger::getLogger()?->verbose(sprintf('Registering package: %s=%s', $packageName, $packageReader->getAssembly()->getVersion()));

            // Import the package as a reference
            $referenceId = uniqid();
            self::$packageReaderReferences[$referenceId] = $packageReader;
            self::$importedPackages[$packageName] = $referenceId;
            self::$importedPackageOptions[$referenceId] = $packageReader->getHeader()->getOptions() ?? [];

            // If the package is statically linked, mark dependencies as imported BEFORE registering autoloader
            // This prevents the autoloader from trying to import dependencies that are already embedded
            if($packageReader->getHeader()->isStaticallyLinked())
            {
                Logger::getLogger()?->debug(sprintf('Package is statically linked, marking %d dependencies as imported', count($packageReader->getHeader()->getDependencyReferences())));
                foreach($packageReader->getHeader()->getDependencyReferences() as $reference)
                {
                    self::$importedPackages[$reference->getPackage()] = $referenceId;
                    Logger::getLogger()?->verbose(sprintf('Marked dependency as imported: %s', $reference->getPackage()));
                }
            }

            // Register the autoloader for this package
            Logger::getLogger()?->debug(sprintf('Registering autoloader for: %s', $packageName));
            self::registerAutoloader($packageReader);

            // Register the definitions if there are any
            if(!empty($packageReader->getHeader()->getDefinedConstants()))
            {
                foreach($packageReader->getHeader()->getDefinedConstants() as $key => $value)
                {
                    if(!defined($key))
                    {
                        define($key, $value);
                    }
                    else
                    {
                        Logger::getLogger()?->warning(sprintf('Cannot define %s from %s because it\'s already been defined', $key, $packageReader->getAssembly()->getPackage()));
                    }
                }
            }

            // For non-statically linked packages, import dependencies separately
            if(!$packageReader->getHeader()->isStaticallyLinked() && count($packageReader->getHeader()->getDependencyReferences()) > 0)
            {
                Logger::getLogger()?->verbose(sprintf('Importing %d dependencies for: %s', count($packageReader->getHeader()->getDependencyReferences()), $packageName));
                foreach($packageReader->getHeader()->getDependencyReferences() as $reference)
                {
                    if(PieRepository::isPieSource($reference->getSource()))
                    {
                        continue;
                    }

                    Logger::getLogger()?->debug(sprintf('Importing dependency: %s@%s', $reference->getPackage(), $reference->getVersion()));
                    self::import($reference->getPackage(), $reference->getVersion());
                }
            }

            self::executeAutoloadFiles($packageReader);
            Logger::getLogger()?->verbose(sprintf('Package import completed: %s', $packageName));
        }

        /**
         * Executes the autoload files of an imported package (like Composer's autoload.files), preferring the
         * optimized installation when there is one
         *
         * @param PackageReader $packageReader The imported package
         * @throws OperationException If an autoload file fails to execute
         */
        private static function executeAutoloadFiles(PackageReader $packageReader): void
        {
            $autoloadFiles = $packageReader->getHeader()->getAutoloadFiles();
            if(empty($autoloadFiles))
            {
                return;
            }

            $packageName = $packageReader->getAssembly()->getPackage();
            $prefix = 'ncc://' . $packageName . '/';
            $optimizedPath = $packageReader->getOptimizedPath();

            foreach($autoloadFiles as $autoloadFile)
            {
                if($optimizedPath !== null && str_starts_with($autoloadFile, $prefix))
                {
                    $autoloadFile = $optimizedPath . DIRECTORY_SEPARATOR . substr($autoloadFile, strlen($prefix));
                }

                Logger::getLogger()?->debug(sprintf('Executing autoload file of %s: %s', $packageName, $autoloadFile));

                try
                {
                    (static function(string $__nccAutoloadFile): void { require_once $__nccAutoloadFile; })($autoloadFile);
                }
                catch(Throwable $e)
                {
                    throw new OperationException(sprintf('Failed to execute the autoload file %s of %s: %s', $autoloadFile, $packageName, $e->getMessage()), 0, $e);
                }
            }
        }

        /**
         * Gets the list of imported packages.
         *
         * @return array An array of imported packages.
         */
        public static function getImportedPackages(): array
        {
            return array_map(function ($referenceId)
            {
                return self::$packageReaderReferences[$referenceId];
            }, self::$importedPackages);
        }

        /**
         * Gets the imported package by name.
         *
         * @param string $packageName The name of the package.
         * @return PackageReader|null The PackageReader instance if the package is imported, null otherwise.
         */
        public static function getImportedPackage(string $packageName): ?PackageReader
        {
            if(!isset(self::$importedPackages[$packageName]))
            {
                return null;
            }

            return self::$packageReaderReferences[self::$importedPackages[$packageName]] ?? null;
        }

        /**
         * Checks if a package is imported.
         *
         * @param string $packageName The name of the package.
         * @return bool True if the package is imported, false otherwise.
         */
        public static function isImported(string $packageName): bool
        {
            return isset(self::$importedPackages[$packageName]);
        }

        /**
         * Gets the options of an imported package by name.
         *
         * @param string $packageName The name of the package.
         * @return array An array of options for the imported package, or an empty array if the package is not imported or has no options.
         */
        public static function getImportedPackageOptions(string $packageName): array
        {
            if(!isset(self::$importedPackages[$packageName]))
            {
                return [];
            }

            return self::$importedPackageOptions[self::$importedPackages[$packageName]] ?? [];
        }

        /**
         * Returns True if the specified package is installed in either package manager.
         *
         * @param string $package The package name
         * @param string|null $version The version of the package (use 'latest' for the most recent version)
         * @return bool True if the package is installed, false otherwise
         * @throws IOException Thrown if there is an error accessing the package managers
         */
        public static function packageInstalled(string $package, ?string $version='latest'): bool
        {
            if(self::getSystemPackageManager()->entryExists($package, $version))
            {
                return true;
            }

            return self::getUserPackageManager()?->entryExists($package, $version) ?? false;
        }

        /**
         * Returns the PackageLockEntry for the specified package from either package manager.
         *
         * @param string $package The package name
         * @param string $version The version of the package (use 'latest' for the most recent version)
         * @return PackageLockEntry|null The PackageLockEntry if found, null otherwise
         * @throws IOException Thrown if there is an error accessing the package managers
         */
        public static function getPackageEntry(string $package, string $version='latest'): ?PackageLockEntry
        {
            $systemPackageEntry = self::getSystemPackageManager()->getEntry($package, $version);
            if($systemPackageEntry === null)
            {
                return self::getUserPackageManager()?->getEntry($package, $version);
            }

            return $systemPackageEntry;
        }

        /**
         * Returns all PackageLockEntries for the specified package from both package managers.
         * If no package is specified, returns all installed packages from both package managers.
         *
         * @param string|null $package The package name, or null to get all packages
         * @return PackageLockEntry[] An array of PackageLockEntries
         * @throws IOException Thrown if there is an error accessing the package managers
         */
        public static function getPackageEntries(?string $package=null): array
        {

            $entries = [];

            if($package === null)
            {
                $entries = array_merge($entries, self::getSystemPackageManager()->getEntries());
                if(self::getUserPackageManager() !== null)
                {
                    $entries = array_merge($entries, self::getUserPackageManager()->getEntries());
                }
            }
            else
            {
                $entries = array_merge($entries, self::getSystemPackageManager()->getAllVersions($package));
                if(self::getUserPackageManager() !== null)
                {
                    $entries = array_merge($entries, self::getUserPackageManager()->getAllVersions($package));
                }
            }

            return $entries;
        }

        /**
         * Returns True if the specified package is installed in the system package manager.
         *
         * @param string $package The package name
         * @param string|null $version The version of the package (use 'latest' for the most recent version)
         * @return bool True if the package is installed in the system package manager, false otherwise
         * @throws IOException Thrown if there is an error accessing the system package manager
         */
        public static function isSystemPackage(string $package, ?string $version='latest'): bool
        {
            return self::getSystemPackageManager()->entryExists($package, $version);
        }

        /**
         * Returns the installation path of the specified package from either package manager.
         *
         * @param string $package The package name
         * @param string $version The version of the package (use 'latest' for the most recent version)
         * @return string|null The installation path if found, null otherwise
         * @throws IOException Thrown if there is an error accessing the package managers
         */
        public static function getPackagePath(string $package, string $version='latest'): ?string
        {
            $systemPackagePath = self::getSystemPackageManager()->getPackagePath($package, $version);
            if($systemPackagePath === null)
            {
                return self::getUserPackageManager()?->getPackagePath($package, $version);
            }

            return $systemPackagePath;
        }

        /**
         * Returns an array of PackageLockEntries for packages that were uninstalled from either package manager.
         *
         * @param string $package The package name
         * @param string|null $version The version of the package (use 'latest' for the most recent version)
         * @return PackageLockEntry[] An array of PackageLockEntries for uninstalled packages
         * @throws IOException Thrown if there is an error accessing the package managers
         */
        public static function uninstallPackage(string $package, ?string $version='latest'): array
        {
            return array_merge(
                self::getSystemPackageManager()->uninstall($package, $version),
                self::getUserPackageManager()?->uninstall($package, $version) ?? []
            );
        }

        /**
         * Gets the user-level PackageManager instance, initializing it if necessary.
         * Returns null when running as root/system user or if user directory cannot be created.
         *
         * @return PackageManager|null The user-level PackageManager instance, or null if unavailable.
         */
        public static function getUserPackageManager(): ?PackageManager
        {
            if(self::$userPackageManager === null)
            {
                $userLocation = self::getUserLocation();
                if($userLocation === null)
                {
                    return null;
                }

                try
                {
                    if(!IO::exists($userLocation))
                    {
                        IO::createDirectory($userLocation);
                    }

                    self::$userPackageManager = new PackageManager($userLocation);
                }
                catch(IOException $e)
                {
                    self::$userLocationUnavailable = true;
                    Logger::getLogger()?->debug(sprintf('User package manager unavailable: %s', $e->getMessage()));
                    return null;
                }
            }

            return self::$userPackageManager;
        }

        /**
         * Returns the user-level location, or null when running as a system user, when the home directory cannot be
         * resolved (e.g. php-fpm with clear_env) or when the location was already found to be unusable.
         *
         * @return string|null The user-level location or null if unavailable
         */
        private static function getUserLocation(): ?string
        {
            if(self::$userLocationUnavailable)
            {
                return null;
            }

            try
            {
                $userLocation = PathResolver::getUserLocation();
            }
            catch(\RuntimeException $e)
            {
                Logger::getLogger()?->debug(sprintf('User location unavailable: %s', $e->getMessage()));
                $userLocation = null;
            }

            if($userLocation === null)
            {
                self::$userLocationUnavailable = true;
            }

            return $userLocation;
        }

        /**
         * Gets the system-level PackageManager instance, initializing it if necessary.
         * This always returns a valid PackageManager instance.
         *
         * @return PackageManager The system-level PackageManager instance.
         * @throws IOException Thrown if there is an error creating the package manager directory.
         */
        public static function getSystemPackageManager(): PackageManager
        {
            if(self::$systemPackageManager === null)
            {
                $systemLocation = PathResolver::getSystemLocation();
                $hasWriteAccess = IO::isWritable(dirname($systemLocation)) || (IO::exists($systemLocation) && IO::isWritable($systemLocation));
                if($hasWriteAccess && !IO::exists($systemLocation))
                {
                    IO::createDirectory($systemLocation);
                }

                self::$systemPackageManager = new PackageManager($systemLocation);
            }

            return self::$systemPackageManager;
        }

        /**
         * Gets the primary (writable) PackageManager instance.
         * Returns user-level package manager for regular users,
         * and system-level package manager for system users (root).
         *
         * @return PackageManager The primary PackageManager instance.
         * @throws IOException Thrown if there is an error creating the package manager directory.
         */
        public static function getPackageManager(): PackageManager
        {
            $userManager = self::getUserPackageManager();
            if($userManager !== null)
            {
                return $userManager;
            }

            return self::getSystemPackageManager();
        }

        /**
         * Gets the user-level RepositoryManager instance, initializing it if necessary.
         * Returns null when running as root/system user or if user directory cannot be created.
         *
         * @return RepositoryManager|null The user-level RepositoryManager instance, or null if unavailable.
         */
        public static function getUserRepositoryManager(): ?RepositoryManager
        {
            if(self::$userRepositoryManager === null)
            {
                $userLocation = self::getUserLocation();
                if($userLocation === null)
                {
                    return null;
                }

                try
                {
                    if(!IO::exists($userLocation))
                    {
                        IO::createDirectory($userLocation);
                    }

                    self::$userRepositoryManager = new RepositoryManager($userLocation);
                }
                catch(IOException $e)
                {
                    self::$userLocationUnavailable = true;
                    Logger::getLogger()?->debug(sprintf('User repository manager unavailable: %s', $e->getMessage()));
                    return null;
                }
            }

            return self::$userRepositoryManager;
        }

        /**
         * Gets the system-level RepositoryManager instance, initializing it if necessary.
         * This always returns a valid RepositoryManager instance.
         *
         * @return RepositoryManager The system-level RepositoryManager instance.
         * @throws IOException Thrown if there is an error creating the repository manager directory.
         */
        public static function getSystemRepositoryManager(): RepositoryManager
        {
            if(self::$systemRepositoryManager === null)
            {
                $systemLocation = PathResolver::getSystemLocation();
                $hasWriteAccess = IO::isWritable(dirname($systemLocation)) || (IO::exists($systemLocation) && IO::isWritable($systemLocation));
                if($hasWriteAccess && !IO::exists($systemLocation))
                {
                    IO::createDirectory($systemLocation);
                }

                self::$systemRepositoryManager = new RepositoryManager($systemLocation);
            }

            return self::$systemRepositoryManager;
        }

        /**
         * Gets the primary (writable) RepositoryManager instance.
         * Returns user-level repository manager for regular users,
         * and system-level repository manager for system users (root).
         *
         * @return RepositoryManager The primary RepositoryManager instance.
         * @throws IOException Thrown if there is an error creating the repository manager directory.
         */
        public static function getRepositoryManager(): RepositoryManager
        {
            $userManager = self::getUserRepositoryManager();
            if($userManager !== null)
            {
                return $userManager;
            }

            return self::getSystemRepositoryManager();
        }

        /**
         * Gets the user-level AuthenticationManager instance, initializing it if necessary.
         * Returns null when running as root/system user or if user directory cannot be created.
         *
         * @return AuthenticationManager|null The user-level AuthenticationManager instance, or null if unavailable.
         */
        public static function getUserAuthenticationManager(): ?AuthenticationManager
        {
            if(self::$userAuthenticationManager === null)
            {
                $userLocation = self::getUserLocation();
                if($userLocation === null)
                {
                    return null;
                }

                try
                {
                    if(!IO::exists($userLocation))
                    {
                        IO::createDirectory($userLocation);
                    }

                    self::$userAuthenticationManager = new AuthenticationManager($userLocation);
                }
                catch(IOException $e)
                {
                    self::$userLocationUnavailable = true;
                    Logger::getLogger()?->debug(sprintf('User authentication manager unavailable: %s', $e->getMessage()));
                    return null;
                }
            }

            return self::$userAuthenticationManager;
        }

        /**
         * Gets the system-level AuthenticationManager instance, initializing it if necessary.
         * This always returns a valid AuthenticationManager instance.
         *
         * @return AuthenticationManager The system-level AuthenticationManager instance.
         * @throws IOException Thrown if there is an error creating the authentication manager directory.
         */
        public static function getSystemAuthenticationManager(): AuthenticationManager
        {
            if(self::$systemAuthenticationManager === null)
            {
                $systemLocation = PathResolver::getSystemLocation();
                $hasWriteAccess = IO::isWritable(dirname($systemLocation)) || (IO::exists($systemLocation) && IO::isWritable($systemLocation));
                if($hasWriteAccess && !IO::exists($systemLocation))
                {
                    IO::createDirectory($systemLocation);
                }

                self::$systemAuthenticationManager = new AuthenticationManager($systemLocation);
            }

            return self::$systemAuthenticationManager;
        }

        /**
         * Gets the primary (writable) AuthenticationManager instance.
         * Returns user-level authentication manager for regular users,
         * and system-level authentication manager for system users (root).
         *
         * @return AuthenticationManager The primary AuthenticationManager instance.
         * @throws IOException Thrown if there is an error creating the authentication manager directory.
         */
        public static function getAuthenticationManager(): AuthenticationManager
        {
            $userManager = self::getUserAuthenticationManager();
            if($userManager !== null)
            {
                return $userManager;
            }

            return self::getSystemAuthenticationManager();
        }

        /**
         * Gets the user-level TrustStore instance, initializing it if necessary.
         * Returns null when running as root/system user or if the user directory is unavailable.
         *
         * @return TrustStore|null The user-level TrustStore instance, or null if unavailable.
         */
        public static function getUserTrustStore(): ?TrustStore
        {
            if(self::$userTrustStore === null)
            {
                $userLocation = self::getUserLocation();
                if($userLocation === null)
                {
                    return null;
                }

                self::$userTrustStore = new TrustStore($userLocation);
            }

            return self::$userTrustStore;
        }

        /**
         * Gets the system-level TrustStore instance, initializing it if necessary.
         *
         * @return TrustStore The system-level TrustStore instance.
         */
        public static function getSystemTrustStore(): TrustStore
        {
            if(self::$systemTrustStore === null)
            {
                self::$systemTrustStore = new TrustStore(PathResolver::getSystemLocation());
            }

            return self::$systemTrustStore;
        }

        /**
         * Gets the primary (writable) TrustStore instance, new trusted keys are added to this store.
         * Returns the user-level trust store for regular users and the system-level trust store for system users (root).
         *
         * @return TrustStore The primary TrustStore instance.
         */
        public static function getTrustStore(): TrustStore
        {
            return self::getUserTrustStore() ?? self::getSystemTrustStore();
        }

        /**
         * Gets all the trust stores whose keys are trusted, the user-level trust store (if available) and the
         * system-level trust store.
         *
         * @return TrustStore[] The trust stores.
         */
        public static function getTrustStores(): array
        {
            $stores = [];
            $userStore = self::getUserTrustStore();
            if($userStore !== null)
            {
                $stores[] = $userStore;
            }

            $stores[] = self::getSystemTrustStore();
            return $stores;
        }

        /**
         * Gets a repository configuration by name from either repository manager.
         *
         * @param string $name The name of the repository
         * @return RepositoryConfiguration|null The RepositoryConfiguration if found, null otherwise
         * @throws IOException Thrown if there is an error accessing the repository managers
         */
        public static function getRepository(string $name): ?RepositoryConfiguration
        {
            return self::getSystemRepositoryManager()->getRepository($name) ?? self::getUserRepositoryManager()?->getRepository($name)
                ?? PieRepository::getBuiltinConfiguration($name);
        }

        /**
         * Checks if a repository exists in either repository manager.
         *
         * @param string $name The name of the repository
         * @return bool True if the repository exists, false otherwise
         * @throws IOException Thrown if there is an error accessing the repository managers
         */
        public static function repositoryExists(string $name): bool
        {
            return self::getSystemRepositoryManager()->repositoryExists($name) || (self::getUserRepositoryManager()?->repositoryExists($name) ?? false);
        }

        /**
         * Gets all repository configurations from both repository managers.
         *
         * @return RepositoryConfiguration[] An array of RepositoryConfigurations
         * @throws IOException Thrown if there is an error accessing the repository managers
         */
        public static function getRepositories(): array
        {
            return array_merge(
                self::getSystemRepositoryManager()->getEntries(),
                self::getUserRepositoryManager()?->getEntries() ?? []
            );
        }

        /**
         * Executes a package from either a file path or package manager.
         *
         * This method supports two ways of executing a package:
         *  1. From a file directly (package parameter is a file path)
         *  2. From the package manager (package parameter is a package name)
         *
         * @param string $package The path to the package file or the package name
         * @param string $version The version of the package to execute (ignored for file paths, default 'latest')
         * @param string|null $executionUnit The specific execution unit to run (null for default)
         * @param array $arguments Arguments to pass to the executed package
         * @return mixed The result from the package execution
         * @throws IOException If the package file cannot be accessed
         * @throws OperationException If the package or version is not found in the package manager
         */
        public static function execute(string $package, string $version='latest', ?string $executionUnit=null, array $arguments=[]): mixed
        {
            Logger::getLogger()?->debug(sprintf('Execute requested: %s@%s, unit=%s', $package, $version, $executionUnit ?? 'default'));
            self::initializeStreamWrapper();

            // Determine if package is a file path or package name
            // Resolve relative paths to absolute paths before checking if file exists
            $resolvedPackage = IO::isAbsolutePath($package) ? $package : IO::resolvePath($package);
            
            if(IO::isFile($resolvedPackage))
            {
                $packagePath = IO::getRealPath($resolvedPackage);
                Logger::getLogger()?->verbose(sprintf('Executing package from file: %s', $packagePath));
            }
            else
            {
                // Look up package in package manager
                $packagePath = self::getPackagePath($package, $version);
                if($packagePath === null)
                {
                    throw new OperationException(sprintf('Package "%s" version "%s" not found in package managers', $package, $version));
                }

                Logger::getLogger()?->verbose(sprintf('Executing package from package manager: %s@%s', $package, $version));
            }

            // Create package reader with cache for faster loading
            $packageReader = new PackageReader($packagePath, true);
            Logger::getLogger()?->verbose(sprintf('Executing package: %s, unit=%s, args=%d', $packageReader->getAssembly()->getPackage(), $executionUnit ?? 'default', count($arguments)));

            // Execute the package
            return $packageReader->execute($executionUnit, $arguments);
        }

        /**
         * Checks if the current user is a system user (root on Unix, Administrator on Windows).
         *
         * @return bool True if running as system user, false otherwise
         */
        public static function isSystemUser(): bool
        {
            // Check if running as root on Unix-like systems
            if (function_exists('posix_geteuid') && posix_geteuid() === 0)
            {
                return true;
            }

            // Check if running with elevated privileges on Windows
            if (PHP_OS_FAMILY === 'Windows')
            {
                $identity = shell_exec('whoami /groups 2>nul | findstr /i "S-1-16-12288" 2>nul');
                if ($identity !== null && trim($identity) !== '')
                {
                    return true;
                }
            }

            return false;
        }

        /**
         * Imports a package from the package manager
         *
         * @param string $package The package name
         * @param string $version The version of the package (use 'latest' for the most recent version)
         * @return PackageReader Returns the PackageReader
         * @throws IOException Thrown if there is an error reading the package file
         * @throws OperationException Thrown if the package or version is not found
         */
        private static function importFromPackageManager(string $package, string $version='latest'): PackageReader
        {
            Logger::getLogger()?->debug(sprintf('Looking up package in package managers: %s@%s', $package, $version));

            // Try user package manager first
            $userManager = self::getUserPackageManager();
            if($userManager !== null && $userManager->entryExists($package, $version))
            {
                Logger::getLogger()?->verbose(sprintf('Package found in user manager: %s@%s', $package, $version));
                $packagePath = $userManager->getPackagePath($package, $version);
                return self::importFromFile($packagePath);
            }

            // Try system package manager
            $systemManager = self::getSystemPackageManager();
            if($systemManager->entryExists($package, $version))
            {
                Logger::getLogger()?->verbose(sprintf('Package found in system manager: %s@%s', $package, $version));
                $packagePath = $systemManager->getPackagePath($package, $version);
                return self::importFromFile($packagePath);
            }

            // If exact version not found and not 'latest', try semver matching
            if($version !== 'latest')
            {
                Logger::getLogger()?->debug(sprintf('Exact version not found, trying semver matching for: %s@%s', $package, $version));
                $satisfyingVersion = self::findSatisfyingVersion($package, $version, $userManager, $systemManager);
                if($satisfyingVersion !== null)
                {
                    Logger::getLogger()?->verbose(sprintf('Found satisfying version: %s@%s', $package, $satisfyingVersion));
                    // Check user manager first
                    if($userManager !== null && $userManager->entryExists($package, $satisfyingVersion))
                    {
                        $packagePath = $userManager->getPackagePath($package, $satisfyingVersion);
                        return self::importFromFile($packagePath);
                    }

                    // Check system manager
                    if($systemManager->entryExists($package, $satisfyingVersion))
                    {
                        $packagePath = $systemManager->getPackagePath($package, $satisfyingVersion);
                        return self::importFromFile($packagePath);
                    }
                }
                else
                {
                    Logger::getLogger()?->debug(sprintf('No satisfying version found for: %s@%s', $package, $version));
                }
            }

            throw new OperationException(sprintf('Package "%s" version "%s" not found in package managers', $package, $version));
        }

        /**
         * Constructs a PackageReader instance based off a package file on disk. The package metadata cache (APCu or
         * the .cache file next to installed packages) is used when available, it is validated against the package
         * file so a modified package is always parsed again.
         *
         * @param string $packagePath The file path to the package
         * @return PackageReader Returns the PackageReader
         * @throws IOException Thrown if the file cannot be read/found
         */
        private static function importFromFile(string $packagePath): PackageReader
        {
            $realPath = IO::getRealPath($packagePath);

            if(!IO::isFile($realPath))
            {
                throw new IOException($realPath, 'Package path is not a file');
            }

            if(!IO::isReadable($realPath))
            {
                throw new IOException($realPath, 'Package file is not readable');
            }

            return new PackageReader($realPath, true);
        }

        /**
         * Initializes the StreamWrapper if not already initialized.
         * This is called automatically on the first package import.
         *
         * @return void
         */
        private static function initializeStreamWrapper(): void
        {
            if (self::$streamWrapperInitialized)
            {
                return;
            }

            StreamWrapper::register();
            ComposerCompat::registerInstalledVersionsFallback();
            self::$streamWrapperInitialized = true;
        }

        /**
         * Registers an autoloader for the given package.
         * 
         * Extracts the autoloader mapping from the package header and registers
         * a custom autoloader function that maps class names to ncc:// protocol paths.
         *
         * @param PackageReader $packageReader The package reader to register an autoloader for
         * @noinspection PhpRedundantOptionalArgumentInspection
         * @noinspection PhpConditionCheckedByNextConditionInspection
         */
        private static function registerAutoloader(PackageReader $packageReader): void
        {
            $packageName = $packageReader->getAssembly()->getPackage();
            
            // Check if autoloader already registered for this package
            if(isset(self::$registeredAutoloaders[$packageName]))
            {
                return;
            }
            
            $autoloaderMapping = $packageReader->getHeader()->getAutoloader();
            
            // If no autoloader mapping, nothing to register
            if($autoloaderMapping === null || empty($autoloaderMapping))
            {
                return;
            }
            
            $optimizedPath = $packageReader->getOptimizedPath();
            if($optimizedPath !== null)
            {
                $prefix = 'ncc://' . $packageName . '/';
                $prefixLength = strlen($prefix);
                $basePath = $optimizedPath . DIRECTORY_SEPARATOR;
                foreach($autoloaderMapping as $mappedClass => $filePath)
                {
                    if(str_starts_with($filePath, $prefix))
                    {
                        $autoloaderMapping[$mappedClass] = $basePath . substr($filePath, $prefixLength);
                    }
                }

                Logger::getLogger()?->verbose(sprintf('Using optimized installation for %s: %s', $packageName, $optimizedPath));
            }

            $lowercaseMapping = [];
            foreach($autoloaderMapping as $mappedClass => $filePath)
            {
                $lowercaseMapping[strtolower($mappedClass)] ??= $filePath;
            }

            // Create the autoloader closure
            $autoloader = function(string $className) use ($autoloaderMapping, $lowercaseMapping): bool
            {
                // Try case-sensitive match first, then case-insensitive match as fallback
                $filePath = $autoloaderMapping[$className] ?? $lowercaseMapping[strtolower($className)] ?? null;
                if($filePath === null)
                {
                    return false;
                }

                try
                {
                    require_once $filePath;
                    return true;
                }
                catch(Exception $e)
                {
                    trigger_error(sprintf('NCC Autoloader: Failed to load "%s" from "%s": %s', $className, $filePath, $e->getMessage()), E_USER_WARNING);
                    return false;
                }
            };
            
            // Register the autoloader
            $registered = spl_autoload_register($autoloader, true, false);
            
            if($registered)
            {
                self::$registeredAutoloaders[$packageName] = $autoloader;
                // Keep the Composer\InstalledVersions fallback behind the package autoloaders
                ComposerCompat::registerInstalledVersionsFallback();
            }
            else
            {
                trigger_error(sprintf('NCC Autoloader: Failed to register autoloader for package "%s"', $packageName), E_USER_WARNING);
            }
        }

        /**
         * Finds a satisfying version for a package using semver matching.
         *
         * @param string $package The package name
         * @param string $requestedVersion The requested version constraint
         * @param PackageManager|null $userManager User package manager
         * @param PackageManager $systemManager System package manager
         * @return string|null The satisfying version or null if none found
         */
        private static function findSatisfyingVersion(string $package, string $requestedVersion, ?PackageManager $userManager, PackageManager $systemManager): ?string
        {
            // Collect all available versions for this package
            $availableVersions = [];
            
            // Get versions from user manager
            if($userManager !== null)
            {
                foreach($userManager->getAllVersions($package) as $entry)
                {
                    $availableVersions[] = $entry->getVersion();
                }
            }
            
            // Get versions from system manager
            foreach($systemManager->getAllVersions($package) as $entry)
            {
                $availableVersions[] = $entry->getVersion();
            }
            
            if(empty($availableVersions))
            {
                return null;
            }
            
            // Remove duplicates
            $availableVersions = array_unique($availableVersions);
            
            try
            {
                // Try to find a satisfying version using semver
                // First, try as-is (in case it's already a constraint like ^1.0 or ~2.3)
                $satisfying = Semver::satisfiedBy($availableVersions, $requestedVersion);
                
                if(!empty($satisfying))
                {
                    // Return the highest satisfying version
                    return Semver::rsort($satisfying)[0];
                }
                
                // If no match found with exact version, try normalizing trailing .0 segments
                // (e.g., 1.33.0.0 -> 1.33.0)
                $normalized = preg_replace('/\.0+$/', '', $requestedVersion);
                if($normalized !== $requestedVersion)
                {
                    $satisfying = Semver::satisfiedBy($availableVersions, $normalized);
                    if(!empty($satisfying))
                    {
                        return Semver::rsort($satisfying)[0];
                    }
                }
                
                // If still no match and the version looks like a specific version (e.g., "7.4.0"),
                // try with caret constraint (^) for compatible versions
                if(preg_match('/^\d+\.\d+(\.\d+)?$/', $requestedVersion))
                {
                    $satisfying = Semver::satisfiedBy($availableVersions, '^' . $requestedVersion);
                    if(!empty($satisfying))
                    {
                        return Semver::rsort($satisfying)[0];
                    }
                }
            }
            catch(Exception $e)
            {
                // Semver matching failed, return null
                return null;
            }
            
            return null;
        }
    }
