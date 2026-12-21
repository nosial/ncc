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

    namespace ncc\Classes;

    use ncc\Libraries\LogLib2\Classes\Utilities as LogUtilities;
    use ncc\Libraries\LogLib2\Enums\LogLevel;
    use ncc\Libraries\pie\Symfony\Component\Console\Output\Output;
    use ncc\Libraries\pie\Symfony\Component\Console\Output\OutputInterface;
    use ncc\RepositoryClients\PieRepository;

    class PieOutput extends Output
    {
        private const int RECENT_LINES = 20;

        /**
         * @var string[]
         */
        private array $recentLines = [];
        private string $pending = '';

        public function __construct()
        {
            // pie only explains failures (eg; why build tools could not be installed) at verbose levels
            parent::__construct(match(LogUtilities::getEnvironmentLogLevel())
            {
                LogLevel::DEBUG => OutputInterface::VERBOSITY_DEBUG,
                LogLevel::VERBOSE => OutputInterface::VERBOSITY_VERBOSE,
                default => OutputInterface::VERBOSITY_NORMAL
            }, false);
        }

        /**
         * Returns the most recent lines pie wrote, used to explain a failure
         *
         * @return string[]
         */
        public function getRecentLines(): array
        {
            return $this->recentLines;
        }

        /**
         * @inheritDoc
         */
        protected function doWrite(string $message, bool $newline): void
        {
            $this->pending .= $message;
            if(!$newline)
            {
                return;
            }

            $text = $this->pending;
            $this->pending = '';

            foreach(preg_split('/\r\n|\r|\n/', $text) as $line)
            {
                $line = trim(PieRepository::stripFormatting($line));
                if($line === '')
                {
                    continue;
                }

                $this->recentLines[] = $line;
                if(count($this->recentLines) > self::RECENT_LINES)
                {
                    array_shift($this->recentLines);
                }

                if($this->getVerbosity() > OutputInterface::VERBOSITY_NORMAL)
                {
                    Logger::getLogger()?->verbose(sprintf('pie: %s', $line));
                    continue;
                }

                Console::progressMessage(Console::clean($line));
            }
        }
    }
