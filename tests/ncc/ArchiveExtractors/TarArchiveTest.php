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

    namespace ncc\ArchiveExtractors;

    use ncc\Exceptions\OperationException;
    use PHPUnit\Framework\TestCase;

    class TarArchiveTest extends TestCase
    {
        private string $workDir;

        protected function setUp(): void
        {
            $this->workDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ncc-tar-test-' . uniqid();
            mkdir($this->workDir . '/out/nested', 0777, true);
        }

        protected function tearDown(): void
        {
            exec('rm -rf ' . escapeshellarg($this->workDir));
        }

        /**
         * Builds a single-entry uncompressed tar archive
         */
        private function makeTar(string $name, string $content, int $mode = 0644): string
        {
            $header = str_pad($name, 100, "\0")
                . sprintf("%07o\0", $mode) . sprintf("%07o\0", 0) . sprintf("%07o\0", 0)
                . sprintf("%011o\0", strlen($content)) . sprintf("%011o\0", 0)
                . '        ' . '0';
            $header = str_pad($header, 512, "\0");
            $checksum = array_sum(array_map('ord', str_split($header)));
            $header = substr_replace($header, sprintf("%06o\0 ", $checksum), 148, 8);

            $path = $this->workDir . '/test.tar';
            file_put_contents($path, $header . str_pad($content, (int)ceil(strlen($content) / 512) * 512, "\0") . str_repeat("\0", 1024));
            return $path;
        }

        public function testExtractsSafeEntry(): void
        {
            TarArchive::extract($this->makeTar('dir/file.txt', 'hello'), $this->workDir . '/out/nested');
            $this->assertSame('hello', file_get_contents($this->workDir . '/out/nested/dir/file.txt'));
        }

        public function testRejectsParentTraversal(): void
        {
            $tar = $this->makeTar('a/../../escape.txt', 'pwned');
            try
            {
                TarArchive::extract($tar, $this->workDir . '/out/nested');
                $this->fail('Expected an OperationException for a ".." entry');
            }
            catch(OperationException)
            {
                $this->assertFileDoesNotExist($this->workDir . '/out/escape.txt');
            }
        }

        public function testRejectsAbsolutePath(): void
        {
            $this->expectException(OperationException::class);
            TarArchive::extract($this->makeTar('/tmp/ncc-escape.txt', 'pwned'), $this->workDir . '/out/nested');
        }

        public function testStripsSpecialModeBits(): void
        {
            TarArchive::extract($this->makeTar('suid.sh', 'x', 04755), $this->workDir . '/out/nested');
            $this->assertSame(0755, fileperms($this->workDir . '/out/nested/suid.sh') & 07777);
        }
    }
