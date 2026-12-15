<?php

namespace Config;

/**
 * Verification scaffolding: the throwaway host site's paths. The site lives in
 * build/verify/<run>/site and its vendor/ is a link to the Koru repo's vendor/.
 */
class Paths
{
    public string $systemDirectory   = __DIR__ . '/../../vendor/codeigniter4/framework/system';
    public string $appDirectory      = __DIR__ . '/..';
    public string $writableDirectory = __DIR__ . '/../../writable';
    public string $testsDirectory    = __DIR__ . '/../../tests';
    public string $viewDirectory     = __DIR__ . '/../Views';
    public string $envDirectory      = __DIR__ . '/../../';
}
