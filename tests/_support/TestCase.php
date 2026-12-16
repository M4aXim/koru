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
use CodeIgniter\HTTP\Method;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockCodeIgniter;
use CodeIgniter\Test\TestResponse;
use Config\App;
use Config\Services;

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

        // The session is reset for each test, but Shield's shared auth service keeps the user signed in by actingAs().
        Services::resetSingle('auth');
        // Holds the access it last read, for a database that each test starts over.
        Services::resetSingle('forumAccess');
        Services::resetSingle('koruPolicy');
        // Hold the cache of the first test, and so the requests every test has made.
        Services::resetSingle('throttler');
        Services::resetSingle('throttleLog');
        Services::resetSingle('botPolicy');
        Services::resetSingle('pageVersions');
        Services::resetSingle('pressureMode');

        helper(['bonfire', 'auth', 'setting']);

        // To PHP, all the tests are one request, so the pages of later ones seem slow.
        config('Koru')->pressureLimits['seconds'] = null;
    }

    protected function createApplication()
    {
        $app = new MockCodeIgniter(new App());
        $app->initialize();

        (new Bonfire())->boot();

        return $app;
    }

    /**
     * Posts with the current CSRF token, as every admin form does with csrf_field().
     * A test that needs a post without one calls call('POST', ...) instead.
     *
     * @return TestResponse
     */
    public function post(string $path, ?array $params = null)
    {
        return $this->call(Method::POST, $path, ($params ?? []) + [csrf_token() => csrf_hash()]);
    }
}
