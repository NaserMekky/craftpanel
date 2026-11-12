<?php

declare(strict_types=1);

/**
 * Kitchen-sink end-to-end scenario.
 *
 * Builds a throwaway Laravel app inside e2e/.app (no network: it reuses the
 * monorepo's own vendor/ directory), installs CraftPanel, generates the demo
 * blueprints, migrates + seeds SQLite, runs the generated Pest tests, and
 * finally proves the generated panel still works with the CraftPanel package
 * providers disabled (the Zero-Runtime promise).
 *
 * Usage: php e2e/run.php [demo-app] [stack] [theme]
 */

use Symfony\Component\Process\Process;

$repo = dirname(__DIR__);
$demoName = $argv[1] ?? 'demo-app';
$stack = $argv[2] ?? 'livewire';
$theme = $argv[3] ?? 'asil';
$demo = $repo.'/'.$demoName;
$app = $repo.'/e2e/.app';

if (! is_dir($demo)) {
    fwrite(STDERR, "Demo blueprint directory not found: {$demo}\n");
    exit(1);
}

if (! in_array($stack, ['livewire', 'blade', 'api'], true)) {
    fwrite(STDERR, "Unknown stack [{$stack}]. Expected livewire, blade or api.\n");
    exit(1);
}

if (! in_array($theme, ['asil', 'adminlte4'], true)) {
    fwrite(STDERR, "Unknown theme [{$theme}]. Expected asil or adminlte4.\n");
    exit(1);
}

if (! extension_loaded('pdo_sqlite')) {
    fwrite(STDERR, "pdo_sqlite is required to run the kitchen-sink scenario.\n");
    exit(1);
}

require $repo.'/vendor/autoload.php';

// ── Helpers ──────────────────────────────────────────────────────────────

function step(string $label): void
{
    echo "\n▶ {$label}\n";
}

function removePath(string $path): void
{
    if (is_link($path) || is_file($path)) {
        @unlink($path);

        return;
    }

    if (! is_dir($path)) {
        return;
    }

    foreach (scandir($path) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $child = $path.'/'.$item;

        if (is_link($child) || is_file($child)) {
            @unlink($child);
        } else {
            removePath($child);
        }
    }

    @rmdir($path);
}

function copyTree(string $source, string $target): void
{
    if (! is_dir($target)) {
        @mkdir($target, 0777, true);
    }

    foreach (scandir($source) ?: [] as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $from = $source.'/'.$item;
        $to = $target.'/'.$item;

        if (is_dir($from)) {
            copyTree($from, $to);
        } else {
            copy($from, $to);
        }
    }
}

function writeFile(string $path, string $contents): void
{
    if (! is_dir(dirname($path))) {
        @mkdir(dirname($path), 0777, true);
    }

    file_put_contents($path, $contents);
}

function runProcess(array $command, string $cwd, array $env = []): void
{
    echo '$ '.implode(' ', array_map('escapeshellarg', $command))."\n";

    $process = new Process($command, $cwd, $env);
    $process->setTimeout(null);
    $process->run(static function (string $type, string $buffer): void {
        echo $buffer;
    });

    if (! $process->isSuccessful()) {
        throw new RuntimeException(sprintf(
            "Command failed with exit code %s:\n  %s\n\n%s",
            (string) $process->getExitCode(),
            $process->getCommandLine(),
            $process->getErrorOutput(),
        ));
    }
}

function captureProcess(array $command, string $cwd): string
{
    $process = new Process($command, $cwd);
    $process->setTimeout(null);
    $process->run();

    if (! $process->isSuccessful()) {
        throw new RuntimeException(sprintf(
            "Command failed with exit code %s:\n  %s\n\n%s",
            (string) $process->getExitCode(),
            $process->getCommandLine(),
            $process->getErrorOutput(),
        ));
    }

    return $process->getOutput();
}

function fail(string $message): never
{
    fwrite(STDERR, "\n✖ {$message}\n");
    exit(1);
}

// ── 1. A clean, minimal Laravel app ──────────────────────────────────────

