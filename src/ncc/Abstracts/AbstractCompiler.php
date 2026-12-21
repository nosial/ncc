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

    namespace ncc\Abstracts;

    use InvalidArgumentException;
    use ncc\RepositoryClients\PieRepository;
    use ncc\Classes\ExecutionUnitRunner;
    use ncc\Classes\FileCollector;
    use ncc\Libraries\fslib\IO;
    use ncc\Classes\Logger;
    use ncc\CLI\Commands\Helper;
    use ncc\Enums\ExecutionUnitType;
    use ncc\Exceptions\InvalidPropertyException;
    use ncc\Exceptions\OperationException;
    use ncc\Libraries\fslib\IOException;
    use ncc\Objects\PackageSource;
    use ncc\Objects\Project;
    use ncc\Objects\Project\BuildConfiguration;
    use ncc\Objects\ResolvedDependency;
    use ncc\Objects\Signing\SigningKey;

    abstract class AbstractCompiler
    {
        private string $projectPath;
        private Project $projectConfiguration;
        /**
         * @var string[]
         */
        private array $includeComponents;
        /**
         * @var string[]
         */
        private array $excludeComponents;
        /**
         * @var string[]
         */
        private array $includeResources;
        /**
         * @var string[]
         */
        private array $excludeResources;
        private string $sourcePath;
        private string $outputPath;
        private BuildConfiguration $buildConfiguration;
        /**
         * @var string[]
         */
        private array $sourceComponents;
        /**
         * @var string[]
         */
        private array $sourceResources;
        /**
         * @var string[]
         */
        private array $requiredExecutionUnits;
        /**
         * @var string[]
         */
        private array $temporaryExecutionUnits;
        private array $packageDependencies;
        private bool $staticallyLinked;
        private string $buildNumber;
        private ?SigningKey $signingKey = null;

        /**
         * AbstractCompiler constructor. This class is intended to be extended and usd to create different compilers,
         * the purpose of this class is to set up the compiler for pre-compile while collecting/preparing the information
         * about the environment so that the implementing compiler can simply grab what resources and information it
         * may require at compile-time.
         *
         * @param string $projectFilePath The path to the project configuration file or the project directory.
         * @param string $buildConfiguration The build configuration to use.
         * @throws IOException Thrown if there was an IO error.
         * @throws OperationException Thrown if there was an error setting up the compiler.
         */
        public function __construct(string $projectFilePath, string $buildConfiguration)
        {
            Logger::getLogger()?->debug(sprintf('Initializing compiler with project file: %s, build configuration: %s', $projectFilePath, $buildConfiguration));
            
            $projectFilePath = Helper::resolveProjectConfigurationPath($projectFilePath);
            if($projectFilePath === null)
            {
                Logger::getLogger()?->error('No project configuration file found');
                throw new OperationException("No project configuration file found");
            }

            $this->projectPath = realpath(dirname($projectFilePath)) ?: dirname($projectFilePath);
            Logger::getLogger()?->verbose(sprintf('Project path resolved to: %s', $this->projectPath));
            
            $this->projectConfiguration = Project::fromFile($projectFilePath, true);
            Logger::getLogger()?->verbose(sprintf('Loaded project configuration from: %s', $projectFilePath));

            try
            {
                $this->projectConfiguration->validate();
                Logger::getLogger()?->debug('Project configuration validated successfully');
            }
            catch(InvalidPropertyException $e)
            {
                Logger::getLogger()?->error(sprintf('Project configuration validation failed: %s', $e->getMessage()));
                throw new OperationException("Project configuration is invalid: " . $e->getMessage(), $e->getCode(), $e);
            }

            if(!$this->projectConfiguration->buildConfigurationExists($buildConfiguration))
            {
                Logger::getLogger()?->error(sprintf('Build configuration "%s" not found in project', $buildConfiguration));
                throw new OperationException("Build configuration '$buildConfiguration' does not exist in project configuration");
            }

            $this->buildConfiguration = $this->projectConfiguration->getBuildConfiguration($buildConfiguration);
            Logger::getLogger()?->verbose(sprintf('Using build configuration: %s', $buildConfiguration));
            $this->sourcePath = $this->projectPath . DIRECTORY_SEPARATOR . $this->projectConfiguration->getSourcePath();
            $this->sourcePath = realpath($this->sourcePath) ?: $this->sourcePath;
            $this->outputPath = $this->projectPath . DIRECTORY_SEPARATOR . $this->buildConfiguration->getOutput();
            Logger::getLogger()?->verbose(sprintf('Source path: %s', $this->sourcePath));
            Logger::getLogger()?->verbose(sprintf('Output path: %s', $this->outputPath));
            
            $this->includeComponents = array_merge(['*.php'], $this->buildConfiguration->getIncludedComponents());
            $this->excludeComponents = $this->buildConfiguration->getExcludedComponents();
            $this->includeResources = $this->buildConfiguration->getIncludedResources();
            $this->excludeResources = array_merge(['*.php'], $this->buildConfiguration->getExcludedResources());
            Logger::getLogger()?->debug(sprintf('Component patterns - Include: %d, Exclude: %d', count($this->includeComponents), count($this->excludeComponents)));
            Logger::getLogger()?->debug(sprintf('Resource patterns - Include: %d, Exclude: %d', count($this->includeResources), count($this->excludeResources)));
            $this->requiredExecutionUnits = [];
            $this->sourceComponents = [];
            $this->sourceResources = [];
            $this->temporaryExecutionUnits = [];
            $this->packageDependencies = [];

            if($this->projectConfiguration->getEntryPoint() !== null)
            {
                $this->requiredExecutionUnits[] = $this->getProjectConfiguration()->getEntryPoint();
                Logger::getLogger()?->verbose(sprintf('Entry point unit: %s', $this->getProjectConfiguration()->getEntryPoint()));
            }

            foreach($this->projectConfiguration->getExecutionUnits() ?? [] as $executionUnit)
            {
                if($executionUnit->isComposerBin() && !in_array($executionUnit->getName(), $this->requiredExecutionUnits, true))
                {
                    $this->requiredExecutionUnits[] = $executionUnit->getName();
                }
            }

            if($this->projectConfiguration->getPreInstall() !== null)
            {
                $this->requiredExecutionUnits = array_merge($this->requiredExecutionUnits, $this->getProjectConfiguration()->getPreInstall());
                Logger::getLogger()?->verbose(sprintf('Pre-install unit: %s', implode(', ', $this->getProjectConfiguration()->getPreInstall())));
            }

            if($this->projectConfiguration->getPostInstall() !== null)
            {
                $this->requiredExecutionUnits = array_merge($this->requiredExecutionUnits, $this->getProjectConfiguration()->getPostInstall());
                Logger::getLogger()?->verbose(sprintf('Post-install unit: %s', implode(', ', $this->getProjectConfiguration()->getPostInstall())));
            }

            if($this->projectConfiguration->getPreCompile() !== null)
            {
                $this->temporaryExecutionUnits = array_merge($this->temporaryExecutionUnits, $this->getProjectConfiguration()->getPreCompile());
                Logger::getLogger()?->verbose(sprintf('Pre-compile unit: %s', implode(', ', $this->getProjectConfiguration()->getPreCompile())));
            }

            if($this->projectConfiguration->getPostCompile() !== null)
            {
                $this->temporaryExecutionUnits = array_merge($this->temporaryExecutionUnits, $this->getProjectConfiguration()->getPostCompile());
                Logger::getLogger()?->verbose(sprintf('Post-compile unit: %s', implode(', ', $this->getProjectConfiguration()->getPostCompile())));
            }

            if(isset($this->buildConfiguration->getOptions()['static']))
            {
                $this->staticallyLinked = (bool) $this->buildConfiguration->getOptions()['static'];
                Logger::getLogger()?->verbose(sprintf('Static linking: %s', $this->staticallyLinked ? 'enabled' : 'disabled'));
            }
            else
            {
                $this->staticallyLinked = false;
                Logger::getLogger()?->verbose('Static linking: disabled (default)');
            }

            $this->packageDependencies = array_merge($this->packageDependencies, $this->buildConfiguration->getDependencies() ?? [], $this->projectConfiguration->getDependencies() ?? []);
            Logger::getLogger()?->verbose(sprintf('Total package dependencies: %d', count($this->packageDependencies)));
            
            $this->refreshFiles();
        }


        /**
         * Gets the project path.
         *
         * @return string The project path.
         */
        public function getProjectPath(): string
        {
            return $this->projectPath;
        }

        /**
         * Gets the project configuration.
         *
         * @return Project The project configuration.
         */
        public function getProjectConfiguration(): Project
        {
            return $this->projectConfiguration;
        }

        /**
         * Gets the source path of the project.
         *
         * @return string The source path.
         */
        public function getSourcePath(): string
        {
            return $this->sourcePath;
        }

        /**
         * Gets the output file path for the compiled project.
         *
         * @return string The output path.
         */
        public function getOutputPath(): string
        {
            return $this->outputPath;
        }

        /**
         * Gets the build configuration.
         *
         * @return Project\BuildConfiguration The build configuration.
         */
        public function getBuildConfiguration(): Project\BuildConfiguration
        {
            return $this->buildConfiguration;
        }

        /**
         * Gets the list of component file paths.
         *
         * @return array An array of component file paths.
         */
        public function getSourceComponents(): array
        {
            return $this->sourceComponents;
        }

        /**
         * Gets the list of resource file paths.
         *
         * @return array An array of resource file paths.
         */
        public function getSourceResources(): array
        {
            return $this->sourceResources;
        }

        /**
         * Gets the list of required execution unit names that will be included in the final build.
         *
         * @return array An array of required execution unit names.
         */
        public function getRequiredExecutionUnits(): array
        {
            return $this->requiredExecutionUnits;
        }

        /**
         * Gets the list of temporary execution unit names that will only be used during compilation.
         *
         * @return array An array of temporary execution unit names.
         */
        public function getTemporaryExecutionUnits(): array
        {
            return $this->temporaryExecutionUnits;
        }

        public function isStaticallyLinked(): bool
        {
            return $this->staticallyLinked;
        }

        /**
         * Gets the calculated build number of the build.
         *
         * @return string The build number.
         */
        public function getBuildNumber(): string
        {
            return $this->buildNumber;
        }

        /**
         * Returns the key the compiled ncc package is signed with, if any
         *
         * @return SigningKey|null The signing key, null if the package is not signed
         */
        public function getSigningKey(): ?SigningKey
        {
            return $this->signingKey;
        }

        /**
         * Sets the key the compiled ncc package is signed with, compilers that do not produce an ncc package ignore it
         *
         * @param SigningKey|null $signingKey The signing key, null to not sign the package
         * @return void
         */
        public function setSigningKey(?SigningKey $signingKey): void
        {
            $this->signingKey = $signingKey;
        }

        /**
         * Returns the build configurations defined in the project
         *
         * @return array<string,PackageSource>|null An array of PackageSource objects keyed by package name, or null if no dependencies are defined
         */
        protected function getPackageDependencies(): ?array
        {
            return $this->packageDependencies;
        }

        /**
         * Returns a specific dependency by its name
         *
         * @param PackageSource|string $dependency The name of the dependency to retrieve
         * @return PackageSource|null The PackageSource object if found, or null if not found or no dependencies are defined
         */
        protected function getDependency(PackageSource|string $dependency): ?PackageSource
        {
            if(is_string($dependency) && isset($this->packageDependencies[$dependency]))
            {
                return $this->packageDependencies[$dependency];
            }

            if($dependency instanceof PackageSource)
            {
                $dependency = $dependency->getName();
            }

            foreach($this->packageDependencies as $packageSource)
            {
                if((string)$packageSource->getName() === $dependency)
                {
                    return $packageSource;
                }
            }

            return null;
        }

        /**
         * Checks if a dependency with the given name exists
         *
         * @param string $package
         * @return bool True if the dependency exists, false otherwise
         */
        protected function dependencyExists(string $package): bool
        {
            if(isset($this->packageDependencies[$package]))
            {
                return true;
            }

            return $this->getDependency($package) !== null;
        }

        /**
         * Adds a new dependency to the project
         *
         * @param PackageSource|string $dependency The PackageSource object representing the dependency to add
         * @throws InvalidArgumentException If a dependency with the same name already exists
         */
        protected function addDependency(string $package, PackageSource|string $dependency): void
        {
            if(is_string($dependency) && isset($this->packageDependencies[$package]))
            {
                return;
            }

            if(is_string($dependency))
            {
                $dependency = new PackageSource($dependency);
            }

            if($this->packageDependencies === null)
            {
                $this->packageDependencies = [];
            }

            if($this->dependencyExists($package))
            {
                throw new InvalidArgumentException('A dependency with the name \'' . (string)$package . '\' already exists');
            }

            $this->packageDependencies[$package] = $dependency;
        }

        /**
         * Removes a dependency from the project by its name
         *
         * @param PackageSource|string $dependency The name of the dependency to remove
         */
        protected function removeDependency(PackageSource|string $dependency): void
        {
            if($dependency instanceof PackageSource)
            {
                $dependency = (string)$dependency;
            }

            if($this->packageDependencies === null)
            {
                return;
            }

            if(isset($this->packageDependencies[$dependency]))
            {
                unset($this->packageDependencies[$dependency]);
                return;
            }

            foreach($this->packageDependencies as $packageName => $packageSource)
            {
                if((string)$packageSource->getName() === $dependency)
                {
                    unset($this->packageDependencies[$packageName]);
                    return;
                }
            }
        }

        /**
         * Refreshes the list of component and resource files based on the current include/exclude patterns and
         * verifies the required execution units are correctly configured.
         *
         * @throws OperationException Thrown if a required execution unit is not found or misconfigured.
         */
        protected function refreshFiles(): void
        {
            Logger::getLogger()?->debug('Refreshing source files collection');
            
            // Find all the required components/resources in the source path based on the include/exclude patterns.
            $this->sourceComponents = FileCollector::collectFiles($this->sourcePath, $this->includeComponents, $this->excludeComponents);
            $this->sourceComponents = array_values(array_unique(array_merge($this->sourceComponents, $this->collectExplicitComponents())));
            Logger::getLogger()?->verbose(sprintf('Collected %d source components', count($this->sourceComponents)));
            $this->sourceResources = FileCollector::collectFiles($this->sourcePath, $this->includeResources, $this->excludeResources);
            Logger::getLogger()?->verbose(sprintf('Collected %d source resources', count($this->sourceResources)));

            // Verify if all the execution units are correctly configured and that all the required files
            // are available to compile with, temporary units are not included since they are only used during compilation.
            Logger::getLogger()?->debug(sprintf('Verifying %d required execution units', count($this->requiredExecutionUnits)));
            
            foreach($this->requiredExecutionUnits as $executionUnitName)
            {
                $executionUnit = $this->projectConfiguration->getExecutionUnit($executionUnitName);
                if($executionUnit === null)
                {
                    Logger::getLogger()?->error(sprintf('Required execution unit not found: %s', $executionUnitName));
                    throw new OperationException(sprintf('The required execution unit %s was not found in the project configuration', $executionUnitName));
                }
                
                Logger::getLogger()?->verbose(sprintf('Verifying execution unit: %s (type: %s)', $executionUnitName, $executionUnit->getType()->value));

                // Only handle PHP execution units for entry points, since system commands are not part of the project files.
                if($executionUnit->getType() === ExecutionUnitType::PHP || $executionUnit->getType() === ExecutionUnitType::WEB)
                {
                    // Try to find the entry point, first relative to the project path (for bin scripts),
                    // then relative to the source path (for source files)
                    $entryPointPath = $this->projectPath . DIRECTORY_SEPARATOR . $executionUnit->getEntryPoint();
                    
                    if(!IO::exists($entryPointPath))
                    {
                        // If not found in project path, try source path (legacy behavior)
                        $entryPointPath = $this->sourcePath . DIRECTORY_SEPARATOR . $executionUnit->getEntryPoint();
                        
                        if(!IO::exists($entryPointPath))
                        {
                            Logger::getLogger()?->error(sprintf('Entry point not found: %s (tried project path and source path) for unit %s', $executionUnit->getEntryPoint(), $executionUnitName));
                            throw new OperationException(sprintf('The entrypoint %s was not found in the project path %s for the execution unit %s', $executionUnit->getEntryPoint(), $this->projectPath, $executionUnitName));
                        }
                    }

                    $this->sourceResources[] = realpath($entryPointPath);
                    Logger::getLogger()?->debug(sprintf('Added entry point to resources: %s', $executionUnit->getEntryPoint()));
                }

                // Include all required files for the execution unit.
                if($executionUnit->getRequiredFiles() !== null)
                {
                    Logger::getLogger()?->debug(sprintf('Processing %d required files for unit: %s', count($executionUnit->getRequiredFiles()), $executionUnitName));
                    
                    foreach($executionUnit->getRequiredFiles() as $requiredFile)
                    {
                        $requiredFilePath = $this->projectPath . DIRECTORY_SEPARATOR . $requiredFile;
                        if(!IO::exists($requiredFilePath))
                        {
                            Logger::getLogger()?->error(sprintf('Required file not found: %s for unit %s', $requiredFilePath, $executionUnitName));
                            throw new OperationException(sprintf('The required file %s was not found in the project path %s for the execution unit %s', $requiredFile, $this->projectPath, $executionUnitName));
                        }

                        $this->sourceResources[] = realpath($requiredFilePath);
                    }
                }
            }

            $this->sourceResources = array_values(array_unique($this->sourceResources));
            $this->buildNumber = $this->calculateBuildNumber();
            Logger::getLogger()?->verbose(sprintf('Build number calculated: %s', $this->buildNumber));
        }

        /**
         * Collects explicitly configured component and autoload file paths.
         *
         * Resolves configured entries relative to the project path, ignores wildcard
         * entries and paths outside the project, includes individual files directly,
         * and collects PHP files from explicitly referenced directories that are not
         * within the source path while respecting excluded components.
         *
         * @return array The collected absolute file paths for explicitly named components.
         */
        protected function collectExplicitComponents(): array
        {
            $collected = [];
            $entries = array_merge($this->buildConfiguration->getIncludedComponents(), $this->buildConfiguration->getAutoloadFiles());

            foreach(array_unique($entries) as $entry)
            {
                if(strpbrk($entry, '*?[') !== false)
                {
                    continue;
                }

                $path = realpath($this->projectPath . DIRECTORY_SEPARATOR . ltrim($entry, '/\\'));
                if($path === false || !str_starts_with($path, $this->projectPath . DIRECTORY_SEPARATOR))
                {
                    continue;
                }

                if(is_file($path))
                {
                    $collected[] = $path;
                    continue;
                }

                if(is_dir($path) && !$this->isInSourcePath($path))
                {
                    foreach(FileCollector::collectFiles($path, ['*.php']) as $filePath)
                    {
                        $relativePath = substr($filePath, strlen($this->projectPath) + 1);
                        if(!FileCollector::matchesAny($relativePath, $this->excludeComponents))
                        {
                            $collected[] = $filePath;
                        }
                    }
                }
            }

            foreach($this->buildConfiguration->getAutoloadFiles() as $autoloadFile)
            {
                $path = realpath($this->projectPath . DIRECTORY_SEPARATOR . ltrim($autoloadFile, '/\\'));
                if($path === false || !is_file($path))
                {
                    Logger::getLogger()?->warning(sprintf('Autoload file not found, it will not be executed on import: %s', $autoloadFile));
                }
            }

            Logger::getLogger()?->debug(sprintf('Collected %d explicitly named components', count($collected)));
            return $collected;
        }

        /**
         * Checks whether a real path is inside the source path
         *
         * @param string $path The real path to check
         * @return bool True if the path is inside the source path
         */
        protected function isInSourcePath(string $path): bool
        {
            return str_starts_with($path, $this->sourcePath . DIRECTORY_SEPARATOR);
        }

        /**
         * Returns the name a project file is stored under in the package, without the assembly name prefix.
         *
         * Files inside the source path are named relative to the source path, files outside of it (bin scripts,
         * extra autoload roots) relative to the project path so their directory layout is kept. Only files outside the
         * project path fall back to their basename.
         *
         * @param string $filePath The real path of the file
         * @return string The packaged name using forward slashes
         */
        public function resolvePackagedName(string $filePath): string
        {
            if($this->isInSourcePath($filePath))
            {
                $name = substr($filePath, strlen($this->sourcePath) + 1);
            }
            elseif(str_starts_with($filePath, $this->projectPath . DIRECTORY_SEPARATOR))
            {
                $name = substr($filePath, strlen($this->projectPath) + 1);
            }
            else
            {
                $name = basename($filePath);
            }

            return str_replace(DIRECTORY_SEPARATOR, '/', $name);
        }

        /**
         * Resolves and retrieves all dependency readers for the defined package dependencies
         *
         * @return ResolvedDependency[] An array of ResolvedDependency objects representing the resolved dependencies
         * @throws OperationException Thrown if a dependency cannot be resolved
         */
        protected function getDependencyReaders(): array
        {
            Logger::getLogger()?->debug(sprintf('Resolving dependency readers for %d packages', count($this->packageDependencies)));
            
            $results = [];
            $visited = [];

            foreach($this->packageDependencies as $packageName => $packageSource)
            {
                $results = array_merge($results, $this->resolveDependencyReaders($packageName, $packageSource, $visited));
            }

            Logger::getLogger()?->verbose(sprintf('Resolved %d dependency readers total', count($results)));
            return $results;
        }

        /**
         * Recursively resolves dependency readers for a given package and its transitive dependencies
         *
         * @param string $package The name of the package to resolve
         * @param PackageSource $source The PackageSource object representing the package source
         * @param array $visited Reference to array tracking visited packages to prevent circular dependencies
         * @return ResolvedDependency[] An array of ResolvedDependency objects for the package and its dependencies
         * @throws OperationException Thrown if a dependency cannot be resolved
         */
        private function resolveDependencyReaders(string $package, PackageSource $source, array &$visited): array
        {
            // PHP extensions installed by pie have no package to link
            if(PieRepository::isPieSource($source))
            {
                return [];
            }

            // Check if this package has already been visited to prevent circular dependencies
            if(isset($visited[$package]))
            {
                Logger::getLogger()?->debug(sprintf('Skipping already visited package: %s (circular dependency detected)', $package));
                return [];
            }
            
            Logger::getLogger()?->verbose(sprintf('Resolving dependency: %s', $package));
            
            // Mark this package as visited
            $visited[$package] = true;
            
            $resolvedDependency = new ResolvedDependency($package, $source);
            if($resolvedDependency->getPackageReader() === null)
            {
                Logger::getLogger()?->error(sprintf('Package not installed: %s', $package));
                throw new OperationException(sprintf('Cannot resolve %s because the package is not installed', $package));
            }

            $results = [$resolvedDependency];
            $transitiveDeps = count($resolvedDependency->getPackageReader()->getHeader()->getDependencyReferences());
            
            if($transitiveDeps > 0)
            {
                Logger::getLogger()?->debug(sprintf('Package %s has %d transitive dependencies', $package, $transitiveDeps));
                
                foreach($resolvedDependency->getPackageReader()->getHeader()->getDependencyReferences() as $dependencyReference)
                {
                    $depSource = $dependencyReference->getSource();
                    if($depSource === null)
                    {
                        // Create a minimal PackageSource when none is specified
                        // The package name format is like: com.vendor.packagename or net.vendor.packagename
                        // We need to convert it to vendor/packagename format for PackageSource
                        $parts = explode('.', $dependencyReference->getPackage(), 3);
                        if(count($parts) === 3)
                        {
                            // Format: prefix.organization.name -> organization/name
                            $sourceString = $parts[1] . '/' . $parts[2];
                        }
                        else
                        {
                            // Fallback: use the package name as-is (might not parse but try)
                            $sourceString = $dependencyReference->getPackage();
                        }
                        
                        $depSource = new PackageSource($sourceString);
                        $depSource->setVersion($dependencyReference->getVersion());
                    }
                    
                    $results = array_merge($results, $this->resolveDependencyReaders($dependencyReference->getPackage(), $depSource, $visited));
                }
            }

            return $results;
        }

        /**
         * Calculates a build number based on the hashes of components and resources.
         *
         * @return string The calculated build number.
         */
        private function calculateBuildNumber(): string
        {
            $totalFiles = count(array_merge($this->sourceComponents, $this->sourceResources));
            Logger::getLogger()?->debug(sprintf('Calculating build number from %d files', $totalFiles));
            
            $hashes = [];
            foreach(array_merge($this->sourceComponents, $this->sourceResources) as $filePath)
            {
                $hashes[] = hash_file('crc32b', $filePath);
            }

            return hash('crc32b', implode('', $hashes));
        }

        /**
         * Executes the execution units that is required to run in the pre-compile stage
         *
         * @return void
         * @throws OperationException
         */
        protected function preCompile(): void
        {
            if($this->getProjectConfiguration()->getPreCompile() === null)
            {
                Logger::getLogger()?->debug('No pre-compile execution units defined');
                return;
            }

            Logger::getLogger()?->verbose(sprintf('Running %d pre-compile execution units', count($this->getProjectConfiguration()->getPreCompile())));
            
            foreach($this->getProjectConfiguration()->getPreCompile() as $unitName)
            {
                Logger::getLogger()?->verbose(sprintf('Executing pre-compile unit: %s', $unitName));
                $unit = $this->getProjectConfiguration()->getExecutionUnit($unitName);
                if($unit === null)
                {
                    throw new OperationException(sprintf('Pre-compile execution unit "%s" not found in project configuration', $unitName));
                }
                ExecutionUnitRunner::fromSource($this->projectPath, $unit);
            }
            
            Logger::getLogger()?->verbose('Pre-compile execution units completed');
        }

        /**
         * Executes the execution units that is required to run in the post-compile stage
         */
        protected function postCompile(): void
        {
            if($this->getProjectConfiguration()->getPostCompile() === null)
            {
                Logger::getLogger()?->debug('No post-compile execution units defined');
                return;
            }

            Logger::getLogger()?->verbose(sprintf('Running %d post-compile execution units', count($this->getProjectConfiguration()->getPostCompile())));
            
            foreach($this->getProjectConfiguration()->getPostCompile() as $unitName)
            {
                Logger::getLogger()?->verbose(sprintf('Executing post-compile unit: %s', $unitName));
                $unit = $this->getProjectConfiguration()->getExecutionUnit($unitName);
                if($unit === null)
                {
                    throw new OperationException(sprintf('Post-compile execution unit "%s" not found in project configuration', $unitName));
                }
                ExecutionUnitRunner::fromSource($this->projectPath, $unit);
            }
            
            Logger::getLogger()?->verbose('Post-compile execution units completed');
        }

        /**
         * Compiles a project with the specified build configuration.
         *
         * @param callable|null $progressCallback A callback function to report progress.
         *                                        it accepts a method (string $stage, string $name, float $progress)
         *                                        stage: The current stage of the compilation process (e.g., "parsing", "compiling", etc.).
         *                                        name: The name of what is currently being processed (e.g., file name, module name, etc.).
         *                                        progress: A float value between 0.0 and 1.0 indicating
         * @param bool $overwrite Whether to overwrite existing output files. Default is true.
         * @return string The path to the compiled output file.
         * @throws IOException thrown if there was an IO error
         * @throws OperationException thrown if there was an operation error
         */
        protected abstract function compile(?callable $progressCallback=null, bool $overwrite=true): string;

        /**
         * Builds the project in its entirety by executing the compiling operations in order
         *
         * @param callable|null $progressCallback A callback function to report progress.
         *                                        it accepts a method (string $stage, string $name, float $progress)
         *                                        stage: The current stage of the compilation process (e.g., "parsing", "compiling", etc.).
         *                                        name: The name of what is currently being processed (e.g., file name, module name, etc.).
         *                                        progress: A float value between 0.0 and 1.0 indicating
         * @param bool $overwrite Whether to overwrite existing output files. Default is true.
         * @return string The path to the built output file.
         * @throws IOException Thrown if there was an IO error
         * @throws OperationException Thrown if there was an error during the build process
         */
        public function build(?callable $progressCallback=null, bool $overwrite=true): string
        {
            Logger::getLogger()?->verbose('Starting build process');
            Logger::getLogger()?->verbose(sprintf('Build options - Overwrite: %s', $overwrite ? 'true' : 'false'));
            $this->preCompile();
            $this->refreshFiles();
            
            Logger::getLogger()?->verbose('Starting compilation phase');
            $buildPath = $this->compile($progressCallback, $overwrite);
            Logger::getLogger()?->verbose(sprintf('Compilation completed: %s', $buildPath));
            $this->postCompile();
            
            Logger::getLogger()?->verbose(sprintf('Build process completed successfully: %s', $buildPath));
            return $buildPath;
        }
    }