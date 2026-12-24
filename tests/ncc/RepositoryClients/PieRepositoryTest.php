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

    use ncc\Enums\RepositoryType;
    use ncc\Objects\PackageSource;
    use PHPUnit\Framework\TestCase;

    class PieRepositoryTest extends TestCase
    {
        public function testIsPieSource(): void
        {
            $this->assertTrue(PieRepository::isPieSource(new PackageSource('xdebug/xdebug@pie')));
            $this->assertTrue(PieRepository::isPieSource(new PackageSource('xdebug/xdebug=3.4.0@PIE')));
            $this->assertFalse(PieRepository::isPieSource(new PackageSource('symfony/process@packagist')));
            $this->assertFalse(PieRepository::isPieSource(new PackageSource('xdebug/xdebug')));
            $this->assertFalse(PieRepository::isPieSource(null));
        }

        public function testToRequestWithLatestVersion(): void
        {
            $this->assertEquals('xdebug/xdebug', PieRepository::toRequest(new PackageSource('xdebug/xdebug@pie')));
            $this->assertEquals('apcu/apcu', PieRepository::toRequest(new PackageSource('apcu/apcu=latest@pie')));
        }

        public function testToRequestWithPinnedVersion(): void
        {
            $this->assertEquals('xdebug/xdebug:3.4.0', PieRepository::toRequest(new PackageSource('xdebug/xdebug=3.4.0@pie')));
        }

        public function testGetBuiltinConfiguration(): void
        {
            $this->assertEquals(RepositoryType::PIE, PieRepository::getBuiltinConfiguration('pie')?->getType());
            $this->assertEquals('packagist.org', PieRepository::getBuiltinConfiguration('PIE')?->getHost());
            $this->assertNull(PieRepository::getBuiltinConfiguration('packagist'));
        }

        public function testIsSatisfied(): void
        {
            $this->assertTrue(PieRepository::isSatisfied('2.5.10', null));
            $this->assertTrue(PieRepository::isSatisfied('2.5.10', 'latest'));
            $this->assertTrue(PieRepository::isSatisfied('2.5.10', '2.5.10'));
            $this->assertTrue(PieRepository::isSatisfied('2.5.10', '^2.0'));
            $this->assertFalse(PieRepository::isSatisfied('2.5.10', '^3.0'));
            $this->assertFalse(PieRepository::isSatisfied(null, null));
            $this->assertFalse(PieRepository::isSatisfied('not a version', '^1.0'));
        }

        public function testStripFormatting(): void
        {
            $this->assertEquals('Cannot use x as it requires ext-dom *', PieRepository::stripFormatting('<warning>Cannot use x as it requires ext-dom *</>'));
            $this->assertEquals('Installed ok', PieRepository::stripFormatting('<info>Installed</info> <fg=green;options=bold>ok</>'));
            $this->assertEquals('requires php ~8.4.0 || ~8.5.0', PieRepository::stripFormatting('requires php ~8.4.0 || ~8.5.0'));
        }
    }
