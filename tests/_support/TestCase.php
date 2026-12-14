<?php

declare(strict_types=1);

/**
 * This file is part of Koru.
 *
 * (c) Lonnie Ezell <lonnieje@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Tests\Support;

use Bonfire\Bonfire;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockCodeIgniter;
use Config\App;

/**
 * Feature tests run against a migrated in-memory database (every namespace's
 * migrations, so Bonfire, Shield and Settings tables exist) with Bonfire booted.
 */
abstract class TestCase extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace;

    protected function setUp(): void
    {
        parent::setUp();

        helper(['bonfire', 'auth', 'setting']);
    }

    protected function createApplication()
    {
        $app = new MockCodeIgniter(new App());
        $app->initialize();

        (new Bonfire())->boot();

        return $app;
    }
}
