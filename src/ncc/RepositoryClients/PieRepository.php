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

    namespace ncc\RepositoryClients;

    use InvalidArgumentException;
    use ncc\Abstracts\AbstractAuthentication;
    use ncc\Abstracts\AbstractRepository;
    use ncc\Classes\Console;
    use ncc\Classes\Logger;
    use ncc\Classes\PieOutput;
    use ncc\Enums\RepositoryType;
    use ncc\Exceptions\OperationException;
    use ncc\Libraries\pie\Composer\Composer;
    use ncc\Libraries\pie\Composer\IO\IOInterface;
    use ncc\Libraries\pie\Composer\Repository\PlatformRepository;
    use ncc\Libraries\pie\Php\Pie\ComposerIntegration\ComposerIntegrationHandler;
    use ncc\Libraries\pie\Php\Pie\ComposerIntegration\PhpBinaryPathBasedPlatformRepository;
    use ncc\Libraries\pie\Php\Pie\ComposerIntegration\PieComposerFactory;
    use ncc\Libraries\pie\Php\Pie\ComposerIntegration\PieComposerRequest;
    use ncc\Libraries\pie\Php\Pie\ComposerIntegration\PieJsonEditor;
    use ncc\Libraries\pie\Php\Pie\ComposerIntegration\PieOperation;
    use ncc\Libraries\pie\Php\Pie\Container;
    use ncc\Libraries\pie\Php\Pie\DependencyResolver\BundledPhpExtensionRefusal;
    use ncc\Libraries\pie\Php\Pie\ExtensionType;
    use ncc\Libraries\pie\Php\Pie\File\Sudo;
    use ncc\Libraries\pie\Php\Pie\File\SudoNotFoundOnSystem;
    use ncc\Libraries\pie\Php\Pie\File\SudoRequiresInteractiveTerminal;
    use ncc\Libraries\pie\Php\Pie\DependencyResolver\DependencyInstaller\PrescanSystemDependencies;
    use ncc\Libraries\pie\Php\Pie\DependencyResolver\DependencyResolver;
    use ncc\Libraries\pie\Php\Pie\DependencyResolver\RequestedPackageAndVersion;
    use ncc\Libraries\pie\Php\Pie\DependencyResolver\ResolvedPackageRequest;
    use ncc\Libraries\pie\Php\Pie\DependencyResolver\UnableToResolveRequirement;
    use ncc\Libraries\pie\Php\Pie\Platform\PackageManager;
    use ncc\Libraries\pie\Php\Pie\Platform\TargetPhp\PhpBinaryPath;
    use ncc\Libraries\pie\Php\Pie\Platform\TargetPlatform;
    use ncc\Libraries\pie\Php\Pie\SelfManage\BuildTools\CheckAllBuildTools;
    use ncc\Libraries\pie\Psr\Container\ContainerExceptionInterface;
    use ncc\Libraries\pie\Psr\Container\ContainerInterface;
    use ncc\Libraries\pie\Psr\Container\NotFoundExceptionInterface;
    use ncc\Libraries\pie\Symfony\Component\Console\Input\ArrayInput;
    use ncc\Libraries\pie\Symfony\Component\Console\Input\InputInterface;
    use ncc\Libraries\pie\Symfony\Component\Console\Output\OutputInterface;
    use ncc\Libraries\Process\Process;
    use ncc\Libraries\semver\Semver;
    use ncc\Objects\PackageSource;
    use ncc\Objects\RemotePackage;
    use ncc\Objects\RepositoryConfiguration;
    use ncc\Runtime;
    use Throwable;

    class PieRepository extends AbstractRepository
    {
        public const string BUILTIN_NAME = 'pie';
        public const string DEFAULT_HOST = 'packagist.org';

        private static bool $loaded = false;

        /**
         * Initializes a PIE repository using the provided configuration and optional authentication.
         *
         * @param RepositoryConfiguration $configuration Repository configuration that must be of type PIE.
         * @param AbstractAuthentication|null $authentication Optional authentication used for repository access.
         * @return void
         * @throws InvalidArgumentException When the repository configuration type is not PIE.
         */
        public function __construct(RepositoryConfiguration $configuration, ?AbstractAuthentication $authentication=null)
        {
            parent::__construct($configuration, $authentication);
            if($configuration->getType() !== RepositoryType::PIE)
            {
                Logger::getLogger()?->error(sprintf('Invalid repository type for PieRepository, expected %s, got %s', RepositoryType::PIE->value, $configuration->getType()->value));
                throw new InvalidArgumentException(sprintf('Invalid repository type for PieRepository, expected %s, got %s', RepositoryType::PIE->value, $configuration->getType()->value));
            }

            Logger::getLogger()?->debug(sprintf('Initialized PieRepository for host %s', $configuration->getHost()));
        }

        /**
         * Returns the built-in pie repository configuration for the given repository name, this keeps "@pie"
         * dependencies working when the repository isn't configured. It's never saved to the repository manager.
         *
         * @param string $name The repository name
         * @return RepositoryConfiguration|null The built-in configuration, or null if the name isn't the built-in one
         */
        public static function getBuiltinConfiguration(string $name): ?RepositoryConfiguration
        {
            if(strtolower($name) !== self::BUILTIN_NAME)
            {
                return null;
            }

            return new RepositoryConfiguration(self::BUILTIN_NAME, RepositoryType::PIE, self::DEFAULT_HOST);
        }

        /**
         * Returns True if the given package source comes from a pie repository and is therefore a PHP extension
         *
         * @param PackageSource|null $source The package source to check
         * @return bool True if the source's repository is a pie repository
         */
        public static function isPieSource(?PackageSource $source): bool
        {
            if($source === null || $source->getRepository() === null)
            {
                return false;
            }

            // The built-in name is checked first, it doesn't need the repository configuration to be loaded
            if(self::getBuiltinConfiguration($source->getRepository()) !== null)
            {
                return true;
            }

            try
            {
                return Runtime::getRepository($source->getRepository())?->getType() === RepositoryType::PIE;
            }
            catch(Throwable $e)
            {
                Logger::getLogger()?->debug(sprintf('Could not look up repository %s: %s', $source->getRepository(), $e->getMessage()));
                return false;
            }
        }

        /**
         * Converts a package source into the pie package request, eg; "xdebug/xdebug:3.4.0"
         *
         * @param PackageSource $source The package source to convert
         * @return string The pie package request
         */
        public static function toRequest(PackageSource $source): string
        {
            $version = self::requestedVersion($source);
            return sprintf('%s/%s', $source->getOrganization(), $source->getName()) . ($version === null ? '' : ':' . $version);
        }

        /**
         * Checks if an installed extension version satisfies the requested version
         *
         * @param string|null $installedVersion The installed version, null if the extension isn't installed
         * @param string|null $requestedVersion The requested version or constraint, null or "latest" for any version
         * @return bool True if the installed version satisfies the request
         */
        public static function isSatisfied(?string $installedVersion, ?string $requestedVersion): bool
        {
            if($installedVersion === null)
            {
                return false;
            }

            if($requestedVersion === null || strtolower($requestedVersion) === 'latest')
            {
                return true;
            }

            try
            {
                return Semver::satisfies($installedVersion, $requestedVersion);
            }
            catch(Throwable)
            {
                return false;
            }
        }

        /**
         * Installs a PHP extension using pie, skipped if a satisfying version is already installed unless the
         * "reinstall" option is set. The caller must have confirmed the installation, missing build tools and system
         * dependencies are installed using the system's package manager.
         *
         * @param PackageSource $source The extension's package source, eg; mongodb/mongodb-extension@pie
         * @param array $options The parsed installation options
         * @return bool True if the extension was installed, False if it was already installed
         * @throws ContainerExceptionInterface
         * @throws NotFoundExceptionInterface
         * @throws OperationException Thrown if the extension cannot be resolved or installed
         */
        public function installExtension(PackageSource $source, array $options=[]): bool
        {
            $reinstall = (bool)($options['reinstall'] ?? false);
            $requestedVersion = self::requestedVersion($source);
            $steps = 7;

            if(!$reinstall && extension_loaded($source->getName()) && self::isSatisfied(phpversion($source->getName()) ?: null, $requestedVersion))
            {
                Console::progressMessage(sprintf('PHP extension %s %s is already installed', $source->getName(), phpversion($source->getName()) ?: ''));
                return false;
            }

            self::load();
            Console::inlineProgress(0, $steps, sprintf('Preparing pie to install %s', self::toRequest($source)));

            $output = new PieOutput();
            $container = $this->createContainer($output);
            /** @var IOInterface $io */
            $io = $container->get(IOInterface::class);
            $requested = new RequestedPackageAndVersion(sprintf('%s/%s', $source->getOrganization(), $source->getName()), $requestedVersion);
            $simplifiedMode = Console::isSimplifiedMode();

            try
            {
                Console::inlineProgress(1, $steps, 'Detecting the PHP installation');
                $targetPlatform = TargetPlatform::fromPhpBinaryPath(PhpBinaryPath::fromCurrentProcess(), null, null);
                $this->configureHost($targetPlatform);

                Console::inlineProgress(2, $steps, sprintf('Resolving %s', self::toRequest($source)));
                $composer = PieComposerFactory::createPieComposer($container, new PieComposerRequest(
                    $io, $targetPlatform, [$requested], PieOperation::Resolve, [], false
                ));
                $platformRepository = PhpBinaryPathBasedPlatformRepository::forTargetPlatform($targetPlatform, $composer);
                $resolved = $this->resolve($container, $composer, $targetPlatform, $platformRepository, $requested, $reinstall);

                $extensionName = $resolved->piePackage->extensionName()->name();
                $installedVersion = $targetPlatform->phpBinaryPath->extensions()[$extensionName] ?? null;
                if(!$reinstall && self::isSatisfied($installedVersion, $requestedVersion))
                {
                    Console::progressMessage(sprintf('PHP extension %s %s is already installed', $extensionName, $installedVersion));
                    return false;
                }

                Console::inlineProgress(3, $steps, sprintf('Installing PHP extension %s (%s)', $extensionName, $resolved->piePackage->prettyNameAndVersion()));
                $this->acquirePrivileges();

                Console::inlineProgress(4, $steps, 'Checking build tools');
                $container->get(CheckAllBuildTools::class)->check($io, PackageManager::detect(), $targetPlatform, true);

                Console::inlineProgress(5, $steps, 'Checking system dependencies');
                try
                {
                    ($container->get(PrescanSystemDependencies::class))($composer, $targetPlatform, $platformRepository, $requested, true);
                }
                catch(Throwable $e)
                {
                    Logger::getLogger()?->warning(sprintf('Skipping the system dependency pre-scan for %s: %s', $extensionName, $e->getMessage()));
                }

                Console::inlineProgress(6, $steps, sprintf('Building PHP extension %s', $extensionName));
                $composer = PieComposerFactory::createPieComposer($container, new PieComposerRequest(
                    $io, $targetPlatform, [$requested], PieOperation::Install, [], true
                ));
                $container->get(ComposerIntegrationHandler::class)->runInstall([$resolved], $composer, $targetPlatform, $reinstall, true);
            }
            catch(OperationException $e)
            {
                throw $e;
            }
            catch(Throwable $e)
            {
                throw new OperationException(self::describeFailure(sprintf('pie failed to install %s: %s', self::toRequest($source), $e->getMessage()), $output), 0, $e);
            }
            finally
            {
                $simplifiedMode ? Console::enableSimplifiedMode() : Console::disableSimplifiedMode();
            }

            Console::inlineProgress(7, $steps, sprintf('Installed PHP extension %s', $extensionName));
            if(!array_key_exists($extensionName, $targetPlatform->phpBinaryPath->extensions()))
            {
                Console::warning(sprintf('PHP extension %s was installed but is not enabled, add "extension=%s" to your php.ini', $extensionName, $extensionName));
            }

            return true;
        }

        /**
         * Resolves the requested PHP extension package for the target platform using pie's dependency resolver.
         *
         * @param ContainerInterface $container Service container used to retrieve the dependency resolver.
         * @param Composer $composer Composer instance providing package and repository context.
         * @param TargetPlatform $targetPlatform Target PHP platform used to evaluate compatibility.
         * @param PlatformRepository $platformRepository Repository containing platform package information.
         * @param RequestedPackageAndVersion $requested Requested package name and version constraint.
         * @param bool $force Whether resolution should ignore constraints that can be forcibly bypassed.
         * @return ResolvedPackageRequest Resolved package request matching the requested package and target platform.
         * @throws OperationException When the requested package cannot be resolved or is not installable as a PHP extension.
         * @throws ContainerExceptionInterface When the dependency resolver fails to resolve the requested package.
         * @throws NotFoundExceptionInterface When the requested package is not found in the repository.
         */
        private function resolve(ContainerInterface $container, Composer $composer, TargetPlatform $targetPlatform, PlatformRepository $platformRepository, RequestedPackageAndVersion $requested, bool $force): ResolvedPackageRequest
        {
            try
            {
                return ($container->get(DependencyResolver::class))($composer, $targetPlatform, $platformRepository, $requested, $force);
            }
            catch(UnableToResolveRequirement $e)
            {
                // pie only checks the package type once a version qualifies, so a library reports platform requirements instead
                $nonExtensionType = self::findNonExtensionType($composer, $requested->package);
                if($nonExtensionType !== null)
                {
                    throw new OperationException(sprintf('%s is a %s package, not a PHP extension, declare it as a regular dependency instead (eg; %s@packagist)', $requested->package, $nonExtensionType, $requested->package), 0, $e);
                }

                throw new OperationException(self::formatPieMessage(sprintf('Cannot find a version of PHP extension %s compatible with PHP %s', $requested->prettyNameAndVersion(), $targetPlatform->phpBinaryPath->version()), $e->getMessage()), 0, $e);
            }
            catch(BundledPhpExtensionRefusal $e)
            {
                throw new OperationException(self::formatPieMessage(sprintf('%s is bundled with PHP, install it using your system\'s package manager instead', $requested->package), $e->getMessage()), 0, $e);
            }
            catch(InvalidArgumentException $e)
            {
                throw new OperationException(self::formatPieMessage(sprintf('%s cannot be installed with pie because its package metadata is invalid, report this to the package\'s maintainers', $requested->package), $e->getMessage()), 0, $e);
            }
        }

        /**
         * Finds the Composer package type when the package is not an extension type.
         *
         * @param Composer $composer Composer instance used to query configured repositories.
         * @param string $package Package name to look up.
         *
         * @return string|null The first matching package type when no matches are extension types, or null when the type cannot be determined or the package is an extension.
         */
        private static function findNonExtensionType(Composer $composer, string $package): ?string
        {
            try
            {
                $packages = $composer->getRepositoryManager()->findPackages($package, '*');
            }
            catch(Throwable $e)
            {
                Logger::getLogger()?->debug(sprintf('Could not look up the package type of %s: %s', $package, $e->getMessage()));
                return null;
            }

            if(count($packages) === 0)
            {
                return null;
            }

            foreach($packages as $candidate)
            {
                if(ExtensionType::isValid($candidate->getType()))
                {
                    return null;
                }
            }

            return $packages[0]->getType();
        }

        /**
         * Removes Symfony console formatting (eg; "<warning>text</>") from a message pie or Composer wrote
         *
         * @param string $message The formatted message
         * @return string The plain message
         */
        public static function stripFormatting(string $message): string
        {
            return preg_replace('#</>|</?[a-z][a-z0-9=;,_-]*>#i', '', $message) ?? $message;
        }

        /**
         * Formats a pie message by stripping formatting, removing empty lines, and appending the remaining lines to the summary.
         *
         * @param string $summary Summary text used as the beginning of the formatted message.
         * @param string $pieMessage Raw pie message to normalize and include in the formatted output.
         * @return string Formatted message, or the original summary when the pie message has no content.
         */
        private static function formatPieMessage(string $summary, string $pieMessage): string
        {
            $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', self::stripFormatting($pieMessage))), static fn(string $line) => $line !== ''));
            if(count($lines) === 0)
            {
                return $summary;
            }

            $message = $summary . ': ' . array_shift($lines);
            foreach($lines as $line)
            {
                $message .= PHP_EOL . '  - ' . $line;
            }

            return $message;
        }

        /**
         * Creates a non-interactive dependency injection container configured with the provided output.
         *
         * @param PieOutput $output Output instance to register in the container.
         * @return ContainerInterface Configured container instance.
         */
        private function createContainer(PieOutput $output): ContainerInterface
        {
            $input = new ArrayInput([]);
            $input->setInteractive(false); // ncc already asked the user to confirm the installation

            $container = Container::factory();
            $container->instance(InputInterface::class, $input);
            $container->instance(OutputInterface::class, $output);

            return $container;
        }

        /**
         * Configures the target platform to use the configured host as a pie repository when it differs from the default host.
         *
         * @param TargetPlatform $targetPlatform Target platform whose pie configuration should be updated.
         * @return void
         */
        private function configureHost(TargetPlatform $targetPlatform): void
        {
            if(strtolower($this->getConfiguration()->getHost()) === self::DEFAULT_HOST)
            {
                return;
            }

            $url = sprintf('%s://%s', $this->getConfiguration()->isSslEnabled() ? 'https' : 'http', $this->getConfiguration()->getHost());
            Logger::getLogger()?->verbose(sprintf('Adding %s as a pie repository', $url));
            PieJsonEditor::fromTargetPlatform($targetPlatform)->ensureExists()->addRepository('composer', $url);
        }

        /**
         * Attempts to pre-authenticate elevated privileges for PIE operations when the current process is not running as root.
         *
         * @return void
         */
        private function acquirePrivileges(): void
        {
            if(TargetPlatform::isRunningAsRoot())
            {
                return;
            }

            try
            {
                $sudo = Sudo::find();
            }
            catch(SudoNotFoundOnSystem|SudoRequiresInteractiveTerminal $e)
            {
                // pie can't elevate either, it explains this itself if a step needs privileges
                Logger::getLogger()?->verbose(sprintf('Not pre-authenticating for pie: %s', $e->getMessage()));
                return;
            }

            $isAuthorised = static fn(): bool => (new Process([$sudo, '-n', 'true']))->run() === 0;
            if($isAuthorised())
            {
                return;
            }

            if(Process::isTtySupported())
            {
                // Console::out() redraws the progress bar, so the bar is cleared after it to keep the prompt on its own line
                Console::out('Installing a PHP extension needs elevated privileges, you may be asked to authenticate.');
                Console::suspendProgress();
                $validate = new Process([$sudo, '-v']);
                $validate->setTty(true);
                $validate->setTimeout(null);
                $validate->run();
                Console::resumeProgress();
            }

            if(!$isAuthorised())
            {
                Logger::getLogger()?->verbose(sprintf('%s did not keep the authentication, pie may ask again during the build', $sudo));
                Console::clearInlineProgress();
                Console::enableSimplifiedMode();
            }
        }

        /**
         * Loads the bundled pie into the current process, pie has its own autoloader so ncc's runtime never indexes it
         *
         * @throws OperationException Thrown if the current PHP runtime cannot run pie or pie is not bundled
         */
        private static function load(): void
        {
            if(self::$loaded)
            {
                return;
            }

            // pie's phar stub normally performs these checks, they're not part of pie's source
            if(PHP_VERSION_ID < 80100 || PHP_VERSION_ID >= 80700)
            {
                throw new OperationException(sprintf('pie does not support PHP %s', PHP_VERSION));
            }

            $missingExtensions = array_filter(['filter', 'openssl'], static fn(string $extension) => !extension_loaded($extension));
            if(!extension_loaded('mbstring') && !extension_loaded('iconv'))
            {
                $missingExtensions[] = 'mbstring or iconv';
            }

            if(count($missingExtensions) > 0)
            {
                throw new OperationException(sprintf('pie requires the PHP extensions: %s', implode(', ', $missingExtensions)));
            }

            $piePath = __DIR__ . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'Libraries' . DIRECTORY_SEPARATOR . 'pie';
            if(!file_exists($piePath . DIRECTORY_SEPARATOR . 'Autoloader.php'))
            {
                throw new OperationException('pie is not bundled with this build of ncc');
            }

            require_once $piePath . DIRECTORY_SEPARATOR . 'Autoloader.php';

            // Function files (eg; Safe's functions and polyfill bootstraps) that Composer would autoload
            foreach(require $piePath . DIRECTORY_SEPARATOR . 'autoload_files.php' as $file)
            {
                require_once $piePath . DIRECTORY_SEPARATOR . $file;
            }

            self::$loaded = true;
        }

        /**
         * Returns the requested package version, treating an unspecified or "latest" version as no specific version request
         *
         * @param PackageSource $source Source package metadata containing the requested version value
         * @return string|null Requested version string, or null when the version is not set or is "latest"
         */
        private static function requestedVersion(PackageSource $source): ?string
        {
            $version = $source->getVersion();
            return ($version === null || strtolower($version) === 'latest') ? null : $version;
        }

        /**
         * Describes a failure by appending recent PIE output and, when available, relevant build errors from saved output.
         *
         * @param string $message The initial failure message to describe.
         * @param PieOutput $output The PIE output source used to retrieve recent output lines.
         * @return string The failure message augmented with recent output and detected build errors.
         */
        private static function describeFailure(string $message, PieOutput $output): string
        {
            $recentLines = $output->getRecentLines();
            if(count($recentLines) > 0)
            {
                $message .= PHP_EOL . 'pie output:' . PHP_EOL . '  ' . implode(PHP_EOL . '  ', array_slice($recentLines, -8));
            }

            if(preg_match('/Output was saved in "([^"]+)"/', $message, $matches) && is_readable($matches[1]))
            {
                $errors = preg_grep('/\berror:/', file($matches[1], FILE_IGNORE_NEW_LINES) ?: []);
                if(count($errors) > 0)
                {
                    $message .= PHP_EOL . 'Build errors:' . PHP_EOL . '  ' . implode(PHP_EOL . '  ', array_slice(array_values($errors), 0, 5));
                }
            }

            return $message;
        }

        /**
         * @inheritDoc
         */
        public function getAll(string $group, string $project, ?string $version=null, ?array &$errors=null): array
        {
            throw self::noPackages();
        }

        /**
         * @inheritDoc
         */
        public function getTags(string $group, string $project): array
        {
            throw self::noPackages();
        }

        /**
         * @inheritDoc
         */
        public function getLatestTag(string $group, string $project): string
        {
            throw self::noPackages();
        }

        /**
         * @inheritDoc
         */
        public function getTagArchive(string $group, string $project, string $tag): ?RemotePackage
        {
            throw self::noPackages();
        }

        /**
         * @inheritDoc
         */
        public function getReleases(string $group, string $project): array
        {
            throw self::noPackages();
        }

        /**
         * @inheritDoc
         */
        public function getLatestRelease(string $group, string $project): string
        {
            throw self::noPackages();
        }

        /**
         * @inheritDoc
         */
        public function getReleaseArchive(string $group, string $project, string $release): ?RemotePackage
        {
            throw self::noPackages();
        }

        /**
         * @inheritDoc
         */
        public function getReleasePackage(string $group, string $project, string $release): ?RemotePackage
        {
            throw self::noPackages();
        }

        /**
         * @inheritDoc
         */
        public function getReleaseAssetUrl(string $group, string $project, string $release, string $assetName): ?string
        {
            throw self::noPackages();
        }

        /**
         * @inheritDoc
         */
        protected function fetchGit(string $group, string $project): ?RemotePackage
        {
            throw self::noPackages();
        }

        /**
         * Creates an exception indicating that PIE repositories install PHP extensions and do not provide NCC packages.
         *
         * @return OperationException The exception describing the unsupported NCC package request.
         */
        private static function noPackages(): OperationException
        {
            return new OperationException('pie repositories install PHP extensions, they do not provide ncc packages');
        }
    }