step('Building a minimal Laravel app in e2e/.app');

removePath($app);
@mkdir($app, 0777, true);

// Reuse the monorepo vendor/ so the scenario never touches the network.
symlink($repo.'/vendor', $app.'/vendor');

// Laravel's namespace inference reads composer.json; it also documents the
// app's own PSR-4 roots (which bootstrap/autoload.php implements).
writeFile($app.'/composer.json', <<<'JSON'
{
    "name": "craftpanel/e2e-app",
    "type": "project",
    "autoload": {
        "psr-4": {
            "App\\": "app/",
            "Database\\Factories\\": "database/factories/",
            "Database\\Seeders\\": "database/seeders/",
            "Tests\\": "tests/"
        }
    }
}
JSON);

// Standard Laravel 12 config files (shipped by testbench, which is a full
// Laravel skeleton).
copyTree($repo.'/vendor/orchestra/testbench-core/laravel/config', $app.'/config');

foreach ([
    'bootstrap/cache',
    'storage/app/public',
    'storage/framework/cache/data',
    'storage/framework/sessions',
    'storage/framework/testing',
    'storage/framework/views',
    'storage/logs',
    'database/migrations',
    'database/factories',
    'database/seeders',
    'app/Http/Controllers',
    'app/Models',
    'app/Providers',
    'routes',
    'resources/views',
    'resources/css',
] as $directory) {
    @mkdir($app.'/'.$directory, 0777, true);
}

$appKey = 'base64:'.base64_encode(random_bytes(32));

writeFile($app.'/.env', <<<ENV
APP_NAME=CraftFlow
APP_ENV=local
APP_KEY={$appKey}
APP_DEBUG=true
APP_URL=http://localhost

APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=en_US

LOG_CHANNEL=stack
LOG_LEVEL=debug

DB_CONNECTION=sqlite
DB_DATABASE={$app}/database/database.sqlite

SESSION_DRIVER=file
SESSION_LIFETIME=120
CACHE_STORE=file
QUEUE_CONNECTION=sync

MAIL_MAILER=log
AUTH_MODEL=App\\Models\\User
ENV);

writeFile($app.'/database/database.sqlite', '');

// bootstrap/autoload.php: root autoloader + the app's own namespaces.
writeFile($app.'/bootstrap/autoload.php', <<<'PHP'
<?php

$app = dirname(__DIR__);

require $app.'/vendor/autoload.php';

spl_autoload_register(static function (string $class) use ($app): void {
    $prefixes = [
        'App\\' => $app.'/app/',
        'Database\\Factories\\' => $app.'/database/factories/',
        'Database\\Seeders\\' => $app.'/database/seeders/',
        'Tests\\' => $app.'/tests/',
    ];

    foreach ($prefixes as $prefix => $directory) {
        if (! str_starts_with($class, $prefix)) {
            continue;
        }

        $file = $directory.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';

        if (is_file($file)) {
            require $file;
        }

        return;
    }
});
PHP);

writeFile($app.'/bootstrap/app.php', <<<'PHP'
<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
PHP);

writeFile($app.'/bootstrap/providers.php', <<<'PHP'
<?php

return [
];
PHP);

writeFile($app.'/artisan', <<<'PHP'
#!/usr/bin/env php
<?php

use Illuminate\Foundation\Application;
use Symfony\Component\Console\Input\ArgvInput;

define('LARAVEL_START', microtime(true));

require __DIR__.'/bootstrap/autoload.php';

/** @var Application $app */
$app = require_once __DIR__.'/bootstrap/app.php';

$status = $app->handleCommand(new ArgvInput);

exit($status);
PHP);

@chmod($app.'/artisan', 0755);

writeFile($app.'/routes/web.php', <<<'PHP'
<?php

use Illuminate\Support\Facades\Route;

Route::get('/', static fn () => 'CraftFlow');

// The generated panel redirects guests here; a real app would use Breeze.
Route::get('/login', static fn () => 'Login')->name('login');
Route::post('/logout', static fn () => redirect('/'))->name('logout');
PHP);

writeFile($app.'/routes/console.php', "<?php\n");

writeFile($app.'/app/Http/Controllers/Controller.php', <<<'PHP'
<?php

namespace App\Http\Controllers;

abstract class Controller
{
    //
}
PHP);

writeFile($app.'/app/Models/User.php', <<<'PHP'
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
PHP);

writeFile($app.'/database/factories/UserFactory.php', <<<'PHP'
<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }
}
PHP);

copy(
    $repo.'/vendor/orchestra/testbench-core/laravel/migrations/0001_01_01_000000_testbench_create_users_table.php',
    $app.'/database/migrations/0001_01_01_000000_create_users_table.php',
);

copy(
    $repo.'/vendor/spatie/laravel-permission/database/migrations/create_permission_tables.php.stub',
    $app.'/database/migrations/0001_01_01_000001_create_permission_tables.php',
);

if ($stack === 'api') {
    copy(
        $repo.'/vendor/laravel/sanctum/database/migrations/2019_12_14_000001_create_personal_access_tokens_table.php',
        $app.'/database/migrations/0001_01_01_000002_create_personal_access_tokens_table.php',
    );
}

writeFile($app.'/database/seeders/DatabaseSeeder.php', <<<'PHP'
<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CraftPermissionsSeeder::class);
    }
}
PHP);

// A Vite config so craft:install has something to patch.
writeFile($app.'/vite.config.js', <<<'JS'
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
    ],
});
JS);

// The generated test suite's harness.
writeFile($app.'/tests/bootstrap.php', <<<'PHP'
<?php

if (defined('CRAFT_E2E_BOOTSTRAPPED')) {
    return;
}

define('CRAFT_E2E_BOOTSTRAPPED', true);

$app = dirname(__DIR__);
$repo = dirname($app, 2);

$_ENV['APP_BASE_PATH'] = $app;
$_SERVER['APP_BASE_PATH'] = $app;

require $repo.'/vendor/autoload.php';

spl_autoload_register(static function (string $class) use ($app): void {
    $prefixes = [
        'App\\' => $app.'/app/',
        'Database\\Factories\\' => $app.'/database/factories/',
        'Database\\Seeders\\' => $app.'/database/seeders/',
        'Tests\\' => $app.'/tests/',
    ];

    foreach ($prefixes as $prefix => $directory) {
        if (! str_starts_with($class, $prefix)) {
            continue;
        }

        $file = $directory.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';

        if (is_file($file)) {
            require $file;
        }

        return;
    }
});
PHP);

writeFile($app.'/tests/TestCase.php', <<<'PHP'
<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }
}
PHP);

writeFile($app.'/tests/Pest.php', <<<'PHP'
<?php

// Pest loads Pest.php before PHPUnit loads the bootstrap script, so the app
// namespaces have to be registered here first.
require __DIR__.'/bootstrap.php';

uses(Tests\TestCase::class)->in('Feature');
PHP);

writeFile($app.'/phpunit.xml', <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<phpunit bootstrap="tests/bootstrap.php" colors="true">
    <testsuites>
        <testsuite name="generated">
            <directory>tests</directory>
        </testsuite>
    </testsuites>
    <php>
        <env name="APP_ENV" value="testing"/>
        <env name="APP_DEBUG" value="true"/>
        <env name="DB_CONNECTION" value="sqlite"/>
        <env name="DB_DATABASE" value=":memory:"/>
        <env name="SESSION_DRIVER" value="array"/>
        <env name="CACHE_STORE" value="array"/>
        <env name="QUEUE_CONNECTION" value="sync"/>
        <env name="MAIL_MAILER" value="array"/>
        <env name="AUTH_MODEL" value="App\Models\User"/>
        <env name="BCRYPT_ROUNDS" value="4"/>
    </php>
</phpunit>
XML);

// ── 2. Copy the demo blueprints ──────────────────────────────────────────

step("Copying {$demoName} blueprints for the {$stack} stack");

copy($demo.'/craft.yaml', $app.'/craft.yaml');
copyTree($demo.'/craft', $app.'/craft');

// Force the same blueprints through the stack under test.
$blueprint = (string) file_get_contents($app.'/craft.yaml');
$blueprint = preg_replace('/^(\s*stack:\s*)\S+/m', '$1'.$stack, $blueprint, 1, $count);

if ($count === 0) {
    fail('Could not find the project stack in craft.yaml.');
}

writeFile($app.'/craft.yaml', $blueprint);

// ── 3. Install + generate ────────────────────────────────────────────────

step("Running craft:install --stack={$stack} --theme={$theme}");

runProcess([PHP_BINARY, 'artisan', 'craft:install', '--stack='.$stack, '--theme='.$theme], $app);

step('Checking the UI Builder routes');

$builderRoutes = captureProcess([PHP_BINARY, 'artisan', 'route:list', '--path=craft-builder'], $app);

if (! str_contains($builderRoutes, 'craft-builder.modules')) {
    fail('The UI Builder routes were not registered.');
}

step('Running craft:generate');

runProcess([PHP_BINARY, 'artisan', 'craft:generate'], $app);

// ── 4. Migrate + seed SQLite ─────────────────────────────────────────────

step('Migrating and seeding SQLite');

runProcess([PHP_BINARY, 'artisan', 'migrate', '--seed', '--force'], $app);

step('Re-running the permissions seeder (idempotency)');

runProcess([PHP_BINARY, 'artisan', 'db:seed', '--class=CraftPermissionsSeeder', '--force'], $app);

step('Listing generated routes');

runProcess([PHP_BINARY, 'artisan', 'route:list', '--path=craft'], $app);

// ── 5. Run the generated Pest tests ──────────────────────────────────────

step('Running the generated Pest test suite');

runProcess(
    [PHP_BINARY, $repo.'/vendor/bin/pest', '-c', $app.'/phpunit.xml', '--test-directory=e2e/.app/tests', '--colors=never'],
    $repo,
);

// ── 6. Zero-Runtime check ────────────────────────────────────────────────

step('Zero-Runtime check: disabling the CraftPanel package providers');

$packagesFile = $app.'/bootstrap/cache/packages.php';

if (! is_file($packagesFile)) {
    // Force the manifest to be written by booting a trivial command.
    runProcess([PHP_BINARY, 'artisan', 'route:list', '--path=craft'], $app);
}

if (! is_file($packagesFile)) {
    fail('Could not locate bootstrap/cache/packages.php to run the Zero-Runtime check.');
}

$manifest = require $packagesFile;

foreach (array_keys($manifest['packages'] ?? []) as $package) {
    if (str_starts_with($package, 'craftpanel/')) {
        unset($manifest['packages'][$package]);
    }
}

writeFile($packagesFile, '<?php return '.var_export($manifest, true).';'."\n");

$generatedDirs = ['app', 'database', 'lang', 'resources/views', 'routes', 'tests'];

foreach ($generatedDirs as $directory) {
    // Headless stacks (api) generate no lang/ or craft views at all.
    if (! is_dir($app.'/'.$directory)) {
        continue;
    }

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($app.'/'.$directory, FilesystemIterator::SKIP_DOTS),
    );

    foreach ($iterator as $file) {
        if (! $file->isFile()) {
            continue;
        }

        $contents = (string) file_get_contents($file->getPathname());

        if (str_contains($contents, 'CraftPanel\\')) {
            fail('Generated file still references the CraftPanel namespace: '.$file->getPathname());
        }
    }
}

// With the package providers gone, only the generated app provider (routes)
// and the third-party runtime providers (Livewire, spatie) remain.
runProcess([PHP_BINARY, 'artisan', 'route:list', '--path=craft'], $app);

runProcess(
    [PHP_BINARY, $repo.'/vendor/bin/pest', '-c', $app.'/phpunit.xml', '--test-directory=e2e/.app/tests', '--colors=never'],
    $repo,
);

echo "\n✔ Kitchen-sink scenario passed for the {$stack} stack (generate → migrate → seed → tests → zero-runtime).\n";
